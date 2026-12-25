<?php

namespace App\Services;

use App\Models\Area;
use App\Models\Asset;
use App\Models\AssetMovement;
use App\Models\Branch;
use App\Models\Employee;
use App\Models\Handover;
use App\Models\Location;
use App\Models\Product;
use App\Models\Spot;
use App\Models\StockCorrection;
use App\Models\StockCorrectionLine;
use App\Models\StockReceipt;
use App\Models\User;
use App\Models\Warehouse;
use App\Support\Visibility;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Every change of a unit's status or place goes through here, for the web
 * panel and the API alike. Each change is logged in asset_movements with
 * the user, date and reason. All or nothing: if one unit can't be moved,
 * none is.
 */
class StockService
{
    /** What may happen to a unit in each status. */
    public const ACTIONS = [
        AssetMovement::TRANSFER => [Asset::IN_WH, Asset::FAULTY],
        AssetMovement::ISSUE => [Asset::IN_WH],
        AssetMovement::RELOCATE => [Asset::INSTALLED],
        AssetMovement::RETURN => [Asset::INSTALLED],
        AssetMovement::WRITE_OFF => [Asset::IN_WH, Asset::FAULTY, Asset::INSTALLED],
        AssetMovement::TO_SUPPLIER => [Asset::IN_WH, Asset::FAULTY],
    ];

    /** Return reasons and the status they lead to. */
    public const RETURN_REASONS = ['working' => Asset::IN_WH, 'faulty' => Asset::FAULTY];

    /**
     * Rows of a receive: each unit has a system id (ULID, the unit's id), an
     * inventory number (by default that same ULID in capitals, or an ERP number
     * typed over it) and an optional serial. Plain strings are serials.
     *
     * @return array<int, array{id: string, serial: ?string, inventory: ?string}>
     */
    public static function units(array $rows): array
    {
        return array_values(array_map(function ($row) {
            $row = is_array($row) ? $row : ['serial' => $row];
            $id = strtolower(trim((string) ($row['id'] ?? '')));
            $serial = self::normalize($row['serial'] ?? null);
            $inventory = trim((string) ($row['inventory'] ?? ''));

            $id = Str::isUlid($id) ? $id : strtolower((string) Str::ulid());

            return [
                'id' => $id,
                'product_id' => $row['product_id'] ?? null,
                'serial' => $serial !== '' ? $serial : null,
                'inventory' => $inventory !== '' ? $inventory : strtoupper($id),
                'price' => filled($row['price'] ?? null) ? (float) $row['price'] : null,
            ];
        }, $rows));
    }

    /**
     * Problems with inventory numbers: repeated in the batch or already used in
     * the company. @return array<int, string> row => 'inv_duplicate'|'inv_used'
     */
    public function numberProblems(string $holdingId, array $planned): array
    {
        $numbers = array_filter($planned);
        $used = Asset::withoutGlobalScope('tenant')->where('holding_id', $holdingId)->whereIn('inventory_number', array_values($numbers))->pluck('inventory_number')->all();
        $count = array_count_values(array_map('mb_strtoupper', $numbers));
        $problems = [];
        foreach ($numbers as $i => $number) {
            if (in_array($number, $used, true)) {
                $problems[$i] = 'inv_used';
            } elseif ($count[mb_strtoupper($number)] > 1) {
                $problems[$i] = 'inv_duplicate';
            }
        }

        return $problems;
    }

    /** Serials are compared trimmed and in capitals. */
    public static function normalize(?string $serial): string
    {
        return mb_strtoupper(trim((string) $serial));
    }

    /**
     * Check rows before receiving. Serial state: "ok" (also when empty),
     * "duplicate" (twice in the list) or "exists" (already registered for this model).
     *
     * @return array<int, array{id: string, serial: ?string, inventory: ?string, state: string}>
     */
    public function check(?Product $product, array $units): array
    {
        $units = array_map(fn ($u) => $product ? ['product_id' => $product->id] + $u : $u, self::units($units));
        $existing = Asset::whereIn('serial', array_filter(array_column($units, 'serial')))->get(['product_id', 'serial'])
            ->map(fn ($a) => $a->product_id.'|'.$a->serial)->all();
        $seen = [];

        return array_map(function ($unit) use ($existing, &$seen) {
            $key = $unit['product_id'].'|'.$unit['serial'];
            $state = $unit['serial'] === null ? 'ok' : (isset($seen[$key]) ? 'duplicate' : (in_array($key, $existing, true) ? 'exists' : 'ok'));
            if ($unit['serial'] !== null) {
                $seen[$key] = true;
            }

            return $unit + ['state' => $state];
        }, $units);
    }

    /**
     * Save a receipt as a draft (new, or replacing a draft's header and lines).
     * No devices are created; posting does that. Lines: model, system id,
     * inventory number (default: the id), optional serial and price.
     */
    public function saveReceipt(?StockReceipt $receipt, Warehouse $warehouse, array $header, array $lines, User $by): StockReceipt
    {
        $this->assertReach($by, warehouse: $warehouse);
        if ($receipt && ! $receipt->isDraft()) {
            throw ValidationException::withMessages(['receipt' => __('A posted receipt cannot be changed. Return it to draft first.')]);
        }
        $rows = array_map(fn ($r) => array_intersect_key($r, array_flip(['product_id', 'id', 'inventory', 'serial', 'price'])), self::units($lines));
        if (! $rows) {
            throw ValidationException::withMessages(['lines' => __('Add at least one device.')]);
        }
        if (Product::whereKey(array_unique(array_column($rows, 'product_id')))->count() !== count(array_unique(array_column($rows, 'product_id')))) {
            throw ValidationException::withMessages(['lines' => __('Choose a model for every line.')]);
        }
        $fields = [
            'date' => $header['date'] ?? today(), 'warehouse_id' => $warehouse->id, 'supplier_inn' => $header['supplier_inn'] ?? null,
            'invoice_number' => $header['invoice_number'] ?? null, 'warranty_until' => $header['warranty_until'] ?? null,
            'comment' => $header['comment'] ?? null, 'lines' => $rows,
        ];

        return DB::transaction(function () use ($receipt, $warehouse, $fields, $by) {
            if ($receipt) {
                $receipt->update($fields);

                return $receipt;
            }

            return StockReceipt::create($fields + [
                'holding_id' => $warehouse->holding_id, 'status' => StockReceipt::DRAFT, 'user_id' => $by->id,
                'number' => (int) StockReceipt::withoutGlobalScope('tenant')->where('holding_id', $warehouse->holding_id)->lockForUpdate()->max('number') + 1,
            ]);
        });
    }

