<?php

namespace App\Http\Controllers;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Consumable;
use App\Models\Product;
use App\Models\SupplierReview;
use App\Models\Tender;
use App\Services\OfferService;
use App\Services\ServiceAgreements;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** The chain's side of offers: tenders (TN-000001) and comparing the answers. Rules are in OfferService. */
class TenderController extends Controller
{
    public function __construct(private OfferService $offers) {}

    public function index(Request $request): View
    {
        $this->buyer($request);
        $filters = $request->validate(['status' => ['nullable', Rule::in(Tender::STATUSES)]]);

        return view('tenders.index', [
            'filters' => $filters,
            'requests' => Tender::withCount(['offers', 'offers as answered_count' => fn ($q) => $q->where('status', '!=', 'requested')])
                ->when($filters['status'] ?? null, fn ($q, $s) => $q->where('status', $s))->latest('number')->paginate(50)->withQueryString(),
        ]);
    }

    public function create(Request $request): View
    {
        $this->buyer($request);

        return $this->form($request, null);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->buyer($request);

        return $this->save($request, null);
    }

    public function edit(Request $request, Tender $tender): View|RedirectResponse
    {
        $this->buyer($request);

        return $tender->status === Tender::DRAFT ? $this->form($request, $tender)
            : redirect()->route('tenders.show', $tender)->with('error', __('This request was already sent.'));
    }

    public function update(Request $request, Tender $tender): RedirectResponse
    {
        $this->buyer($request);

        return $this->save($request, $tender);
    }

    /** The request and, once sent, the comparison of the offers: one column per supplier. */
    public function show(Request $request, Tender $tender): View
    {
        $this->buyer($request);

        return view('tenders.show', [
            'pr' => $tender,
            'offers' => $offers = $tender->offers()->orderBy('created_at')->get(),
            'ratings' => SupplierReview::summary($offers->pluck('holding_id')),
            'suppliers' => $this->offers->suppliers($request->user()),
            'categories' => Category::whereIn('id', [...array_column($tender->lines, 'category_id'), ...array_column($tender->goods, 'consumable_category_id')])->get()->keyBy('id'),
            'brands' => Brand::whereIn('id', array_filter(array_column($tender->lines, 'brand_id')))->pluck('name', 'id'),
        ]);
    }

    public function send(Request $request, Tender $tender): RedirectResponse
    {
        $this->buyer($request);
        $this->offers->sendRequest($tender, $request->user());

        return redirect()->route('tenders.show', $tender)->with('status', __('Sent to the suppliers.'));
    }

    public function accept(Request $request, Tender $tender): RedirectResponse
    {
        $this->buyer($request);
        $data = $request->validate(['pick' => ['nullable', 'array'], 'pick.*' => ['nullable', 'string', 'max:26'], 'versions' => ['nullable', 'array'], 'versions.*' => ['integer']]);
        $this->offers->accept($tender, $data['pick'] ?? [], $data['versions'] ?? [], $request->user());

        return redirect()->route('tenders.show', $tender)->with('status', __('Accepted. The suppliers will send the sales.'));
    }

    public function close(Request $request, Tender $tender): RedirectResponse
    {
        $this->buyer($request);
        $this->offers->close($tender, $request->user());

        return redirect()->route('tenders.show', $tender)->with('status', __('The request is closed.'));
    }

    public function destroy(Request $request, Tender $tender): RedirectResponse
    {
        $this->buyer($request);
        $this->offers->deleteRequest($tender, $request->user());

        return redirect()->route('tenders.index')->with('status', __('Draft deleted.'));
    }

    private function save(Request $request, ?Tender $pr): RedirectResponse
    {
        $data = $request->validate([
            'reply_by' => ['nullable', 'date', 'after_or_equal:today'],
            'comment' => ['nullable', 'string', 'max:5000'],
            'services' => ['nullable', 'array', 'max:500'],
            'services.*' => ['string', 'max:60'],
            'service_from' => ['nullable', 'date'],
            'service_to' => ['nullable', 'date', 'after_or_equal:service_from'],
            'suppliers' => ['nullable', 'array'],
            'suppliers.*' => ['string', 'max:26'],
            'lines' => ['nullable', 'array', 'max:200'],
            'lines.*.name' => ['nullable', 'string', 'max:255'],
            'lines.*.category_id' => ['required_with:lines.*.name', 'nullable', 'integer', Rule::exists('categories', 'id')->whereNull('consumable_type')],
            'lines.*.brand_id' => ['nullable', 'integer', 'exists:brands,id'],
            'lines.*.quantity' => ['nullable', 'integer', 'min:1', 'max:1000'],
            'goods' => ['nullable', 'array', 'max:200'],
            'goods.*.name' => ['nullable', 'string', 'max:255'],
            'goods.*.consumable_category_id' => ['required_with:goods.*.name', 'nullable', 'integer', Rule::exists('categories', 'id')->whereNotNull('consumable_type')],
            'goods.*.quantity' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
            'save' => ['nullable', 'in:draft,send'],
        ]);
        $user = $request->user();
        if (($data['save'] ?? 'draft') === 'draft') {
            return redirect()->route('tenders.show', $this->offers->saveRequest($pr, $data, $user))->with('status', __('Draft saved.'));
        }
        $pr = DB::transaction(fn () => $this->offers->sendRequest($this->offers->saveRequest($pr, $data, $user), $user));

        return redirect()->route('tenders.show', $pr)->with('status', __('Sent to the suppliers.'));
    }

    private function form(Request $request, ?Tender $pr): View
    {
        return view('tenders.form', [
            'pr' => $pr,
            'suppliers' => $this->offers->suppliers($request->user()),
            'categories' => Category::equipment()->with('parent')->get()->sortBy(fn ($c) => ($c->parent?->label() ?? $c->label()).'|'.($c->parent ? $c->label() : '')),
            'consumableCategories' => Category::consumableTree(),
            'brands' => Brand::orderBy('name')->pluck('name', 'id'),
            'models' => Product::where('type', 'equipment')->orderBy('name')->get(['id', 'name', 'category_id', 'brand_id']),
            'items' => Consumable::orderBy('name')->get(['id', 'name', 'consumable_category_id']),
            'options' => app(ServiceAgreements::class)->options($request->user()->holding_id),
            // "Create tender" on the Model catalog or Consumables: the ticked items as the first rows.
            'picked' => $pr ? null : [
                'lines' => Product::whereKey((array) $request->query('products', []))->orderBy('name')->get()
                    ->map(fn ($p) => ['name' => $p->name, 'category_id' => $p->category_id, 'brand_id' => $p->brand_id, 'quantity' => 1])->all(),
                'goods' => Consumable::whereKey((array) $request->query('consumables', []))->orderBy('name')->get()
                    ->map(fn ($c) => ['name' => $c->name, 'consumable_category_id' => $c->consumable_category_id, 'quantity' => ''])->all(),
            ],
        ]);
    }

    private function buyer(Request $request): void
    {
        abort_unless((bool) $request->user()->holding?->keepsStock(), 403);
    }
}
