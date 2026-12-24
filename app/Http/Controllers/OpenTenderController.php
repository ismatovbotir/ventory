<?php

namespace App\Http\Controllers;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Company;
use App\Services\OfferService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Open tenders on the public site (/open-tenders): anyone may read what a chain needs; the chain's name
 * stays hidden (only its region shows). To answer, a company signs up as a supplier and is approved.
 */
class OpenTenderController extends Controller
{
    public function __construct(private OfferService $offers) {}

    public function index(): View
    {
        $tenders = $this->offers->published()->latest('sent_at')->paginate(30);

        return view('open-tenders.index', ['tenders' => $tenders, 'regions' => $this->regions($tenders->pluck('holding_id')->all())]);
    }

    public function show(Request $request, string $tender): View
    {
        $tender = $this->offers->published()->findOrFail($tender);
        $user = $request->user();
        $lines = [...array_column($tender->lines ?? [], 'category_id'), ...array_column($tender->goods ?? [], 'consumable_category_id')];

        return view('open-tenders.show', [
            'tender' => $tender,
            'region' => $this->regions([$tender->holding_id])[$tender->holding_id] ?? null,
            'categories' => Category::whereIn('id', $lines)->get()->keyBy('id'),
            'brands' => Brand::whereIn('id', array_filter(array_column($tender->lines ?? [], 'brand_id')))->pluck('name', 'id'),
            // guest | supplier (may answer) | pending (supplier not approved yet) | other (a chain, or no right)
            'who' => match (true) {
                ! $user => 'guest',
                $user->holding && ! $user->holding->isActive() => 'pending',
                $user->holding && ! $user->holding->sells() => 'not_seller',
                $user->can('offers.manage') && $user->holding_id !== $tender->holding_id => 'supplier',
                default => 'other',
            },
        ]);
    }

    /** A signed-in supplier answers: its offer is made and opened. */
    public function answer(Request $request, string $tender): RedirectResponse
    {
        return redirect()->route('offers.show', $this->offers->join($tender, $request->user()));
    }

    private function regions(array $holdings): array
    {
        return Company::withoutGlobalScope('tenant')->with('region')->whereIn('holding_id', $holdings)->oldest()->get()
            ->unique('holding_id')->mapWithKeys(fn (Company $c) => [$c->holding_id => $c->region?->label()])->all();
    }
}
