<?php

namespace App\Http\Controllers;

use App\Models\Asset;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** "Installed base" is now part of the Devices page (StockController::index). */
class InstalledController extends Controller
{
    /** Old address: the installed base is part of the Devices page now. */
    public function index(Request $request): RedirectResponse
    {
        return redirect()->route('stock.index', array_filter([
            'status' => Asset::INSTALLED,
            'place' => $request->query('branch') ? 'br:'.$request->query('branch') : null,
            'region' => $request->query('region'),
            'product' => $request->query('product'),
            'days' => $request->query('days'),
            'q' => $request->query('q'),
        ]));
    }
}
