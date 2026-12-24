<?php

namespace App\Services;

use App\Models\Category;
use App\Models\Company;
use App\Models\Consumable;
use App\Models\Holding;
use App\Models\Offer;
use App\Models\Product;
use App\Models\Sale;
use App\Models\ServiceAgreementLine;
use App\Models\ServiceLink;
use App\Models\Tender;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Tenders and offers (decided 2026-12-22). A chain asks connected suppliers for prices;
 * each supplier offers its own products and consumables for the lines it can supply, with two
 * prices per unit (with VAT): "all" if the chain takes every line it offered, "part" otherwise.
 * The chain picks one supplier per line; each chosen offer is accepted with its prices and the
 * supplier turns it into a sale (serials are entered there). Web and API controllers call this.
 */
class OfferService
{
    /** Suppliers the company may ask: those with an active connection to it, and those selling on the Marketplace. */
    public function suppliers(User $by): Collection
    {
        $ids = Holding::whereKey(ServiceLink::withoutGlobalScopes()->where('holding_id', $by->holding_id)->where('status', ServiceLink::ACTIVE)->whereNotNull('center_holding_id')->pluck('center_holding_id'))
            ->where('status', Holding::ACTIVE)->approvedFor('sells')->pluck('id')
            ->merge(app(Marketplace::class)->sellers()->whereKeyNot($by->holding_id)->pluck('id'))->unique();

        return Company::withoutGlobalScope('tenant')->whereIn('holding_id', $ids)->oldest()->get(['holding_id', 'name'])->unique('holding_id')->sortBy('name')
            ->mapWithKeys(fn (Company $c) => [$c->holding_id => $c->name]);
    }

    /**
     * Save a draft request.
     *
     * @param  array  $data  reply_by, comment, suppliers: [holding id], lines: [[name, category_id, brand_id, quantity]],
     *                       goods: [[name, consumable_category_id, quantity]]
     */
    public function saveRequest(?Tender $request, array $data, User $by): Tender
    {
        $this->assertBuyer($by);
        $n = 0;
        // A line is a category (and for models an optional brand), a free description and the quantity.
        $text = fn ($row) => filled($row['description'] ?? null) ? trim($row['description']) : null;
        $lines = collect($data['lines'] ?? [])->filter(fn ($l) => filled($l['category_id'] ?? null))->map(fn ($l) => [
            'key' => 'l'.(++$n), 'description' => $text($l), 'category_id' => (int) $l['category_id'], 'brand_id' => filled($l['brand_id'] ?? null) ? (int) $l['brand_id'] : null,
            'quantity' => max(1, (int) ($l['quantity'] ?? 1)),
        ])->values();
        $goods = collect($data['goods'] ?? [])->filter(fn ($g) => filled($g['consumable_category_id'] ?? null))->map(fn ($g) => [
            'key' => 'g'.(++$n), 'description' => $text($g), 'consumable_category_id' => (int) $g['consumable_category_id'], 'quantity' => round(max(0, (float) ($g['quantity'] ?? 0)), 3),
        ])->values();
        $options = app(ServiceAgreements::class)->options($by->holding_id);
        $services = collect($data['services'] ?? [])->unique()->values()->map(function (string $item) use ($options, &$n) {
            [$product, $service] = array_pad(explode('|', $item, 2), 2, '');
            $option = $options[$product] ?? null;
            $template = $option ? $option['templates']->firstWhere('id', $service) : null;
            if (! $option || ($service !== ServiceAgreementLine::REPAIR && ! $template)) {
                $this->fail('services', __('Some chosen services do not fit the devices at these branches. Check the list again.'));
            }

            return ['key' => 's'.(++$n), 'product_id' => $product, 'model' => $option['product']->name, 'quantity' => $option['quantity'],
                'service' => $template ? ServiceAgreementLine::MAINTENANCE : ServiceAgreementLine::REPAIR, 'maintenance_template_id' => $template?->id,
                'label' => $template ? $template->label() : __('Repair')];
        });
        if ($lines->isEmpty() && $goods->isEmpty() && $services->isEmpty()) {
            $this->fail('lines', __('Add at least one model, consumable or service.'));
        }
        if ($services->isNotEmpty() && (blank($data['service_from'] ?? null) || blank($data['service_to'] ?? null))) {
            $this->fail('service_from', __('Enter the period of the services.'));
        }
        if ($goods->contains(fn ($g) => $g['quantity'] <= 0)) {
            $this->fail('goods', __('Enter a quantity above zero.'));
        }
        $known = $this->suppliers($by);
        $open = (bool) ($data['open'] ?? false);
        $suppliers = $open ? collect() : collect($data['suppliers'] ?? [])->unique()->values();
        if ($suppliers->diff($known->keys())->isNotEmpty()) {
            $this->fail('suppliers', __('This company is not connected to you.'));
        }
        $fields = ['reply_by' => $data['reply_by'] ?? null, 'comment' => $data['comment'] ?? null, 'lines' => $lines->all(), 'goods' => $goods->all(), 'services' => $services->all(),
            'service_from' => $services->isEmpty() ? null : $data['service_from'], 'service_to' => $services->isEmpty() ? null : $data['service_to'], 'suppliers' => $suppliers->all(), 'open' => $open];

        return DB::transaction(function () use ($request, $fields, $by) {
            if ($request) {
                $request = Tender::whereKey($request->id)->lockForUpdate()->firstOrFail();
                if ($request->status !== Tender::DRAFT) {
                    $this->fail('request', __('This request was already sent.'));
                }
                $request->update($fields);

                return $request;
            }

            return Tender::create($fields + [
                'holding_id' => $by->holding_id, 'user_id' => $by->id,
                'number' => (int) Tender::withoutGlobalScope('tenant')->where('holding_id', $by->holding_id)->lockForUpdate()->max('number') + 1,
            ]);
        });
    }

