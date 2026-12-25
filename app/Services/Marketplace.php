<?php

namespace App\Services;

use App\Models\Category;
use App\Models\Company;
use App\Models\Consumable;
use App\Models\Holding;
use App\Models\MarketPayment;
use App\Models\Product;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The Marketplace (decided 2026-12-23): companies tick the models and consumables they sell ("Show on Marketplace"),
 * other approved companies browse them by category and ask for a quote, which opens a tender to that seller.
 *
 * Listing is free for config('ventory.market.free_months') from the day a company lists its first item
 * (holdings.market_from), then config('ventory.market.monthly_fee') UZS per month: the super admin records
 * payments (pay()). When the period ends, the company's items are hidden, not unticked, until it pays.
 * No prices and no stock are shown.
 */
class Marketplace
{
    public static function freeMonths(): int
    {
        return (int) config('ventory.market.free_months');
    }

    public static function fee(): int
    {
        return (int) config('ventory.market.monthly_fee');
    }

    /** End of the free period, or null before the first listed item. */
    public static function freeUntil(Holding $holding): ?Carbon
    {
        return $holding->market_from?->copy()->addMonthsNoOverflow(self::freeMonths())->subDay();
    }

    /** Last day the company's items are shown: the later of the free and the paid period. */
    public static function until(Holding $holding): ?Carbon
    {
        $free = self::freeUntil($holding);
        $paid = $holding->market_paid_until;

        return $free && $paid ? $free->max($paid) : ($free ?? $paid);
    }

    public static function active(Holding $holding): bool
    {
        return (bool) self::until($holding)?->gte(today());
    }

    /** Companies whose items other companies see now: approved, not hidden, period not over. */
    public function sellers(): Builder
    {
        $freeFrom = today()->subMonthsNoOverflow(self::freeMonths())->addDay()->toDateString();

        return Holding::where('status', Holding::ACTIVE)->visible()->approvedFor('sells')
            ->where(fn ($q) => $q->where('market_from', '>=', $freeFrom)->orWhere('market_paid_until', '>=', today()->toDateString()));
    }

    /** A company ticked an item: its free period starts with the first one. */
    public function listed(Holding $holding): void
    {
        if (! $holding->market_from) {
            $holding->update(['market_from' => today()]);
        }
    }

    /**
     * What a company sees: other sellers' listed items of one kind ("p" models, "g" consumables), 30 a page.
     * Without a viewer it is the public site's list (/marketplace): every seller's items.
     *
     * @param  array  $filters  kind, category, region, q
     */
    public function items(?User $viewer, array $filters): LengthAwarePaginator
    {
        $goods = ($filters['kind'] ?? 'p') === 'g';
        $column = $goods ? 'consumable_category_id' : 'category_id';
        $category = isset($filters['category']) ? Category::find($filters['category']) : null;

        return $this->query($viewer, $filters)->with($goods ? ['consumableCategory', 'unit'] : ['category', 'brand'])
            // A main category covers its subcategories.
            ->when($category, fn ($q) => $q->whereIn($column, Category::where('parent_id', $category->id)->pluck('id')->push($category->id)))
            ->orderBy('name')->paginate(30)->withQueryString();
    }

    /** @return array<int, int> category id => listed items, a main category counting its subcategories too */
    public function counts(?User $viewer, array $filters): array
    {
        $column = ($filters['kind'] ?? 'p') === 'g' ? 'consumable_category_id' : 'category_id';
        $counts = $this->query($viewer, $filters)->groupBy($column)->selectRaw("{$column} as category, count(*) as n")->pluck('n', 'category')->all();
        foreach (Category::whereIn('id', array_keys($counts))->whereNotNull('parent_id')->pluck('parent_id', 'id') as $id => $parent) {
            $counts[$parent] = ($counts[$parent] ?? 0) + $counts[$id];
        }

        return $counts;
    }

    /** Listed items of one kind from sellers the viewer may see, by region and search text. */
    private function query(?User $viewer, array $filters): Builder
    {
        $goods = ($filters['kind'] ?? 'p') === 'g';
        $model = $goods ? Consumable::class : Product::class;
        $sellers = $this->sellers()->when($viewer?->holding_id, fn ($q, $own) => $q->whereKeyNot($own))
            ->when($filters['region'] ?? null, fn ($q, $r) => $q->whereIn('id', Company::withoutGlobalScope('tenant')->where('region_id', $r)->select('holding_id')));
        $like = isset($filters['q']) ? '%'.addcslashes($filters['q'], '%_\\').'%' : null;

        return $model::withoutGlobalScopes()->where('on_market', true)->whereIn('holding_id', $sellers->select('id'))
            ->when($like, fn ($q) => $q->where(fn ($w) => $w->where('name', 'like', $like)->when(! $goods, fn ($d) => $d->orWhere('description', 'like', $like))));
    }

    /** One listed item another company may see, or null. $key: "p:<id>" or "g:<id>". */
    public function item(User $viewer, string $key): Product|Consumable|null
    {
        [$kind, $id] = array_pad(explode(':', $key, 2), 2, null);
        $model = ['p' => Product::class, 'g' => Consumable::class][$kind] ?? null;

        return $model ? $model::withoutGlobalScopes()->where('on_market', true)->whereKey($id)
            ->whereIn('holding_id', $this->sellers()->whereKeyNot($viewer->holding_id)->select('id'))->first() : null;
    }

    /** Record a payment: the paid period goes on by $months from its end, or from today once it has ended. */
    public function pay(Holding $holding, int $months, User $by, ?string $comment = null): MarketPayment
    {
        if (! $by->isSuperAdmin()) {
            abort(403);
        }
        if ($months < 1 || $months > 24) {
            throw ValidationException::withMessages(['months' => __('Choose 1 to 24 months.')]);
        }

        return DB::transaction(function () use ($holding, $months, $by, $comment) {
            $holding = Holding::whereKey($holding->id)->lockForUpdate()->firstOrFail();
            $from = self::until($holding)?->gte(today()) ? self::until($holding)->copy()->addDay() : today();
            $until = $from->copy()->addMonthsNoOverflow($months)->subDay();
            $holding->update(['market_paid_until' => $until]);

            return MarketPayment::create(['holding_id' => $holding->id, 'months' => $months, 'amount' => $months * self::fee(),
                'paid_until' => $until, 'comment' => $comment, 'user_id' => $by->id]);
        });
    }
}
