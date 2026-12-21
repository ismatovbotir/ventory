<?php

namespace App\Http\Controllers;

use App\Models\Asset;
use App\Models\LabelTemplate;
use App\Models\StockReceipt;
use App\Services\LabelService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * "Labels": print QR labels for ticked devices (Devices), all devices of ticked models (Model catalog)
 * or of ticked posted receipts (Receipts). Size from the super admin's label sizes; roll or A4.
 */
class LabelController extends Controller
{
    /** Devices that can still get a label. */
    private const LABELLED = [Asset::IN_WH, Asset::FAULTY, Asset::INSTALLED, Asset::IN_SERVICE, Asset::FITTED];

    public function __construct(private LabelService $labels) {}

    public function index(Request $request): View
    {
        Gate::authorize('stock.manage');
        $user = $request->user();
        $data = $request->validate([
            'assets' => ['nullable', 'array', 'max:500'], 'assets.*' => ['string'],
            'products' => ['nullable', 'array', 'max:100'], 'products.*' => ['string'],
            'receipts' => ['nullable', 'array', 'max:100'], 'receipts.*' => ['string'],
            'template' => ['nullable', 'integer'],
            'layout' => ['nullable', Rule::in(['roll', 'a4'])],
            'copies' => ['nullable', 'integer', 'min:1', 'max:10'],
        ]);
        $receipts = StockReceipt::visibleTo($user)->whereKey($data['receipts'] ?? [])->where('status', StockReceipt::POSTED)->pluck('id');
        $picked = filled($data['assets'] ?? null) || filled($data['products'] ?? null) || $receipts->isNotEmpty();
        $assets = ! $picked ? collect() : Asset::visibleTo($user)
            ->where(fn ($q) => $q->whereIn('assets.id', $data['assets'] ?? [])
                ->orWhere(fn ($p) => $p->whereIn('product_id', $data['products'] ?? [])->whereIn('status', self::LABELLED))
                ->orWhereIn('receipt_id', $receipts))
            ->with('product')->orderBy('product_id')->orderBy('inventory_number')->limit(500)->get();
        $templates = LabelTemplate::where('type', 'label')->where('columns', 1)->orderBy('width_mm')->orderBy('height_mm')->get();

        return view('labels.index', [
            'assets' => $this->labels->tokens($assets),
            'templates' => $templates,
            'template' => $templates->firstWhere('id', (int) ($data['template'] ?? 0)) ?? $templates->firstWhere('height_mm', 40) ?? $templates->first(),
            'layout' => $data['layout'] ?? 'roll',
            'copies' => (int) ($data['copies'] ?? 1),
            'company' => $user->holding->company,
            'query' => array_filter(['assets' => $data['assets'] ?? null, 'products' => $data['products'] ?? null, 'receipts' => $data['receipts'] ?? null]),
        ]);
    }

    /** A new QR token: labels printed before stop working. */
    public function renew(Request $request, Asset $asset): RedirectResponse
    {
        Gate::authorize('stock.manage');
        abort_unless(Asset::visibleTo($request->user())->whereKey($asset->id)->exists(), 404);
        $this->labels->renew($asset);

        return back()->with('status', __('New QR code made. Print a new label: the old one no longer opens the device.'));
    }
}
