<?php

namespace App\Http\Controllers;

use App\Models\Asset;
use App\Models\AssetMovement;
use App\Services\StockService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * "ERP numbers": find a device by serial, inventory number, system id or ERP number and enter
 * the number the company's ERP gives it (assets.erp_number). Scanner friendly: search → number → Enter → next.
 */
class ErpNumberController extends Controller
{
    public function __construct(private StockService $stock) {}

    public function index(Request $request): View
    {
        Gate::authorize('stock.manage');
        $user = $request->user();
        $q = trim((string) ($request->validate(['q' => ['nullable', 'string', 'max:100']])['q'] ?? ''));

        return view('stock.erp', [
            'q' => $q,
            'found' => $q === '' ? collect() : Asset::visibleTo($user)->identifiedBy($q)->with(['product', 'warehouse', 'branch'])->limit(20)->get(),
            'recent' => AssetMovement::where('type', AssetMovement::ERP)
                ->whereHas('asset', fn ($a) => $a->visibleTo($user))
                ->with(['asset.product', 'user'])->latest('created_at')->latest('id')->limit(20)->get(),
        ]);
    }

    public function update(Request $request, Asset $asset): RedirectResponse
    {
        Gate::authorize('stock.manage');
        abort_unless(Asset::visibleTo($request->user())->whereKey($asset->id)->exists(), 404);
        $data = $request->validate(['erp_number' => ['nullable', 'string', 'max:100']]);
        $this->stock->setErpNumber($asset, $data['erp_number'] ?? null, $request->user());

        return redirect()->route('stock.erp')->with('status', __('ERP number saved: :device', ['device' => $asset->product->name.' · '.($asset->serial ?? $asset->inventory_number)]));
    }
}
