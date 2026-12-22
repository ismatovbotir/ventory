<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\Holding;
use App\Models\Region;
use App\Models\SellerLink;
use App\Models\ServiceLink;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Companies on Ventory, for each other: name, types, region and contacts, nothing else. A company hides itself on its profile.
 * Here a client chooses its sellers (only they can send it sale documents) and asks a service center for service.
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
        $me = $request->user()->holding_id;
        $sellers = SellerLink::where('holding_id', $me)->pluck('seller_holding_id');

        return view('companies.index', [
            'filters' => $filters,
            'companies' => Company::withoutGlobalScope('tenant')->select('companies.*')->with(['region', 'city'])
                ->join('holdings', 'holdings.id', '=', 'companies.holding_id')
                // A chosen seller stays here when it hides itself, so it can still be removed.
                ->whereIn('holdings.id', Holding::where(fn ($q) => $q->where(fn ($v) => $v->visible())->orWhereIn('id', $sellers))->whereKeyNot($me)
                    ->when($filters['type'] ?? null, fn ($q, $t) => $q->ofType($t))->select('id'))
                ->when($filters['region'] ?? null, fn ($q, $r) => $q->where('companies.region_id', $r))
                ->when($filters['q'] ?? null, fn ($q, $s) => $q->where('companies.name', 'like', '%'.addcslashes($s, '%_\\').'%'))
                ->orderBy('companies.name')->paginate(50)->withQueryString(),
            'holdings' => fn (array $ids) => Holding::whereKey($ids)->get()->keyBy('id'),
            'sellers' => $sellers,
            'links' => ServiceLink::where('holding_id', $me)->whereNotNull('center_holding_id')->pluck('status', 'center_holding_id'),
            'regions' => Region::orderBy('ru')->get(),
        ]);
    }

    public function addSeller(Request $request, Holding $seller): RedirectResponse
    {
        Gate::authorize('service.partners');
        $user = $request->user();
        abort_unless($user->holding->hasType('retail') || $user->holding->hasType('service'), 403);
        abort_unless($seller->isActive() && ! $seller->hidden && $seller->hasType('seller') && $seller->id !== $user->holding_id, 404);
        SellerLink::firstOrCreate(['holding_id' => $user->holding_id, 'seller_holding_id' => $seller->id], ['user_id' => $user->id]);

        return back()->with('status', __(':name can now send you sale documents.', ['name' => $seller->name]));
    }

    public function removeSeller(Request $request, Holding $seller): RedirectResponse
    {
        Gate::authorize('service.partners');
        SellerLink::where('holding_id', $request->user()->holding_id)->where('seller_holding_id', $seller->id)->delete();

        return back()->with('status', __(':name can no longer send you sale documents.', ['name' => $seller->name]));
    }
}
