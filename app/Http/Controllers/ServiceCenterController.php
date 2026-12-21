<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Holding;
use App\Models\Product;
use App\Models\Region;
use App\Models\ServiceLink;
use App\Services\ServiceRequestService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * Chain: "Service centers". Find centers by region and equipment (ranked by
 * the support level the super admin gave), connect, add outside centers,
 * allow maintenance tests at chosen branches.
 */
class ServiceCenterController extends Controller
{
    public function __construct(private ServiceRequestService $service) {}

    public function index(Request $request): View
    {
        $filters = $request->validate([
            'region' => ['nullable', 'integer'],
            'product' => ['nullable', 'string'],
            'category' => ['nullable', 'integer'],
            'brand' => ['nullable', 'integer'],
        ]);

        // A model of the chain's catalog stands for its category and brand.
        $product = isset($filters['product']) ? Product::find($filters['product']) : null;
        $category = $product?->category_id ?? ($filters['category'] ?? null);
        $brand = $product?->brand_id ?? ($filters['brand'] ?? null);

        $links = ServiceLink::where('holding_id', $request->user()->holding_id)->with(['center', 'branches'])
            ->whereIn('status', [ServiceLink::PENDING, ServiceLink::ACTIVE])->latest()->get();

        return view('service.centers', [
            'filters' => $filters,
            'results' => $this->service->findCenters($filters['region'] ?? null, $category, $brand),
            'links' => $links,
            'linked' => $links->pluck('status', 'center_holding_id'),
            'regions' => Region::orderBy('ru')->get(),
            'products' => Product::orderBy('name')->get(['id', 'name']),
            'categories' => Category::whereNull('parent_id')->with('children')->orderBy('ru')->get(),
            'brands' => Brand::orderBy('name')->get(),
            'branches' => Branch::orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function connect(Request $request, Holding $center): RedirectResponse
    {
        Gate::authorize('service.partners');
        $data = $request->validate(['maintenance' => ['nullable', 'boolean'], 'branches' => ['array'], 'branches.*' => ['string']]);
        $this->service->requestLink($center, $request->user(), (bool) ($data['maintenance'] ?? false), $data['branches'] ?? []);

        return back()->with('status', __('Request sent to :name. It works once the service center accepts.', ['name' => $center->name]));
    }

    public function outside(Request $request): RedirectResponse
    {
        Gate::authorize('service.partners');
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:50'],
            'address' => ['nullable', 'string', 'max:500'],
        ]);
        $this->service->addOutside($data, $request->user());

        return back()->with('status', __('Saved: :name', ['name' => $data['name']]));
    }

    public function maintenance(Request $request, ServiceLink $link): RedirectResponse
    {
        Gate::authorize('service.partners');
        $data = $request->validate(['maintenance' => ['nullable', 'boolean'], 'branches' => ['array'], 'branches.*' => ['string']]);
        $this->service->setMaintenance($link, (bool) ($data['maintenance'] ?? false), $data['branches'] ?? [], $request->user());

        return back()->with('status', __('Saved.'));
    }

    public function parts(Request $request, ServiceLink $link): RedirectResponse
    {
        Gate::authorize('service.partners');
        $this->service->setParts($link, $request->boolean('parts'), $request->user());

        return back()->with('status', __('Saved.'));
    }

    public function end(Request $request, ServiceLink $link): RedirectResponse
    {
        Gate::authorize('service.partners');
        $this->service->endLink($link, $request->user());

        return back()->with('status', __('Disconnected: :name', ['name' => $link->centerName()]));
    }
}
