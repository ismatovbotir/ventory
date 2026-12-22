<?php

namespace App\Http\Controllers;

use App\Models\Asset;
use App\Models\AssetMovement;
use App\Models\Branch;
use App\Models\Consumable;
use App\Models\PartReplacement;
use App\Models\Product;
use App\Models\Sale;
use App\Models\ServiceAgreement;
use App\Models\ServiceRequest;
use App\Models\User;
use App\Services\ConsumableService;
use App\Services\MaintenanceService;
use App\Support\Tenant;
use App\Support\Visibility;
use Illuminate\Contracts\Support\Renderable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class HomeController extends Controller
{
    /**
     * Tenant dashboard (layout from the Ventory admin mock). Everything is
     * limited to the user's company by the tenant scope, and branch staff
     * see only their branches. The super admin goes to the companies list.
     */
    public function index(Request $request): Renderable|RedirectResponse
    {
        $user = $request->user();

        if ($user->isSuperAdmin()) {
            return redirect()->route('admin.tenants.index');
        }
        if (! $user->holding->keepsStock()) {
            return $this->supplier($user);
        }

        $assets = fn () => Asset::visibleTo($user);
        $active = fn () => $assets()->whereNotIn('status', [Asset::WRITTEN_OFF, Asset::RETURNED]);

        $kpis = [
            ['label' => __('Devices total'), 'value' => $active()->count()],
            ['label' => __('status.in_wh'), 'value' => $assets()->where('status', Asset::IN_WH)->count()],
            ['label' => __('status.installed'), 'value' => $assets()->where('status', Asset::INSTALLED)->count()],
            ['label' => __('status.faulty'), 'value' => $assets()->where('status', Asset::FAULTY)->count()],
            ['label' => __('Branches'), 'value' => Branch::visibleTo($user)->count()],
        ];

        $byStatus = $active()
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->orderByDesc('total')
            ->pluck('total', 'status');

        // Alerts: faulty units waiting in warehouses, warranties ending within 30 days.
        $alerts = array_filter([
            $kpis[3]['value'] ? __(':count faulty devices are waiting in warehouses.', ['count' => $kpis[3]['value']]) : null,
            ($ending = $active()->whereBetween('warranty_until', [today(), today()->addDays(30)])->count())
                ? __('Warranty ends within 30 days for :count devices.', ['count' => $ending]) : null,
            ($unseen = $assets()->unverifiedFor(30)->count())
                ? __(':count installed devices were not verified for 30+ days.', ['count' => $unseen]) : null,
            ($overdue = app(MaintenanceService::class)->plan($assets()->where('status', Asset::INSTALLED)->with('product.category')->get(), $user->holding_id)->where('status', 'overdue')->count())
                ? __(':count maintenance tests are overdue.', ['count' => $overdue]) : null,
            $user->can('service.partners') && ($n = ServiceAgreement::where('state', ServiceAgreement::ACCEPTED)->whereDate('ends_on', '>=', today())->whereDate('ends_on', '<=', today()->addDays(ServiceAgreement::SOON_DAYS))->count())
                ? __('Service agreements that end within 30 days: :count.', ['count' => $n]) : null,
            $user->can('service.partners') && ($n = ServiceAgreement::toDo($user->holding_id))
                ? __('Service agreements that wait for you: :count.', ['count' => $n]) : null,
            $user->can('service.partners') && ($n = ServiceAgreement::where('holding_id', $user->holding_id)->where('state', ServiceAgreement::ACCEPTED)->whereDate('ends_on', '<', today())->whereHas('performers')->count())
                ? __('Ended agreements still chosen for maintenance: :count. Those tests are in-house now.', ['count' => $n]) : null,
            ($parts = PartReplacement::whereIn('asset_id', $assets()->select('id'))->whereBetween('warranty_until', [today(), today()->addDays(30)])->count())
                ? __('Part warranty ends within 30 days: :count.', ['count' => $parts]) : null,
            ($lowStock = $this->lowConsumables($user))
                ? __('Low stock: :count items are below the minimum.', ['count' => $lowStock]) : null,
        ]);

        $recentMoves = AssetMovement::whereIn('asset_id', $assets()->select('id'))
            ->with(['asset.product', 'user', 'fromWarehouse', 'toWarehouse', 'fromBranch', 'toBranch', 'toSpot'])
            ->latest('created_at')
            ->latest('id')
            ->limit(7)
            ->get();

        return view('home', compact('kpis', 'byStatus', 'alerts', 'recentMoves'));
    }

    /** A supplier keeps no stock: its dashboard counts its work (repairs, agreements, sales) and what it sells. */
    private function supplier(User $user): Renderable
    {
        $center = $user->holding_id;
        $repairs = Tenant::asSystem(fn () => ServiceRequest::where('center_holding_id', $center)->whereNot('status', ServiceRequest::CREATED)->open()->count());
        $waiting = ServiceAgreement::toDo($center);
        $rejected = Sale::soldBy($user)->where('status', Sale::REJECTED)->count();

        $kpis = [
            ['label' => __('Open repair requests'), 'value' => $repairs],
            ['label' => __('Service agreements that wait for you'), 'value' => $waiting],
            ['label' => __('Sales waiting for the client'), 'value' => Sale::soldBy($user)->where('status', Sale::SENT)->count()],
            ['label' => __('Products'), 'value' => Product::count()],
            ['label' => __('Consumables'), 'value' => Consumable::count()],
        ];
        $alerts = array_filter([
            $waiting ? __('Service agreements that wait for you: :count.', ['count' => $waiting]) : null,
            $rejected ? __('Sales rejected by the client: :count.', ['count' => $rejected]) : null,
        ]);

        return view('home', ['kpis' => $kpis, 'alerts' => $alerts, 'byStatus' => collect(), 'recentMoves' => collect(), 'supplier' => true]);
    }

    private function lowConsumables(User $user): int
    {
        $service = app(ConsumableService::class);
        $items = Consumable::whereNotNull('min_stock')->get();

        return $items->isEmpty() ? 0 : $service->lowStock($items, $service->levels($items->pluck('id'), Visibility::warehouseIds($user)))->count();
    }
}