    /** Send a draft: every chosen supplier gets an offer to fill in, with a copy of the request. */
    public function sendRequest(Tender $request, User $by): Tender
    {
        $this->assertBuyer($by);

        return DB::transaction(function () use ($request, $by) {
            $request = Tender::whereKey($request->id)->lockForUpdate()->firstOrFail();
            if ($request->status !== Tender::DRAFT) {
                $this->fail('request', __('This request was already sent.'));
            }
            // An open tender has no list: every approved supplier finds it on Tenders and answers (join()).
            $known = $this->suppliers($by);
            $suppliers = $request->open ? collect() : collect($request->suppliers)->filter(fn ($id) => $known->has($id));
            if (! $request->open && $suppliers->isEmpty()) {
                $this->fail('suppliers', __('Choose at least one supplier.'));
            }
            foreach ($suppliers as $supplier) {
                $offer = $this->offerFor($request, $supplier);
                CompanyAlerts::send('tender', $supplier, $offer, $this->state($offer), $by);
            }
            $request->update(['status' => Tender::SENT, 'sent_at' => now(), 'suppliers' => $suppliers->values()->all()]);

            return $request;
        });
    }

    /** Open tenders on the public page (/open-tenders): sent, reply date not passed, from approved chains. */
    public function published(): Builder
    {
        return Tender::withoutGlobalScopes()->where('open', true)->where('status', Tender::SENT)
            ->where(fn ($q) => $q->whereNull('reply_by')->orWhere('reply_by', '>=', today()->toDateString()))
            ->whereIn('holding_id', Holding::where('status', Holding::ACTIVE)->select('id'));
    }

