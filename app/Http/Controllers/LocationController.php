<?php

namespace App\Http\Controllers;

use App\Models\Area;
use App\Models\Asset;
use App\Models\AssetMovement;
use App\Models\Branch;
use App\Models\Consumable;
use App\Models\Employee;
use App\Models\Handover;
use App\Models\Location;
use App\Models\Region;
use App\Models\Role;
use App\Models\Stocktake;
use App\Models\Ticket;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\ConsumableService;
use App\Support\Address;
use App\Support\MapLink;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * "Locations": the company's warehouses and branches in one list, added and
 * edited in one modal. Every branch has a serving warehouse (the central one by
 * default). The type can't change once a location exists.
 */
class LocationController extends Controller
{
    public function __construct(private ConsumableService $consumables) {}

    private const ABILITY = [Location::WAREHOUSE => 'warehouses.manage', Location::BRANCH => 'branches.manage'];

    public function index(Request $request): View
    {
        $user = $request->user();
        $filters = $request->validate(['type' => ['nullable', Rule::in(Location::TYPES)], 'warehouse' => ['nullable', 'string']]);
        $type = $filters['type'] ?? null;

        $warehouses = Warehouse::visibleTo($user)->with(['region', 'city', 'branch', 'responsible'])->orderByDesc('is_central')->orderBy('name')->get();
        $branches = Branch::visibleTo($user)->with(['region', 'city', 'servingWarehouse', 'mainArea.responsible', 'areas'])->orderBy('name')->get();

        // Devices per place and model.
        $stock = Asset::visibleTo($user)->whereIn('status', [Asset::IN_WH, Asset::FAULTY, Asset::INSTALLED])->with('product:id,name')
            ->selectRaw('coalesce(warehouse_id, branch_id) as place_id, product_id, count(*) as total')
            ->groupBy('place_id', 'product_id')->orderByDesc('total')->get()->groupBy('place_id');

        $serving = $filters['warehouse'] ?? null;

        return view('locations.index', [
            'locations' => ($type === Location::BRANCH || $serving ? collect() : collect($warehouses))
                ->concat($type === Location::WAREHOUSE ? [] : $branches->when($serving, fn ($b) => $b->where('warehouse_id', $serving))),
            'warehouses' => $warehouses,
            'branches' => $branches,
            'serves' => $branches->countBy('warehouse_id'),
            'stock' => $stock,
            'filters' => $filters,
            // Opened from the location's own page: closing the form goes back there.
            'back' => $request->query('from') === 'page' && $request->query('edit') ? route('locations.show', $request->query('edit')) : route('locations.index'),
            'editing' => $request->query('edit') ? Location::findOrFail($request->query('edit')) : null,
            'employees' => Employee::active()->orderBy('name')->get(['id', 'name', 'position']),
            'adding' => in_array($request->query('add'), Location::TYPES, true) ? $request->query('add') : null,
            'regions' => Region::with(['country', 'cities' => fn ($q) => $q->orderBy('ru')])->orderBy('country_id')->orderBy('ru')->get(),
            'people' => User::active()->where('holding_id', $user->holding_id)->orderBy('name')->get(['id', 'name']),
            'owner' => $this->owner($user->holding_id),
        ]);
    }