    /** Post a draft: every line becomes a device in the warehouse. All or nothing. */
    public function postReceipt(StockReceipt $receipt, User $by): StockReceipt
    {
        $warehouse = Warehouse::findOrFail($receipt->warehouse_id);
        $this->assertReach($by, warehouse: $warehouse);

        return DB::transaction(function () use ($receipt, $warehouse, $by) {
            $receipt = StockReceipt::whereKey($receipt->id)->lockForUpdate()->firstOrFail();
            if (! $receipt->isDraft()) {
                throw ValidationException::withMessages(['receipt' => __('This receipt is already posted.')]);
            }
            // Posting needs the supplier's documents; without them the receipt stays a draft.
            $missing = array_filter([
                'supplier_inn' => blank($receipt->supplier_inn) ? __('Enter the supplier INN to post the receipt.') : null,
                'invoice_number' => blank($receipt->invoice_number) ? __('Enter the invoice number to post the receipt.') : null,
            ]);
            if ($missing) {
                throw ValidationException::withMessages($missing);
            }
            $rows = $this->check(null, $receipt->lines ?? []);
            if (! $rows) {
                throw ValidationException::withMessages(['lines' => __('Add at least one device.')]);
            }
            $products = Product::whereKey(array_unique(array_column($rows, 'product_id')))->get()->keyBy('id');
            if (collect($rows)->contains(fn ($r) => ! $products->has($r['product_id']))) {
                throw ValidationException::withMessages(['lines' => __('Choose a model for every line.')]);
            }
            if ($bad = $this->numberProblems($warehouse->holding_id, array_column($rows, 'inventory'))) {
                throw ValidationException::withMessages(['lines' => __('These inventory numbers are repeated or already used: :list', [
                    'list' => collect($bad)->keys()->map(fn ($i) => $rows[$i]['inventory'])->unique()->implode(', '),
                ])]);
            }

            foreach (collect($rows)->groupBy('product_id') as $productId => $group) {
                $this->receive($warehouse, $products[$productId], $group->all(), [
                    'receipt_id' => $receipt->id,
                    'purchase_date' => $receipt->date->toDateString(),
                    'warranty_until' => $receipt->warranty_until?->toDateString(),
                    'supplier_inn' => $receipt->supplier_inn,
                    'invoice_number' => $receipt->invoice_number,
                    'comment' => $receipt->code(),
                ], $by);
            }
            $receipt->update(['status' => StockReceipt::POSTED, 'posted_at' => now(), 'lines' => null]);

            return $receipt;
        });
    }

    /** Save and post a new receipt in one step (all or nothing). */
    public function receiveDocument(Warehouse $warehouse, array $header, array $lines, User $by): StockReceipt
    {
        return DB::transaction(fn () => $this->postReceipt($this->saveReceipt(null, $warehouse, $header, $lines, $by), $by));
    }

    /**
     * Return a posted receipt to draft: its devices leave stock and become
     * draft lines again (same ids, numbers, serials and prices, so reposting
     * gives the same devices). Only while every device is untouched: still in
     * that warehouse with no history but its receipt and nothing else
     * referring to it. This is the one place devices and their receipt
     * movements are removed.
     */
    public function unpostReceipt(StockReceipt $receipt, User $by): StockReceipt
    {
        $this->assertReach($by, warehouse: Warehouse::findOrFail($receipt->warehouse_id));

        return DB::transaction(function () use ($receipt) {
            $receipt = StockReceipt::whereKey($receipt->id)->lockForUpdate()->firstOrFail();
            if ($receipt->isDraft()) {
                return $receipt;
            }
            if ($receipt->sale_id) {
                throw ValidationException::withMessages(['receipt' => __('This receipt was made from an accepted sale, so it can’t go back to draft.')]);
            }
            $assets = Asset::withoutGlobalScope('tenant')->where('receipt_id', $receipt->id)->orderBy('product_id')->orderBy('created_at')->get();
            $ids = $assets->pluck('id')->all();
            $touched = $assets->filter(fn ($a) => $a->status !== Asset::IN_WH || $a->warehouse_id !== $receipt->warehouse_id)->pluck('inventory_number')->all();
            $touched = array_merge($touched, AssetMovement::whereIn('asset_id', $ids)->where('type', '!=', AssetMovement::RECEIVE)
                ->pluck('asset_id')->map(fn ($id) => $assets->firstWhere('id', $id)->inventory_number)->all());
            foreach (self::ASSET_REFERENCES as $table => $columns) {
                foreach ($columns as $column) {
                    $used = DB::table($table)->whereIn($column, $ids)->pluck($column)->all();
                    $touched = array_merge($touched, $assets->whereIn('id', $used)->pluck('inventory_number')->all());
                }
            }
            if ($touched) {
                throw ValidationException::withMessages(['receipt' => __('These devices were already used, so the receipt cannot go back to draft: :list', [
                    'list' => implode(', ', array_unique($touched)),
                ])]);
            }

            $lines = $assets->map(fn ($a) => [
                'product_id' => $a->product_id, 'id' => $a->id, 'inventory' => $a->inventory_number, 'serial' => $a->serial,
                'price' => $a->purchase_price !== null ? (string) (float) $a->purchase_price : null,
            ])->values()->all();
            // Movements are append-only; these receipt movements are undone together with their devices.
            DB::table('asset_movements')->whereIn('asset_id', $ids)->delete();
            DB::table('assets')->whereIn('id', $ids)->delete();
            $receipt->update(['status' => StockReceipt::DRAFT, 'posted_at' => null, 'lines' => $lines]);

            return $receipt;
        });
    }

