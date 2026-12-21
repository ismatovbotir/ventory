<?php

namespace App\Http\Controllers;

use App\Models\Asset;
use App\Models\AssetMovement;
use App\Services\StockService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** "Movement log": every receive, transfer, issue, return and write-off. */
class MovementController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'type' => ['nullable', Rule::in(AssetMovement::TYPES)],
        ]);

        $visible = Asset::visibleTo($request->user())->select('id');

        $movements = AssetMovement::query()
            ->whereIn('asset_id', $visible)
            ->with(['asset.product', 'user', 'fromWarehouse', 'toWarehouse', 'fromBranch', 'toBranch', 'toArea', 'toSpot', 'toEmployee'])
            ->when($filters['type'] ?? null, fn ($q, $type) => $q->where('type', $type))
            ->when($filters['q'] ?? null, fn ($q, $term) => $q->whereHas('asset', fn ($a) => $a
                ->where('serial', 'like', '%'.StockService::normalize($term).'%')
                ->orWhere('inventory_number', 'like', "%{$term}%")))
            ->latest('created_at')
            ->latest('id')
            ->paginate(50)
            ->withQueryString();

        return view('movements.index', ['movements' => $movements, 'filters' => $filters, 'types' => AssetMovement::TYPES]);
    }
}
