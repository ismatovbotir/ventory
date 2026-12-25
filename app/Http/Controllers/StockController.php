<?php

namespace App\Http\Controllers;

use App\Models\Area;
use App\Models\Asset;
use App\Models\AssetMovement;
use App\Models\Branch;
use App\Models\ConsumableMovement;
use App\Models\Employee;
use App\Models\PartReplacement;
use App\Models\Product;
use App\Models\Region;
use App\Models\StockReceipt;
use App\Models\Warehouse;
use App\Services\MaintenanceService;
use App\Services\StockService;
use App\Support\PlaceCode;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * "Serial stock": every unit with its status and place, receiving new
 * units, and moving units (transfer, issue, return, write-off, back to
 * supplier). The rules live in StockService.
 */
class StockController extends Controller
{
    public function __construct(private StockService $stock) {}

    /**
     * "Devices": every unit in one place (serial stock, installed base and
     * regions/branches merged). A tree of warehouses and regions → branches on
     * the left filters the list; a chosen branch shows its details and spots.
     */
    public function index(Request $request): View|RedirectResponse
    {
        $user = $request->user();
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in(Asset::STATUSES)],
            'product' => ['nullable', 'string'],
            'place' => ['nullable', 'string'], // wh:<id> or br:<id>
            'area' => ['nullable', 'string'], // inside the chosen branch
            'spot' => ['nullable', 'string'], // inside the chosen area
            'employee' => ['nullable', 'string'], // responsible person
            'region' => ['nullable', 'integer'],
            'days' => ['nullable', 'integer', 'min:1', 'max:3650'], // installed, not verified for N days
        ]);

        // The QR code of an area or spot, scanned into the search: show the devices there.
        if ($scanned = PlaceCode::find($filters['q'] ?? '', $user)) {
            return redirect()->route('stock.index', ['place' => 'br:'.$scanned->branch_id]
                + ($scanned instanceof Area ? ['area' => $scanned->id] : ['area' => $scanned->area_id, 'spot' => $scanned->id]));
        }

        $warehouses = Warehouse::visibleTo($user)->orderBy('name')->get();
        $branches = Branch::visibleTo($user)->with(['region', 'city', 'areas.spots', 'areas.responsible', 'mainArea.responsible', 'servingWarehouse'])->orderBy('name')->get();
        $regions = Region::whereIn('id', $branches->pluck('region_id'))->orderBy('ru')->get();

        [$kind, $placeId] = array_pad(explode(':', (string) ($filters['place'] ?? ''), 2), 2, null);
        $branch = $kind === 'br' ? $branches->firstWhere('id', $placeId) : null;
        $warehouse = $kind === 'wh' ? $warehouses->firstWhere('id', $placeId) : null;
        abort_if(filled($filters['place'] ?? null) && ! $branch && ! $warehouse, 404);
        $area = $branch && filled($filters['area'] ?? null) ? $branch->areas->firstWhere('id', $filters['area']) : null;
        $spot = $area && filled($filters['spot'] ?? null) ? $area->spots->firstWhere('id', $filters['spot']) : null;
        $region = filled($filters['region'] ?? null) ? $regions->firstWhere('id', (int) $filters['region']) : null;

        $active = fn () => Asset::visibleTo($user)->whereNotIn('status', [Asset::WRITTEN_OFF, Asset::RETURNED]);
        $perWarehouse = $active()->whereNotNull('warehouse_id')->selectRaw('warehouse_id, count(*) as n')->groupBy('warehouse_id')->pluck('n', 'warehouse_id');
        $perBranch = $active()->where('status', Asset::INSTALLED)->selectRaw('branch_id, count(*) as n')->groupBy('branch_id')->pluck('n', 'branch_id');
        $perStatus = Asset::visibleTo($user)->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');

        $assets = Asset::visibleTo($user)
            ->with(['product.category', 'warehouse', 'branch.region', 'area', 'spot', 'responsible', 'movements' => fn ($q) => $q->limit(1)])
            ->when($filters['q'] ?? null, fn ($q, $term) => $q->where(fn ($w) => $w
                ->where('serial', 'like', '%'.StockService::normalize($term).'%')
                ->orWhere('inventory_number', 'like', "%{$term}%")
                ->orWhere('erp_number', 'like', "%{$term}%")
                ->orWhereHas('responsible', fn ($e) => $e->where('holding_id', $user->holding_id)->where('name', 'like', "%{$term}%"))
                ->orWhereHas('product', fn ($p) => $p->where('name', 'like', "%{$term}%"))))
            ->when($filters['status'] ?? null, fn ($q, $status) => $q->where('status', $status))
            ->when($filters['product'] ?? null, fn ($q, $id) => $q->where('product_id', $id))
            ->when($branch, fn ($q) => $q->where('branch_id', $branch->id))
            ->when($area, fn ($q) => $q->where('area_id', $area->id))
            ->when($spot, fn ($q) => $q->where('spot_id', $spot->id))
            ->when($filters['employee'] ?? null, fn ($q, $id) => $q->where('employee_id', $id))
            ->when($warehouse, fn ($q) => $q->where('warehouse_id', $warehouse->id))
            ->when($region, fn ($q) => $q->whereIn('branch_id', $branches->where('region_id', $region->id)->pluck('id')))
            ->when($filters['days'] ?? null, fn ($q, $days) => $q->unverifiedFor($days))
            ->latest('updated_at')
            ->paginate(50)
            ->withQueryString();

        return view('stock.index', [
            'assets' => $assets,
            'filters' => $filters,
            'tree' => ['warehouses' => $warehouses, 'branches' => $branches, 'regions' => $regions, 'perWarehouse' => $perWarehouse, 'perBranch' => $perBranch],
            'perStatus' => $perStatus,
            'unverified' => $active()->unverifiedFor(30)->count(),
            'branch' => $branch,
            'spot' => $spot,
            'area' => $area,
            'perArea' => $branch ? $active()->where('branch_id', $branch->id)->selectRaw('area_id, count(*) as n')->groupBy('area_id')->pluck('n', 'area_id') : collect(),
            'person' => filled($filters['employee'] ?? null) ? Employee::find($filters['employee']) : null,
            'warehouse' => $warehouse,
            'region' => $region,
            'issues' => $branch ? ConsumableMovement::where('branch_id', $branch->id)->where('type', ConsumableMovement::ISSUE)
                ->with(['consumable.unit', 'fromWarehouse', 'toWarehouse', 'branch', 'asset', 'user'])->latest('created_at')->limit(10)->get() : collect(),
            ...$this->options(),
        ]);
    }

    public function show(Request $request, Asset $asset): View
    {
        abort_unless(Asset::visibleTo($request->user())->whereKey($asset->id)->exists(), 404);
        $asset->load(['product.category', 'product.brand', 'warehouse', 'branch.region', 'area', 'spot', 'responsible', 'movements.toArea', 'movements.toSpot', 'movements.toEmployee', 'movements.user', 'movements.fromWarehouse', 'movements.toWarehouse', 'movements.fromBranch', 'movements.toBranch']);

        return view('stock.show', [
            'asset' => $asset,
            'reserved' => $asset->reservedBy(),
            'plan' => app(MaintenanceService::class)->plan(collect([$asset]), $asset->holding_id),
            'reports' => $asset->maintenanceReports()->limit(5)->get(),
            'replacements' => PartReplacement::where('asset_id', $asset->id)->with(['performer', 'user'])->latest('replaced_at')->latest('created_at')->get(),
            'supplies' => ConsumableMovement::where('asset_id', $asset->id)->with(['consumable.unit', 'fromWarehouse', 'toWarehouse', 'branch', 'asset', 'user'])->latest('created_at')->limit(10)->get(),
            ...$this->options(),
        ]);
    }

    /** Receipt document form: header, then lines added per model and quantity. */
    public function create(Request $request): View
    {
        Gate::authorize('stock.manage');

        return view('stock.receive', ['preview' => null, ...$this->options()]);
    }

    /** New receipt: Check, Save draft or Post (see saveReceipt()). */
    public function store(Request $request): View|RedirectResponse
    {
        Gate::authorize('stock.manage');
        $holding = $request->user()->holding_id;

        $data = $request->validate(self::receiptRules($holding), ['lines.required' => __('Add at least one device.')]);

        return $this->saveReceipt($request, $data, null);
    }

    /**
     * The receipt form's buttons: "Check" shows every line with its state, "Save draft" keeps the document
     * without devices, "Post" saves it and puts the devices in stock. Used for new receipts and drafts.
     */
    public function saveReceipt(Request $request, array $data, ?StockReceipt $receipt): View|RedirectResponse
    {
        $action = $data['save'] ?? ($request->boolean('confirm') ? 'post' : 'check');
        if ($action === 'check') {
            $rows = $this->stock->check(null, $data['lines']);
            $numberProblems = $this->stock->numberProblems($request->user()->holding_id, array_column($rows, 'inventory'));

            return view('stock.receive', [
                'preview' => array_map(fn ($row, $i) => $row + ['inv_state' => $numberProblems[$i] ?? null], $rows, array_keys($rows)),
                'receipt' => $receipt,
                ...$this->options(),
            ]);
        }

        $save = fn () => $this->stock->saveReceipt($receipt, Warehouse::findOrFail($data['warehouse_id']), $data, $data['lines'], $request->user());
        if ($action === 'draft') {
            return redirect()->route('receipts.show', $save())->with('status', __('Draft saved.'));
        }
        // Save and post together: a refused post leaves nothing behind (and a draft unchanged).
        $posted = DB::transaction(fn () => $this->stock->postReceipt($save(), $request->user()));

        return redirect()->route('receipts.show', $posted)
            ->with('status', __(':count units received.', ['count' => $posted->assets()->count()]));
    }

    /** The validation rules of the receipt form (new receipt or draft). */
    public static function receiptRules(string $holding): array
    {
        return [
            'date' => ['required', 'date', 'before_or_equal:today'],
            'warehouse_id' => ['required', 'string', Rule::exists('locations', 'id')->where('type', 'warehouse')->where('holding_id', $holding)],
            'supplier_inn' => ['nullable', 'regex:/^(\d{9}|\d{14})$/'],
            'invoice_number' => ['nullable', 'string', 'max:255'],
            'warranty_until' => ['nullable', 'date'],
            'comment' => ['nullable', 'string', 'max:1000'],
            'lines' => ['required', 'array', 'min:1', 'max:1000'],
            'lines.*.product_id' => ['required', 'string', Rule::exists('products', 'id')->where('holding_id', $holding)],
            'lines.*.id' => ['nullable', 'string', 'max:26'],
            'lines.*.inventory' => ['nullable', 'string', 'max:50'],
            'lines.*.serial' => ['nullable', 'string', 'max:100'],
            'lines.*.price' => ['nullable', 'numeric', 'min:0', 'max:9999999999999'],
            'confirm' => ['nullable', 'boolean'],
            'save' => ['nullable', 'in:check,draft,post'],
        ];
    }

    /** Set, correct or clear the day one device was put into use (depreciation starts the month after). */
    public function inUse(Request $request, Asset $asset): RedirectResponse
    {
        Gate::authorize('stock.manage');
        $data = $request->validate(['in_use_from' => ['nullable', 'date']]);
        $this->stock->setInUse($asset, $data['in_use_from'] ?? null, $request->user());

        return back()->with('status', __('Saved.'));
    }

    /** Set or correct one unit's inventory number later (e.g. from the ERP). */
    public function renumber(Request $request, Asset $asset): RedirectResponse
    {
        Gate::authorize('stock.manage');
        $data = $request->validate(['inventory_number' => ['required', 'string', 'max:50']]);
        $this->stock->renumber($asset, $data['inventory_number'], $request->user());

        return back()->with('status', __('Saved.'));
    }

    /** Move one or several units (checkboxes in the list, or the unit page). */
    public function move(Request $request): RedirectResponse
    {
        Gate::authorize('stock.manage');
        $holding = $request->user()->holding_id;

        $data = $request->validate([
            'assets' => ['required', 'array', 'min:1', 'max:500'],
            'assets.*' => ['string'],
            'action' => ['required', Rule::in(array_keys(StockService::ACTIONS))],
            'warehouse_id' => ['nullable', 'string', Rule::exists('locations', 'id')->where('type', 'warehouse')->where('holding_id', $holding)],
            'branch_id' => ['nullable', 'string', Rule::exists('locations', 'id')->where('type', 'branch')->where('holding_id', $holding)],
            'spot_id' => ['nullable', 'string', Rule::exists('spots', 'id')->where('holding_id', $holding)],
            'area_id' => ['nullable', 'string', Rule::exists('areas', 'id')->where('holding_id', $holding)],
            'place' => ['nullable', 'string', 'max:30'], // area or spot, see Area::split()
            'employee_id' => ['nullable', 'string'], // refused by StockService: a person needs a handover
            'installed_at' => ['nullable', 'date'],
            'reason' => ['nullable', Rule::in(array_keys(StockService::RETURN_REASONS))],
            'comment' => ['nullable', 'string', 'max:1000'],
        ]);

        $data = array_filter(Area::split($data['place'] ?? null)) + $data;
        $assets = Asset::whereKey($data['assets'])->get();
        abort_if($assets->count() !== count(array_unique($data['assets'])), 404);

        $this->stock->move($assets, $data['action'], $data, $request->user());

        return back()->with('status', __(':action: :count units.', ['action' => __('move.'.$data['action']), 'count' => $assets->count()]));
    }

    /** On-site check of one or several installed units. */
    public function verify(Request $request): RedirectResponse
    {
        Gate::authorize('installed.verify');
        $data = $request->validate([
            'assets' => ['required', 'array', 'min:1', 'max:500'],
            'assets.*' => ['string'],
            'comment' => ['nullable', 'string', 'max:1000'],
        ]);

        $assets = Asset::whereKey($data['assets'])->get();
        abort_if($assets->count() !== count(array_unique($data['assets'])), 404);

        $this->stock->verify($assets, $request->user(), $data['comment'] ?? null);

        return back()->with('status', __('Verified: :count devices.', ['count' => $assets->count()]));
    }

    /** Models, warehouses and branches for the stock forms. */
    public function options(): array
    {
        $user = request()->user();

        return [
            'products' => Product::orderBy('name')->get(['id', 'name', 'part_number']),
            'warehouses' => Warehouse::visibleTo($user)->orderBy('name')->get(['id', 'name']),
            'branches' => Branch::visibleTo($user)->with('areas.spots')->orderBy('name')->get(['id', 'name']),
            'employees' => Employee::active()->orderBy('name')->get(['id', 'name', 'position']),
            'actions' => array_keys(StockService::ACTIONS),
            'returnReasons' => array_keys(StockService::RETURN_REASONS),
            'moveTypes' => AssetMovement::TYPES,
        ];
    }
}
