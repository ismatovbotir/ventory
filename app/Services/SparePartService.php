<?php

namespace App\Services;

use App\Models\Asset;
use App\Models\CounterReading;
use App\Models\PartReplacement;
use App\Models\Product;
use App\Models\ServiceLink;
use App\Models\ServiceRequest;
use App\Models\User;
use App\Models\Warehouse;
use App\Support\Tenant;
use App\Support\Visibility;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Spare part replacements (module 10). Spare parts are catalog items of type
 * "part"; their units are assets received like any device. A replacement fits
 * a unit from a warehouse into a device (status "fitted", parent_id = the
 * device), the removed part goes to a warehouse as faulty or is written off,
 * and an immutable record is kept. Web, API and bot controllers all call this.
 */
class SparePartService
{
    public function __construct(private StockService $stock) {}

    /**
     * Record a part replacement in a device.
     *
     * $data: part_id? (catalog spare part), part_name (when not in the catalog), part_number?, new_part_id? (the unit
     * taken from a warehouse), new_serial? (part bought separately), old_serial?, removed? (faulty|scrapped),
     * old_warehouse_id? (where the faulty part goes), reason, cost?, warranty_months?, replaced_at?, maintenance_report_id?
     *
     * A service center records on a client's device through $link: it may take the client's units only when the
     * connection allows it ($link->parts); the removed part then goes back to the warehouse the new one came from.
     */
    public function replace(Asset $device, array $data, User $by, ?ServiceLink $link = null, ?ServiceRequest $request = null): PartReplacement
    {
        if ($link) {
            abort_unless($link->center_holding_id === $by->holding_id && $link->holding_id === $device->holding_id && $link->status === ServiceLink::ACTIVE, 403);
        } else {
            abort_unless($device->holding_id === $by->holding_id, 404);
        }

        $run = fn () => DB::transaction(fn () => $this->doReplace($device, $data, $by, $link, $request));

        return $link ? Tenant::asSystem($run) : $run();
    }

    /** Spare part units in warehouses that fit the device (the client's, for a center). */
    public function available(Asset $device, ?array $warehouseIds = null): Collection
    {
        return Asset::withoutGlobalScope('tenant')->where('holding_id', $device->holding_id)->where('status', Asset::IN_WH)
            ->when($warehouseIds !== null, fn ($q) => $q->whereIn('warehouse_id', $warehouseIds))
            ->whereHas('product', fn ($q) => $q->withoutGlobalScope('tenant')->where('type', Product::PART)
                ->whereIn('category_id', Product::fittingCategories($device->product)))
            ->with(['product' => fn ($q) => $q->withoutGlobalScope('tenant'), 'warehouse' => fn ($q) => $q->withoutGlobalScope('tenant')])
            ->orderBy('product_id')->orderBy('created_at')->get();
    }

