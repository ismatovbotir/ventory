<?php

namespace App\Http\Controllers;

use App\Models\Asset;
use App\Models\Branch;
use App\Models\Employee;
use App\Models\Handover;
use App\Models\Warehouse;
use App\Services\HandoverService;
use App\Support\PlaceCode;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Handover documents, confirmed with the person's badge if the company wants it. The rules are in App\Services\HandoverService. */
class HandoverController extends Controller
{
    public function __construct(private HandoverService $service) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        $filters = $request->validate([
            'status' => ['nullable', Rule::in(Handover::STATUSES)], 'type' => ['nullable', Rule::in(Handover::TYPES)], 'employee' => ['nullable', 'string'],
        ]);

        return view('handovers.index', [
            'docs' => Handover::visibleTo($user)->with(['employee', 'warehouse', 'branch', 'area', 'spot', 'user'])->withCount('items')
                ->when($filters['status'] ?? null, fn ($q, $s) => $q->where('status', $s))
                ->when($filters['type'] ?? null, fn ($q, $t) => $q->where('type', $t))
                ->when($filters['employee'] ?? null, fn ($q, $e) => $q->where('employee_id', $e))
                ->latest('number')->paginate(50)->withQueryString(),
            'employees' => Employee::orderBy('name')->get(['id', 'name', 'position']),
            'filters' => $filters,
        ]);
    }

    /** ?type=, and devices ticked on Devices (?assets[]=) or all devices of a person (?from=<employee>). */
    public function create(Request $request): View
    {
        $user = $request->user();
        $query = $request->validate(['type' => ['nullable', Rule::in(Handover::TYPES)], 'assets' => ['array', 'max:500'], 'assets.*' => ['string'], 'from' => ['nullable', 'string']]);
        $old = collect(old('items', []))->keyBy('asset_id');
        $ids = $old->isNotEmpty() ? $old->keys()->all() : ($query['assets'] ?? []);

        $assets = Asset::visibleTo($user)->whereIn('status', [Asset::IN_WH, Asset::INSTALLED])
            ->when($ids, fn ($q) => $q->whereKey($ids), fn ($q) => filled($query['from'] ?? null)
                ? $q->where('employee_id', $query['from'])->where('status', Asset::INSTALLED) : $q->whereRaw('0 = 1'))
            ->with(['product', 'warehouse', 'branch', 'area', 'spot', 'responsible'])->limit(500)->get();
        $type = old('type', $query['type'] ?? ($assets->contains('status', Asset::INSTALLED) ? Handover::ASSIGN : Handover::GIVE));

        return view('handovers.create', [
            'type' => $type,
            'badge' => $user->holding->handover_badge,
            // Only devices this type can take: in a warehouse for "give", at a branch for the others.
            'lines' => $assets->where('status', $type === Handover::GIVE ? Asset::IN_WH : Asset::INSTALLED)
                ->map(fn ($a) => $this->device($a) + ['faulty' => ! empty($old->get($a->id)['faulty'])])->values(),
            'from' => $query['from'] ?? null,
            'employees' => Employee::active()->orderBy('name')->get(['id', 'name', 'position']),
            'warehouses' => Warehouse::visibleTo($user)->orderByDesc('is_central')->orderBy('name')->get(['id', 'name']),
            'branches' => Branch::visibleTo($user)->with('areas.spots')->orderBy('name')->get(['id', 'name']),
        ]);
    }

    /** One scan for the form: devices, or the area or spot whose QR code it is. */
    public function lookup(Request $request): JsonResponse
    {
        $data = $request->validate(['code' => ['required', 'string', 'max:500'], 'type' => ['required', Rule::in(Handover::TYPES)]]);

        $place = $data['type'] === Handover::RETURN ? null : PlaceCode::find($data['code'], $request->user());

        return response()->json([
            'place' => $place ? ['branch' => $place->branch_id, 'value' => PlaceCode::value($place)] : null,
            'devices' => $place ? [] : $this->service->find($data['code'], $data['type'], $request->user())->map(fn ($a) => $this->device($a))->values(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'type' => ['required', Rule::in(Handover::TYPES)],
            'employee_id' => ['required', 'string'],
            'warehouse_id' => ['nullable', 'string'],
            'branch_id' => ['nullable', 'string'],
            'place' => ['nullable', 'string', 'max:30'],
            'comment' => ['nullable', 'string', 'max:1000'],
            'items' => ['required', 'array', 'min:1', 'max:500'],
            'items.*.asset_id' => ['required', 'string', 'distinct'],
            'items.*.faulty' => ['nullable', 'boolean'],
        ], ['items.required' => __('Add at least one device.')]);

        $doc = $this->service->create($data, $request->user());

        return redirect()->route('handovers.show', $doc)->with('status', $doc->isWaiting() ? null : __('Handover saved, the devices moved.'));
    }

    public function show(Request $request, string $handover): View
    {
        return view('handovers.show', [
            'doc' => $this->find($request, $handover)->load(['employee', 'warehouse', 'branch', 'area', 'spot', 'user', 'confirmer', 'canceller', 'items.asset.product', 'items.fromEmployee']),
        ]);
    }

    public function confirm(Request $request, string $handover): RedirectResponse
    {
        $doc = $this->find($request, $handover);
        $code = $request->validate(['code' => ['required', 'string', 'max:100']])['code'];
        $this->service->confirm($doc, $code, $request->user());

        return redirect()->route('handovers.show', $doc)->with('status', __('Confirmed by :name.', ['name' => $doc->employee->name]));
    }

    public function cancel(Request $request, string $handover): RedirectResponse
    {
        $doc = $this->find($request, $handover);
        $this->service->cancel($doc, $request->user());

        return redirect()->route('handovers.show', $doc)->with('status', __('Handover cancelled. The devices are free again.'));
    }

    private function find(Request $request, string $id): Handover
    {
        return Handover::visibleTo($request->user())->findOrFail($id);
    }

    private function device(Asset $a): array
    {
        return ['id' => $a->id, 'model' => $a->product?->name, 'serial' => $a->serial, 'inventory' => $a->inventory_number,
            'place' => $a->placeName(), 'person' => $a->responsible?->name];
    }
}
