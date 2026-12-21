<?php

namespace App\Services;

use App\Models\Area;
use App\Models\Asset;
use App\Models\Branch;
use App\Models\Employee;
use App\Models\Handover;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Handover documents. By default the person is only chosen from the list and the devices move when it is saved.
 * If the company wants a badge (Holding::handover_badge), saving moves nothing: the devices are reserved
 * (StockService::assertFree) until the person's badge is scanned, or the document is cancelled.
 *
 * Whose badge: give and assign = the person who receives; return = the person who gives the devices back.
 */
class HandoverService
{
    public function __construct(private StockService $stock) {}

    /**
     * @param  array  $data  type, employee_id, warehouse_id (give, return), branch_id (give), place (area or spot; give, assign),
     *                       comment, items: [['asset_id' => .., 'faulty' => bool], ..]
     */
    public function create(array $data, User $by): Handover
    {
        $type = $data['type'];
        $faulty = collect($data['items'])->mapWithKeys(fn ($i) => [$i['asset_id'] => ! empty($i['faulty'])]);

        return DB::transaction(function () use ($data, $type, $faulty, $by) {
            $assets = Asset::visibleTo($by)->whereKey($faulty->keys()->all())->lockForUpdate()->get();
            if ($assets->isEmpty() || $assets->count() !== $faulty->count()) {
                throw ValidationException::withMessages(['items' => __('Device not found.')]);
            }
            $employee = Employee::active()->find($data['employee_id'] ?? null)
                ?? throw ValidationException::withMessages(['employee_id' => __('Choose an employee from the list.')]);
            $this->stock->assertFree($assets, 'items');

            $give = $type === Handover::GIVE;
            $wrong = $assets->reject(fn (Asset $a) => $a->status === ($give ? Asset::IN_WH : Asset::INSTALLED));
            if ($wrong->isNotEmpty()) {
                $this->fail('items', __('Not possible for these units in their current status: :list', ['list' => $this->names($wrong)]));
            }
            $places = $assets->pluck($give ? 'warehouse_id' : 'branch_id')->unique();
            if ($places->count() !== 1) {
                $this->fail('items', $give ? __('Choose devices of one warehouse.') : __('Choose devices of one branch.'));
            }

            $warehouse = $give ? $places->first() : ($type === Handover::RETURN ? ($data['warehouse_id'] ?? null) : null);
            $branch = $give ? ($data['branch_id'] ?? null) : $places->first();
            if ($type !== Handover::ASSIGN && ! Warehouse::visibleTo($by)->whereKey($warehouse)->exists()) {
                $this->fail('warehouse_id', __('Choose a warehouse.'));
            }
            if (! Branch::visibleTo($by)->whereKey($branch)->exists()) {
                $this->fail('branch_id', __('Choose a branch.'));
            }

            if ($type === Handover::RETURN) {
                $others = $assets->reject(fn (Asset $a) => $a->employee_id === null || $a->employee_id === $employee->id);
                if ($others->isNotEmpty()) {
                    $this->fail('items', __('Another person is responsible for: :list', ['list' => $this->names($others)]));
                }
            } elseif ($type === Handover::ASSIGN) {
                $same = $assets->where('employee_id', $employee->id);
                if ($same->isNotEmpty()) {
                    $this->fail('items', __(':name is already responsible for: :list', ['name' => $employee->name, 'list' => $this->names($same)]));
                }
            }
            // Passing on without a place: the devices stay where they are.
            [$area, $spot] = $type === Handover::RETURN || ($type === Handover::ASSIGN && blank($data['place'] ?? null)) ? [null, null] : $this->stock->inside($branch, Area::split($data['place'] ?? null));

            $doc = Handover::create([
                'holding_id' => $by->holding_id, 'type' => $type, 'employee_id' => $employee->id, 'user_id' => $by->id, 'badge' => (bool) $by->holding->handover_badge,
                'number' => (int) Handover::withoutGlobalScope('tenant')->where('holding_id', $by->holding_id)->lockForUpdate()->max('number') + 1,
                'warehouse_id' => $warehouse, 'branch_id' => $branch, 'area_id' => $area, 'spot_id' => $spot, 'comment' => $data['comment'] ?? null,
            ]);
            foreach ($assets as $asset) {
                $doc->items()->create(['asset_id' => $asset->id, 'from_employee_id' => $asset->employee_id,
                    'faulty' => $type === Handover::RETURN && $faulty[$asset->id]]);
            }

            return $doc->badge ? $doc : $this->finish($doc, $by);
        });
    }

    /** The badge was scanned: it must be the badge of this document's person. */
    public function confirm(Handover $doc, string $code, User $by): Handover
    {
        return DB::transaction(function () use ($doc, $code, $by) {
            $doc = $this->waiting($doc);
            $badge = Employee::where('badge_code', self::normalizeBadge($code))->first();
            if (! $badge) {
                $this->fail('code', __('This badge is not known.'));
            }
            if ($badge->id !== $doc->employee_id) {
                $this->fail('code', __('This is the badge of :name. :person must scan their own badge.', ['name' => $badge->name, 'person' => $doc->employee->name]));
            }
            if ($badge->isDeactivated()) {
                $this->fail('code', __('This employee is deactivated.'));
            }

            return $this->finish($doc, $by);
        });
    }

    /** The devices are free again; nothing had moved. */
    public function cancel(Handover $doc, User $by): Handover
    {
        return DB::transaction(function () use ($doc, $by) {
            $doc = $this->waiting($doc);
            $doc->update(['status' => Handover::CANCELLED, 'cancelled_by' => $by->id, 'cancelled_at' => now()]);

            return $doc;
        });
    }

    /** Devices that can go into a document of this type, found by a scanned code (serial, numbers or the QR label). */
    public function find(string $code, string $type, User $by): Collection
    {
        $query = Asset::visibleTo($by)->where('status', $type === Handover::GIVE ? Asset::IN_WH : Asset::INSTALLED);

        return (preg_match('~/d/([A-Za-z0-9]+)/?$~', trim($code), $m) ? $query->where('label_token', $m[1]) : $query->identifiedBy($code))
            ->with(['product', 'warehouse', 'branch', 'area', 'spot', 'responsible'])->limit(10)->get();
    }

    /** Scanners may send lower case or stray spaces. */
    public static function normalizeBadge(string $code): string
    {
        return mb_strtoupper(trim($code));
    }

    /** Everything moves. The document stops waiting first, so its own reservation no longer counts. */
    private function finish(Handover $doc, User $by): Handover
    {
        $doc->update(['status' => Handover::CONFIRMED, 'confirmed_by' => $by->id, 'confirmed_at' => now()]);
        $this->stock->handOver($doc, $by);

        return $doc;
    }

    private function waiting(Handover $doc): Handover
    {
        $doc = Handover::whereKey($doc->id)->lockForUpdate()->firstOrFail();
        if (! $doc->isWaiting()) {
            $this->fail('code', __('This document is already closed.'));
        }

        return $doc;
    }

    private function names(Collection $assets): string
    {
        return $assets->map(fn (Asset $a) => $a->serial ?? $a->inventory_number)->implode(', ');
    }

    private function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
