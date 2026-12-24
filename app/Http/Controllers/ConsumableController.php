<?php

namespace App\Http\Controllers;

use App\Models\Asset;
use App\Models\Branch;
use App\Models\Category;
use App\Models\Consumable;
use App\Models\ConsumableMovement;
use App\Models\LabelTemplate;
use App\Models\Unit;
use App\Models\Warehouse;
use App\Services\ConsumableService;
use App\Services\Marketplace;
use App\Support\Visibility;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** "Consumables": items, stock per warehouse, low-stock alerts, transfer / issue / write off (receiving: consumable receipts). */
class ConsumableController extends Controller
{
    public function __construct(private ConsumableService $consumables) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        $warehouses = Warehouse::visibleTo($user)->orderBy('name')->get();
        $filters = $request->validate(['q' => ['nullable', 'string', 'max:100'], 'type' => ['nullable', Rule::in(Consumable::TYPES)], 'category' => ['nullable', 'integer']]);
        $all = Consumable::with(['unit', 'category'])->orderBy('name')->get();
        // A category filter shows items for it, its parent (fits all its subcategories) and its subcategories.
        $cat = filled($filters['category'] ?? null) ? Category::find($filters['category']) : null;
        $catIds = $cat ? array_merge([$cat->id], array_filter([$cat->parent_id]), $cat->children()->pluck('id')->all()) : null;
        $term = mb_strtolower($filters['q'] ?? '');
        $items = $all->filter(fn ($c) => ($term === '' || str_contains(mb_strtolower(implode(' ', [$c->name, $c->official_name, $c->sku, ...array_values($c->codes())])), $term))
            && (empty($filters['type']) || $c->type === $filters['type'])
            && ($catIds === null || in_array($c->category_id, $catIds, true)))->values();
        $levels = $this->consumables->levels(null, Visibility::warehouseIds($user));

