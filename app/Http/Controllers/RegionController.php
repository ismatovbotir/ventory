<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Old address: regions and branches are part of the Devices page, areas and spots of Locations. */
class RegionController extends Controller
{
    public function index(Request $request): RedirectResponse
    {
        return redirect()->route('stock.index', array_filter([
            'place' => $request->query('branch') ? 'br:'.$request->query('branch') : null,
            'region' => $request->query('branch') ? null : $request->query('region'),
        ]));
    }
}
