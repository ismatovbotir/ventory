<?php

namespace App\Services;

use App\Models\Asset;
use App\Models\Branch;
use App\Models\Consumable;
use App\Models\ConsumableMovement;
use App\Models\ConsumableReceipt;
use App\Models\User;
use App\Models\Warehouse;
use App\Support\Visibility;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Consumables (module 04). Every change is a row in consumable_movements;
 * stock per warehouse is counted from them, never stored. Issuing to a
 * branch counts as used. Web, API and bot controllers all call this.
 */
class ConsumableService
{
    /** Days of issue history used for the "per month" estimate. */
    public const ESTIMATE_DAYS = 90;

    public function receive(Consumable $item, Warehouse $warehouse, float $qty, User $by, array $data = []): ConsumableMovement
    {
        $this->assertReach($by, $warehouse);
        $this->positive($qty);

        return $this->log($item, ConsumableMovement::RECEIVE, $qty, $by, ['to_warehouse_id' => $warehouse->id] + array_intersect_key($data, array_flip(['supplier', 'supplier_inn', 'invoice_number', 'comment', 'consumable_receipt_id'])));
    }

    /**
     * Save a consumable receipt as a draft (new, or replacing a draft). Lines: consumable_id, quantity, price per unit.
     */
    public function saveReceipt(?ConsumableReceipt $receipt, Warehouse $warehouse, array $header, array $lines, User $by): ConsumableReceipt
    {
        $this->assertReach($by, $warehouse);
        if ($receipt && ! $receipt->isDraft()) {
            throw ValidationException::withMessages(['receipt' => __('A posted receipt cannot be changed. Return it to draft first.')]);
        }
        $rows = collect($lines)->filter(fn ($l) => filled($l['consumable_id'] ?? null))->map(fn ($l) => [
            'consumable_id' => $l['consumable_id'], 'quantity' => round((float) ($l['quantity'] ?? 0), 3),
            'price' => filled($l['price'] ?? null) ? round((float) $l['price'], 2) : null,
        ])->values();
        if ($rows->isEmpty()) {
            throw ValidationException::withMessages(['lines' => __('Add at least one line.')]);
        }
        if ($rows->contains(fn ($r) => $r['quantity'] <= 0)) {
            throw ValidationException::withMessages(['lines' => __('Enter a quantity above zero.')]);
        }
        if (Consumable::whereKey($rows->pluck('consumable_id')->unique())->count() !== $rows->pluck('consumable_id')->unique()->count()) {
            throw ValidationException::withMessages(['lines' => __('Choose an item.')]);
        }
        $fields = [
            'date' => $header['date'] ?? today(), 'warehouse_id' => $warehouse->id, 'supplier_inn' => $header['supplier_inn'] ?? null,
            'invoice_number' => $header['invoice_number'] ?? null, 'comment' => $header['comment'] ?? null, 'lines' => $rows->all(),
        ];

        return DB::transaction(function () use ($receipt, $warehouse, $fields, $by) {
            if ($receipt) {
                $receipt->update($fields);

                return $receipt;
            }

            return ConsumableReceipt::create($fields + [
                'holding_id' => $warehouse->holding_id, 'status' => ConsumableReceipt::DRAFT, 'user_id' => $by->id,
                'number' => (int) ConsumableReceipt::withoutGlobalScope('tenant')->where('holding_id', $warehouse->holding_id)->lockForUpdate()->max('number') + 1,
            ]);
        });
    }

    /** Post a draft: every line is received into the warehouse. Needs the supplier INN and invoice number. */
    public function postReceipt(ConsumableReceipt $receipt, User $by): ConsumableReceipt
    {
        $warehouse = Warehouse::findOrFail($receipt->warehouse_id);
        $this->assertReach($by, $warehouse);

        return DB::transaction(function () use ($receipt, $warehouse, $by) {
            $receipt = ConsumableReceipt::whereKey($receipt->id)->lockForUpdate()->firstOrFail();
            if (! $receipt->isDraft()) {
                throw ValidationException::withMessages(['receipt' => __('This receipt is already posted.')]);
            }
            $missing = array_filter([
                'supplier_inn' => blank($receipt->supplier_inn) ? __('Enter the supplier INN to post the receipt.') : null,
                'invoice_number' => blank($receipt->invoice_number) ? __('Enter the invoice number to post the receipt.') : null,
            ]);
            if ($missing) {
                throw ValidationException::withMessages($missing);
            }
            $items = Consumable::whereKey(collect($receipt->lines)->pluck('consumable_id'))->get()->keyBy('id');
            foreach ($receipt->lines as $line) {
                $this->receive($items[$line['consumable_id']], $warehouse, (float) $line['quantity'], $by, [
                    'supplier_inn' => $receipt->supplier_inn, 'invoice_number' => $receipt->invoice_number,
                    'comment' => $receipt->code(), 'consumable_receipt_id' => $receipt->id,
                ]);
            }
            $receipt->update(['status' => ConsumableReceipt::POSTED, 'posted_at' => now()]);

            return $receipt;
        });
    }