    /** Tables that refer to a device: a device used in any of them is no longer untouched. */
    private const ASSET_REFERENCES = [
        'maintenance_reports' => ['asset_id'], 'counter_readings' => ['asset_id'], 'service_requests' => ['asset_id'],
        'consumable_movements' => ['asset_id'], 'part_replacements' => ['asset_id', 'new_part_id', 'old_part_id'],
        'stock_correction_lines' => ['asset_id'], 'assets' => ['parent_id'], 'tickets' => ['asset_id'], 'stocktake_items' => ['asset_id'],
        'handover_items' => ['asset_id'],
    ];

    /**
     * Receive new units of one model into a warehouse.
     *
     * @param  array  $units  rows (see units()): system id, inventory number (default: the id), optional serial
     * @param  array  $details  purchase_date, purchase_price, warranty_until, supplier, supplier_inn, invoice_number, comment
     * @return Collection<int, Asset>
     */
    public function receive(Warehouse $warehouse, Product $product, array $units, array $details, User $by): Collection
    {
        abort_unless($product->holding_id === $warehouse->holding_id, 422);
        $this->assertReach($by, warehouse: $warehouse);
        $rows = $this->check($product, $units);

        if (! $rows) {
            throw ValidationException::withMessages(['quantity' => __('Enter at least one device.')]);
        }

        $problems = collect($rows)->where('state', '!=', 'ok');
        if ($problems->isNotEmpty()) {
            throw ValidationException::withMessages(['units' => __('These serial numbers are repeated or already registered: :list', [
                'list' => $problems->pluck('serial')->unique()->implode(', '),
            ])]);
        }
        $ids = array_column($rows, 'id');
        if (count(array_unique($ids)) !== count($ids) || Asset::withoutGlobalScope('tenant')->whereKey($ids)->exists()) {
            throw ValidationException::withMessages(['units' => __('The system IDs are already used. Reload the form.')]);
        }

        $planned = array_column($rows, 'inventory');
        if ($bad = $this->numberProblems($warehouse->holding_id, $planned)) {
            throw ValidationException::withMessages(['inventory_number' => __('These inventory numbers are repeated or already used: :list', [
                'list' => collect($bad)->keys()->map(fn ($i) => $planned[$i])->unique()->implode(', '),
            ])]);
        }

        return DB::transaction(function () use ($warehouse, $product, $rows, $details, $by) {
            return collect($rows)->map(function ($row) use ($warehouse, $product, $details, $by) {
                $asset = new Asset([
                    'holding_id' => $warehouse->holding_id,
                    'product_id' => $product->id,
                    'serial' => $row['serial'],
                    'inventory_number' => $row['inventory'],
                    'status' => Asset::IN_WH,
                    'warehouse_id' => $warehouse->id,
                    'purchase_date' => $details['purchase_date'] ?? null,
                    'purchase_price' => $row['price'] ?? $details['purchase_price'] ?? null,
                    'receipt_id' => $details['receipt_id'] ?? null,
                    'warranty_until' => $details['warranty_until'] ?? null,
                    'supplier' => $details['supplier'] ?? null,
                    'supplier_inn' => $details['supplier_inn'] ?? null,
                    'invoice_number' => $details['invoice_number'] ?? null,
                    'user_id' => $by->id,
                ]);
                $asset->id = $row['id']; // the system ULID shown on the receive form
                $asset->save();

                $this->log($asset, AssetMovement::RECEIVE, $by, to: ['warehouse' => $warehouse->id], comment: $details['comment'] ?? null);

                return $asset;
            });
        });
    }

    /**
     * Move units: transfer (to a warehouse), issue (to a branch, optional area,
     * spot, responsible employee, install date), relocate (another area or spot in
     * the same branch), return (to a warehouse, reason working|faulty),
     * writeoff, to_supplier. A branch-to-branch move goes through a
     * warehouse (return, then issue).
     *
     * @param  array  $data  warehouse_id, branch_id, area_id, spot_id, installed_at, reason, comment
     */
    public function move(Collection $assets, string $action, array $data, User $by): void
    {
        abort_unless(array_key_exists($action, self::ACTIONS), 422);
        $this->refusePerson($data['employee_id'] ?? null);

        DB::transaction(function () use ($assets, $action, $data, $by) {
            $assets = Asset::whereKey($assets->pluck('id')->all())->lockForUpdate()->get();

            $wrong = $assets->reject(fn (Asset $a) => in_array($a->status, self::ACTIONS[$action], true));
            if ($wrong->isNotEmpty()) {
                throw ValidationException::withMessages(['assets' => __('Not possible for these units in their current status: :list', [
                    'list' => $wrong->pluck('serial')->implode(', '),
                ])]);
            }

            $warehouse = isset($data['warehouse_id']) ? Warehouse::findOrFail($data['warehouse_id']) : null;
            $branch = isset($data['branch_id']) ? Branch::findOrFail($data['branch_id']) : null;
            $comment = $data['comment'] ?? null;

            $this->assertReach($by, $assets, $warehouse, $branch);
            $this->assertFree($assets);

            $inside = [null, null]; // area and spot
            if ($action === AssetMovement::RELOCATE) {
                $branchIds = $assets->pluck('branch_id')->unique();
                if ($branchIds->count() !== 1 || (blank($data['spot_id'] ?? null) && blank($data['area_id'] ?? null))) {
                    throw ValidationException::withMessages(['spot_id' => __('Choose an area or spot in the same branch.')]);
                }
                $inside = $this->inside($branchIds->first(), $data);
            } elseif ($action === AssetMovement::ISSUE) {
                $inside = $this->inside($this->required($branch, 'branch_id')->id, $data);
            }
            [$areaId, $spotId] = $inside;

            $installedAt = $data['installed_at'] ?? null;
            if ($installedAt && $installedAt > today()->toDateString()) {
                throw ValidationException::withMessages(['installed_at' => __('The install date cannot be in the future.')]);
            }

            foreach ($assets as $asset) {
                $from = ['warehouse' => $asset->warehouse_id, 'branch' => $asset->branch_id];

                [$status, $to, $reason] = match ($action) {
                    AssetMovement::TRANSFER => $this->transferTarget($asset, $warehouse),
                    AssetMovement::ISSUE => [Asset::INSTALLED, ['branch' => $branch->id, 'area' => $areaId, 'location' => $spotId], null],
                    AssetMovement::RELOCATE => [Asset::INSTALLED, ['branch' => $asset->branch_id, 'area' => $areaId, 'location' => $spotId], null],
                    AssetMovement::RETURN => [
                        self::RETURN_REASONS[$data['reason'] ?? ''] ?? throw ValidationException::withMessages(['reason' => __('Choose why the unit is returned.')]),
                        ['warehouse' => $this->required($warehouse, 'warehouse_id')->id],
                        $data['reason'],
                    ],
                    AssetMovement::WRITE_OFF => [Asset::WRITTEN_OFF, [], null],
                    AssetMovement::TO_SUPPLIER => [Asset::RETURNED, [], null],
                };

                if (in_array($action, [AssetMovement::WRITE_OFF, AssetMovement::TO_SUPPLIER], true) && blank($comment)) {
                    throw ValidationException::withMessages(['comment' => __('Write the reason.')]);
                }

                $installed = $status === Asset::INSTALLED;
                $asset->update([
                    'status' => $status,
                    'warehouse_id' => $to['warehouse'] ?? null,
                    'branch_id' => $to['branch'] ?? null,
                    'area_id' => $to['area'] ?? null,
                    'spot_id' => $to['location'] ?? null,
                    // Install data lives only while the unit is at a branch.
                    'employee_id' => $action === AssetMovement::RELOCATE ? $asset->employee_id : null,
                    'installed_at' => $action === AssetMovement::ISSUE ? ($installedAt ?? today()) : ($installed ? $asset->installed_at : null),
                    'verified_at' => $installed && $action !== AssetMovement::ISSUE ? $asset->verified_at : null,
                ]);

                $this->log($asset, $action, $by, $from, $to + ['employee' => $asset->employee_id], $reason, $comment);
            }
        });
    }