        return view('consumables.index', [
            'items' => $items,
            'all' => $all,
            'filters' => $filters,
            'warehouses' => $warehouses,
            'levels' => $levels,
            'perMonth' => $this->consumables->perMonth(null, Visibility::branchIds($user)),
            'low' => $this->consumables->lowStock($all, $levels)->pluck('id')->all(),
            'branches' => Branch::visibleTo($user)->orderBy('name')->get(['id', 'name']),
            'editing' => $request->query('edit') ? $all->firstWhere('id', $request->query('edit')) : null,
            'units' => Unit::orderBy('id')->get(),
            'labelSizes' => LabelTemplate::orderBy('type')->orderBy('width_mm')->orderBy('height_mm')->orderBy('length_m')->get(),
            'categories' => Category::forConsumables(),
            'consumableCategories' => Category::consumableTree(),
        ]);
    }

    public function show(Request $request, Consumable $consumable): View
    {
        $user = $request->user();
        $consumable->load(['unit', 'category']);
        $warehouses = Warehouse::visibleTo($user)->orderBy('name')->get();

        $byBranch = ConsumableMovement::where('consumable_id', $consumable->id)->where('type', ConsumableMovement::ISSUE)
            ->where('created_at', '>=', now()->subDays(ConsumableService::ESTIMATE_DAYS))
            ->when(Visibility::branchIds($user) !== null, fn ($q) => $q->whereIn('branch_id', Visibility::branchIds($user)))
            ->selectRaw('branch_id, sum(quantity) as total')->groupBy('branch_id')->orderByDesc('total')
            ->with('branch')->get();

        return view('consumables.show', [
            'item' => $consumable,
            'warehouses' => $warehouses,
            'levels' => $this->consumables->levels(collect([$consumable->id]), Visibility::warehouseIds($user))[$consumable->id] ?? [],
            'perMonth' => $this->consumables->perMonth(collect([$consumable->id]), Visibility::branchIds($user))[$consumable->id] ?? null,
            'byBranch' => $byBranch,
            'history' => $this->visibleMovements($request)->where('consumable_id', $consumable->id)
                ->with(['fromWarehouse', 'toWarehouse', 'branch', 'asset', 'user'])->latest('created_at')->paginate(30),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('catalog.manage');
        $item = Consumable::create($this->validated($request) + ['user_id' => $request->user()->id]);
        $this->market($request, $item->on_market);

        return redirect()->route('consumables.index')->with('status', __('Saved: :name', ['name' => $item->name]));
    }

    public function update(Request $request, Consumable $consumable): RedirectResponse
    {
        Gate::authorize('catalog.manage');
        $consumable->update($this->validated($request, $consumable));
        $this->market($request, $consumable->on_market);

        return redirect()->route('consumables.index')->with('status', __('Saved: :name', ['name' => $consumable->name]));
    }

    public function destroy(Consumable $consumable): RedirectResponse
    {
        Gate::authorize('catalog.manage');

        if (ConsumableMovement::where('consumable_id', $consumable->id)->exists()) {
            return back()->with('error', __('This item has movements and cannot be deleted.'));
        }

        $consumable->delete();

        return redirect()->route('consumables.index')->with('status', __('Deleted.'));
    }

    /** Transfer, issue to a branch (optionally for a device by serial) or write off. Deliveries come in with consumable receipts. */
    public function move(Request $request): RedirectResponse
    {
        Gate::authorize('stock.manage');
        $holding = $request->user()->holding_id;
        $data = $request->validate([
            'action' => ['required', Rule::in([ConsumableMovement::TRANSFER, ConsumableMovement::ISSUE, ConsumableMovement::WRITE_OFF])],
            'consumable_id' => ['required', 'string', Rule::exists('consumables', 'id')->where('holding_id', $holding)],
            'warehouse_id' => ['required', 'string', Rule::exists('locations', 'id')->where('type', 'warehouse')->where('holding_id', $holding)],
            'to_warehouse_id' => ['nullable', 'required_if:action,transfer', 'string', Rule::exists('locations', 'id')->where('type', 'warehouse')->where('holding_id', $holding)],
            'branch_id' => ['nullable', 'required_if:action,issue', 'string', Rule::exists('locations', 'id')->where('type', 'branch')->where('holding_id', $holding)],
            'serial' => ['nullable', 'string', 'max:100'],
            'quantity' => ['required', 'numeric', 'max:99999999'],
            'comment' => ['nullable', 'string', 'max:1000'],
        ]);

        $item = Consumable::with('unit')->findOrFail($data['consumable_id']);
        $warehouse = Warehouse::findOrFail($data['warehouse_id']);
        $qty = (float) $data['quantity'];
        $user = $request->user();

        match ($data['action']) {
            ConsumableMovement::TRANSFER => $this->consumables->transfer($item, $warehouse, Warehouse::findOrFail($data['to_warehouse_id']), $qty, $user, $data['comment'] ?? null),
            ConsumableMovement::ISSUE => $this->consumables->issue($item, $warehouse, Branch::findOrFail($data['branch_id']), $qty, $user, $this->device($request, $data['serial'] ?? null), $data['comment'] ?? null),
            ConsumableMovement::WRITE_OFF => $this->consumables->writeOff($item, $warehouse, $qty, $user, $data['comment'] ?? null),
        };

        $back = back()->with('status', __('Done: :action, :qty :unit :item.', [
            'action' => __('cmove.'.$data['action']), 'qty' => Consumable::qty($qty), 'unit' => $item->unit->label(), 'item' => $item->name,
        ]));

        // Low-stock alert right after the change.
        $total = array_sum($this->consumables->levels(collect([$item->id]))[$item->id] ?? []);
        if ($item->min_stock !== null && $total < $item->min_stock) {
            $back->with('error', __('Low stock: :item, :qty :unit left (minimum :min).', [
                'item' => $item->name, 'qty' => Consumable::qty($total), 'unit' => $item->unit->label(), 'min' => Consumable::qty($item->min_stock),
            ]));
        }

        return $back;
    }

    /** Installed device by serial, among those the user may see (optional). */
    private function device(Request $request, ?string $serial): ?Asset
    {
        if (blank($serial)) {
            return null;
        }

        $matches = Asset::visibleTo($request->user())->identifiedBy($serial)->where('status', Asset::INSTALLED)->get();
        if ($matches->isEmpty()) {
            throw ValidationException::withMessages(['serial' => __('No installed device with this serial number.')]);
        }

        return $matches->firstWhere('branch_id', $request->input('branch_id')) ?? $matches->first();
    }

    /** Movements in the user's warehouses or branches. */
    private function visibleMovements(Request $request): Builder
    {
        $user = $request->user();
        $query = ConsumableMovement::query();
        if (Visibility::limited($user)) {
            $wh = Visibility::warehouseIds($user);
            $br = Visibility::branchIds($user);
            $query->where(fn ($q) => $q->whereIn('from_warehouse_id', $wh)->orWhereIn('to_warehouse_id', $wh)->orWhereIn('branch_id', $br));
        }

        return $query;
    }

    /** The first item shown on the Marketplace starts the company's free period. */
    private function market(Request $request, ?bool $listed): void
    {
        if ($listed && $request->user()->holding->sells()) {
            app(Marketplace::class)->listed($request->user()->holding);
        }
    }

    private function validated(Request $request, ?Consumable $item = null): array
    {
        // The category (master list) decides the type; size fields depend on it: pieces (width × height, per roll) or a strip (width × length).
        $category = Category::consumable()->find($request->input('consumable_category_id'));
        $request->merge(['type' => $category?->consumable_type ?? $item?->type ?? 'receipt']);
        $pieces = in_array($request->input('type'), Consumable::PIECES, true);
        $request->merge($pieces ? ['length_m' => null] : ['height_mm' => null, 'per_roll' => null]);
        // Only labels come in several columns.
        $request->merge(['columns' => $request->input('type') === 'label' ? ($request->input('columns') ?: 1) : 1]);
        // Only price tags have a mark; only a notch has a width.
        $mark = $request->input('type') === 'price_tag' ? $request->input('mark') : null;
        $request->merge(['mark' => $mark, 'mark_mm' => in_array($mark, ['notch_sides', 'notch_center'], true) ? $request->input('mark_mm') : null]);

        $data = $request->validate([
            'consumable_category_id' => ['required', 'integer', Rule::exists('categories', 'id')->whereNotNull('consumable_type')],
            'name' => ['required', 'string', 'max:255', Rule::unique('consumables')->where('holding_id', $request->user()->holding_id)->ignore($item?->id)],
            'type' => ['required', Rule::in(Consumable::TYPES)],
            // Only categories marked "Uses consumables" by the super admin (an item keeps the one it has).
            'category_id' => ['nullable', 'integer', Rule::exists('categories', 'id')->where(fn ($q) => $q->where('uses_consumables', true)->when($item?->category_id, fn ($w, $id) => $w->orWhere('id', $id)))],
            'width_mm' => ['nullable', 'numeric', 'gt:0', 'max:9999'],
            'height_mm' => ['nullable', 'numeric', 'gt:0', 'max:9999'],
            'columns' => ['required', 'integer', 'between:1,20'],
            'mark' => ['nullable', Rule::in(LabelTemplate::MARKS)],
            'mark_mm' => ['nullable', 'integer', 'between:1,100'],
            'per_roll' => ['nullable', 'integer', 'min:1', 'max:1000000'],
            'length_m' => ['nullable', 'numeric', 'gt:0', 'max:99999'],
            'unit_id' => ['required', 'integer', 'exists:units,id'],
            'sku' => ['nullable', 'string', 'max:100'],
            'min_stock' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
            'on_market' => ['nullable', 'boolean'],
        ] + Consumable::codeRules($request->user(), $item));

        // Sizes come only from the super admin's "Consumable sizes"; an item keeps the size it already has.
        if (! $this->knownSize($data) && ! ($item && $this->sameSize($item, $data))) {
            throw ValidationException::withMessages(['size' => __('Choose a size. Need another size or type? Write to Ventory.')]);
        }

        $data['on_market'] = (bool) ($data['on_market'] ?? false);
        if (! $request->user()->holding->sells()) {
            unset($data['on_market']); // only an approved seller lists items (Company profile → We sell)
        }

        return $data;
    }

    private function knownSize(array $d): bool
    {
        $strip = in_array($d['type'], ['receipt', 'ribbon'], true);

        return LabelTemplate::where('type', $d['type'])->where('width_mm', $d['width_mm'] ?? 0)
            ->when($strip, fn ($q) => $q->where('length_m', $d['length_m'] ?? 0), fn ($q) => $q->where('height_mm', $d['height_mm'] ?? 0)->where('columns', $d['columns']))
            ->when($d['type'] === 'price_tag', fn ($q) => $q->where('mark', $d['mark'])->where(fn ($m) => $m->where('mark_mm', $d['mark_mm'])->when($d['mark_mm'] === null, fn ($n) => $n->orWhereNull('mark_mm'))))
            ->exists();
    }

    private function sameSize(Consumable $item, array $d): bool
    {
        return $item->type === $d['type'] && (float) $item->width_mm === (float) ($d['width_mm'] ?? 0) && (float) $item->height_mm === (float) ($d['height_mm'] ?? 0)
            && (float) $item->length_m === (float) ($d['length_m'] ?? 0) && $item->columns === (int) $d['columns'] && $item->mark === $d['mark'];
    }
}