    /**
     * Back to draft: its receive movements are undone. Only while the warehouse still holds those
     * quantities (nothing of it was issued, moved or written off beyond what is left).
     */
    public function unpostReceipt(ConsumableReceipt $receipt, User $by): ConsumableReceipt
    {
        $warehouse = Warehouse::findOrFail($receipt->warehouse_id);
        $this->assertReach($by, $warehouse);

        return DB::transaction(function () use ($receipt, $warehouse) {
            $receipt = ConsumableReceipt::whereKey($receipt->id)->lockForUpdate()->firstOrFail();
            if ($receipt->isDraft()) {
                return $receipt;
            }
            if ($receipt->sale_id) {
                throw ValidationException::withMessages(['receipt' => __('This receipt was made from an accepted sale, so it can’t go back to draft.')]);
            }
            $received = collect($receipt->lines)->groupBy('consumable_id')->map(fn ($g) => $g->sum('quantity'));
            $levels = $this->levels($received->keys(), [$warehouse->id]);
            $short = $received->filter(fn ($qty, $id) => ($levels[$id][$warehouse->id] ?? 0) + 0.0005 < $qty);
            if ($short->isNotEmpty()) {
                throw ValidationException::withMessages(['receipt' => __('Part of this delivery was already used, so the receipt cannot go back to draft: :list', [
                    'list' => Consumable::whereKey($short->keys())->pluck('name')->implode(', '),
                ])]);
            }
            // Movements are append-only; the receipt's own receive movements are undone with it.
            DB::table('consumable_movements')->where('consumable_receipt_id', $receipt->id)->where('type', ConsumableMovement::RECEIVE)->delete();
            $receipt->update(['status' => ConsumableReceipt::DRAFT, 'posted_at' => null]);

            return $receipt;
        });
    }

    public function transfer(Consumable $item, Warehouse $from, Warehouse $to, float $qty, User $by, ?string $comment = null): ConsumableMovement
    {
        if ($from->is($to)) {
            throw ValidationException::withMessages(['to_warehouse_id' => __('Choose another warehouse.')]);
        }
        $this->assertReach($by, $from);
        $this->assertReach($by, $to);

        return $this->take($item, $from, $qty, fn () => $this->log($item, ConsumableMovement::TRANSFER, $qty, $by, [
            'from_warehouse_id' => $from->id, 'to_warehouse_id' => $to->id, 'comment' => $comment,
        ]));
    }

    /** Issue to a branch (used there), optionally for one installed device at that branch. */
    public function issue(Consumable $item, Warehouse $from, Branch $branch, float $qty, User $by, ?Asset $asset = null, ?string $comment = null): ConsumableMovement
    {
        $this->assertReach($by, $from, $branch);

        if ($asset) {
            if ($asset->status !== Asset::INSTALLED || $asset->branch_id !== $branch->id) {
                throw ValidationException::withMessages(['serial' => __('This device is not installed at the chosen branch.')]);
            }
            if (! $item->fitsModel($asset->product)) {
                throw ValidationException::withMessages(['serial' => __('This item does not fit the device model.')]);
            }
        }

        return $this->take($item, $from, $qty, fn () => $this->log($item, ConsumableMovement::ISSUE, $qty, $by, [
            'from_warehouse_id' => $from->id, 'branch_id' => $branch->id, 'asset_id' => $asset?->id, 'comment' => $comment,
        ]));
    }

    public function writeOff(Consumable $item, Warehouse $from, float $qty, User $by, ?string $comment): ConsumableMovement
    {
        if (blank($comment)) {
            throw ValidationException::withMessages(['comment' => __('Write the reason.')]);
        }
        $this->assertReach($by, $from);

        return $this->take($item, $from, $qty, fn () => $this->log($item, ConsumableMovement::WRITE_OFF, $qty, $by, [
            'from_warehouse_id' => $from->id, 'comment' => $comment,
        ]));
    }