    /**
     * An inventory count found the unit at another place than registered: register it
     * there directly (the comment is the count's code). A faulty unit stays faulty in a
     * warehouse; at a branch it is installed, at the area or spot where it was $seen (default: the main area).
     */
    public function placeByCount(Asset $asset, Location $location, User $by, string $code, array $seen = []): void
    {
        DB::transaction(function () use ($asset, $location, $by, $code, $seen) {
            $asset = Asset::whereKey($asset->id)->lockForUpdate()->firstOrFail();
            if (! in_array($asset->status, Asset::PLACED, true)) {
                throw ValidationException::withMessages(['finish' => __('Not possible for these units in their current status: :list', ['list' => $asset->serial ?? $asset->inventory_number])]);
            }
            $this->assertFree(collect([$asset]), 'finish');
            $from = ['warehouse' => $asset->warehouse_id, 'branch' => $asset->branch_id];
            $warehouse = $location->isWarehouse();
            [$areaId, $spotId] = $warehouse ? [null, null] : $this->inside($location->id, $seen);
            $asset->update([
                'status' => match (true) {
                    ! $warehouse => Asset::INSTALLED,
                    $asset->status === Asset::FAULTY => Asset::FAULTY,
                    default => Asset::IN_WH,
                },
                'warehouse_id' => $warehouse ? $location->id : null, 'branch_id' => $warehouse ? null : $location->id,
                'area_id' => $areaId, 'spot_id' => $spotId, 'employee_id' => null,
                'installed_at' => $warehouse ? null : today(), 'verified_at' => $warehouse ? null : now(),
            ]);
            $this->log($asset, AssetMovement::COUNT, $by, $from, [$warehouse ? 'warehouse' : 'branch' => $location->id, 'area' => $areaId, 'location' => $spotId], comment: $code);
        });
    }

    /** Units that can be sent for repair. */
    public const SERVICEABLE = [Asset::IN_WH, Asset::FAULTY, Asset::INSTALLED];

    /** The unit leaves for a service center: status in_service, no place until it is back. */
    public function toService(Asset $asset, string $centerName, User $by): void
    {
        if (! in_array($asset->status, self::SERVICEABLE, true)) {
            throw ValidationException::withMessages(['asset' => __('This device cannot be sent for repair now.')]);
        }

        DB::transaction(function () use ($asset, $centerName, $by) {
            $this->assertFree(collect([$asset]), 'asset');
            $from = ['warehouse' => $asset->warehouse_id, 'branch' => $asset->branch_id];
            $asset->update([
                'status' => Asset::IN_SERVICE, 'warehouse_id' => null, 'branch_id' => null, 'area_id' => null, 'spot_id' => null,
                'employee_id' => null, 'installed_at' => null, 'verified_at' => null,
            ]);
            $this->log($asset, AssetMovement::TO_SERVICE, $by, $from, [], comment: $centerName);
        });
    }

    /**
     * The unit is back from a service center. $target:
     * - ['branch' => id, 'area' => id|null, 'location' => id|null, 'employee' => id|null]: installed again;
     * - ['warehouse' => id, 'status' => in_wh|faulty];
     * - ['writeoff' => true, 'comment' => ..].
     */
    public function fromService(Asset $asset, array $target, User $by, ?string $comment = null): void
    {
        if ($asset->status !== Asset::IN_SERVICE) {
            throw ValidationException::withMessages(['asset' => __('This device is not at a supplier.')]);
        }

        $branch = isset($target['branch']) ? Branch::findOrFail($target['branch']) : null;
        $warehouse = isset($target['warehouse']) ? Warehouse::findOrFail($target['warehouse']) : null;
        $this->assertReach($by, null, $warehouse, $branch);
        [$areaId, $spotId] = $branch ? $this->inside($branch->id, ['area_id' => $target['area'] ?? null, 'spot_id' => $target['location'] ?? null]) : [null, null];
        $this->refusePerson($target['employee'] ?? null);

        [$status, $place] = match (true) {
            $branch !== null => [Asset::INSTALLED, ['branch' => $branch->id, 'area' => $areaId, 'location' => $spotId]],
            $warehouse !== null => [($target['status'] ?? Asset::IN_WH) === Asset::FAULTY ? Asset::FAULTY : Asset::IN_WH, ['warehouse' => $warehouse->id]],
            ! empty($target['writeoff']) => [Asset::WRITTEN_OFF, []],
            default => throw ValidationException::withMessages(['target' => __('Choose where the device goes.')]),
        };

        DB::transaction(function () use ($asset, $status, $place, $by, $comment) {
            $installed = $status === Asset::INSTALLED;
            $asset->update([
                'status' => $status,
                'warehouse_id' => $place['warehouse'] ?? null,
                'branch_id' => $place['branch'] ?? null,
                'area_id' => $place['area'] ?? null,
                'spot_id' => $place['location'] ?? null,
                'employee_id' => null, // the person takes it with a handover
                'installed_at' => $installed ? today() : null,
                'verified_at' => null,
            ]);
            $this->log($asset, AssetMovement::FROM_SERVICE, $by, [], $place, $status === Asset::FAULTY ? 'faulty' : null, $comment);
        });
    }

