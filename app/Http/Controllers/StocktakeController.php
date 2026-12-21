<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\Location;
use App\Models\Stocktake;
use App\Models\StocktakeItem;
use App\Models\Warehouse;
use App\Services\StocktakeService;
use App\Support\PlaceCode;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Inventory counts, one location each. The rules are in App\Services\StocktakeService. */
class StocktakeController extends Controller
{
    public function __construct(private StocktakeService $service) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        $filters = $request->validate(['status' => ['nullable', Rule::in(Stocktake::STATUSES)], 'location' => ['nullable', 'string'], 'start' => ['nullable', 'string']]);

        return view('stocktakes.index', [
            'counts' => Stocktake::visibleTo($user)->with(['location', 'user'])
                ->withCount(['items as expected_count' => fn ($q) => $q->where('expected', true), 'items as scanned_count' => fn ($q) => $q->whereNotNull('scanned_at')])
                ->when($filters['status'] ?? null, fn ($q, $s) => $q->where('status', $s))
                ->when($filters['location'] ?? null, fn ($q, $l) => $q->where('location_id', $l))
                ->latest('number')->paginate(50)->withQueryString(),
            'warehouses' => Warehouse::visibleTo($user)->orderByDesc('is_central')->orderBy('name')->get(['id', 'name']),
            'branches' => Branch::visibleTo($user)->orderBy('name')->get(['id', 'name']),
            'filters' => $filters,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'location_id' => ['required', 'string', Rule::exists('locations', 'id')->where('holding_id', $request->user()->holding_id)],
            'date' => ['required', 'date', 'before_or_equal:today'],
            'comment' => ['nullable', 'string', 'max:1000'],
        ]);

        return redirect()->route('stocktakes.show', $this->service->start(Location::findOrFail($data['location_id']), $data, $request->user()));
    }

    public function show(Request $request, string $stocktake): View
    {
        $doc = $this->find($request, $stocktake)->load(['location', 'user', 'finisher', 'correction']);

        return view('stocktakes.show', ['doc' => $doc, 'place' => $request->string('place')->toString(),
            'branch' => $doc->isCounting() ? Branch::with('areas.spots')->find($doc->location_id) : null, 'groups' => $this->service->groups($doc)]);
    }

    /** One scan: a code, or an item marked by hand. */
    public function scan(Request $request, string $stocktake): JsonResponse|RedirectResponse
    {
        $doc = $this->find($request, $stocktake);
        $data = $request->validate(['code' => ['required_without:item', 'nullable', 'string', 'max:500'], 'item' => ['nullable', 'string'], 'place' => ['nullable', 'string', 'max:30']]);
        $at = $data['place'] ?? null;
        if (blank($data['item'] ?? null) && $doc->isCounting() && $place = $this->service->placeOf($doc, $data['code'], $request->user())) {
            return $this->answer($request, $doc, __('You are now at: :place', ['place' => $place->name]), 'place', ['value' => PlaceCode::value($place), 'name' => $place->name]);
        }

        $done = filled($data['item'] ?? null)
            ? $this->service->see($doc, $doc->items()->whereNotNull('asset_id')->findOrFail($data['item']), $request->user(), $at)
            : $this->service->scan($doc, $data['code'], $request->user(), $at);

        $asset = $done['item']->asset;
        $name = $asset ? trim($asset->product?->name.' '.($asset->serial ?? $asset->inventory_number)) : $done['item']->code;
        $text = $done['again'] ? __('Already counted') : __('count.'.$done['state']);

        if (! $done['again'] && $done['state'] === StocktakeItem::MISPLACED) {
            $name .= '. '.__('Registered at').': '.$asset->placeName();
        }

        return $this->answer($request, $doc, $text.': '.$name, $done['again'] ? 'again' : $done['state'], filled($at) ? ['value' => $at] : null);
    }

    public function undo(Request $request, string $stocktake, string $item): JsonResponse|RedirectResponse
    {
        $doc = $this->find($request, $stocktake);
        $this->service->undo($doc, $doc->items()->findOrFail($item), $request->user());

        return $this->answer($request, $doc, __('Taken back.'), 'again');
    }

    public function submit(Request $request, string $stocktake): RedirectResponse
    {
        $doc = $this->find($request, $stocktake);
        $this->service->submit($doc, $request->user());

        return redirect()->route('stocktakes.show', $doc)->with('status', __('Sent for review. An administrator finishes the count.'));
    }

    public function reopen(Request $request, string $stocktake): RedirectResponse
    {
        $doc = $this->find($request, $stocktake);
        $this->service->reopen($doc);

        return redirect()->route('stocktakes.show', $doc);
    }

    public function finish(Request $request, string $stocktake): RedirectResponse
    {
        $doc = $this->find($request, $stocktake);
        $data = $request->validate(['move' => ['array'], 'move.*' => ['string'], 'relocate' => ['array'], 'relocate.*' => ['string']]);
        $doc = $this->service->finish($doc, $data['move'] ?? [], $request->user(), $data['relocate'] ?? []);

        return redirect()->route('stocktakes.show', $doc)->with('status', $doc->correction_id
            ? __('Count finished. The missing devices are in a draft write-off: check it and post it.')
            : __('Count finished.'));
    }

    /** Administrators, or the one who started it while it is being counted. */
    public function destroy(Request $request, string $stocktake): RedirectResponse
    {
        $doc = $this->find($request, $stocktake);
        abort_unless(Gate::allows('stocktake.finish') || ($doc->isCounting() && $doc->user_id === $request->user()->id), 403);
        $this->service->delete($doc);

        return redirect()->route('stocktakes.index')->with('status', __('Deleted.'));
    }

    private function find(Request $request, string $id): Stocktake
    {
        return Stocktake::visibleTo($request->user())->findOrFail($id);
    }

    /** The page's script gets the message and the redrawn lists; a plain form goes back to the page. */
    private function answer(Request $request, Stocktake $doc, string $message, string $state, ?array $place = null): JsonResponse|RedirectResponse
    {
        $ok = in_array($state, [StocktakeItem::FOUND, 'again', 'place'], true);
        if (! $request->expectsJson()) {
            return redirect()->route('stocktakes.show', [$doc, 'place' => $place['value'] ?? null])->with($ok ? 'status' : 'error', $message);
        }

        return response()->json(['message' => $message, 'state' => $state, 'place' => $state === 'place' ? $place : null,
            'html' => view('stocktakes.lists', ['doc' => $doc->load('location'), 'groups' => $this->service->groups($doc)])->render()]);
    }
}
