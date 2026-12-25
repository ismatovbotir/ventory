<?php

namespace App\Http\Controllers;

use App\Models\Asset;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Services\Marketplace;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** "Model catalog": the company's equipment models, with unit counts per status. */
class CatalogController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'category' => ['nullable', 'integer'],
            'brand' => ['nullable', 'integer'],
            'type' => ['nullable', Rule::in([Product::EQUIPMENT, Product::PART])],
        ]);

        // A supplier's models are products it sells: no devices to count.
        $counts = ! $request->user()->holding->keepsStock() ? collect() : Asset::visibleTo($request->user())
            ->selectRaw('product_id, status, count(*) as total')
            ->groupBy('product_id', 'status')
            ->get()
            ->groupBy('product_id')
            ->map(fn ($rows) => $rows->pluck('total', 'status'));

        // A main category includes its subcategories.
        $categoryIds = filled($filters['category'] ?? null)
            ? Category::where('id', $filters['category'])->orWhere('parent_id', $filters['category'])->pluck('id') : null;
        $products = Product::with(['category.parent', 'brand'])
            ->when($filters['type'] ?? null, fn ($q, $type) => $q->where('type', $type))
            ->when($filters['q'] ?? null, fn ($q, $term) => $q->whereAny(['name', 'part_number', ...Product::CODES], 'like', "%{$term}%"))
            ->when($categoryIds, fn ($q) => $q->whereIn('category_id', $categoryIds))
            ->when($filters['brand'] ?? null, fn ($q, $brand) => $q->where('brand_id', $brand))
            ->orderBy('name')
            ->get();

        return view('catalog.index', [
            'products' => $products,
            'filters' => $filters,
            'counts' => $counts,
            'editing' => $request->query('edit') ? Product::findOrFail($request->query('edit')) : null,
            'categories' => Category::equipment()->whereNull('parent_id')->with('children')->orderBy('ru')->get(),
            'brands' => Brand::orderBy('name')->get(),
            'pickBrands' => Brand::withCategories(),
        ]);
    }

    /** The model's devices, for the window opened from its line: the same ones as in its total. */
    public function devices(Request $request, Product $product): View
    {
        $devices = Asset::visibleTo($request->user())->where('product_id', $product->id)
            ->whereNotIn('status', [Asset::WRITTEN_OFF, Asset::RETURNED]);

        return view('catalog.devices', [
            'product' => $product,
            'total' => (clone $devices)->count(),
            'devices' => $devices->with(['warehouse', 'branch', 'area', 'spot', 'parent', 'responsible'])
                ->orderBy('serial')->orderBy('id')->limit(100)->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('catalog.manage');
        $product = Product::create($this->validated($request) + ['user_id' => $request->user()->id]);
        $this->market($request, $product->on_market);

        return redirect()->route('catalog.index')->with('status', __('Model added: :name', ['name' => $product->name]));
    }

    public function update(Request $request, Product $product): RedirectResponse
    {
        Gate::authorize('catalog.manage');
        $product->update($this->validated($request, $product));
        $this->market($request, $product->on_market);

        return redirect()->route('catalog.index')->with('status', __('Saved.'));
    }

    public function destroy(Product $product): RedirectResponse
    {
        Gate::authorize('catalog.manage');

        if ($product->assets()->exists()) {
            return back()->with('error', __('This model has units and cannot be deleted.'));
        }

        $product->delete();

        return redirect()->route('catalog.index')->with('status', __('Deleted.'));
    }

    /** The first item shown on the Marketplace starts the company's free period. */
    private function market(Request $request, ?bool $listed): void
    {
        if ($listed && $request->user()->holding->sells()) {
            app(Marketplace::class)->listed($request->user()->holding);
        }
    }

    private function validated(Request $request, ?Product $product = null): array
    {
        $data = $request->validate([
            // A model with devices can't change type (devices vs. spare part units).
            'type' => ['nullable', Rule::in([Product::EQUIPMENT, Product::PART]), function ($attr, $value, $fail) use ($product) {
                if ($product && $value !== $product->type && $product->assets()->exists()) {
                    $fail(__('The type cannot change after units were received.'));
                }
            }],
            'price' => ['nullable', 'numeric', 'min:0', 'max:9999999999'],
            'warranty_months' => ['nullable', 'integer', 'min:0', 'max:240'],
            'min_stock' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'resets_counter' => ['nullable', 'boolean'],
            'on_market' => ['nullable', 'boolean'],
            // Empty = the category's rate.
            'depreciation_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'name' => ['required', 'string', 'max:255', Rule::unique('products')->where('holding_id', $request->user()->holding_id)->ignore($product?->id)],
            'category_id' => ['required', 'integer', Rule::exists('categories', 'id')->whereNull('consumable_type')],
            // Only a brand the super admin ticked for the category; a model keeps the brand it already has.
            'brand_id' => ['nullable', 'integer', 'exists:brands,id', function ($attr, $value, $fail) use ($request, $product) {
                if ((int) $value !== (int) $product?->brand_id && ! Brand::fits((int) $value, $request->integer('category_id'))) {
                    $fail(__('This brand is not offered in this category.'));
                }
            }],
            'part_number' => ['nullable', 'string', 'max:100'],
            'gtin' => ['nullable', 'regex:/^\d{8,14}$/'],
            // Technical parameters: only suppliers describe what they sell.
            'description' => Product::mayClassify($request->user()) ? ['nullable', 'string', 'max:5000'] : ['exclude'],
        ] + Product::codeRules($request->user(), $product));
        $data += ['type' => $product?->type ?? Product::EQUIPMENT, 'resets_counter' => false];
        $data['on_market'] = (bool) ($data['on_market'] ?? false);
        if (! $request->user()->holding->sells()) {
            unset($data['on_market']); // only an approved seller lists items (Company profile → We sell)
        }

        // Part fields are kept only for spare parts.
        return $data['type'] === Product::PART ? $data
            : array_merge($data, ['price' => null, 'warranty_months' => null, 'min_stock' => null, 'resets_counter' => false]);
    }

    /** Depreciation rate of each category the form offers, for the hint under the field: [id => %]. */
    public static function rates(): array
    {
        $all = Category::equipment()->get(['id', 'parent_id', 'rate'])->keyBy('id');

        return $all->map(fn ($c) => $c->rate ?? $all[$c->parent_id]?->rate ?? null)->filter(fn ($r) => $r !== null)->all();
    }
}