    /** On-site check: the user saw these installed units in place. */
    public function verify(Collection $assets, User $by, ?string $comment = null): void
    {
        DB::transaction(function () use ($assets, $by, $comment) {
            $this->assertReach($by, $assets);

            foreach ($assets as $asset) {
                if ($asset->status !== Asset::INSTALLED) {
                    throw ValidationException::withMessages(['assets' => __('Only installed devices can be verified.')]);
                }

                $asset->update(['verified_at' => now()]);
                $place = ['branch' => $asset->branch_id, 'area' => $asset->area_id, 'location' => $asset->spot_id, 'employee' => $asset->employee_id];
                $this->log($asset, AssetMovement::VERIFY, $by, $place, $place, comment: $comment);
            }
        });
    }

    /**
     * A confirmed handover: every device goes where the document says. HandoverService has checked the document
     * and who may confirm it; here only that each device is still where it was when it was reserved.
     */
    public function handOver(Handover $doc, User $by): void
    {
        $items = $doc->items()->get()->keyBy('asset_id');
        $assets = Asset::whereKey($items->keys()->all())->lockForUpdate()->get();

        foreach ($assets as $asset) {
            $expected = $doc->type === Handover::GIVE
                ? $asset->status === Asset::IN_WH && $asset->warehouse_id === $doc->warehouse_id
                : $asset->status === Asset::INSTALLED && $asset->branch_id === $doc->branch_id;
            if (! $expected) {
                throw ValidationException::withMessages(['code' => __('Not possible for these units in their current status: :list', ['list' => $asset->serial ?? $asset->inventory_number])]);
            }
            $from = ['warehouse' => $asset->warehouse_id, 'branch' => $asset->branch_id];

            if ($doc->type === Handover::RETURN) {
                $faulty = $items[$asset->id]->faulty;
                $asset->update(['status' => $faulty ? Asset::FAULTY : Asset::IN_WH, 'warehouse_id' => $doc->warehouse_id, 'branch_id' => null, 'area_id' => null,
                    'spot_id' => null, 'employee_id' => null, 'installed_at' => null, 'verified_at' => null]);
                $this->log($asset, AssetMovement::RETURN, $by, $from, ['warehouse' => $doc->warehouse_id], $faulty ? 'faulty' : 'working', $doc->code());

                continue;
            }

            $give = $doc->type === Handover::GIVE;
            // Passed on without a chosen place: the device stays where it is.
            [$areaId, $spotId] = $doc->area_id ? [$doc->area_id, $doc->spot_id] : [$asset->area_id, $asset->spot_id];
            $asset->update(['status' => Asset::INSTALLED, 'warehouse_id' => null, 'branch_id' => $doc->branch_id, 'area_id' => $areaId,
                'spot_id' => $spotId, 'employee_id' => $doc->employee_id] + ($give ? ['installed_at' => today(), 'verified_at' => null] : []));
            $this->log($asset, $give ? AssetMovement::ISSUE : AssetMovement::ASSIGN, $by, $from,
                ['branch' => $doc->branch_id, 'area' => $areaId, 'location' => $spotId, 'employee' => $doc->employee_id], comment: $doc->code());
        }
    }

    /**
     * Area and spot inside a branch: a spot decides its area; without either it is the main area.
     *
     * @return array{0: ?string, 1: ?string} area id, spot id
     */
    public function inside(string $branchId, array $data): array
    {
        if (filled($data['spot_id'] ?? null)) {
            $spot = Spot::findOrFail($data['spot_id']);
            if ($spot->branch_id !== $branchId) {
                throw ValidationException::withMessages(['spot_id' => __('This spot is in another branch.')]);
            }

            return [$spot->area_id, $spot->id];
        }
        if (filled($data['area_id'] ?? null)) {
            $area = Area::findOrFail($data['area_id']);
            if ($area->branch_id !== $branchId) {
                throw ValidationException::withMessages(['area_id' => __('This area is in another branch.')]);
            }

            return [$area->id, null];
        }

        return [Area::where('branch_id', $branchId)->where('is_main', true)->value('id'), null];
    }

    /** A device gets a responsible person only with a handover (opening balances record what already is). */
    private function refusePerson(?string $id): void
    {
        if (filled($id)) {
            throw ValidationException::withMessages(['employee_id' => __('A person receives devices only with a handover.')]);
        }
    }

    /** Devices in a handover that waits for its badge can't be moved any other way. */
    public function assertFree(Collection $assets, string $field = 'assets'): void
    {
        $doc = Handover::withoutGlobalScope('tenant')->where('status', Handover::WAITING)
            ->whereHas('items', fn ($q) => $q->whereIn('asset_id', $assets->pluck('id')))->first();
        if ($doc) {
            $ids = $doc->items()->pluck('asset_id');
            throw ValidationException::withMessages([$field => __('Reserved by handover :code: :list. Confirm or cancel it first.', [
                'code' => $doc->code(), 'list' => $assets->whereIn('id', $ids)->map(fn ($a) => $a->serial ?? $a->inventory_number)->implode(', '),
            ])]);
        }
    }

    /**
     * Limited users (branch staff, regional managers) may only touch units,
     * warehouses and branches they can see (App\Support\Visibility).
     */
    private function assertReach(User $by, ?Collection $assets = null, ?Warehouse $warehouse = null, ?Branch $branch = null): void
    {
        if (! Visibility::limited($by)) {
            return;
        }

        $outside = ($assets && Asset::visibleTo($by)->whereKey($assets->pluck('id'))->count() !== $assets->count())
            || ($warehouse && ! in_array($warehouse->id, Visibility::warehouseIds($by), true))
            || ($branch && ! in_array($branch->id, Visibility::branchIds($by), true));

        abort_if($outside, 403, __('This is outside your regions or branches.'));
    }

