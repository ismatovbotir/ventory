<?php

namespace App\Http\Controllers;

use App\Models\Consumable;
use App\Models\ConsumableReceipt;
use App\Models\Warehouse;
use App\Services\ConsumableService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Consumable receipts (CN-000001): list, form (new or draft: Save draft / Post), document (printable),
 * post, return to draft, delete a draft. Rules are in ConsumableService.
 */
class ConsumableReceiptController extends Controller
{
    public function __construct(private ConsumableService $consumables) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        $filters = $request->validate([
            'status' => ['nullable', Rule::in([ConsumableReceipt::DRAFT, ConsumableReceipt::POSTED])],
            'warehouse' => ['nullable', 'string'], 'q' => ['nullable', 'string', 'max:100'],
        ]);

        return view('consumable-receipts.index', [
            'filters' => $filters,
            'warehouses' => Warehouse::visibleTo($user)->orderBy('name')->get(['id', 'name']),
            'receipts' => ConsumableReceipt::visibleTo($user)
                ->when($filters['status'] ?? null, fn ($q, $s) => $q->where('status', $s))
                ->when($filters['warehouse'] ?? null, fn ($q, $w) => $q->where('warehouse_id', $w))
                ->when($filters['q'] ?? null, fn ($q, $term) => $q->where(fn ($w) => $w->where('invoice_number', 'like', "%{$term}%")
                    ->orWhere('supplier_inn', 'like', "%{$term}%")->orWhere('number', (int) preg_replace('/\D/', '', $term))))
                ->with(['warehouse', 'user'])->latest('date')->latest('number')->paginate(50)->withQueryString(),
        ]);
    }

    public function create(Request $request): View
    {
        Gate::authorize('stock.manage');

        return view('consumable-receipts.form', ['receipt' => null, ...$this->options($request)]);
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('stock.manage');

        return $this->save($request, null);
    }

    public function show(Request $request, ConsumableReceipt $receipt): View
    {
        $this->visible($request, $receipt);

        return view('consumable-receipts.show', ['receipt' => $receipt->load(['warehouse', 'user']), 'lines' => $receipt->items()]);
    }

    public function edit(Request $request, ConsumableReceipt $receipt): View|RedirectResponse
    {
        Gate::authorize('stock.manage');
        $this->visible($request, $receipt);
        if (! $receipt->isDraft()) {
            return redirect()->route('consumable-receipts.show', $receipt)->with('error', __('A posted receipt cannot be changed. Return it to draft first.'));
        }

        return view('consumable-receipts.form', ['receipt' => $receipt, ...$this->options($request)]);
    }

    public function update(Request $request, ConsumableReceipt $receipt): RedirectResponse
    {
        Gate::authorize('stock.manage');
        $this->visible($request, $receipt);

        return $this->save($request, $receipt);
    }

    public function post(Request $request, ConsumableReceipt $receipt): RedirectResponse
    {
        Gate::authorize('stock.manage');
        $this->visible($request, $receipt);
        $this->consumables->postReceipt($receipt, $request->user());

        return redirect()->route('consumable-receipts.show', $receipt)->with('status', __('Receipt posted: the quantities are in stock.'));
    }

    public function unpost(Request $request, ConsumableReceipt $receipt): RedirectResponse
    {
        Gate::authorize('stock.manage');
        $this->visible($request, $receipt);
        $this->consumables->unpostReceipt($receipt, $request->user());

        return redirect()->route('consumable-receipts.show', $receipt)->with('status', __('The receipt is a draft again: its quantities left stock.'));
    }

    public function destroy(Request $request, ConsumableReceipt $receipt): RedirectResponse
    {
        Gate::authorize('stock.manage');
        $this->visible($request, $receipt);
        abort_unless($receipt->isDraft(), 403);
        $receipt->delete();

        return redirect()->route('consumable-receipts.index')->with('status', __('Draft deleted.'));
    }

    /** "Save draft" or "Post" (save and post together: a refused post changes nothing). */
    private function save(Request $request, ?ConsumableReceipt $receipt): RedirectResponse
    {
        $holding = $request->user()->holding_id;
        $data = $request->validate([
            'date' => ['required', 'date', 'before_or_equal:today'],
            'warehouse_id' => ['required', 'string', Rule::exists('locations', 'id')->where('type', 'warehouse')->where('holding_id', $holding)],
            'supplier_inn' => ['nullable', 'regex:/^(\d{9}|\d{14})$/'],
            'invoice_number' => ['nullable', 'string', 'max:255'],
            'comment' => ['nullable', 'string', 'max:1000'],
            'lines' => ['required', 'array', 'min:1', 'max:500'],
            'lines.*.consumable_id' => ['required', 'string', Rule::exists('consumables', 'id')->where('holding_id', $holding)],
            'lines.*.quantity' => ['required', 'numeric', 'min:0.001', 'max:99999999'],
            'lines.*.price' => ['nullable', 'numeric', 'min:0', 'max:9999999999999'],
            'save' => ['nullable', 'in:draft,post'],
        ], ['lines.required' => __('Add at least one line.')]);
        $warehouse = Warehouse::findOrFail($data['warehouse_id']);
        $user = $request->user();

        if (($data['save'] ?? 'post') === 'draft') {
            $receipt = $this->consumables->saveReceipt($receipt, $warehouse, $data, $data['lines'], $user);

            return redirect()->route('consumable-receipts.show', $receipt)->with('status', __('Draft saved.'));
        }
        $receipt = DB::transaction(fn () => $this->consumables->postReceipt($this->consumables->saveReceipt($receipt, $warehouse, $data, $data['lines'], $user), $user));

        return redirect()->route('consumable-receipts.show', $receipt)->with('status', __('Receipt posted: the quantities are in stock.'));
    }

    private function options(Request $request): array
    {
        return [
            'warehouses' => Warehouse::visibleTo($request->user())->orderBy('name')->get(['id', 'name']),
            'items' => Consumable::with('unit')->orderBy('name')->get(),
        ];
    }

    private function visible(Request $request, ConsumableReceipt $receipt): void
    {
        abort_unless(ConsumableReceipt::visibleTo($request->user())->whereKey($receipt->id)->exists(), 404);
    }
}