    /** One location: details, areas and spots of a branch, its devices and waiting handovers. */
    public function show(Request $request, string $location): View
    {
        $user = $request->user();
        $place = Warehouse::visibleTo($user)->with(['region', 'city', 'branch', 'responsible'])->find($location)
            ?? Branch::visibleTo($user)->with(['region', 'city', 'servingWarehouse', 'mainArea.responsible', 'areas.spots', 'areas.responsible'])->findOrFail($location);

        $wh = $place->isWarehouse();
        $installed = fn () => Asset::visibleTo($user)->where('branch_id', $place->id)->where('status', Asset::INSTALLED);
        $stock = Asset::visibleTo($user)->at($place->id)->with('product:id,name')
            ->selectRaw('product_id, status, count(*) as total')->groupBy('product_id', 'status')->orderByDesc('total')->get();
        $counts = fn () => Stocktake::visibleTo($user)->where('location_id', $place->id)->latest('number');
        $openCount = $counts()->where('status', '!=', Stocktake::FINISHED)->first();
        $levels = $wh ? collect($this->consumables->levels(null, [$place->id]))->map(fn ($l) => $l[$place->id] ?? 0)->filter(fn ($n) => $n > 0) : collect();
        $devices = fn (array $more = []) => route('stock.index', ['place' => ($wh ? 'wh:' : 'br:').$place->id] + $more);

        $faulty = $stock->where('status', Asset::FAULTY)->sum('total');
        $unverified = $wh ? 0 : $installed()->unverifiedFor(30)->count();
        $tickets = Ticket::visibleTo($user)->open()->where($wh ? 'warehouse_id' : 'branch_id', $place->id)->count();

        return view('locations.show', [
            'location' => $place,
            'canEdit' => $user->can(self::ABILITY[$place->type]),
            'others' => Location::whereIn('id', [...Warehouse::visibleTo($user)->pluck('id'), ...Branch::visibleTo($user)->pluck('id')])
                ->orderByDesc('type')->orderBy('name')->get(['id', 'name']),
            'cards' => [
                ['label' => __('Devices'), 'value' => $stock->sum('total'), 'url' => $devices()],
                $wh ? ['label' => __('Faulty'), 'value' => $faulty, 'url' => $devices(['status' => Asset::FAULTY]), 'warn' => $faulty > 0]
                    : ['label' => __('Not verified for 30 days'), 'value' => $unverified, 'url' => $devices(['days' => 30]), 'warn' => $unverified > 0],
                ['label' => __('Open tickets'), 'value' => $tickets, 'url' => route('tickets.index', [$wh ? 'warehouse' : 'branch' => $place->id])],
                $openCount ? ['label' => __('Count in progress'), 'value' => $openCount->code(), 'url' => route('stocktakes.show', $openCount)]
                    : ['label' => __('Last inventory count'), 'value' => $counts()->first()?->date->format('d.m.Y') ?? '—', 'url' => route('stocktakes.index', ['location' => $place->id])],
            ],
            'openCount' => $openCount,
            'serves' => $wh ? Branch::visibleTo($user)->where('warehouse_id', $place->id)->orderBy('name')->get(['id', 'name']) : collect(),
            'employees' => Employee::active()->orderBy('name')->get(['id', 'name', 'position']),
            'editingArea' => $wh ? null : $place->areas->firstWhere('id', $request->query('area')),
            'editingSpot' => $wh ? null : $place->areas->flatMap->spots->firstWhere('id', $request->query('spot')),
            'perArea' => $wh ? collect() : $installed()->selectRaw('area_id, count(*) as n')->groupBy('area_id')->pluck('n', 'area_id'),
            'perSpot' => $wh ? collect() : $installed()->whereNotNull('spot_id')->selectRaw('spot_id, count(*) as n')->groupBy('spot_id')->pluck('n', 'spot_id'),
            'stock' => $stock,
            'levels' => $levels,
            'consumables' => Consumable::with('unit')->whereKey($levels->keys())->orderBy('name')->get(),
            'waiting' => Handover::visibleTo($user)->where('status', Handover::WAITING)
                ->where(fn ($q) => $q->where('warehouse_id', $place->id)->orWhere('branch_id', $place->id))
                ->with('employee')->withCount('items')->latest('number')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $type = $request->validate(['type' => ['required', Rule::in(Location::TYPES)]])['type'];
        Gate::authorize(self::ABILITY[$type]);
        $data = $this->validated($request, $type);
        $location = DB::transaction(function () use ($type, $data) {
            $location = Location::create(['type' => $type] + collect($data)->except('employee_id')->all());
            $this->saveResponsible($location, $data);

            return $location;
        });

        return redirect()->route('locations.index')->with('status', __('Location added: :name', ['name' => $location->name]));
    }

    public function update(Request $request, Location $location): RedirectResponse
    {
        Gate::authorize(self::ABILITY[$location->type]);
        $data = $this->validated($request, $location->type, $location);
        DB::transaction(function () use ($location, $data) {
            $location->update(collect($data)->except('employee_id')->all());
            $this->saveResponsible($location, $data);
        });

        return redirect()->route('locations.show', $location)->with('status', __('Saved.'));
    }

    public function destroy(Location $location): RedirectResponse
    {
        Gate::authorize(self::ABILITY[$location->type]);

        $problem = $location->isWarehouse() ? $this->warehouseInUse($location) : $this->branchInUse($location);
        if ($problem) {
            return back()->with('error', $problem);
        }

        try {
            $location->delete();
        } catch (QueryException) { // receipts, consumables, tickets… still point to it
            return back()->with('error', __('This location is used in documents and cannot be deleted.'));
        }

        return redirect()->route('locations.index')->with('status', __('Deleted.'));
    }

    /** A branch's responsible person is kept on its main area; any employee can be chosen. */
    private function saveResponsible(Location $location, array $data): void
    {
        if (! $location->isWarehouse()) {
            Area::where('branch_id', $location->id)->where('is_main', true)->update(['employee_id' => $data['employee_id'] ?? null]);
        }
    }

    private function warehouseInUse(Location $location): ?string
    {
        return match (true) {
            $location->is_central => __('The central warehouse cannot be deleted.'),
            Branch::where('warehouse_id', $location->id)->exists() => __('This warehouse serves branches. Choose another warehouse for them first.'),
            Asset::where('warehouse_id', $location->id)->exists()
                || AssetMovement::where('from_warehouse_id', $location->id)->orWhere('to_warehouse_id', $location->id)->exists() => __('This warehouse has units or history and cannot be deleted.'),
            default => null,
        };
    }

    private function branchInUse(Location $location): ?string
    {
        return Asset::where('branch_id', $location->id)->exists() || Warehouse::where('branch_id', $location->id)->exists()
            || AssetMovement::where('from_branch_id', $location->id)->orWhere('to_branch_id', $location->id)->exists()
            ? __('This branch has devices, a warehouse or history and cannot be deleted.') : null;
    }

    private function validated(Request $request, string $type, ?Location $location = null): array
    {
        $holding = $request->user()->holding_id;
        $place = fn (string $t) => Rule::exists('locations', 'id')->where('type', $t)->where('holding_id', $holding);
        $rules = [
            'name' => ['required', 'string', 'max:255', Rule::unique('locations', 'name')->where('type', $type)->where('holding_id', $holding)->ignore($location?->id)],
            'region_id' => ['required', 'integer', 'exists:regions,id'],
            'city_id' => ['nullable', 'integer', Rule::exists('cities', 'id')->where('region_id', $request->integer('region_id'))],
            'district' => ['nullable', 'string', 'max:150'],
            'map_url' => MapLink::rules(),
        ];
        $working = fn (string $table) => ['nullable', 'string', Rule::exists($table, 'id')->where('holding_id', $holding)->whereNull('deactivated_at')];

        if ($type === Location::BRANCH) {
            // Not sent: keep the current one, else the central warehouse.
            $default = $location?->warehouse_id ?? Location::centralFor($holding)?->id;
            if ($default && ! $request->has('warehouse_id')) {
                $request->merge(['warehouse_id' => $default]);
            }
            $rules['warehouse_id'] = ['required', 'string', $place(Location::WAREHOUSE)];
            $rules['employee_id'] = $working('employees');
        } else {
            $rules += [
                'user_id' => $working('users'), // needs a login: the warehouse's tickets go to them
                'branch_id' => ['nullable', 'string', $place(Location::BRANCH)],
                'area' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
            ];
        }

        $data = $request->validate($rules, [
            'city_id.exists' => __('Choose a city in the selected region.'),
            'warehouse_id.required' => __('Choose the warehouse that serves this branch.'),
        ]);
        $fields = ['name' => $data['name'], 'region_id' => $data['region_id'], 'city_id' => $data['city_id'] ?? null,
            'district' => $data['district'] ?? null, 'address' => Address::compose($data['region_id'], $data['city_id'] ?? null, $data['district'] ?? null),
            ...MapLink::fields($data['map_url'] ?? null)];

        return $fields + ($type === Location::BRANCH
            ? ['warehouse_id' => $data['warehouse_id'], 'employee_id' => $data['employee_id'] ?? null]
            // A warehouse always has a responsible person: the owner unless someone else is chosen.
            : ['branch_id' => $data['branch_id'] ?? null, 'area' => $data['area'] ?? null, 'user_id' => $data['user_id'] ?? $this->owner($holding)]);
    }

    private function owner(string $holding): ?string
    {
        return User::where('holding_id', $holding)->whereHas('role', fn ($q) => $q->where('key', Role::OWNER))->value('id');
    }
}