    /** Units in stock per model and warehouse, counted from serials (never a stored counter). */
    public function levels(): Collection
    {
        return Asset::inStock()
            ->select('product_id', 'warehouse_id', 'status', DB::raw('count(*) as total'))
            ->groupBy('product_id', 'warehouse_id', 'status')
            ->get();
    }

    private function transferTarget(Asset $asset, ?Warehouse $warehouse): array
    {
        $warehouse = $this->required($warehouse, 'warehouse_id');

        if ($warehouse->id === $asset->warehouse_id) {
            throw ValidationException::withMessages(['warehouse_id' => __('The unit is already in this warehouse.')]);
        }

        return [$asset->status, ['warehouse' => $warehouse->id], null];
    }

    private function required(?object $target, string $field): object
    {
        return $target ?? throw ValidationException::withMessages([$field => $field === 'branch_id' ? __('Choose a branch.') : __('Choose a warehouse.')]);
    }

    /** Change a unit's inventory number (e.g. the ERP number known later); logged. */
    public function renumber(Asset $asset, string $number, User $by): void
    {
        $number = trim($number);
        $this->assertReach($by, collect([$asset]));
        if ($number === $asset->inventory_number) {
            return;
        }
        if (Asset::withoutGlobalScope('tenant')->where('holding_id', $asset->holding_id)->where('inventory_number', $number)->exists()) {
            throw ValidationException::withMessages(['inventory_number' => __('This inventory number is already used.')]);
        }

        DB::transaction(function () use ($asset, $number, $by) {
            $old = $asset->inventory_number;
            $asset->update(['inventory_number' => $number]);
            $place = ['warehouse' => $asset->warehouse_id, 'branch' => $asset->branch_id, 'location' => $asset->spot_id];
            $this->log($asset, AssetMovement::RENUMBER, $by, $place, $place, comment: $old.' → '.$number);
        });
    }

    /**
     * Set, change or clear the day a device was put into use; depreciation starts the month after
     * (App\Services\Depreciation). The first install fills it by itself (Asset::saving). Logged in its history.
     */
    public function setInUse(Asset $asset, ?string $date, User $by): void
    {
        $this->assertReach($by, collect([$asset]));
        $date = $date ? Carbon::parse($date)->startOfDay() : null;
        if ($date?->isFuture()) {
            throw ValidationException::withMessages(['in_use_from' => __('The put into use date cannot be in the future.')]);
        }
        if ($date && $asset->purchase_date && $date->lt($asset->purchase_date)) {
            throw ValidationException::withMessages(['in_use_from' => __('The put into use date cannot be before the purchase date.')]);
        }
        if ($date?->toDateString() === $asset->in_use_from?->toDateString()) {
            return;
        }

        DB::transaction(function () use ($asset, $date, $by) {
            $old = $asset->in_use_from?->format('d.m.Y') ?? '—';
            $asset->update(['in_use_from' => $date]);
            $place = ['warehouse' => $asset->warehouse_id, 'branch' => $asset->branch_id, 'location' => $asset->spot_id];
            $this->log($asset, AssetMovement::IN_USE, $by, $place, $place, comment: $old.' → '.($date?->format('d.m.Y') ?? '—'));
        });
    }

    /**
     * Set, change or clear a device's ERP number (unique per company when given). Logged in its history.
     */
    public function setErpNumber(Asset $asset, ?string $number, User $by): void
    {
        $number = blank($number) ? null : trim($number);
        $this->assertReach($by, collect([$asset]));
        if ($number === $asset->erp_number) {
            return;
        }
        if ($number !== null && Asset::withoutGlobalScope('tenant')->where('holding_id', $asset->holding_id)->where('erp_number', $number)->whereKeyNot($asset->id)->exists()) {
            throw ValidationException::withMessages(['erp_number' => __('This ERP number is already used by another device.')]);
        }

        DB::transaction(function () use ($asset, $number, $by) {
            $old = $asset->erp_number;
            $asset->update(['erp_number' => $number]);
            $place = ['warehouse' => $asset->warehouse_id, 'branch' => $asset->branch_id, 'location' => $asset->spot_id];
            $this->log($asset, AssetMovement::ERP, $by, $place, $place, comment: ($old ?? '—').' → '.($number ?? '—'));
        });
    }

    /**
     * Save a correction draft. Opening balance lines: model, id, inventory,
     * serial, price, place ("w:<id>" or "b:<id>"), faulty, employee_id.
     * Write-off lines: asset_id and reason. Nothing changes until it is posted.
     */
    public function saveCorrection(?StockCorrection $doc, string $type, array $header, array $lines, User $by): StockCorrection
    {
        if ($doc && ! $doc->isDraft()) {
            throw ValidationException::withMessages(['lines' => __('A posted document cannot be changed. Return it to draft first.')]);
        }
        $type = $doc->type ?? $type;
        if ($type === StockCorrection::OPENING) {
            $lines = array_values($lines);
            $rows = array_map(fn ($unit, $line) => $unit + [
                'place' => (string) ($line['place'] ?? ''), 'faulty' => ! empty($line['faulty']) ? 1 : null,
                'employee_id' => filled($line['employee_id'] ?? null) ? (string) $line['employee_id'] : null,
            ], self::units($lines), $lines);
            $models = array_unique(array_filter(array_column($rows, 'product_id')));
            if (count($models) !== count(array_unique(array_column($rows, 'product_id'))) || Product::whereKey($models)->count() !== count($models)) {
                throw ValidationException::withMessages(['lines' => __('Choose a model for every line.')]);
            }
        } else {
            $rows = collect($lines)->filter(fn ($l) => filled($l['asset_id'] ?? null))
                ->map(fn ($l) => ['asset_id' => (string) $l['asset_id'], 'reason' => filled($l['reason'] ?? null) ? trim($l['reason']) : null])
                ->unique('asset_id')->values()->all();
            if (Asset::visibleTo($by)->whereKey(array_column($rows, 'asset_id'))->count() !== count($rows)) {
                throw ValidationException::withMessages(['lines' => __('Device not found.')]);
            }
        }
        if (! $rows) {
            throw ValidationException::withMessages(['lines' => __('Add at least one device.')]);
        }
        $fields = ['date' => $header['date'] ?? today(), 'comment' => $header['comment'] ?? null, 'lines' => $rows];

        return DB::transaction(function () use ($doc, $type, $fields, $by) {
            if ($doc) {
                $doc->update($fields);

                return $doc;
            }

            return StockCorrection::create($fields + [
                'holding_id' => $by->holding_id, 'type' => $type, 'status' => StockCorrection::DRAFT, 'user_id' => $by->id,
                'number' => (int) StockCorrection::withoutGlobalScope('tenant')->where('holding_id', $by->holding_id)->lockForUpdate()->max('number') + 1,
            ]);
        });
    }

