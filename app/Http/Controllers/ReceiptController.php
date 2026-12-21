<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\StockReceipt;
use App\Models\Warehouse;
use App\Services\StockService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * Receipt documents: the list, one document (printable), and the draft → posted flow.
 * A draft is edited in the receipt form; a posted receipt is locked and can only go back to draft
 * while its devices are untouched. Later changes are new documents (Correction).
 */
class ReceiptController extends Controller
{
    public function __construct(private StockService $stock) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        $filters = $request->validate([
            'warehouse' => ['nullable', 'string'], 'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'in:'.StockReceipt::DRAFT.','.StockReceipt::POSTED],
        ]);

        return view('receipts.index', [
            'filters' => $filters,
            'warehouses' => Warehouse::visibleTo($user)->orderBy('name')->get(['id', 'name']),
            'receipts' => StockReceipt::visibleTo($user)
                ->when($filters['warehouse'] ?? null, fn ($q, $w) => $q->where('warehouse_id', $w))
                ->when($filters['status'] ?? null, fn ($q, $s) => $q->where('status', $s))
                ->when($filters['q'] ?? null, fn ($q, $term) => $q->where(fn ($w) => $w->where('invoice_number', 'like', "%{$term}%")
                    ->orWhere('supplier_inn', 'like', "%{$term}%")
                    ->orWhere('number', (int) preg_replace('/\D/', '', $term))))
                ->with(['warehouse', 'user'])->withCount('assets')->withSum('assets', 'purchase_price')
                ->latest('date')->latest('number')->paginate(50)->withQueryString(),
        ]);
    }

    public function show(Request $request, StockReceipt $receipt): View
    {
        $this->visible($request, $receipt);
        $receipt->load(['warehouse', 'user']);

        return view('receipts.show', [
            'receipt' => $receipt,
            'lines' => $receipt->isDraft() ? collect() : $receipt->assets()->with('product.brand')->orderBy('product_id')->orderBy('created_at')->get(),
            'draftLines' => $receipt->isDraft() ? $this->draftLines($receipt) : collect(),
        ]);
    }

    /** Edit a draft in the receipt form. */
    public function edit(Request $request, StockReceipt $receipt): View|RedirectResponse
    {
        Gate::authorize('stock.manage');
        $this->visible($request, $receipt);
        if (! $receipt->isDraft()) {
            return redirect()->route('receipts.show', $receipt)->with('error', __('A posted receipt cannot be changed. Return it to draft first.'));
        }

        return view('stock.receive', ['preview' => null, 'receipt' => $receipt, ...app(StockController::class)->options()]);
    }

    /** The draft form's buttons: check, save draft, post. */
    public function update(Request $request, StockReceipt $receipt): View|RedirectResponse
    {
        Gate::authorize('stock.manage');
        $this->visible($request, $receipt);
        $data = $request->validate(StockController::receiptRules($request->user()->holding_id), ['lines.required' => __('Add at least one device.')]);

        return app(StockController::class)->saveReceipt($request, $data, $receipt);
    }

    public function post(Request $request, StockReceipt $receipt): RedirectResponse
    {
        Gate::authorize('stock.manage');
        $this->visible($request, $receipt);
        $receipt = $this->stock->postReceipt($receipt, $request->user());

        return redirect()->route('receipts.show', $receipt)->with('status', __(':count units received.', ['count' => $receipt->assets()->count()]));
    }

    /** Back to draft: only while its devices are untouched. */
    public function unpost(Request $request, StockReceipt $receipt): RedirectResponse
    {
        Gate::authorize('stock.manage');
        $this->visible($request, $receipt);
        $this->stock->unpostReceipt($receipt, $request->user());

        return redirect()->route('receipts.show', $receipt)->with('status', __('The receipt is a draft again: its devices left stock.'));
    }

    /** Delete a draft (a posted receipt can't be deleted). */
    public function destroy(Request $request, StockReceipt $receipt): RedirectResponse
    {
        Gate::authorize('stock.manage');
        $this->visible($request, $receipt);
        abort_unless($receipt->isDraft(), 403);
        $receipt->delete();

        return redirect()->route('receipts.index')->with('status', __('Draft deleted.'));
    }

    private function visible(Request $request, StockReceipt $receipt): void
    {
        abort_unless(StockReceipt::visibleTo($request->user())->whereKey($receipt->id)->exists(), 404);
    }

    /** Draft lines with their models, for the document page. */
    private function draftLines(StockReceipt $receipt)
    {
        $products = Product::with('brand')->whereKey(collect($receipt->lines)->pluck('product_id')->unique())->get()->keyBy('id');

        return collect($receipt->lines)->map(fn ($l) => (object) ($l + ['product' => $products[$l['product_id']] ?? null]));
    }
}
