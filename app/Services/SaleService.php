<?php

namespace App\Services;

use App\Models\Company;
use App\Models\Consumable;
use App\Models\Holding;
use App\Models\Product;
use App\Models\Sale;
use App\Models\ServiceLink;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Sales between two companies on Ventory. The seller keeps no stock: serial numbers are entered in the
 * document. draft → sent → accepted | rejected; a rejected one can be corrected and sent again.
 * Nothing reaches the client's stock before accept(), which creates and posts the client's receipts.
 *
 * The client never reads the seller's catalog: everything it sees is the snapshot made by send().
 */
class SaleService
{
    public function __construct(private StockService $stock, private ConsumableService $consumables) {}

    /**
     * Clients of this supplier: approved companies connected to it (an active ServiceLink: one connection for service and sales), by name. Sales go only to them.
     *
     * @return Collection<string, array{id: string, name: string, inn: string}> by id
     */
    public function clients(User $by): Collection
    {
        $ids = Holding::whereKey(ServiceLink::withoutGlobalScopes()->where('center_holding_id', $by->holding_id)->where('status', ServiceLink::ACTIVE)->pluck('holding_id'))
            ->where('status', Holding::ACTIVE)->whereJsonContains('types', 'retail')->pluck('id');

        return Company::withoutGlobalScope('tenant')->whereIn('holding_id', $ids)->oldest()->get(['holding_id', 'name', 'tax_id'])->unique('holding_id')->sortBy('name')
            ->mapWithKeys(fn (Company $c) => [$c->holding_id => ['id' => $c->holding_id, 'name' => $c->name, 'inn' => $c->tax_id]]);
    }

    /**
     * Save a draft (new, or replacing a draft or a rejected sale).
     *
     * @param  array  $data  buyer_id (one of clients()), date, invoice_number, warranty_until, comment,
     *                       lines: [[product_id, serial, price]], goods: [[consumable_id, quantity, price]]
     */
    public function save(?Sale $sale, array $data, User $by): Sale
    {
        $this->assertSeller($by);
        $lines = collect($data['lines'] ?? [])->map(fn ($l) => [
            'product_id' => $l['product_id'], 'serial' => StockService::normalize($l['serial'] ?? null) ?: null, 'price' => $this->price($l),
        ])->values();
        $goods = collect($data['goods'] ?? [])->filter(fn ($g) => filled($g['consumable_id'] ?? null))->map(fn ($g) => [
            'consumable_id' => $g['consumable_id'], 'quantity' => round((float) ($g['quantity'] ?? 0), 3), 'price' => $this->price($g),
        ])->values();
        if ($lines->isEmpty() && $goods->isEmpty()) {
            $this->fail('lines', __('Add at least one device or consumable.'));
        }
        if ($goods->contains(fn ($g) => $g['quantity'] <= 0)) {
            $this->fail('goods', __('Enter a quantity above zero.'));
        }
        $this->assertItems($lines, $goods);

        $buyer = filled($data['buyer_id'] ?? null) ? $this->clients($by)[$data['buyer_id']] ?? $this->fail('buyer_id', __('This company is not connected to you.')) : null;
        $fields = [
            'status' => Sale::DRAFT, 'buyer_holding_id' => $buyer['id'] ?? null, 'buyer_inn' => $buyer['inn'] ?? null, 'date' => $data['date'] ?? today(),
            'invoice_number' => $data['invoice_number'] ?? null, 'warranty_until' => $data['warranty_until'] ?? null, 'comment' => $data['comment'] ?? null,
            'lines' => $lines->all(), 'goods' => $goods->all(), 'snapshot' => null,
        ];

        return DB::transaction(function () use ($sale, $fields, $by) {
            if ($sale) {
                $sale = $this->own($sale, $by);
                if (! $sale->isEditable()) {
                    $this->fail('sale', __('This sale was sent to the client. Take it back to change it.'));
                }
                $sale->update($fields);

                return $sale;
            }

            return Sale::create($fields + [
                'holding_id' => $by->holding_id, 'user_id' => $by->id,
                'number' => (int) Sale::withoutGlobalScope('tenant')->where('holding_id', $by->holding_id)->lockForUpdate()->max('number') + 1,
            ]);
        });
    }