    /** Post a draft: add the devices (opening balance) or write them off. All or nothing. */
    public function postCorrection(StockCorrection $doc, User $by): StockCorrection
    {
        return DB::transaction(function () use ($doc, $by) {
            $doc = StockCorrection::whereKey($doc->id)->lockForUpdate()->firstOrFail();
            if (! $doc->isDraft()) {
                throw ValidationException::withMessages(['lines' => __('This document is already posted.')]);
            }
            $lines = $doc->lines ?? [];
            if (! $lines) {
                throw ValidationException::withMessages(['lines' => __('Add at least one device.')]);
            }
            $errors = [];
            $fail = function (int $i, string $msg) use (&$errors) {
                $errors[] = __('Line :n: :message', ['n' => $i + 1, 'message' => $msg]);
            };

            if ($doc->type === StockCorrection::OPENING) {
                $rows = $this->check(null, $lines);
                $products = Product::whereKey(array_unique(array_column($rows, 'product_id')))->pluck('id')->flip();
                $numbers = $this->numberProblems($doc->holding_id, array_column($rows, 'inventory'));
                foreach ($rows as $i => $row) {
                    if (! $products->has($row['product_id'])) {
                        $fail($i, __('Choose a model for every line.'));
                    }
                    if ($row['state'] !== 'ok') {
                        $fail($i, $row['serial'].': '.__('serial.'.$row['state']));
                    }
                    if (isset($numbers[$i])) {
                        $fail($i, $row['inventory'].': '.__('serial.'.$numbers[$i]));
                    }
                    $rows[$i]['target'] = $this->place($lines[$i], $by, fn ($m) => $fail($i, $m));
                }
                if ($errors) {
                    throw ValidationException::withMessages(['lines' => implode(' ', $errors)]);
                }
                foreach ($rows as $row) {
                    $asset = new Asset(['product_id' => $row['product_id'], 'serial' => $row['serial'], 'inventory_number' => $row['inventory'],
                        'purchase_price' => $row['price'], 'user_id' => $by->id] + $row['target']['fields']);
                    $asset->id = $row['id'];
                    $asset->save();
                    $this->log($asset, AssetMovement::CORRECTION, $by, to: $row['target']['to'], comment: $doc->code());
                    $doc->lines()->create(['asset_id' => $asset->id, 'type' => StockCorrectionLine::ADD]);
                }
            } else {
                $assets = Asset::visibleTo($by)->whereKey(array_column($lines, 'asset_id'))->get()->keyBy('id');
                foreach ($lines as $i => $row) {
                    $asset = $assets->get($row['asset_id'] ?? '');
                    if (! $asset) {
                        $fail($i, __('Device not found.'));
                    } elseif (in_array($asset->status, [Asset::IN_SERVICE, Asset::FITTED, Asset::WRITTEN_OFF, Asset::RETURNED], true)) {
                        $fail($i, ($asset->serial ?? $asset->inventory_number).': '.$asset->statusLabel());
                    }
                    if (blank($row['reason'] ?? null)) {
                        $fail($i, __('Write the reason.'));
                    }
                }
                if ($errors) {
                    throw ValidationException::withMessages(['lines' => implode(' ', $errors)]);
                }
                $this->assertFree($assets->values(), 'lines');
                foreach ($lines as $row) {
                    $asset = $assets[$row['asset_id']];
                    $from = $this->placeOf($asset);
                    // What the device had, so "Return to draft" can put it back.
                    $changes = ['status' => [$asset->status, Asset::WRITTEN_OFF], 'place' => [$this->placeName($asset), null]]
                        + collect(['warehouse_id', 'branch_id', 'area_id', 'spot_id', 'employee_id', 'installed_at'])
                            ->mapWithKeys(fn ($f) => [$f => [$asset->getRawOriginal($f), null]])->all();
                    $asset->update(['status' => Asset::WRITTEN_OFF, 'warehouse_id' => null, 'branch_id' => null, 'area_id' => null, 'spot_id' => null, 'employee_id' => null]);
                    $this->log($asset, AssetMovement::CORRECTION, $by, from: $from, comment: $doc->code().': '.$row['reason']);
                    $doc->lines()->create(['asset_id' => $asset->id, 'type' => StockCorrectionLine::WRITE_OFF, 'reason' => $row['reason'], 'changes' => $changes]);
                }
            }
            $doc->update(['status' => StockCorrection::POSTED, 'posted_at' => now(), 'lines' => null]);

            return $doc;
        });
    }

