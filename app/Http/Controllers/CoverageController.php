<?php

namespace App\Http\Controllers;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Region;
use App\Models\ServiceCoverage;
use App\Models\ServiceProfile;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * Service center: "Service area and models": hours, regions served and the
 * equipment it repairs. Each item waits for the super admin's check.
 */
class CoverageController extends Controller
{
    public function index(Request $request): View
    {
        $holding = $request->user()->holding_id;

        return view('service.coverage', [
            'profile' => ServiceProfile::find($holding) ?? new ServiceProfile,
            'regions' => Region::with('country')->orderBy('country_id')->orderBy('ru')->get(),
            'served' => DB::table('service_regions')->where('holding_id', $holding)->pluck('region_id')->all(),
            'items' => ServiceCoverage::with(['category', 'brand'])->get()->sortByDesc(fn ($c) => $c->rank()),
            'categories' => Category::equipment()->whereNull('parent_id')->with('children')->orderBy('ru')->get(),
            'brands' => Brand::withCategories(),
        ]);
    }

    public function profile(Request $request): RedirectResponse
    {
        Gate::authorize('service.partners');
        $data = $request->validate([
            'hours' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
            'regions' => ['array'],
            'regions.*' => ['integer', 'exists:regions,id'],
        ]);
        $holding = $request->user()->holding_id;

        DB::transaction(function () use ($data, $holding) {
            ServiceProfile::updateOrCreate(['holding_id' => $holding], ['hours' => $data['hours'] ?? null, 'description' => $data['description'] ?? null]);
            DB::table('service_regions')->where('holding_id', $holding)->delete();
            DB::table('service_regions')->insert(array_map(fn ($id) => ['holding_id' => $holding, 'region_id' => $id], array_unique($data['regions'] ?? [])));
        });

        return back()->with('status', __('Saved.'));
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('service.partners');
        $data = $request->validate([
            'category_id' => ['required', 'integer', 'exists:categories,id'],
            'brand_id' => ['nullable', 'integer', 'exists:brands,id', fn ($attr, $value, $fail) => Brand::fits((int) $value, $request->integer('category_id')) || $fail(__('This brand is not offered in this category.'))],
        ]);

        $exists = ServiceCoverage::where('category_id', $data['category_id'])->where('brand_id', $data['brand_id'] ?? null)->exists();
        if ($exists) {
            return back()->withErrors(['category_id' => __('This equipment is already on your list.')]);
        }

        ServiceCoverage::create($data + ['level' => ServiceCoverage::DECLARED]);

        return back()->with('status', __('Added. Ventory will check it and set the support level.'));
    }

    public function destroy(ServiceCoverage $coverage): RedirectResponse
    {
        Gate::authorize('service.partners');
        $coverage->delete();

        return back()->with('status', __('Deleted.'));
    }
}