    /** @return array<string, array<string, float>> consumable id => warehouse id => quantity */
    public function levels(?Collection $consumableIds = null, ?array $warehouseIds = null): array
    {
        $in = ConsumableMovement::query()->whereNotNull('to_warehouse_id')
            ->when($consumableIds, fn ($q) => $q->whereIn('consumable_id', $consumableIds))
            ->when($warehouseIds !== null, fn ($q) => $q->whereIn('to_warehouse_id', $warehouseIds))
            ->selectRaw('consumable_id, to_warehouse_id as warehouse_id, sum(quantity) as total')->groupBy('consumable_id', 'to_warehouse_id')->get();
        $out = ConsumableMovement::query()->whereNotNull('from_warehouse_id')
            ->when($consumableIds, fn ($q) => $q->whereIn('consumable_id', $consumableIds))
            ->when($warehouseIds !== null, fn ($q) => $q->whereIn('from_warehouse_id', $warehouseIds))
            ->selectRaw('consumable_id, from_warehouse_id as warehouse_id, sum(quantity) as total')->groupBy('consumable_id', 'from_warehouse_id')->get();

        $levels = [];
        foreach ($in as $row) {
            $levels[$row->consumable_id][$row->warehouse_id] = round(($levels[$row->consumable_id][$row->warehouse_id] ?? 0) + $row->total, 3);
        }
        foreach ($out as $row) {
            $levels[$row->consumable_id][$row->warehouse_id] = round(($levels[$row->consumable_id][$row->warehouse_id] ?? 0) - $row->total, 3);
        }

        return $levels;
    }

    public function stock(Consumable $item, Warehouse $warehouse): float
    {
        return $this->levels(collect([$item->id]), [$warehouse->id])[$item->id][$warehouse->id] ?? 0.0;
    }

    /**
     * Estimated use per month from issues of the last ESTIMATE_DAYS days
     * (or since the first issue, at least 30 days).
     *
     * @return array<string, float> consumable id => per month
     */
    public function perMonth(?Collection $consumableIds = null, ?array $branchIds = null): array
    {
        $since = now()->subDays(self::ESTIMATE_DAYS);

        return ConsumableMovement::query()->where('type', ConsumableMovement::ISSUE)->where('created_at', '>=', $since)
            ->when($consumableIds, fn ($q) => $q->whereIn('consumable_id', $consumableIds))
            ->when($branchIds !== null, fn ($q) => $q->whereIn('branch_id', $branchIds))
            ->selectRaw('consumable_id, sum(quantity) as total, min(created_at) as first')
            ->groupBy('consumable_id')->get()
            ->mapWithKeys(fn ($row) => [$row->consumable_id => round($row->total / max(30, now()->diffInDays($row->first, true)) * 30, 1)])
            ->all();
    }

    /** Consumables whose total stock (in the given warehouses) is below their minimum. */
    public function lowStock(Collection $items, array $levels): Collection
    {
        return $items->filter(fn (Consumable $c) => $c->min_stock !== null && array_sum($levels[$c->id] ?? []) < $c->min_stock)->values();
    }

    /** Take $qty out of a warehouse, refusing to go below zero (locked inside the transaction). */
    private function take(Consumable $item, Warehouse $from, float $qty, callable $write): ConsumableMovement
    {
        $this->positive($qty);

        return DB::transaction(function () use ($item, $from, $qty, $write) {
            $available = $this->stock($item, $from);
            if ($qty > $available + 0.0005) {
                throw ValidationException::withMessages(['quantity' => __('Only :qty :unit in :warehouse.', [
                    'qty' => Consumable::qty($available), 'unit' => $item->unit->label(), 'warehouse' => $from->name,
                ])]);
            }

            $movement = $write();
            // It just fell below the minimum (a transfer keeps the company's total).
            if ($item->min_stock !== null && ! $movement->to_warehouse_id
                && ($left = $this->total($item)) < $item->min_stock && $left + $qty >= $item->min_stock) {
                CompanyAlerts::send('low_stock', $item->holding_id, $item);
            }

            return $movement;
        });
    }

    /** Stock of an item in all the company's warehouses. */
    public function total(Consumable $item): float
    {
        return (float) array_sum($this->levels(collect([$item->id]))[$item->id] ?? []);
    }

    private function log(Consumable $item, string $type, float $qty, User $by, array $data): ConsumableMovement
    {
        return ConsumableMovement::create($data + [
            'holding_id' => $item->holding_id, 'consumable_id' => $item->id, 'type' => $type, 'quantity' => round($qty, 3), 'user_id' => $by->id,
        ]);
    }

    private function positive(float $qty): void
    {
        if ($qty <= 0) {
            throw ValidationException::withMessages(['quantity' => __('Enter a quantity above zero.')]);
        }
    }

    /** Regional managers and branch staff may use only their warehouses and branches. */
    private function assertReach(User $by, ?Warehouse $warehouse = null, ?Branch $branch = null): void
    {
        if (! Visibility::limited($by)) {
            return;
        }

        $outside = ($warehouse && ! in_array($warehouse->id, Visibility::warehouseIds($by), true))
            || ($branch && ! in_array($branch->id, Visibility::branchIds($by), true));

        abort_if($outside, 403, __('This is outside your regions or branches.'));
    }
}