    /**
     * "Return to draft": only while nothing happened to its devices since.
     * Opening balance: the devices are removed again. Write-off: they go back
     * where they were. The lines become draft lines with the same ids.
     */
    public function unpostCorrection(StockCorrection $doc, User $by): StockCorrection
    {
        return DB::transaction(function () use ($doc) {
            $doc = StockCorrection::whereKey($doc->id)->lockForUpdate()->firstOrFail();
            if ($doc->isDraft()) {
                return $doc;
            }
            $rows = $doc->lines()->orderBy('created_at')->orderBy('id')->get();
            $ids = $rows->pluck('asset_id')->all();
            $assets = Asset::withoutGlobalScope('tenant')->whereKey($ids)->get()->keyBy('id');
            $movements = AssetMovement::whereIn('asset_id', $ids)->orderBy('created_at')->orderBy('id')->get()->groupBy('asset_id');
            // This document's own movement of a device (its comment starts with the document code).
            $mine = fn ($id) => $movements->get($id, collect())->first(fn ($m) => $m->type === AssetMovement::CORRECTION && str_starts_with((string) $m->comment, $doc->code()));
            $touched = [];
            foreach ($rows as $row) {
                $asset = $assets[$row->asset_id];
                // A written-off device can't move again; an added one must have nothing but this movement.
                $untouched = $mine($asset->id)
                    && ($doc->type === StockCorrection::WRITE_OFF ? $asset->status === Asset::WRITTEN_OFF : $movements->get($asset->id)->count() === 1);
                if (! $untouched) {
                    $touched[] = $asset->inventory_number;
                }
            }
            // Added devices must not be used anywhere else (a written-off device can't be used at all).
            foreach ($doc->type === StockCorrection::OPENING ? self::ASSET_REFERENCES : [] as $table => $columns) {
                foreach ($columns as $column) {
                    $query = DB::table($table)->whereIn($column, $ids);
                    if ($table === 'stock_correction_lines') {
                        $query->where('correction_id', '!=', $doc->id);
                    }
                    $touched = array_merge($touched, $assets->only($query->pluck($column)->all())->pluck('inventory_number')->all());
                }
            }
            if ($touched) {
                throw ValidationException::withMessages(['lines' => __('These devices were already used, so the document cannot go back to draft: :list', [
                    'list' => implode(', ', array_unique($touched)),
                ])]);
            }

            // Movements and lines are append-only; this document's are undone together.
            DB::table('stock_correction_lines')->where('correction_id', $doc->id)->delete();
            if ($doc->type === StockCorrection::OPENING) {
                $lines = $rows->map(fn ($r) => $assets[$r->asset_id])->map(fn ($a) => [
                    'product_id' => $a->product_id, 'id' => $a->id, 'inventory' => $a->inventory_number, 'serial' => $a->serial,
                    'price' => $a->purchase_price !== null ? (string) (float) $a->purchase_price : null,
                    'place' => $a->warehouse_id ? 'w:'.$a->warehouse_id : 'b:'.$a->branch_id, 'faulty' => $a->status === Asset::FAULTY ? 1 : null,
                    'employee_id' => $a->employee_id,
                ])->values()->all();
                DB::table('asset_movements')->whereIn('asset_id', $ids)->delete();
                DB::table('assets')->whereIn('id', $ids)->delete();
            } else {
                $lines = $rows->map(fn ($r) => ['asset_id' => $r->asset_id, 'reason' => $r->reason])->values()->all();
                foreach ($rows as $row) {
                    $back = collect($row->changes)->except('place')->map(fn ($pair) => $pair[0])->all();
                    DB::table('assets')->where('id', $row->asset_id)->update($back);
                    DB::table('asset_movements')->where('id', $mine($row->asset_id)->id)->delete();
                }
            }
            $doc->update(['status' => StockCorrection::DRAFT, 'posted_at' => null, 'lines' => $lines]);

            return $doc;
        });
    }

    /** Only drafts can be deleted. */
    public function deleteCorrection(StockCorrection $doc): void
    {
        if (! $doc->isDraft()) {
            throw ValidationException::withMessages(['lines' => __('A posted document cannot be deleted.')]);
        }
        $doc->delete();
    }

    /** Resolve a line's place ("w:<id>" or "b:<id>") into asset fields and the movement target. */
    private function place(array $row, User $by, callable $fail): array
    {
        [$kind, $id] = array_pad(explode(':', (string) ($row['place'] ?? ''), 2), 2, null);
        if ($kind === 'w' && ($warehouse = Warehouse::visibleTo($by)->find($id))) {
            return ['fields' => ['status' => ! empty($row['faulty']) ? Asset::FAULTY : Asset::IN_WH, 'warehouse_id' => $warehouse->id,
                'branch_id' => null, 'area_id' => null, 'spot_id' => null, 'employee_id' => null, 'installed_at' => null], 'to' => ['warehouse' => $warehouse->id]];
        }
        if ($kind === 'b' && ($branch = Branch::visibleTo($by)->find($id))) {
            [$areaId, $spotId] = $this->inside($branch->id, []);
            $employeeId = $row['employee_id'] ?? null;
            if ($employeeId && ! Employee::active()->whereKey($employeeId)->exists()) {
                $fail(__('Choose an employee from the list.'));
            }

            return ['fields' => ['status' => Asset::INSTALLED, 'branch_id' => $branch->id, 'warehouse_id' => null, 'area_id' => $areaId, 'spot_id' => $spotId,
                'employee_id' => $employeeId,
                'installed_at' => $row['installed_at'] ?? today()], 'to' => ['branch' => $branch->id, 'area' => $areaId, 'location' => $spotId, 'employee' => $employeeId]];
        }
        $fail(__('Choose a warehouse or branch.'));

        return ['fields' => [], 'to' => []];
    }

    private function placeOf(Asset $asset): array
    {
        return ['warehouse' => $asset->warehouse_id, 'branch' => $asset->branch_id, 'status' => $asset->status];
    }

    private function placeName(Asset $asset): ?string
    {
        return ($name = $asset->placeName()) === '—' ? null : $name;
    }

    /** A replaced part in the device history (called by SparePartService). */
    public function logPart(Asset $asset, User $by, string $comment, array $from = [], array $to = []): void
    {
        $this->log($asset, AssetMovement::PART, $by, $from, $to, comment: $comment);
    }

    private function log(Asset $asset, string $type, User $by, array $from = [], array $to = [], ?string $reason = null, ?string $comment = null): void
    {
        AssetMovement::create([
            'holding_id' => $asset->holding_id,
            'asset_id' => $asset->id,
            'type' => $type,
            'reason' => $reason,
            'from_warehouse_id' => $from['warehouse'] ?? null,
            'from_branch_id' => $from['branch'] ?? null,
            'to_warehouse_id' => $to['warehouse'] ?? null,
            'to_branch_id' => $to['branch'] ?? null,
            'to_area_id' => $to['area'] ?? null,
            'to_spot_id' => $to['location'] ?? null,
            'to_employee_id' => $to['employee'] ?? null,
            'status_after' => $asset->status,
            'comment' => $comment,
            'user_id' => $by->id,
            'created_at' => now(),
        ]);
    }
}
