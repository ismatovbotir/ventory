<?php

namespace App\Http\Controllers;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Consumable;
use App\Models\Offer;
use App\Models\Product;
use App\Services\OfferService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** The supplier's side of offers: requests from its clients and its answers. Rules are in OfferService. */
class OfferController extends Controller
{
    public function __construct(private OfferService $offers) {}

    public function index(Request $request): View
    {
        if (! $request->user()->holding?->sells()) {
            return view('company.ask', ['kind' => 'sells', 'title' => __('Offers')]);
        }
        $filters = $request->validate(['status' => ['nullable', Rule::in(Offer::STATUSES)]]);

        return view('offers.index', [
            'filters' => $filters,
            'open' => $this->offers->openTenders($request->user()),
            'offers' => Offer::where('holding_id', $request->user()->holding_id)->when($filters['status'] ?? null, fn ($q, $s) => $q->where('status', $s))
                ->latest('number')->paginate(50)->withQueryString(),
        ]);
    }

    public function show(Request $request, string $offer): View
    {
        $offer = $this->find($request, $offer);
        $request_ = $offer->request;

        return view('offers.show', [
            'offer' => $offer,
            'categories' => Category::whereIn('id', [...array_column($request_['lines'], 'category_id'), ...array_column($request_['goods'], 'consumable_category_id')])->get()->keyBy('id'),
            'brands' => Brand::whereIn('id', array_filter(array_column($request_['lines'], 'brand_id')))->pluck('name', 'id'),
            'products' => Product::with('category', 'brand')->where('type', 'equipment')->orderBy('name')->get(),
            'goods' => Consumable::with('consumableCategory', 'unit')->orderBy('name')->get(),
        ]);
    }

    public function update(Request $request, string $offer): RedirectResponse
    {
        $offer = $this->find($request, $offer);
        $data = $request->validate([
            'delivery_days' => ['nullable', 'integer', 'min:0', 'max:365'],
            'valid_until' => ['nullable', 'date', 'after_or_equal:today'],
            'comment' => ['nullable', 'string', 'max:1000'],
            'lines' => ['nullable', 'array'],
            'lines.*.product_id' => ['nullable', 'string', 'max:26'],
            'lines.*.price_all' => ['nullable', 'numeric', 'min:0', 'max:9999999999999'],
            'lines.*.price_part' => ['nullable', 'numeric', 'min:0', 'max:9999999999999'],
            'lines.*.substitute' => ['nullable', 'boolean'],
            'goods' => ['nullable', 'array'],
            'goods.*.consumable_id' => ['nullable', 'string', 'max:26'],
            'goods.*.price_all' => ['nullable', 'numeric', 'min:0', 'max:9999999999999'],
            'goods.*.price_part' => ['nullable', 'numeric', 'min:0', 'max:9999999999999'],
            'services' => ['nullable', 'array'],
            'services.*.price_all' => ['nullable', 'numeric', 'min:0', 'max:9999999999999'],
            'services.*.price_part' => ['nullable', 'numeric', 'min:0', 'max:9999999999999'],
            'save' => ['nullable', 'in:draft,send'],
        ]);
        $send = ($data['save'] ?? 'send') === 'send';
        $this->offers->saveOffer($offer, $data, $send, $request->user());

        return redirect()->route('offers.show', $offer)->with('status', $send ? __('Offer sent to :name.', ['name' => $offer->buyerName()]) : __('Draft saved.'));
    }

    public function decline(Request $request, string $offer): RedirectResponse
    {
        $offer = $this->offers->decline($this->find($request, $offer), $request->user());

        return redirect()->route('offers.show', $offer)->with('status', __('Declined.'));
    }

    public function sale(Request $request, string $offer): RedirectResponse
    {
        abort_unless($request->user()->can('sales.manage'), 403);
        $sale = $this->offers->makeSale($this->find($request, $offer), $request->user());

        return redirect()->route('sales.edit', $sale)->with('status', __('Sale made from the offer. Enter the serial numbers and send it.'));
    }

    private function find(Request $request, string $id): Offer
    {
        $this->supplier($request);

        return Offer::where('holding_id', $request->user()->holding_id)->findOrFail($id);
    }

    private function supplier(Request $request): void
    {
        abort_unless((bool) $request->user()->holding?->sells(), 403);
    }
}
