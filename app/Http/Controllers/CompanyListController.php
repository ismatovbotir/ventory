<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\Holding;
use App\Models\Region;
use App\Models\ServiceLink;
use App\Models\SupplierReview;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Companies on Ventory, for each other: name, types, region and contacts, nothing else. A company hides itself on its profile.
 * Retail chains never see each other (Holding::seenBy).
 * Here a company connects to a supplier (one connection: repairs, maintenance agreements and sale documents).
 */
class CompanyListController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'type' => ['nullable', Rule::in(array_keys(config('ventory.company_types')))],
            'region' => ['nullable', 'integer'],
            'q' => ['nullable', 'string', 'max:100'],
        ]);
        $holding = $request->user()->holding;
        $me = $holding->id;
        $links = ServiceLink::where('holding_id', $me)->whereNotNull('center_holding_id')->pluck('status', 'center_holding_id');
        $partners = $links->filter(fn ($s) => in_array($s, [ServiceLink::PENDING, ServiceLink::ACTIVE], true))->keys();

        return view('companies.index', [
            'filters' => $filters,
            'companies' => Company::withoutGlobalScope('tenant')->select('companies.*')->with(['region', 'city'])
                ->join('holdings', 'holdings.id', '=', 'companies.holding_id')
                // A connected supplier stays here when it hides itself.
                ->whereIn('holdings.id', Holding::where(fn ($q) => $q->where(fn ($v) => $v->seenBy($holding))->orWhereIn('id', $partners))
                    ->when($filters['type'] ?? null, fn ($q, $t) => $q->ofType($t))->select('id'))
                ->when($filters['region'] ?? null, fn ($q, $r) => $q->where('companies.region_id', $r))
                ->when($filters['q'] ?? null, fn ($q, $s) => $q->where('companies.name', 'like', '%'.addcslashes($s, '%_\\').'%'))
                ->orderBy('companies.name')->paginate(50)->withQueryString(),
            'holdings' => fn (array $ids) => Holding::whereKey($ids)->get()->keyBy('id'),
            'links' => $links,
            'ratings' => SupplierReview::summary(Holding::where(fn ($q) => $q->seenBy($holding))->orWhereIn('id', $partners)->pluck('id')),
            'types' => array_values(array_diff(array_keys(config('ventory.company_types')), $holding->hasType('retail') ? ['retail'] : [])),
            'regions' => Region::orderBy('ru')->get(),
        ]);
    }
}