    /** Open tenders a supplier may answer: sent, reply date not passed, from approved chains, its own offer not yet made. */
    public function openTenders(User $supplier): Collection
    {
        $this->assertSupplier($supplier);
        $holding = $supplier->holding;
        $connected = ServiceLink::withoutGlobalScopes()->where('center_holding_id', $holding->id)->where('status', ServiceLink::ACTIVE)->pluck('holding_id');

        return $this->published()->where('holding_id', '!=', $holding->id)
            // A hidden supplier only sees the tenders of chains it already works with.
            ->when($holding->hidden, fn ($q) => $q->whereIn('holding_id', $connected))
            ->whereNotIn('id', Offer::withoutGlobalScopes()->where('holding_id', $holding->id)->whereNotNull('tender_id')->select('tender_id'))
            ->latest('sent_at')->get();
    }

    /** A supplier answers an open tender: its offer is made then, with a copy of the tender. */
    public function join(string $tenderId, User $supplier): Offer
    {
        $this->assertSupplier($supplier);

        return DB::transaction(function () use ($tenderId, $supplier) {
            $existing = Offer::withoutGlobalScopes()->where('holding_id', $supplier->holding_id)->where('tender_id', $tenderId)->first();
            if ($existing) {
                return $existing;
            }
            $tender = $this->openTenders($supplier)->firstWhere('id', $tenderId) ?? abort(404);
            $tender = Tender::withoutGlobalScopes()->whereKey($tender->id)->lockForUpdate()->firstOrFail();

            return $this->offerFor($tender, $supplier->holding_id);
        });
    }

    /** The supplier's offer with a copy of the tender: it reads only that. */
    private function offerFor(Tender $tender, string $supplier): Offer
    {
        $buyer = Company::withoutGlobalScope('tenant')->where('holding_id', $tender->holding_id)->oldest()->first();
        $copy = ['code' => $tender->code(), 'buyer' => ['name' => $buyer?->name ?? Holding::find($tender->holding_id)?->name, 'logo' => $buyer?->logo], 'reply_by' => $tender->reply_by?->toDateString(),
            'comment' => $tender->comment, 'lines' => $tender->lines, 'goods' => $tender->goods, 'services' => $tender->services,
            'service_from' => $tender->service_from?->toDateString(), 'service_to' => $tender->service_to?->toDateString()];

        return Offer::withoutGlobalScopes()->create([
            'holding_id' => $supplier, 'tender_id' => $tender->id, 'buyer_holding_id' => $tender->holding_id, 'request' => $copy,
            'number' => (int) Offer::withoutGlobalScopes()->where('holding_id', $supplier)->lockForUpdate()->max('number') + 1,
        ]);
    }

    public function deleteRequest(Tender $request, User $by): void
    {
        $this->assertBuyer($by);
        DB::transaction(function () use ($request) {
            $request = Tender::whereKey($request->id)->lockForUpdate()->firstOrFail();
            if ($request->status !== Tender::DRAFT) {
                $this->fail('request', __('Only a draft can be deleted.'));
            }
            $request->delete();
        });
    }