    /** Send a draft to the client: every device needs its serial number. */
    public function send(Sale $sale, User $by): Sale
    {
        $this->assertSeller($by);

        return DB::transaction(function () use ($sale, $by) {
            $sale = $this->own($sale, $by);
            if ($sale->status !== Sale::DRAFT) {
                $this->fail('sale', __('Only a draft can be sent.'));
            }
            // Looked up again: the client may have removed this seller since the draft was saved.
            $client = $this->clients($by)[$sale->buyer_holding_id ?? ''] ?? null;
            if (! $client) {
                $this->fail('buyer_id', $sale->buyer_holding_id ? __('This company is not connected to you.') : __('Choose the client.'));
            }
            $sale->buyer_inn = $client['inn'];
            $seller = Company::where('holding_id', $by->holding_id)->oldest()->first();
            if (! preg_match('/^(\d{9}|\d{14})$/', (string) $seller?->tax_id)) {
                $this->fail('sale', __('Fill in the INN in your company profile first.'));
            }
            $lines = collect($sale->lines);
            if ($without = $lines->whereNull('serial')->count()) {
                $this->fail('lines', __('Enter the serial number of every device: :count without one.', ['count' => $without]));
            }
            $keys = $lines->map(fn ($l) => $l['product_id'].'|'.$l['serial']);
            if (($twice = $keys->duplicates())->isNotEmpty()) {
                $this->fail('lines', __('These serial numbers are repeated: :list', ['list' => $this->serials($twice)]));
            }
            $waiting = Sale::where('holding_id', $by->holding_id)->where('status', Sale::SENT)->get(['id', 'lines'])
                ->flatMap(fn (Sale $s) => collect($s->lines)->map(fn ($l) => $l['product_id'].'|'.$l['serial']));
            if (($busy = $keys->intersect($waiting))->isNotEmpty()) {
                $this->fail('lines', __('These devices are in another sale that waits for a client: :list', ['list' => $this->serials($busy)]));
            }
            $this->assertItems($lines, collect($sale->goods));

            $buyer = Company::withoutGlobalScope('tenant')->where('holding_id', $sale->buyer_holding_id)->oldest()->first();
            $sale->update([
                'status' => Sale::SENT, 'version' => $sale->version + 1, 'sent_at' => now(), 'decided_by' => null, 'decided_at' => null, 'reject_reason' => null,
                'snapshot' => ['seller' => $this->party($seller), 'buyer' => $this->party($buyer)] + $this->items($sale),
            ]);
            CompanyAlerts::send('sale', $sale->buyer_holding_id, $sale, $sale->version.':'.$sale->status, $by);

            return $sale;
        });
    }

    /** The seller takes a waiting sale back: it is a draft again and the client no longer sees it. */
    public function withdraw(Sale $sale, User $by): Sale
    {
        return DB::transaction(function () use ($sale, $by) {
            $sale = $this->own($sale, $by);
            if (! $sale->isSent()) {
                $this->fail('sale', __('The client has already answered this sale.'));
            }
            $sale->update(['status' => Sale::DRAFT, 'snapshot' => null]);

            return $sale;
        });
    }

    public function delete(Sale $sale, User $by): void
    {
        DB::transaction(function () use ($sale, $by) {
            $sale = $this->own($sale, $by);
            if ($sale->status !== Sale::DRAFT) {
                $this->fail('sale', __('Only a draft can be deleted.'));
            }
            $sale->delete();
        });
    }

