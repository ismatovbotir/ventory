<?php

namespace App\Http\Controllers;

use App\Models\Article;
use App\Models\Category;
use App\Models\Company;
use App\Models\Consumable;
use App\Models\ContactMessage;
use App\Models\Holding;
use App\Models\Product;
use App\Models\Region;
use App\Models\SupplierReview;
use App\Services\Marketplace;
use App\Services\OfferService;
use App\Support\SiteSettings;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * The public site (decided 2026-12-25): home, Marketplace, Sellers, Articles, Contacts. Anyone reads it.
 * Guests see what companies chose to show (listed items, an approved seller's name, logo, region and rating),
 * never a phone, an email, a price or stock. Hidden companies are not here at all.
 */
class SiteController extends Controller
{
    public function __construct(private Marketplace $market) {}

    public function home(OfferService $offers): View
    {
        $items = $this->market->items(null, ['kind' => 'p'])->getCollection()->take(6);
        $onMarket = fn (string $model) => $model::withoutGlobalScopes()->where('on_market', true)->whereIn('holding_id', $this->market->sellers()->select('id'))->count();

        return view('site.home', [
            'items' => $items,
            'companies' => $this->companies($items->pluck('holding_id')),
            'articles' => Article::published()->for(app()->getLocale())->latest('published_at')->take(3)->get(),
            'numbers' => [
                'sellers' => $this->sellers()->count(),
                'items' => $onMarket(Product::class) + $onMarket(Consumable::class),
                'tenders' => $offers->published()->count(),
            ],
        ]);
    }

    public function market(Request $request): View
    {
        $filters = $request->validate([
            'kind' => ['nullable', Rule::in(['p', 'g'])],
            'category' => ['nullable', 'integer'],
            'region' => ['nullable', 'integer'],
            'q' => ['nullable', 'string', 'max:100'],
        ]) + ['kind' => 'p'];
        $items = $this->market->items(null, $filters);
        $sellers = $items->pluck('holding_id')->unique()->values();

        return view('site.market', [
            'filters' => $filters,
            'items' => $items,
            'counts' => $this->market->counts(null, ['category' => null] + $filters),
            'tree' => $filters['kind'] === 'g' ? Category::consumableTree()
                : Category::equipment()->whereNull('parent_id')->with(['children' => fn ($q) => $q->orderBy('ru')])->orderBy('id')->get(),
            'companies' => $this->companies($sellers),
            'ratings' => SupplierReview::summary($sellers),
            'regions' => Region::orderBy('ru')->get(),
        ]);
    }

    public function sellerList(Request $request): View
    {
        $filters = $request->validate(['region' => ['nullable', 'integer'], 'q' => ['nullable', 'string', 'max:100']]);
        $like = isset($filters['q']) ? '%'.addcslashes($filters['q'], '%_\\').'%' : null;
        $companies = Company::withoutGlobalScope('tenant')->whereIn('holding_id', $this->sellers()->select('id'))
            ->when($filters['region'] ?? null, fn ($q, $r) => $q->where('region_id', $r))
            ->when($like, fn ($q) => $q->where(fn ($w) => $w->where('name', 'like', $like)->orWhere('brand', 'like', $like)))
            ->with(['region', 'city'])->orderBy('name')->paginate(24)->withQueryString();
        $ids = $companies->pluck('holding_id');

        return view('site.sellers', [
            'filters' => $filters,
            'companies' => $companies,
            'ratings' => SupplierReview::summary($ids),
            'listed' => $this->listed($ids),
            'services' => Holding::whereIn('id', $ids)->approvedFor('services')->pluck('id')->flip(),
            'regions' => Region::orderBy('ru')->get(),
        ]);
    }

    public function seller(string $holding): View
    {
        $holding = $this->sellers()->findOrFail($holding);
        $company = $this->companies([$holding->id])->get($holding->id) ?? abort(404);
        $shown = $this->market->sellers()->whereKey($holding->id)->exists();
        $items = fn (string $model, array $with) => $shown
            ? $model::withoutGlobalScopes()->where('holding_id', $holding->id)->where('on_market', true)->with($with)->orderBy('name')->limit(60)->get()
            : collect();

        return view('site.seller', [
            'holding' => $holding,
            'company' => $company,
            'rating' => SupplierReview::summary([$holding->id])->get($holding->id),
            'products' => $items(Product::class, ['category', 'brand']),
            'goods' => $items(Consumable::class, ['consumableCategory', 'unit']),
        ]);
    }

    public function articles(): View
    {
        return view('site.articles', ['articles' => Article::published()->for(app()->getLocale())->latest('published_at')->paginate(12)]);
    }

    /** A published article opens by its link in any interface language. */
    public function article(string $slug): View
    {
        $article = Article::published()->where('slug', $slug)->firstOrFail();

        return view('site.article', [
            'article' => $article,
            'more' => Article::published()->where('locale', $article->locale)->whereKeyNot($article->id)->latest('published_at')->take(3)->get(),
        ]);
    }

    public function contacts(): View
    {
        return view('site.contacts', ['contacts' => SiteSettings::all()]);
    }

    public function send(Request $request): RedirectResponse
    {
        // "website" is a field people don't see: whatever fills it is not a person, and gets the same answer.
        if (! $request->filled('website')) {
            $data = $request->validate([
                'name' => ['required', 'string', 'max:100'],
                'phone' => ['required', 'string', 'max:40', 'regex:/^[\d\s()+\-]{7,}$/'],
                'email' => ['nullable', 'email', 'max:190'],
                'message' => ['required', 'string', 'max:2000'],
            ]);
            ContactMessage::create($data + ['locale' => app()->getLocale()]);
        }

        return redirect()->route('site.contacts')->with('status', __('Thank you. We received your message and will contact you.'));
    }

    /** Companies guests may see as sellers: approved, not hidden, approved to sell. */
    private function sellers(): Builder
    {
        return Holding::query()->visible()->approvedFor('sells');
    }

    /** @return Collection<string, Company> by holding id, with region and city */
    private function companies(iterable $holdingIds): Collection
    {
        return Company::withoutGlobalScope('tenant')->whereIn('holding_id', collect($holdingIds)->unique()->all())
            ->with(['region', 'city'])->oldest()->get()->unique('holding_id')->keyBy('holding_id');
    }

    /** @return Collection<string, int> holding id => items shown on the Marketplace now */
    private function listed(iterable $holdingIds): Collection
    {
        $shown = $this->market->sellers()->whereIn('id', collect($holdingIds)->all())->pluck('id');
        $count = fn (string $model) => $model::withoutGlobalScopes()->where('on_market', true)->whereIn('holding_id', $shown)
            ->groupBy('holding_id')->selectRaw('holding_id, count(*) as n')->pluck('n', 'holding_id');
        [$p, $g] = [$count(Product::class), $count(Consumable::class)];

        return $shown->mapWithKeys(fn ($id) => [$id => (int) ($p[$id] ?? 0) + (int) ($g[$id] ?? 0)])->filter();
    }
}
