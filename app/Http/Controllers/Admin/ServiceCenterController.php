<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\Holding;
use App\Models\ServiceCoverage;
use App\Models\ServiceProfile;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Super admin: service centers and what they repair. Each declared item is
 * checked and given a support level; chains see only checked items, ranked.
 */
class ServiceCenterController extends Controller
{
    public function index(Request $request): View
    {
        $onlyWaiting = $request->boolean('waiting');
        $centers = Holding::orderBy('name')->get(); // one kind of company: every company may serve others
        $coverage = ServiceCoverage::with(['category', 'brand'])->whereIn('holding_id', $centers->pluck('id'))
            ->when($onlyWaiting, fn ($q) => $q->where('level', ServiceCoverage::DECLARED))->get()->groupBy('holding_id');

        return view('admin.centers.index', [
            'centers' => $onlyWaiting ? $centers->filter(fn ($c) => $coverage->has($c->id)) : $centers,
            'coverage' => $coverage,
            'companies' => Company::whereIn('holding_id', $centers->pluck('id'))->get()->keyBy('holding_id'),
            'profiles' => ServiceProfile::whereIn('holding_id', $centers->pluck('id'))->get()->keyBy('holding_id'),
            'regions' => DB::table('service_regions')->join('regions', 'regions.id', '=', 'service_regions.region_id')
                ->whereIn('holding_id', $centers->pluck('id'))->get(['holding_id', 'regions.ru', 'regions.uz', 'regions.en'])->groupBy('holding_id'),
            'waiting' => ServiceCoverage::where('level', ServiceCoverage::DECLARED)->count(),
            'onlyWaiting' => $onlyWaiting,
        ]);
    }

    public function level(Request $request, ServiceCoverage $coverage): RedirectResponse
    {
        $data = $request->validate([
            'level' => ['required', Rule::in(array_keys(ServiceCoverage::RANK))],
            'note' => ['nullable', 'string', 'max:1000'],
        ]);

        $coverage->update($data + ['checked_by' => $request->user()->id, 'checked_at' => now()]);

        return back()->with('status', __('Saved.'));
    }
}