    /**
     * The client accepts: its receipts are created and posted, all or nothing.
     *
     * @param  int  $version  the version the client saw
     * @param  array  $products  seller's product id => own product id, or "new" to add it to the Model catalog
     * @param  array  $goods  the same for consumables
     */
    public function accept(Sale $sale, int $version, Warehouse $warehouse, array $products, array $goods, User $by): Sale
    {
        abort_unless((bool) $by->holding?->keepsStock(), 403); // only chains receive devices

        return DB::transaction(function () use ($sale, $version, $warehouse, $products, $goods, $by) {
            $sale = $this->waiting($sale, $version, $by);
            $map = [
                'products' => $this->match($sale->snapshot['products'], $products, Product::class, $by),
                'consumables' => $this->match($sale->snapshot['consumables'], $goods, Consumable::class, $by),
            ];
            $header = [
                'date' => $sale->date, 'supplier_inn' => $sale->snapshot['seller']['tax_id'], 'invoice_number' => $sale->invoice(),
                'warranty_until' => $sale->warranty_until, 'comment' => $sale->sellerName().' · '.$sale->code(),
            ];
            if ($sale->lines) {
                // Inventory numbers are the client's own: new system ids, never the seller's.
                $this->stock->receiveDocument($warehouse, $header, array_map(fn ($l) => [
                    'product_id' => $map['products'][$l['product_id']], 'serial' => $l['serial'], 'price' => $l['price'],
                ], $sale->lines), $by)->update(['sale_id' => $sale->id]);
            }
            if ($sale->goods) {
                $this->consumables->postReceipt($this->consumables->saveReceipt(null, $warehouse, $header, array_map(fn ($g) => [
                    'consumable_id' => $map['consumables'][$g['consumable_id']], 'quantity' => $g['quantity'], 'price' => $g['price'],
                ], $sale->goods), $by), $by)->update(['sale_id' => $sale->id]);
            }
            $sale->update(['status' => Sale::ACCEPTED, 'decided_by' => $by->id, 'decided_at' => now(), 'mapping' => $map]);
            CompanyAlerts::send('sale_answer', $sale->holding_id, $sale, $sale->version.':'.$sale->status, $by);

            return $sale;
        });
    }

    public function reject(Sale $sale, int $version, string $reason, User $by): Sale
    {
        return DB::transaction(function () use ($sale, $version, $reason, $by) {
            $sale = $this->waiting($sale, $version, $by);
            $sale->update(['status' => Sale::REJECTED, 'decided_by' => $by->id, 'decided_at' => now(), 'reject_reason' => $reason]);
            CompanyAlerts::send('sale_answer', $sale->holding_id, $sale, $sale->version.':'.$sale->status, $by);

            return $sale;
        });
    }

    /**
     * What the accept form offers per item of the seller: the client's own items it can be, and the likely one
     * (chosen in an earlier sale of this seller, else the same name, else "new").
     *
     * @return array{products: array<string, array>, consumables: array<string, array>}
     */
    public function suggestions(Sale $sale, User $by): array
    {
        $earlier = ['products' => [], 'consumables' => []];
        foreach (Sale::boughtBy($by)->where('holding_id', $sale->holding_id)->where('status', Sale::ACCEPTED)->latest('decided_at')->limit(50)->get(['id', 'mapping']) as $s) {
            foreach ($earlier as $kind => $known) {
                $earlier[$kind] = $known + ($s->mapping[$kind] ?? []);
            }
        }
        $new = $by->can('catalog.manage') ? 'new' : null;
        $pick = function (string $kind, Collection $own) use ($sale, $earlier, $new) {
            return collect($sale->snapshot[$kind])->map(function ($item, $id) use ($kind, $own, $earlier, $new) {
                $options = $own->filter(fn ($o) => $this->fits($kind === 'products' ? Product::class : Consumable::class, $o, $item))->values();
                $known = $options->firstWhere('id', $earlier[$kind][$id] ?? null)
                    ?? $options->first(fn ($o) => mb_strtolower($o->name) === mb_strtolower($item['name']));

                return ['options' => $options, 'selected' => $known?->id ?? $new];
            })->all();
        };

        return ['products' => $pick('products', Product::with('brand')->orderBy('name')->get(['id', 'name', 'type', 'category_id', 'brand_id'])),
            'consumables' => $pick('consumables', Consumable::orderBy('name')->get(['id', 'name', 'unit_id', 'consumable_category_id']))];
    }