    /**
     * The supplier's prices. Lines without a product (or consumable) aren't offered.
     *
     * @param  array  $data  delivery_days, valid_until, comment, lines: key => [product_id, price_all, price_part, substitute],
     *                       goods: key => [consumable_id, price_all, price_part]
     */
    public function saveOffer(Offer $offer, array $data, bool $send, User $by): Offer
    {
        $this->assertSupplier($by);

        return DB::transaction(function () use ($offer, $data, $send, $by) {
            $offer = $this->own($offer, $by);
            if (! $offer->isOpen()) {
                $this->fail('offer', __('The client has already answered this offer.'));
            }
            if (! $send && $offer->status === Offer::OFFERED) {
                $this->fail('offer', __('This offer was sent. Send it again to change it.'));
            }
            $request = $offer->request;
            $lines = [];
            foreach ($request['lines'] as $line) {
                $row = $data['lines'][$line['key']] ?? [];
                if (blank($row['product_id'] ?? null)) {
                    continue;
                }
                $product = Product::with('category')->find($row['product_id']) ?? $this->fail("lines.{$line['key']}", __('Choose one of your products.'));
                if (! $this->fitsCategory($product->category, $line['category_id'])) {
                    $this->fail("lines.{$line['key']}", __(':name is not in the requested category.', ['name' => $product->name]));
                }
                $lines[$line['key']] = ['product_id' => $product->id] + $this->prices($row, "lines.{$line['key']}") + [
                    // A substitute is another model than the one asked for: ticked, or another brand than the requested one.
                    'substitute' => ! empty($row['substitute']) || ($line['brand_id'] && $line['brand_id'] !== $product->brand_id),
                ];
            }
            $goods = [];
            foreach ($request['goods'] as $line) {
                $row = $data['goods'][$line['key']] ?? [];
                if (blank($row['consumable_id'] ?? null)) {
                    continue;
                }
                $item = Consumable::with('consumableCategory')->find($row['consumable_id']) ?? $this->fail("goods.{$line['key']}", __('Choose one of your consumables.'));
                if (! $this->fitsCategory($item->consumableCategory, $line['consumable_category_id'])) {
                    $this->fail("goods.{$line['key']}", __(':name is not in the requested category.', ['name' => $item->name]));
                }
                $goods[$line['key']] = ['consumable_id' => $item->id] + $this->prices($row, "goods.{$line['key']}");
            }
            $services = [];
            foreach ($request['services'] ?? [] as $line) {
                $row = $data['services'][$line['key']] ?? [];
                if (blank($row['price_all'] ?? null)) {
                    continue; // not offered
                }
                $services[$line['key']] = $this->prices($row, "services.{$line['key']}");
            }
            if ($send && ! $lines && ! $goods && ! $services) {
                $this->fail('lines', __('Offer at least one line, or decline the request.'));
            }
            $fields = ['lines' => $lines, 'goods' => $goods, 'services' => $services, 'delivery_days' => $data['delivery_days'] ?? null, 'valid_until' => $data['valid_until'] ?? null,
                'comment' => $data['comment'] ?? null, 'user_id' => $by->id];
            if ($send) {
                $supplier = Company::where('holding_id', $by->holding_id)->oldest()->first();
                $fields += ['status' => Offer::OFFERED, 'version' => $offer->version + 1, 'sent_at' => now(), 'snapshot' => [
                    'supplier' => ['name' => $supplier?->name ?? $by->holding->name, 'logo' => $supplier?->logo],
                    'products' => Product::with('brand')->whereKey(array_column($lines, 'product_id'))->get()
                        ->mapWithKeys(fn (Product $p) => [$p->id => ['name' => $p->name, 'brand' => $p->brand?->name, 'description' => $p->description]])->all(),
                    'consumables' => Consumable::with('unit')->whereKey(array_column($goods, 'consumable_id'))->get()
                        ->mapWithKeys(fn (Consumable $c) => [$c->id => ['name' => $c->name, 'unit' => $c->unit?->label()]])->all(),
                ]];
            }
            $offer->update($fields);
            if ($send) {
                CompanyAlerts::send('offer', $offer->buyer_holding_id, $offer, $this->state($offer), $by);
            }

            return $offer;
        });
    }

    public function decline(Offer $offer, User $by): Offer
    {
        $this->assertSupplier($by);

        return DB::transaction(function () use ($offer, $by) {
            $offer = $this->own($offer, $by);
            if (! $offer->isOpen()) {
                $this->fail('offer', __('The client has already answered this offer.'));
            }
            $offer->update(['status' => Offer::DECLINED, 'user_id' => $by->id, 'version' => $offer->version + 1]);
            CompanyAlerts::send('offer', $offer->buyer_holding_id, $offer, $this->state($offer), $by);

            return $offer;
        });
    }

