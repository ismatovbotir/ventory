<?php

namespace App\Http\Controllers;

use App\Models\Asset;
use App\Models\Branch;
use App\Models\Consumable;
use App\Models\ConsumableReceipt;
use App\Models\Employee;
use App\Models\Handover;
use App\Models\Offer;
use App\Models\Product;
use App\Models\Sale;
use App\Models\StockCorrection;
use App\Models\StockReceipt;
use App\Models\Stocktake;
use App\Models\Tender;
use App\Models\Ticket;
use App\Models\Warehouse;
use App\Services\StockService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * The search box in the top bar: a document number (RC-000012) opens the document, a device's serial or number
 * opens the device; anything else lists what was found in the company: devices, models, consumables, locations, employees.
 * Every list keeps its own rules about who sees what; a document page checks its permission itself.
 */
class SearchController extends Controller
{
    /** Document code prefix => [model, route of its page]. */
    private const DOCUMENTS = [
        'RC' => [StockReceipt::class, 'receipts.show'],
        'CN' => [ConsumableReceipt::class, 'consumable-receipts.show'],
        'CR' => [StockCorrection::class, 'corrections.show'],
        'HO' => [Handover::class, 'handovers.show'],
        'IC' => [Stocktake::class, 'stocktakes.show'],
        'TK' => [Ticket::class, 'tickets.show'],
        'TN' => [Tender::class, 'tenders.show'],
        'SL' => [Sale::class, 'sales.show'],
        'OF' => [Offer::class, 'offers.show'],
    ];

    private const LIMIT = 8;

    public function index(Request $request): View|RedirectResponse
    {
        $user = $request->user();
        $q = trim((string) ($request->validate(['q' => ['nullable', 'string', 'max:100']])['q'] ?? ''));
        if ($q === '') {
            return view('search.index', ['q' => '', 'groups' => []]);
        }

        // A document number: RC-000012, rc12, "TK 7".
        if (preg_match('/^([a-z]{2})[\s-]*0*(\d{1,9})$/i', $q, $m) && isset(self::DOCUMENTS[strtoupper($m[1])])) {
            [$model, $route] = self::DOCUMENTS[strtoupper($m[1])];
            $query = $model::query()->where('number', (int) $m[2]);
            if (method_exists($model, 'scopeVisibleTo')) {
                $query->visibleTo($user);
            }
            if ($model === Sale::class) {
                $query->where('holding_id', $user->holding_id); // the seller's number; a client finds its purchases in Incoming sales
            }
            if ($model === Offer::class) {
                $query->where('holding_id', $user->holding_id);
            }
            if ($found = $query->first()) {
                return redirect()->route($route, $found);
            }
        }

        $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $q).'%';
        $code = '%'.str_replace(['%', '_'], ['\%', '\_'], StockService::normalize($q)).'%';

        $devices = Asset::visibleTo($user)->with('product')
            ->where(fn ($w) => $w->where('serial', 'like', $code)->orWhere('inventory_number', 'like', $like)->orWhere('erp_number', 'like', $like)->orWhere('id', strtolower($q)))
            ->limit(self::LIMIT + 1)->get();
        $models = Product::whereAny(['name', 'part_number', ...Product::CODES], 'like', $like)->orderBy('name')->limit(self::LIMIT + 1)->get();
        $consumables = Consumable::whereAny(['name', 'sku'], 'like', $like)->orderBy('name')->limit(self::LIMIT + 1)->get();
        $places = Warehouse::visibleTo($user)->where('name', 'like', $like)->limit(self::LIMIT)->get()
            ->concat(Branch::visibleTo($user)->where('name', 'like', $like)->limit(self::LIMIT)->get());
        $people = $user->can('employees.manage') ? Employee::where(fn ($w) => $w->where('name', 'like', $like)->orWhere('phone', 'like', $like))->orderBy('name')->limit(self::LIMIT + 1)->get() : collect();

        // One device and nothing else: open it.
        if ($devices->count() === 1 && $models->isEmpty() && $consumables->isEmpty() && $places->isEmpty() && $people->isEmpty()) {
            return redirect()->route('stock.show', $devices->first());
        }

        $row = fn (string $title, ?string $sub, string $url) => compact('title', 'sub', 'url');
        $groups = array_filter([
            ['label' => 'Devices', 'icon' => 'devices', 'all' => route('stock.index', ['q' => $q]), 'more' => $devices->count() > self::LIMIT,
                'rows' => $devices->take(self::LIMIT)->map(fn (Asset $a) => $row($a->serial ?: $a->inventory_number, trim($a->product?->name.' · '.__('status.'.$a->status), ' ·'), route('stock.show', $a)))->all()],
            ['label' => 'Model catalog', 'icon' => 'list', 'all' => route('catalog.index', ['q' => $q]), 'more' => $models->count() > self::LIMIT,
                'rows' => $models->take(self::LIMIT)->map(fn (Product $p) => $row($p->name, $p->part_number, route('catalog.index', ['q' => $p->name])))->all()],
            ['label' => 'Consumables', 'icon' => 'paper-roll', 'all' => route('consumables.index', ['q' => $q]), 'more' => $consumables->count() > self::LIMIT,
                'rows' => $consumables->take(self::LIMIT)->map(fn (Consumable $c) => $row($c->name, $c->sku, route('consumables.show', $c)))->all()],
            ['label' => 'Locations', 'icon' => 'map-pin', 'all' => route('locations.index'), 'more' => false,
                'rows' => $places->map(fn ($l) => $row($l->name, $l->address, route('locations.show', $l)))->all()],
            ['label' => 'Employees', 'icon' => 'users', 'all' => $people->isEmpty() ? '' : route('employees.index', ['q' => $q]), 'more' => $people->count() > self::LIMIT,
                'rows' => $people->take(self::LIMIT)->map(fn (Employee $e) => $row($e->name, $e->position, route('employees.index', ['q' => $e->name])))->all()],
        ], fn ($g) => $g['rows']);

        return view('search.index', ['q' => $q, 'groups' => $groups]);
    }
}
