<?php

namespace App\Http\Controllers;

use App\Models\Area;
use App\Models\Asset;
use App\Models\Branch;
use App\Models\Employee;
use App\Models\PartReplacement;
use App\Models\ServiceLink;
use App\Models\ServiceRequest;
use App\Models\Warehouse;
use App\Services\ServiceAgreements;
use App\Services\ServiceRequestService;
use App\Services\SparePartService;
use App\Support\Tenant;
use App\Support\Visibility;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Repair requests. The chain lists and creates them on "Service requests";
 * the center works on them on "Repair requests" (RepairController). The
 * request page and its actions are shared: the service decides who may do what.
 */
class ServiceRequestController extends Controller
{
    public const TABS = ['open', 'waiting', 'all'];

    public function __construct(private ServiceRequestService $service) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        $tab = in_array($request->query('tab'), self::TABS, true) ? $request->query('tab') : 'open';
        $base = fn () => ServiceRequest::where('holding_id', $user->holding_id)
            ->when(Visibility::limited($user), fn ($q) => $q->where(fn ($w) => $w->whereIn('from_branch_id', Visibility::branchIds($user))->orWhereIn('from_warehouse_id', Visibility::warehouseIds($user))));

        // Waiting for the chain: a quote to answer, or a device to take back.
        $waiting = fn ($q) => $q->where(fn ($w) => $w->whereIn('status', [ServiceRequest::REPAIRED, ServiceRequest::NOT_REPAIRED])
            ->orWhere(fn ($p) => $p->where('status', ServiceRequest::RECEIVED)->where('quote_status', 'pending')));