    private function doReplace(Asset $device, array $data, User $by, ?ServiceLink $link, ?ServiceRequest $request): PartReplacement
    {
        $holding = $device->holding_id;
        $parts = fn () => Product::withoutGlobalScope('tenant')->where('holding_id', $holding)->where('type', Product::PART);
        $part = filled($data['part_id'] ?? null) ? $parts()->findOrFail($data['part_id']) : null;
        $date = filled($data['replaced_at'] ?? null) ? Carbon::parse($data['replaced_at']) : today();
        $errors = [];

        if (in_array($device->status, [Asset::WRITTEN_OFF, Asset::RETURNED], true) || $device->product?->isPart()) {
            abort(404);
        }

        // The new unit, from a warehouse.
        $unit = null;
        if (filled($data['new_part_id'] ?? null)) {
            $unit = Asset::withoutGlobalScope('tenant')->where('holding_id', $holding)->lockForUpdate()->find($data['new_part_id']);
            $unitPart = $unit ? $parts()->find($unit->product_id) : null;
            if ($link && ! $link->parts) {
                $errors['new_part_id'] = __('The client has not allowed using its spare parts.');
            } elseif (! $unit || ! $unitPart || $unit->status !== Asset::IN_WH || ($part && $unit->product_id !== $part->id)) {
                $errors['new_part_id'] = __('This unit is not in stock.');
            } else {
                $this->stock->assertFree(collect([$unit]), 'new_part_id');
                $part ??= $unitPart;
                if (! $link) {
                    $this->reach($by, $unit->warehouse);
                }
            }
        }
        if (! $part && blank($data['part_name'] ?? null)) {
            $errors['part_name'] = __('Choose a spare part or type its name.');
        }
        if ($part && ! $part->fitsModel($device->product)) {
            $errors['part_id'] = __('This part does not fit the device model.');
        }

        // The removed part.
        $removed = $data['removed'] ?? null;
        $oldSerial = filled($data['old_serial'] ?? null) ? StockService::normalize($data['old_serial']) : null;
        $old = $part ? Asset::withoutGlobalScope('tenant')->where('parent_id', $device->id)->where('status', Asset::FITTED)->where('product_id', $part->id)
            ->when($oldSerial, fn ($q) => $q->where(fn ($w) => $w->where('serial', $oldSerial)->orWhere('inventory_number', trim($data['old_serial']))))
            ->latest('updated_at')->first() : null;
        $oldWarehouse = null;
        if ($removed === PartReplacement::FAULTY) {
            if (! $part) {
                $errors['removed'] = __('Choose a spare part from the catalog to keep the removed part in stock.');
            } elseif ($link) {
                $oldWarehouse = $unit?->warehouse()->withoutGlobalScope('tenant')->first();
                $oldWarehouse ?? $errors['removed'] = __('Only a part taken from the client stock goes back as faulty.');
            } else {
                $oldWarehouse = Warehouse::find($data['old_warehouse_id'] ?? null);
                $oldWarehouse ? $this->reach($by, $oldWarehouse) : $errors['old_warehouse_id'] = __('Choose the warehouse for the removed part.');
            }
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        $months = filled($data['warranty_months'] ?? null) ? (int) $data['warranty_months'] : $part?->warranty_months;
        $warrantyUntil = $months ? $date->copy()->addMonths($months) : null;
        $oldSerial ??= $old?->serial;

        // Old part: to a warehouse as faulty (a unit is created if it was never registered), or written off.
        if ($removed && $part) {
            if (! $old && $removed === PartReplacement::FAULTY) {
                $taken = $oldSerial && Asset::withoutGlobalScope('tenant')->where('holding_id', $holding)->where('product_id', $part->id)->where('serial', $oldSerial)->exists();
                $old = new Asset(['holding_id' => $holding, 'product_id' => $part->id, 'serial' => $taken ? null : $oldSerial,
                    'status' => Asset::FITTED, 'parent_id' => $device->id, 'user_id' => $by->id]);
                $old->id = strtolower((string) Str::ulid());
                $old->inventory_number = strtoupper($old->id);
                $old->save();
            }
            if ($old) {
                $faulty = $removed === PartReplacement::FAULTY;
                $old->update(['status' => $faulty ? Asset::FAULTY : Asset::WRITTEN_OFF, 'parent_id' => null, 'warehouse_id' => $faulty ? $oldWarehouse->id : null]);
                $this->stock->logPart($old, $by, __('Removed from :code', ['code' => $device->inventory_number]), to: $faulty ? ['warehouse' => $oldWarehouse->id] : []);
            }
        }

        // New part: fitted in the device.
        if ($unit) {
            $from = $unit->warehouse_id;
            $unit->update(['status' => Asset::FITTED, 'warehouse_id' => null, 'parent_id' => $device->id, 'warranty_until' => $warrantyUntil ?? $unit->warranty_until]);
            $this->stock->logPart($unit, $by, __('Fitted in :code', ['code' => $device->inventory_number]), from: ['warehouse' => $from]);
        }

        $name = $part?->name ?? trim($data['part_name']);
        $newSerial = $unit ? ($unit->serial ?? $unit->inventory_number) : (filled($data['new_serial'] ?? null) ? StockService::normalize($data['new_serial']) : null);
        $replacement = PartReplacement::create([
            'holding_id' => $holding, 'asset_id' => $device->id, 'part_product_id' => $part?->id, 'part_name' => $name,
            'part_number' => filled($data['part_number'] ?? null) ? $data['part_number'] : $part?->part_number,
            'new_part_id' => $unit?->id, 'new_serial' => $newSerial, 'old_serial' => $oldSerial, 'old_part_id' => $old?->id,
            'removed' => $removed, 'reason' => $data['reason'] ?? 'failure',
            'performer_holding_id' => $link?->center_holding_id, 'service_request_id' => $request?->id, 'maintenance_report_id' => $data['maintenance_report_id'] ?? null,
            'cost' => filled($data['cost'] ?? null) ? $data['cost'] : ($unit?->purchase_price ?? $part?->price),
            'warranty_months' => $months, 'warranty_until' => $warrantyUntil, 'replaced_at' => $date, 'user_id' => $by->id,
        ]);

        // A new print head (or any part that restarts the counter) resets the device's counter.
        if ($part?->resets_counter) {
            CounterReading::create(['holding_id' => $holding, 'asset_id' => $device->id, 'value' => 0, 'is_reset' => true, 'user_id' => $by->id]);
        }

        $this->stock->logPart($device, $by, trim($name.': '.($oldSerial ?? '—').' → '.($newSerial ?? '—')));

        return $replacement;
    }

    private function reach(User $by, ?Warehouse $warehouse): void
    {
        $ids = Visibility::warehouseIds($by);
        abort_if($warehouse && $ids !== null && ! in_array($warehouse->id, $ids, true), 403, __('This is outside your regions or branches.'));
    }
}
