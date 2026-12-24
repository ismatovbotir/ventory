<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Company;
use App\Models\Consumable;
use App\Models\Product;
use App\Models\Region;
use App\Models\SupplierReview;
use App\Services\Marketplace;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Marketplace (Partners → Marketplace): other companies' listed models and consumables, by category. */
class MarketController extends Controller
{
    public function __construct(private Marketplace $market) {}

    public function index(Request $request): View
    {
        $filters = $request->validate([
            'kind' => ['nullable', Rule::in(['p', 'g'])],
            'category' => ['nullable', 'integer'],
            'region' => ['nullable', 'integer'],
            'q' => ['nullable', 'string', 'max:100'],
        ]) + ['kind' => 'p'];
        $user = $request->user();
        $holding = $user->holding;
        $items = $this->market->items($user, $filters);
        $sellers = $items->pluck('holding_id')->unique()->values();

        return view('market.index', [
            'filters' => $filters,
            'items' => $items,
            'counts' => $this->market->counts($user, ['category' => null] + $filters),
            'tree' => $filters['kind'] === 'g' ? Category::consumableTree()
                : Category::equipment()->whereNull('parent_id')->with(['children' => fn ($q) => $q->orderBy('ru')])->orderBy('id')->get(),
            'companies' => Company::withoutGlobalScope('tenant')->whereIn('holding_id', $sellers)->with(['region', 'city'])->oldest()->get()->unique('holding_id')->keyBy('holding_id'),
            'ratings' => SupplierReview::summary($sellers),
            'regions' => Region::orderBy('ru')->get(),
            // This company's own listing: items ticked and how long they are shown.
            'mine' => [
                'items' => Product::where('on_market', true)->count() + Consumable::where('on_market', true)->count(),
                'until' => Marketplace::until($holding),
                'free' => Marketplace::freeUntil($holding),
                'active' => Marketplace::active($holding),
            ],
        ]);
    }
}
