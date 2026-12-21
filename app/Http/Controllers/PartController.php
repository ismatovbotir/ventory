<?php

namespace App\Http\Controllers;

use App\Models\Asset;
use App\Models\MaintenanceReport;
use App\Models\PartReplacement;
use App\Models\Product;
use App\Models\Warehouse;
use App\Services\SparePartService;
use App\Support\Visibility;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Spare part replacements: the list (search, total cost, warranty ending) and recording one on a device. */
class PartController extends Controller
{
    public function __construct(private SparePartService $parts) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        $filters = $request->validate(['q' => ['nullable', 'string', 'max:100'], 'warranty' => ['nullable', 'boolean']]);
        $query = PartReplacement::query()
            ->whereHas('asset', fn ($q) => $q->visibleTo($user))
            ->when($filters['q'] ?? null, fn ($q, $term) => $q->where(fn ($w) => $w->where('part_name', 'like', "%{$term}%")
                ->orWhere('part_number', 'like', "%{$term}%")->orWhere('new_serial', 'like', '%'.strtoupper($term).'%')
                ->orWhere('old_serial', 'like', '%'.strtoupper($term).'%')
                ->orWhereHas('asset', fn ($a) => $a->identifiedBy($term))))
            ->when($filters['warranty'] ?? false, fn ($q) => $q->whereBetween('warranty_until', [today(), today()->addDays(30)]));

        return view('parts.index', [
            'filters' => $filters,
            'total' => (clone $query)->sum('cost'),
            'ending' => PartReplacement::whereHas('asset', fn ($q) => $q->visibleTo($user))->whereBetween('warranty_until', [today(), today()->addDays(30)])->count(),
            'rows' => $query->with(['asset.product', 'performer', 'user'])->latest('replaced_at')->latest('created_at')->paginate(50)->withQueryString(),
        ]);
    }

    public function create(Request $request, Asset $asset): View
    {
        Gate::authorize('parts.replace');
        abort_unless(Asset::visibleTo($request->user())->whereKey($asset->id)->exists(), 404);
        $asset->load('product');
        abort_if($asset->product->isPart(), 404);

        return view('parts.create', [
            'asset' => $asset,
            'items' => Product::where('type', Product::PART)->whereIn('category_id', Product::fittingCategories($asset->product))->orderBy('name')->get(),
            'units' => $this->parts->available($asset, Visibility::warehouseIds($request->user())),
            'installed' => $asset->fittedParts()->with('product')->get(),
            'warehouses' => Warehouse::visibleTo($request->user())->orderBy('name')->get(['id', 'name']),
            'report' => $request->query('report') ? MaintenanceReport::where('asset_id', $asset->id)->find($request->query('report')) : null,
        ]);
    }

    public function store(Request $request, Asset $asset): RedirectResponse
    {
        Gate::authorize('parts.replace');
        abort_unless(Asset::visibleTo($request->user())->whereKey($asset->id)->exists(), 404);
        $holding = $request->user()->holding_id;
        $data = $request->validate([
            'part_id' => ['nullable', 'string', Rule::exists('products', 'id')->where('holding_id', $holding)->where('type', Product::PART)],
            'part_name' => ['nullable', 'string', 'max:255'],
            'part_number' => ['nullable', 'string', 'max:100'],
            'new_part_id' => ['nullable', 'string'],
            'new_serial' => ['nullable', 'string', 'max:100'],
            'old_serial' => ['nullable', 'string', 'max:100'],
            'removed' => ['nullable', 'in:faulty,scrapped'],
            'old_warehouse_id' => ['nullable', 'string', Rule::exists('locations', 'id')->where('type', 'warehouse')->where('holding_id', $holding)],
            'reason' => ['required', Rule::in(PartReplacement::REASONS)],
            'cost' => ['nullable', 'numeric', 'min:0', 'max:9999999999'],
            'warranty_months' => ['nullable', 'integer', 'min:0', 'max:240'],
            'replaced_at' => ['required', 'date', 'before_or_equal:today'],
            'maintenance_report_id' => ['nullable', 'string', Rule::exists('maintenance_reports', 'id')->where('asset_id', $asset->id)],
        ]);

        $this->parts->replace($asset, $data, $request->user());

        return redirect()->route('stock.show', $asset)->with('status', __('Replacement saved.'));
    }
}