    /** The items of a sale by id: the snapshot of a sent one, the live catalog for a draft. */
    public function items(Sale $sale): array
    {
        if ($sale->snapshot) {
            return ['products' => $sale->snapshot['products'], 'consumables' => $sale->snapshot['consumables']];
        }
        $products = Product::with('brand')->whereKey(collect($sale->lines)->pluck('product_id')->unique()->all())->get();
        $goods = Consumable::with('unit')->whereKey(collect($sale->goods)->pluck('consumable_id')->unique()->all())->get();

        return [
            'products' => $products->mapWithKeys(fn (Product $p) => [$p->id => $p->only(['name', 'official_name', 'description', 'type', 'category_id', 'brand_id', 'part_number', 'gtin',
                'warranty_months', 'resets_counter', 'class_code', 'package_code']) + ['brand' => $p->brand?->name]])->all(),
            'consumables' => $goods->mapWithKeys(fn (Consumable $c) => [$c->id => $c->only(['name', 'official_name', 'type', 'consumable_category_id', 'category_id', 'width_mm', 'height_mm', 'columns', 'mark', 'mark_mm',
                'per_roll', 'length_m', 'unit_id', 'sku', 'class_code', 'package_code']) + ['unit' => $c->unit?->only(['uz', 'ru', 'en'])]])->all(),
        ];
    }

    /** Seller's item => client's item, creating the "new" ones. */
    private function match(array $items, array $chosen, string $model, User $by): array
    {
        $map = [];
        foreach ($items as $id => $item) {
            $choice = $chosen[$id] ?? null;
            if ($choice === 'new') {
                if (! $by->can('catalog.manage')) {
                    $this->fail('match', __('You can’t add new items: choose one of yours for “:name”.', ['name' => $item['name']]));
                }
                if ($model::where('name', $item['name'])->exists()) {
                    $this->fail('match', __('You already have an item named “:name”: choose it from the list or rename yours.', ['name' => $item['name']]));
                }
                // The class (MXIK) and package codes stay the supplier's; they are shown on the document.
                $map[$id] = $model::create(array_diff_key($item, array_flip(['brand', 'unit', 'class_code', 'package_code'])) + ['holding_id' => $by->holding_id, 'user_id' => $by->id])->id;

                continue;
            }
            $own = is_string($choice) ? $model::find($choice) : null;
            if (! $own || ! $this->fits($model, $own, $item)) {
                $this->fail('match', __('Choose your item for “:name”.', ['name' => $item['name']]));
            }
            $map[$id] = $own->id;
        }

        return $map;
    }

    /**
     * The client's own item may stand for the seller's line only when it is the same kind of thing: a model of the same
     * type and master category (an HP computer is never stored as a scanner), a consumable with the same unit and category.
     */
    private function fits(string $model, Product|Consumable $own, array $item): bool
    {
        return $model === Product::class
            ? $own->type === $item['type'] && (int) $own->category_id === (int) $item['category_id']
            : $own->unit_id === $item['unit_id'] && (! isset($item['consumable_category_id']) || (int) $own->consumable_category_id === (int) $item['consumable_category_id']);
    }

    private function party(?Company $company): array
    {
        return $company ? $company->only(['name', 'tax_id', 'phone', 'address', 'logo']) : [];
    }

    private function price(array $row): ?float
    {
        return filled($row['price'] ?? null) ? round((float) $row['price'], 2) : null;
    }

    /** Every item is in the seller's own catalog. */
    private function assertItems(Collection $lines, Collection $goods): void
    {
        foreach ([[Product::class, $lines->pluck('product_id')->unique(), 'lines', __('Choose a model for every line.')],
            [Consumable::class, $goods->pluck('consumable_id')->unique(), 'goods', __('Choose an item.')]] as [$model, $ids, $field, $message]) {
            if ($model::whereKey($ids->all())->count() !== $ids->count()) {
                $this->fail($field, $message);
            }
        }
    }

    private function assertSeller(User $by): void
    {
        abort_unless((bool) $by->holding?->hasType('supplier'), 403);
    }

    private function own(Sale $sale, User $by): Sale
    {
        return Sale::soldBy($by)->whereKey($sale->id)->lockForUpdate()->firstOrFail();
    }

    private function waiting(Sale $sale, int $version, User $by): Sale
    {
        $sale = Sale::boughtBy($by)->whereKey($sale->id)->lockForUpdate()->firstOrFail();
        if (! $sale->isSent()) {
            $this->fail('sale', __('This document is already closed.'));
        }
        if ($sale->version !== $version) {
            $this->fail('sale', __('The seller has changed this sale. Check it again.'));
        }

        return $sale;
    }

    private function serials(Collection $keys): string
    {
        return $keys->map(fn ($k) => explode('|', $k, 2)[1])->unique()->implode(', ');
    }

    private function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