    /**
     * The chain picks one supplier per line ("p:key"/"g:key" => offer id; lines left out aren't bought).
     * Each picked offer is accepted with the price that applies; the others are not chosen; the request closes.
     *
     * @param  array  $versions  offer id => the version the chain saw
     */
    public function accept(Tender $request, array $picks, array $versions, User $by): Tender
    {
        $this->assertBuyer($by);

        return DB::transaction(function () use ($request, $picks, $versions, $by) {
            $request = Tender::whereKey($request->id)->lockForUpdate()->firstOrFail();
            if ($request->status !== Tender::SENT) {
                $this->fail('request', __('This request is closed.'));
            }
            $picks = collect($picks)->filter();
            if ($picks->isEmpty()) {
                $this->fail('pick', __('Choose a supplier for at least one line.'));
            }
            $offers = $request->offers()->lockForUpdate()->get()->keyBy('id');
            foreach ($picks->groupBy(fn ($id) => $id, true) as $id => $keys) {
                $offer = $offers[$id] ?? $this->fail('pick', __('Choose one of the offers.'));
                if (! $offer->isValid()) {
                    $this->fail('pick', __('The offer of :name can’t be accepted any more.', ['name' => $offer->supplierName()]));
                }
                if ((int) ($versions[$id] ?? 0) !== $offer->version) {
                    $this->fail('pick', __(':name changed its offer. Check the prices again.', ['name' => $offer->supplierName()]));
                }
                $keys = $keys->keys()->all();
                if (array_diff($keys, $offer->offeredKeys())) {
                    $this->fail('pick', __('Choose one of the offers.'));
                }
                $all = ! array_diff($offer->offeredKeys(), $keys);
                $offer->update(['status' => Offer::ACCEPTED, 'decided_by' => $by->id, 'decided_at' => now(),
                    'chosen' => collect($keys)->mapWithKeys(fn ($k) => [$k => $offer->priceFor($k, $all)])->all()]);
                CompanyAlerts::send('tender', $offer->holding_id, $offer, $this->state($offer), $by);
                $this->connect($offer, $by);
                $this->agreement($offer, $request, $by);
            }
            $this->closeOthers($offers->except($picks->unique()->all()), $by);
            $request->update(['status' => Tender::CLOSED, 'closed_at' => now()]);

            return $request;
        });
    }

    /** Close a sent request without buying anything. */
    public function close(Tender $request, User $by): Tender
    {
        $this->assertBuyer($by);

        return DB::transaction(function () use ($request, $by) {
            $request = Tender::whereKey($request->id)->lockForUpdate()->firstOrFail();
            if ($request->status !== Tender::SENT) {
                $this->fail('request', __('This request is closed.'));
            }
            $this->closeOthers($request->offers()->lockForUpdate()->get(), $by);
            $request->update(['status' => Tender::CLOSED, 'closed_at' => now()]);

            return $request;
        });
    }

    /** The supplier turns an accepted offer into a draft sale: one device line per unit, serials still to enter. */
    public function makeSale(Offer $offer, User $by): Sale
    {
        $this->assertSupplier($by);

        return DB::transaction(function () use ($offer, $by) {
            $offer = $this->own($offer, $by);
            if ($offer->status !== Offer::ACCEPTED) {
                $this->fail('offer', __('Only an accepted offer becomes a sale.'));
            }
            if ($offer->sale_id && Sale::whereKey($offer->sale_id)->exists()) {
                return Sale::findOrFail($offer->sale_id);
            }
            $lines = [];
            $goods = [];
            foreach ($offer->chosen as $key => $price) {
                [$kind, $k] = explode(':', $key, 2);
                if ($kind === 's') {
                    continue; // services became the service agreement
                }
                if ($kind === 'p') {
                    $qty = (int) collect($offer->request['lines'])->firstWhere('key', $k)['quantity'];
                    array_push($lines, ...array_fill(0, $qty, ['product_id' => $offer->lines[$k]['product_id'], 'serial' => null, 'price' => $price]));
                } else {
                    $goods[] = ['consumable_id' => $offer->goods[$k]['consumable_id'], 'quantity' => collect($offer->request['goods'])->firstWhere('key', $k)['quantity'], 'price' => $price];
                }
            }
            if (! $lines && ! $goods) {
                $this->fail('offer', __('Only services were chosen: they are in the service agreement.'));
            }
            $sale = app(SaleService::class)->save(null, ['buyer_id' => $offer->buyer_holding_id, 'date' => today()->toDateString(),
                'comment' => $offer->request['code'].' · '.$offer->code(), 'lines' => $lines, 'goods' => $goods], $by);
            $offer->update(['sale_id' => $sale->id]);

            return $sale;
        });
    }

