<?php

namespace App\Http\Controllers;

use App\Models\Asset;
use App\Models\Branch;
use App\Models\Consumable;
use App\Models\Product;
use App\Models\ServiceLink;
use App\Models\Ticket;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\ConsumableService;
use App\Services\TicketService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** Tickets: a device problem, consumables or new equipment for a branch, handled like a CRM (TicketService). */
class TicketController extends Controller
{
    public const TABS = ['open', 'mine', 'unassigned', 'closed', 'all'];

    public function __construct(private TicketService $tickets) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        $filters = $request->validate([
            'tab' => ['nullable', Rule::in(self::TABS)],
            'type' => ['nullable', Rule::in(Ticket::TYPES)],
            'branch' => ['nullable', 'string'],
            'warehouse' => ['nullable', 'string'],
            'q' => ['nullable', 'string', 'max:100'],
            'new' => ['nullable', 'string'], // opens the form for this branch
        ]);
        $tab = $filters['tab'] ?? 'open';
        $base = fn () => Ticket::visibleTo($user)
            ->when($filters['type'] ?? null, fn ($q, $t) => $q->where('type', $t))
            ->when($filters['branch'] ?? null, fn ($q, $b) => $q->where('branch_id', $b))
            ->when($filters['warehouse'] ?? null, fn ($q, $w) => $q->where('warehouse_id', $w))
            ->when($filters['q'] ?? null, fn ($q, $term) => $q->where(fn ($w) => $w
                ->where('number', (int) preg_replace('/\D/', '', $term))
                ->orWhereHas('asset', fn ($a) => $a->identifiedBy($term))
                ->orWhere('description', 'like', "%{$term}%")));
        $scopes = [
            'open' => fn ($q) => $q->open(),
            'mine' => fn ($q) => $q->open()->where('assignee_id', $user->id),
            'unassigned' => fn ($q) => $q->open()->whereNull('assignee_id'),
            'closed' => fn ($q) => $q->whereNotIn('status', Ticket::OPEN),
            'all' => fn ($q) => $q,
        ];

