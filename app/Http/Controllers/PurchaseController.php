<?php

namespace App\Http\Controllers;

use App\Models\Sale;
use App\Models\Warehouse;
use App\Services\SaleService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** The client's side of sales: what sellers sent, accept into a warehouse or reject. The rules are in SaleService. */
class PurchaseController extends Controller
{
    public function __construct(private SaleService $sales) {}

    public function index(Request $request): View
    {
        $filters = $request->validate(['status' => ['nullable', Rule::in(array_diff(Sale::STATUSES, [Sale::DRAFT]))]]);

        return view('sales.index', [
            'filters' => $filters, 'buying' => true,
            'sales' => Sale::boughtBy($request->user())->when($filters['status'] ?? null, fn ($q, $s) => $q->where('status', $s))
                ->latest('sent_at')->paginate(50)->withQueryString(),
        ]);
    }

    public function show(Request $request, string $sale): View
    {
        $user = $request->user();
        $sale = $this->find($request, $sale);

        return view('sales.purchase', [
            'sale' => $sale, 'items' => $this->sales->items($sale),
            'warehouses' => Warehouse::visibleTo($user)->orderByDesc('is_central')->orderBy('name')->get(['id', 'name']),
            'match' => $sale->isSent() ? $this->sales->suggestions($sale, $user) : null,
        ]);
    }

    public function accept(Request $request, string $sale): RedirectResponse
    {
        $user = $request->user();
        $sale = $this->find($request, $sale);
        $data = $request->validate([
            'version' => ['required', 'integer'],
            'warehouse_id' => ['required', 'string', Rule::exists('locations', 'id')->where('type', 'warehouse')->where('holding_id', $user->holding_id)],
            'products' => ['nullable', 'array'], 'products.*' => ['nullable', 'string', 'max:26'],
            'goods' => ['nullable', 'array'], 'goods.*' => ['nullable', 'string', 'max:26'],
        ]);
        $this->sales->accept($sale, (int) $data['version'], Warehouse::findOrFail($data['warehouse_id']), $data['products'] ?? [], $data['goods'] ?? [], $user);

        return redirect()->route('purchases.show', $sale)->with('status', __('Accepted: everything is in your warehouse.'));
    }

    public function reject(Request $request, string $sale): RedirectResponse
    {
        $sale = $this->find($request, $sale);
        $data = $request->validate(['version' => ['required', 'integer'], 'reason' => ['required', 'string', 'max:1000']]);
        $this->sales->reject($sale, (int) $data['version'], $data['reason'], $request->user());

        return redirect()->route('purchases.show', $sale)->with('status', __('Rejected. The seller sees your reason.'));
    }

    private function find(Request $request, string $id): Sale
    {
        return Sale::boughtBy($request->user())->findOrFail($id);
    }
}