    /** Chosen services become an agreement with the supplier, in force at once: the tender was its request and the offer its terms. */
    private function agreement(Offer $offer, Tender $tender, User $by): void
    {
        $lines = collect($tender->services)->filter(fn ($s) => isset($offer->chosen['s:'.$s['key']]))
            ->map(fn ($s) => ['product_id' => $s['product_id'], 'model' => $s['model'], 'quantity' => $s['quantity'], 'service' => $s['service'],
                'maintenance_template_id' => $s['maintenance_template_id'], 'offered' => true, 'price' => $offer->chosen['s:'.$s['key']]]);
        if ($lines->isNotEmpty()) {
            $agreement = app(ServiceAgreements::class)->fromTender($offer, $lines->values()->all(), $tender->service_from, $tender->service_to, $by);
            $offer->update(['service_agreement_id' => $agreement->id]);
        }
    }

    /** A product (consumable) of the requested category or one of its subcategories. */
    private function fitsCategory(?Category $category, ?int $requested): bool
    {
        return $category && ($category->id === $requested || $category->parent_id === $requested);
    }

    private function prices(array $row, string $field): array
    {
        if (! is_numeric($row['price_all'] ?? null) || (float) $row['price_all'] < 0) {
            $this->fail($field, __('Enter the price with VAT.'));
        }
        $part = is_numeric($row['price_part'] ?? null) ? round((float) $row['price_part'], 2) : null;

        return ['price_all' => round((float) $row['price_all'], 2), 'price_part' => $part];
    }

    /** What a Telegram message about this offer checks before it goes out (CompanyAlerts::offerText()). */
    private function state(Offer $offer): string
    {
        return $offer->status.':'.$offer->version;
    }

    private function closeOthers(Collection $offers, User $by): void
    {
        foreach ($offers as $offer) {
            if ($offer->isOpen()) {
                $offer->update(['status' => Offer::NOT_CHOSEN, 'decided_by' => $by->id, 'decided_at' => now()]);
                CompanyAlerts::send('tender', $offer->holding_id, $offer, $this->state($offer), $by);
            }
        }
    }

    private function own(Offer $offer, User $by): Offer
    {
        return Offer::where('holding_id', $by->holding_id)->whereKey($offer->id)->lockForUpdate()->firstOrFail();
    }

    /** A chosen supplier of an open tender becomes a connection, so it can send the sale and run the services. */
    private function connect(Offer $offer, User $by): void
    {
        $link = ServiceLink::where('holding_id', $by->holding_id)->where('center_holding_id', $offer->holding_id)->first();
        if ($link?->status === ServiceLink::ACTIVE) {
            return;
        }
        ($link ?? new ServiceLink(['holding_id' => $by->holding_id, 'center_holding_id' => $offer->holding_id]))->fill(['status' => ServiceLink::ACTIVE, 'user_id' => $by->id])->save();
    }

    private function assertBuyer(User $by): void
    {
        abort_unless((bool) $by->holding?->keepsStock(), 403);
    }

    private function assertSupplier(User $by): void
    {
        abort_unless((bool) $by->holding?->sells(), 403); // approved to sell (Company profile → We sell)
    }

    private function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
