<?php

namespace App\Http\Controllers;

use App\Models\Area;
use App\Models\Asset;
use App\Models\Branch;
use App\Models\Spot;
use App\Models\Warehouse;
use App\Support\PlaceCode;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * The page a place's QR code opens (/p/{code}): a warehouse, branch, area or spot, its responsible person
 * and the devices there. Only for signed-in users of the company who may see that place; others get 404.
 */
class PlaceController extends Controller
{
    public function show(Request $request, string $code): View
    {
        $user = $request->user();
        $id = PlaceCode::id($code) ?? abort(404);

        if ($location = Warehouse::visibleTo($user)->with('responsible')->find($id) ?? Branch::visibleTo($user)->with('mainArea.responsible')->find($id)) {
            $kind = $location->isWarehouse() ? 'warehouse' : 'branch';
            $branch = $kind === 'branch' ? $location : null;
            $place = $location;
            $responsible = $location->responsible?->name; // a warehouse: its user; a branch: the person of its main area
            $devices = Asset::visibleTo($user)->where($kind === 'warehouse' ? 'warehouse_id' : 'branch_id', $location->id);
        } else {
            $place = PlaceCode::find($id, $user) ?? abort(404);
            $kind = $place instanceof Area ? 'area' : 'spot';
            $branch = $place->branch;
            $area = $place instanceof Spot ? $place->area : $place;
            $responsible = $area?->responsible?->name;
            $devices = Asset::visibleTo($user)->where($kind === 'area' ? 'area_id' : 'spot_id', $place->id);
        }

        return view('places.show', [
            'place' => $place, 'kind' => $kind, 'branch' => $branch, 'area' => $area ?? null, 'responsible' => $responsible,
            'devices' => $devices->whereNotIn('status', [Asset::WRITTEN_OFF, Asset::RETURNED])->with(['product', 'responsible', 'area', 'spot'])
                ->orderBy('product_id')->orderBy('inventory_number')->limit(500)->get(),
        ]);
    }
}
