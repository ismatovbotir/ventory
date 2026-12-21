<?php

namespace App\Http\Controllers;

use App\Models\Consumable;
use App\Models\Product;
use App\Models\Sale;
use App\Services\SaleService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** The seller's side of sales (SL-000001). The client's side is PurchaseController; the rules are in SaleService. */
class SaleController extends Controller
{
    public function __construct(private SaleService $sales) {}

    public function index(Request $request): View
    {
        $this->seller($request);
        $filters = $request->validate(['status' => ['nullable', Rule::in(Sale::STATUSES)]]);

        return view('sales.index', [
            'filters' => $filters, 'buying' => false,
            'sales' => Sale::soldBy($request->user())->with('buyer')->when($filters['status'] ?? null, fn ($q, $s) => $q->where('status', $s))
                ->latest('number')->paginate(50)->withQueryString(),
        ]);
    }

    public function create(Request $request): View
    {
        $this->seller($request);

        return $this->form(null);
    }

    public function edit(Request $request, string $sale): View|RedirectResponse
    {
        $sale = $this->find($request, $sale);

        return $sale->isEditable() ? $this->form($sale)
            : redirect()->route('sales.show', $sale)->with('error', __('This sale was sent to the client. Take it back to change it.'));
    }

    public function store(Request $request): RedirectResponse
    {
        $this->seller($request);

        return $this->save($request, null);
    }

    public function update(Request $request, string $sale): RedirectResponse
    {
        return $this->save($request, $this->find($request, $sale));
    }

    public function show(Request $request, string $sale): View
    {
        $sale = $this->find($request, $sale);

        return view('sales.show', ['sale' => $sale, 'items' => $this->sales->items($sale)]);
    }

    /** The company behind an INN, for the form. Exact INN only and throttled, so the client list can't be browsed. */
    public function client(Request $request): JsonResponse
    {
        $this->seller($request);
        $inn = $request->validate(['inn' => ['required', 'string', 'max:14']])['inn'];

        return response()->json(['clients' => $this->sales->clients($inn, $request->user())]);
    }

    public function send(Request $request, string $sale): RedirectResponse
    {
        $sale = $this->sales->send($this->find($request, $sale), $request->user());

        return redirect()->route('sales.show', $sale)->with('status', __('Sent to :name.', ['name' => $sale->buyerName()]));
    }

    public function withdraw(Request $request, string $sale): RedirectResponse
    {
        $sale = $this->sales->withdraw($this->find($request, $sale), $request->user());

        return redirect()->route('sales.show', $sale)->with('status', __('The sale is a draft again. The client no longer sees it.'));
    }

    public function destroy(Request $request, string $sale): RedirectResponse
    {
        $this->sales->delete($this->find($request, $sale), $request->user());

        return redirect()->route('sales.index')->with('status', __('Draft deleted.'));
    }

    private function save(Request $request, ?Sale $sale): RedirectResponse
    {
        $holding = $request->user()->holding_id;
        $data = $request->validate([
            'buyer_inn' => ['nullable', 'regex:/^(\d{9}|\d{14})$/'],
            'buyer_id' => ['nullable', 'string', 'max:26'],
            'date' => ['required', 'date', 'before_or_equal:today'],
            'invoice_number' => ['nullable', 'string', 'max:255'],
            'warranty_until' => ['nullable', 'date'],
            'comment' => ['nullable', 'string', 'max:1000'],
            'lines' => ['nullable', 'array', 'max:1000'],
            'lines.*.product_id' => ['required', 'string', Rule::exists('products', 'id')->where('holding_id', $holding)],
            'lines.*.serial' => ['nullable', 'string', 'max:100'],
            'lines.*.price' => ['nullable', 'numeric', 'min:0', 'max:9999999999999'],
            'goods' => ['nullable', 'array', 'max:500'],
            'goods.*.consumable_id' => ['nullable', 'string', Rule::exists('consumables', 'id')->where('holding_id', $holding)],
            'goods.*.quantity' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
            'goods.*.price' => ['nullable', 'numeric', 'min:0', 'max:9999999999999'],
            'save' => ['nullable', 'in:draft,send'],
        ], ['buyer_inn.regex' => __('INN must be 9 digits (or a 14-digit PINFL).')]);
        $user = $request->user();

        if (($data['save'] ?? 'draft') === 'draft') {
            return redirect()->route('sales.show', $this->sales->save($sale, $data, $user))->with('status', __('Draft saved.'));
        }
        // Save and send together: a refused send changes nothing.
        $sale = DB::transaction(fn () => $this->sales->send($this->sales->save($sale, $data, $user), $user));

        return redirect()->route('sales.show', $sale)->with('status', __('Sent to :name.', ['name' => $sale->buyerName()]));
    }

    private function form(?Sale $sale): View
    {
        return view('sales.form', [
            'sale' => $sale,
            'products' => Product::orderBy('name')->get(['id', 'name', 'part_number']),
            'goods' => Consumable::with('unit')->orderBy('name')->get(),
        ]);
    }

    private function find(Request $request, string $id): Sale
    {
        $this->seller($request);

        return Sale::soldBy($request->user())->findOrFail($id);
    }

    private function seller(Request $request): void
    {
        abort_unless((bool) $request->user()->holding?->hasType('seller'), 403);
    }
}
