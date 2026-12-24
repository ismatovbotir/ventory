<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Consumable;
use App\Models\Holding;
use App\Models\MarketPayment;
use App\Models\Product;
use App\Services\Marketplace;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Super admin: companies on the Marketplace, their free and paid periods, and the payments received. */
class MarketController extends Controller
{
    public function __construct(private Marketplace $market) {}

    public function index(): View
    {
        $holdings = Holding::where(fn ($q) => $q->whereNotNull('market_from')->orWhereNotNull('market_paid_until'))->orderBy('name')->get();
        $count = fn (string $model) => $model::withoutGlobalScopes()->where('on_market', true)->whereIn('holding_id', $holdings->pluck('id'))
            ->groupBy('holding_id')->selectRaw('holding_id, count(*) as n')->pluck('n', 'holding_id');

        return view('admin.market.index', [
            'holdings' => $holdings,
            'products' => $count(Product::class),
            'consumables' => $count(Consumable::class),
            'payments' => MarketPayment::with(['holding', 'user'])->latest()->limit(50)->get(),
        ]);
    }

    public function pay(Request $request, Holding $holding): RedirectResponse
    {
        $data = $request->validate(['months' => ['required', 'integer', 'between:1,24'], 'comment' => ['nullable', 'string', 'max:255']]);
        $payment = $this->market->pay($holding, $data['months'], $request->user(), $data['comment'] ?? null);

        return back()->with('status', __('Payment recorded. Paid until :date.', ['date' => $payment->paid_until->format('d.m.Y')]));
    }
}