        return view('service.index', [
            'tab' => $tab,
            'counts' => [
                'open' => $base()->open()->count(),
                'waiting' => $waiting($base())->count(),
                'all' => $base()->count(),
            ],
            'requests' => $base()
                ->when($tab === 'open', fn ($q) => $q->open())
                ->when($tab === 'waiting', $waiting)
                ->with(['asset.product', 'link.center'])->latest()->paginate(50)->withQueryString(),
        ]);
    }

    public function create(Request $request): View
    {
        Gate::authorize('service.request');

        return view('service.create', [
            'links' => ServiceLink::where('holding_id', $request->user()->holding_id)->active()->with('center')->get(),
            'serial' => $request->query('serial'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('service.request');
        $data = $request->validate([
            'serial' => ['required', 'string', 'max:100'],
            'service_link_id' => ['required', 'string'],
            'fault' => ['required', 'string', 'max:2000'],
            'is_warranty' => ['nullable', 'boolean'],
            'send' => ['nullable', 'boolean'],
        ]);

        $asset = Asset::visibleTo($request->user())->identifiedBy($data['serial'])->first()
            ?? throw ValidationException::withMessages(['serial' => __('No device with this serial number.')]);
        $link = ServiceLink::where('holding_id', $request->user()->holding_id)->findOrFail($data['service_link_id']);

        $sr = $this->service->create($asset, $link, $data['fault'], (bool) ($data['is_warranty'] ?? false), $request->user());
        if (! empty($data['send'])) {
            $this->service->send($sr->fresh(), $request->user());
        }

        return redirect()->route('service.show', $sr)->with('status', __('Request :code created.', ['code' => $sr->code()]));
    }

    public function show(Request $request, ServiceRequest $serviceRequest): View
    {
        $user = $request->user();
        // Found through the shared scope (chain or center); the other side's
        // records (device, users, places) load without the tenant scope.
        $sr = Tenant::asSystem(fn () => $serviceRequest->load(['asset.product.category', 'asset.product.brand', 'link.center', 'holding', 'events.user', 'events.actor', 'fromBranch', 'fromWarehouse', 'fromSpot', 'user']));
        $isChain = $sr->isChain($user->holding_id);
        if ($isChain && Visibility::limited($user)) {
            abort_unless(in_array($sr->from_branch_id, Visibility::branchIds($user), true) || in_array($sr->from_warehouse_id, Visibility::warehouseIds($user), true), 404);
        }

        return view('service.show', [
            'sr' => $sr,
            'isChain' => $isChain,
            // From the service agreement, for the quote and for the client who answers it.
            'agreedPrice' => Tenant::asSystem(fn () => app(ServiceAgreements::class)->repairPrice($sr->service_link_id, $sr->asset->product_id)),
            'actions' => $this->allowedActions($sr, $user),
            'warehouses' => $isChain ? Warehouse::visibleTo($user)->orderBy('name')->get(['id', 'name']) : collect(),
            'branches' => $isChain ? Branch::visibleTo($user)->with('areas.spots')->orderBy('name')->get(['id', 'name']) : collect(),
            'employees' => $isChain ? Employee::active()->orderBy('name')->get(['id', 'name', 'position']) : collect(),
            // The client's spare parts the center may use (when the connection allows it).
            'clientParts' => ! $isChain && $sr->link?->parts ? Tenant::asSystem(fn () => app(SparePartService::class)->available($sr->asset)) : collect(),
            'replacements' => Tenant::asSystem(fn () => PartReplacement::withoutGlobalScope('tenant')->where('service_request_id', $sr->id)->get()),
        ]);
    }

    /** One step of the request, by name. */
    public function action(Request $request, ServiceRequest $serviceRequest): RedirectResponse
    {
        $user = $request->user();
        $sr = $serviceRequest;
        $action = (string) $request->input('action');
        abort_unless(in_array($action, $this->allowedActions($sr, $user), true) || $action === 'comment', 403);

        $data = $request->validate([
            'comment' => [$action === 'comment' ? 'required' : 'nullable', 'string', 'max:2000'],
            'quote_amount' => ['nullable', 'required_if:action,quote', 'numeric', 'min:0', 'max:9999999999'],
            'approve' => ['nullable', 'boolean'],
            'repair_note' => ['nullable', 'required_if:action,repaired', 'required_if:action,not_repaired', 'string', 'max:2000'],
            'parts' => ['array', 'max:30'],
            'parts.*.name' => ['nullable', 'string', 'max:255'],
            'parts.*.qty' => ['nullable', 'numeric', 'min:0', 'max:9999'],
            'parts.*.serial' => ['nullable', 'string', 'max:100'],
            'parts.*.new_part_id' => ['nullable', 'string'],
            'parts.*.removed' => ['nullable', 'in:faulty,scrapped'],
            'parts.*.cost' => ['nullable', 'numeric', 'min:0', 'max:9999999999'],
            'target' => ['nullable', 'required_if:action,return', 'in:branch,warehouse,faulty,writeoff'],
            'branch_id' => ['nullable', 'required_if:target,branch', 'string'],
            'spot_id' => ['nullable', 'string'],
            'warehouse_id' => ['nullable', 'string'],
            'place' => ['nullable', 'string', 'max:30'], // area or spot, see Area::split()
            'employee_id' => ['nullable', 'string'], // refused by StockService: a person needs a handover
        ]);
        $comment = $data['comment'] ?? null;

        match ($action) {
            'send' => $this->service->send($sr, $user, $comment),
            'cancel' => $this->service->cancel($sr, $user, $comment),
            'receive' => $this->service->receive($sr, $user, $comment),
            'quote' => $this->service->quote($sr, (float) $data['quote_amount'], $comment, $user),
            'decide_quote' => $this->service->decideQuote($sr, (bool) ($data['approve'] ?? false), $user, $comment),
            'start' => $this->service->startRepair($sr, $user, $comment),
            'repaired', 'not_repaired' => $this->service->finish($sr, $action === 'repaired', $data['repair_note'], $data['parts'] ?? [], $user),
            'return' => $this->service->returnDevice($sr, $this->target($data), $user, $comment),
            'comment' => $this->service->comment($sr, $comment, $user),
        };

        return redirect()->route('service.show', $sr)->with('status', __('Saved.'));
    }

    /** Steps the company may take and the user's role allows. */
    private function allowedActions(ServiceRequest $sr, $user): array
    {
        $chainSteps = ['send', 'cancel', 'decide_quote', 'return'];

        return array_values(array_filter($this->service->actions($sr, $user), fn ($a) => in_array($a, $chainSteps, true)
            ? $user->can('service.request')
            : ($sr->isChain($user->holding_id) ? $user->can('service.request') : $user->can('service.manage'))));
    }

    private function target(array $data): array
    {
        $place = array_filter(Area::split($data['place'] ?? null)) + $data;

        return match ($data['target']) {
            'branch' => ['branch' => $data['branch_id'], 'area' => $place['area_id'] ?? null, 'location' => $place['spot_id'] ?? null, 'employee' => $data['employee_id'] ?? null],
            'warehouse', 'faulty' => ['warehouse' => $data['warehouse_id'] ?? throw ValidationException::withMessages(['warehouse_id' => __('Choose a warehouse.')]),
                'status' => $data['target'] === 'faulty' ? 'faulty' : 'in_wh'],
            'writeoff' => ['writeoff' => true],
        };
    }
}