        return view('tickets.index', [
            'filters' => $filters,
            'tab' => $tab,
            'counts' => collect($scopes)->map(fn ($scope) => $scope($base())->count()),
            'tickets' => $scopes[$tab]($base())->with(['branch', 'warehouse', 'asset.product', 'consumable', 'product', 'assignee', 'opener'])
                ->orderByRaw("case priority when 'high' then 0 when 'normal' then 1 else 2 end")
                ->latest()->paginate(50)->withQueryString(),
            'branches' => Branch::visibleTo($user)->orderBy('name')->get(['id', 'name']),
            'warehouses' => Warehouse::visibleTo($user)->orderBy('name')->get(['id', 'name']),
            'consumables' => Consumable::orderBy('name')->get(['id', 'name']),
            'products' => Product::where('type', Product::EQUIPMENT)->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('tickets.open');
        $data = $request->validate([
            'type' => ['required', Rule::in(Ticket::TYPES)],
            'branch_id' => ['nullable', 'string'],
            'asset' => ['nullable', 'string', 'max:100'],
            'consumable_id' => ['nullable', 'string'],
            'product_id' => ['nullable', 'string'],
            'quantity' => ['nullable', 'numeric', 'min:0.01', 'max:100000'],
            'priority' => ['nullable', Rule::in(Ticket::PRIORITIES)],
            'description' => ['nullable', 'string', 'max:2000'],
        ]);
        if ($data['type'] === Ticket::DEVICE || ($data['type'] === Ticket::CONSUMABLES && filled($data['asset'] ?? null))) {
            $data['asset_id'] = blank($data['asset'] ?? null) ? null : Asset::visibleTo($request->user())->identifiedBy($data['asset'])->value('id');
            if (! $data['asset_id']) {
                throw ValidationException::withMessages(['asset' => __('No device with this serial or inventory number.')]);
            }
        }
        $ticket = $this->tickets->open($data, $request->user());

        return redirect()->route('tickets.show', $ticket)->with('status', __('Ticket :code opened.', ['code' => $ticket->code()]));
    }

    public function show(Request $request, Ticket $ticket, ConsumableService $consumables): View
    {
        $this->visible($request, $ticket);
        $user = $request->user();
        $ticket->load(['branch.region', 'warehouse', 'asset.product.category', 'asset.product.brand', 'asset.branch', 'asset.warehouse', 'asset.spot', 'consumable', 'product', 'assignee', 'opener', 'serviceRequest', 'events.user']);
        $manage = $user->can('tickets.manage') && $ticket->isOpen();
        $warehouses = Warehouse::visibleTo($user)->orderBy('name')->get();

        return view('tickets.show', [
            'ticket' => $ticket,
            'manage' => $user->can('tickets.manage'),
            'next' => TicketService::FLOW[$ticket->status],
            'handlers' => $user->can('tickets.manage') ? $this->tickets->handlers($ticket->holding_id) : collect(),
            // Consumables: the asked item, or items that fit the scanned device, with stock per warehouse.
            'stock' => $manage && $ticket->type === Ticket::CONSUMABLES ? $this->stockFor($ticket, $warehouses, $consumables) : collect(),
            // Equipment: devices of the asked model in stock.
            'available' => $manage && $ticket->type === Ticket::EQUIPMENT
                ? Asset::visibleTo($user)->where('product_id', $ticket->product_id)->where('status', Asset::IN_WH)->with('warehouse')->orderBy('warehouse_id')->limit(200)->get()
                : collect(),
            'links' => $manage && $ticket->type === Ticket::DEVICE && ! $ticket->service_request_id && $user->can('service.request')
                ? ServiceLink::where('holding_id', $ticket->holding_id)->active()->with('center')->get()
                : collect(),
        ]);
    }

    public function take(Request $request, Ticket $ticket): RedirectResponse
    {
        $this->manage($request, $ticket);
        $this->tickets->take($ticket, $request->user());

        return back()->with('status', __('You are responsible for this ticket now.'));
    }

    public function assign(Request $request, Ticket $ticket): RedirectResponse
    {
        $this->manage($request, $ticket);
        $data = $request->validate(['assignee_id' => ['required', 'string']]);
        $to = User::where('holding_id', $ticket->holding_id)->findOrFail($data['assignee_id']);
        $this->tickets->assign($ticket, $to, $request->user());

        return back()->with('status', __('Responsible person changed.'));
    }

    public function status(Request $request, Ticket $ticket): RedirectResponse
    {
        $this->manage($request, $ticket);
        $data = $request->validate(['status' => ['required', Rule::in(Ticket::STATUSES)], 'comment' => ['nullable', 'string', 'max:2000']]);
        $this->tickets->setStatus($ticket, $data['status'], $request->user(), $data['comment'] ?? null);

        return back()->with('status', __('Status changed.'));
    }

    public function comment(Request $request, Ticket $ticket): RedirectResponse
    {
        $this->visible($request, $ticket);
        abort_unless($request->user()->can('tickets.open') || $request->user()->can('tickets.manage'), 403);
        $data = $request->validate(['comment' => ['required', 'string', 'max:2000']]);
        $this->tickets->comment($ticket, $data['comment'], $request->user());

        return back();
    }

    /** Finish a consumables ticket (from a warehouse) or an equipment ticket (chosen devices). */
    public function issue(Request $request, Ticket $ticket): RedirectResponse
    {
        $this->manage($request, $ticket);
        if ($ticket->type === Ticket::CONSUMABLES) {
            $data = $request->validate(['from' => ['required', 'string', 'regex:/^[^|]+\|[^|]+$/'], 'quantity' => ['required', 'numeric', 'min:0.01']]);
            [$itemId, $warehouseId] = explode('|', $data['from']);
            $this->tickets->issueConsumables($ticket, Consumable::findOrFail($itemId), Warehouse::visibleTo($request->user())->findOrFail($warehouseId), (float) $data['quantity'], $request->user());
        } else {
            $data = $request->validate(['assets' => ['required', 'array', 'min:1'], 'assets.*' => ['string']]);
            $this->tickets->issueDevices($ticket, Asset::visibleTo($request->user())->whereKey($data['assets'])->get(), $request->user());
        }

        return back()->with('status', __('Issued to the branch. The ticket is done.'));
    }

    public function service(Request $request, Ticket $ticket): RedirectResponse
    {
        $this->manage($request, $ticket);
        Gate::authorize('service.request');
        $data = $request->validate(['service_link_id' => ['required', 'string'], 'is_warranty' => ['nullable', 'boolean']]);
        $link = ServiceLink::where('holding_id', $ticket->holding_id)->active()->findOrFail($data['service_link_id']);
        $this->tickets->toService($ticket, $link, (bool) ($data['is_warranty'] ?? false), $request->user());

        return back()->with('status', __('Service request created. The ticket waits for the repair.'));
    }

    /** Rows "item × warehouse" with stock, for the issue form. */
    private function stockFor(Ticket $ticket, $warehouses, ConsumableService $consumables)
    {
        $items = $ticket->consumable
            ? collect([$ticket->consumable])
            : Consumable::with('unit')->orderBy('name')->get()->filter(fn ($i) => ! $ticket->asset || $i->fitsModel($ticket->asset->product))->values();
        $levels = $consumables->levels($items->pluck('id'), $warehouses->pluck('id')->all());

        return $items->flatMap(fn ($item) => $warehouses->map(fn ($w) => ['item' => $item, 'warehouse' => $w, 'qty' => $levels[$item->id][$w->id] ?? 0]))
            ->filter(fn ($r) => $r['qty'] > 0)->values();
    }

    private function visible(Request $request, Ticket $ticket): void
    {
        abort_unless(Ticket::visibleTo($request->user())->whereKey($ticket->id)->exists(), 404);
    }

    private function manage(Request $request, Ticket $ticket): void
    {
        $this->visible($request, $ticket);
        Gate::authorize('tickets.manage');
    }
}
