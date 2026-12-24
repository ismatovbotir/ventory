<?php

namespace App\Http\Controllers;

use App\Models\Asset;
use App\Models\AssetMovement;
use App\Models\Branch;
use App\Models\Consumable;
use App\Models\Handover;
use App\Models\Offer;
use App\Models\PartReplacement;
use App\Models\Sale;
use App\Models\ServiceAgreement;
use App\Models\ServiceRequest;
use App\Models\StockReceipt;
use App\Models\Stocktake;
use App\Models\Ticket;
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
     * Company dashboard: what needs attention today (each line opens the page to act on), the numbers and the
     * latest movements. Everything is limited to the user's company by the tenant scope, branch staff see only
     * their branches, and a line is shown only to a role that may act on it. The super admin goes to the companies list.
     */
    public function index(Request $request): Renderable|RedirectResponse
    {
        $user = $request->user();

        if ($user->isSuperAdmin()) {
            return redirect()->route('admin.tenants.index');
        }
        $assets = fn () => Asset::visibleTo($user);
        $active = fn () => $assets()->whereNotIn('status', [Asset::WRITTEN_OFF, Asset::RETURNED]);
        $faulty = $assets()->where('status', Asset::FAULTY)->count();

        // Number cards open the filtered list.
        $kpis = [
            ['label' => __('Devices total'), 'value' => $active()->count(), 'url' => route('stock.index')],
            ['label' => __('status.in_wh'), 'value' => $assets()->where('status', Asset::IN_WH)->count(), 'url' => route('stock.index', ['status' => Asset::IN_WH])],
            ['label' => __('status.installed'), 'value' => $assets()->where('status', Asset::INSTALLED)->count(), 'url' => route('stock.index', ['status' => Asset::INSTALLED])],
            ['label' => __('status.faulty'), 'value' => $faulty, 'url' => route('stock.index', ['status' => Asset::FAULTY]), 'tone' => $faulty ? 'red' : null],
            ['label' => __('Branches'), 'value' => Branch::visibleTo($user)->count(), 'url' => route('locations.index')],
        ];

        $byStatus = $active()
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->orderByDesc('total')
            ->pluck('total', 'status');

        $recentMoves = AssetMovement::whereIn('asset_id', $assets()->select('id'))
            ->with(['asset.product', 'user', 'fromWarehouse', 'toWarehouse', 'fromBranch', 'toBranch', 'toSpot'])
            ->latest('created_at')
            ->latest('id')
            ->limit(7)
            ->get();

        return view('home', ['kpis' => $kpis, 'byStatus' => $byStatus, 'todo' => $this->todo($user, $faulty), 'recentMoves' => $recentMoves]);
    }

    /**
     * What needs attention today, most urgent first: [tone (red, amb, blue), count, text, link]. A line is shown only
     * to those who may act on it, and only when its count is not zero.
     */
    private function todo(User $user, int $faulty): array
    {
        $assets = fn () => Asset::visibleTo($user);
        $active = fn () => $assets()->whereNotIn('status', [Asset::WRITTEN_OFF, Asset::RETURNED]);
        $holding = $user->holding;
        $soon = [today(), today()->addDays(30)];
        $lines = [];
        $add = function (bool $may, string $tone, callable $count, string $text, string $url) use (&$lines) {
            if ($may && ($n = (int) $count()) > 0) {
                $lines[] = ['tone' => $tone, 'count' => $n, 'text' => __($text, ['count' => $n]), 'url' => $url];
            }
        };

        // Overdue and broken.
        $add(true, 'red', fn () => app(MaintenanceService::class)->plan($assets()->where('status', Asset::INSTALLED)->with('product.category')->get(), $user->holding_id)->where('status', 'overdue')->count(),
            ':count maintenance tests are overdue.', route('maintenance.index'));
        $add(true, 'red', fn () => $faulty, ':count faulty devices are waiting in warehouses.', route('stock.index', ['status' => Asset::FAULTY]));
        $add(true, 'red', fn () => $this->lowConsumables($user), 'Low stock: :count items are below the minimum.', route('consumables.index'));

        // Waiting for this company's answer.
        $add($user->can('tickets.manage'), 'amb', fn () => Ticket::visibleTo($user)->where('status', Ticket::NEW)->count(), 'New tickets: :count.', route('tickets.index'));
        $add($user->can('purchases.accept'), 'amb', fn () => Sale::boughtBy($user)->where('status', Sale::SENT)->count(), 'Incoming sales that wait for you: :count.', route('purchases.index'));
        $add($user->can('purchasing.manage'), 'amb', fn () => Offer::where('buyer_holding_id', $holding->id)->where('status', Offer::OFFERED)->count(), 'Offers to compare in your tenders: :count.', route('tenders.index'));
        $add($user->can('offers.manage') && $holding->sells(), 'amb', fn () => Offer::where('holding_id', $holding->id)->where('status', Offer::REQUESTED)->count(), 'Tenders that wait for your offer: :count.', route('offers.index'));
        $add($user->can('sales.manage') && $holding->sells(), 'amb', fn () => Sale::soldBy($user)->where('status', Sale::REJECTED)->count(), 'Sales rejected by the client: :count.', route('sales.index', ['status' => Sale::REJECTED]));
        $add($user->can('service.manage') && $holding->services(), 'amb', fn () => Tenant::asSystem(fn () => ServiceRequest::where('center_holding_id', $holding->id)->whereNot('status', ServiceRequest::CREATED)->open()->count()),
            'Repair requests in work: :count.', route('repairs.index'));
        $add($user->can('service.partners'), 'amb', fn () => ServiceAgreement::toDo($holding->id), 'Service agreements that wait for you: :count.', route('agreements.index'));
        $add($user->can('handovers.confirm'), 'amb', fn () => Handover::visibleTo($user)->where('status', Handover::WAITING)->count(), 'Handovers waiting for confirmation: :count.', route('handovers.index', ['status' => Handover::WAITING]));
        $add($user->can('stock.manage'), 'amb', fn () => StockReceipt::visibleTo($user)->where('status', StockReceipt::DRAFT)->count(), 'Draft receipts not posted: :count.', route('receipts.index', ['status' => StockReceipt::DRAFT]));
        $add($user->can('stocktake.finish'), 'amb', fn () => Stocktake::visibleTo($user)->where('status', Stocktake::REVIEW)->count(), 'Inventory counts to finish: :count.', route('stocktakes.index'));

        // Coming up.
        $add(true, 'blue', fn () => $assets()->unverifiedFor(30)->count(), ':count installed devices were not verified for 30+ days.', route('stock.index', ['status' => Asset::INSTALLED, 'days' => 30]));
        $add(true, 'blue', fn () => $active()->whereBetween('warranty_until', $soon)->count(), 'Warranty ends within 30 days for :count devices.', route('stock.index'));
        $add(true, 'blue', fn () => PartReplacement::whereIn('asset_id', $assets()->select('id'))->whereBetween('warranty_until', $soon)->count(), 'Part warranty ends within 30 days: :count.', route('parts.index'));
        $add($user->can('service.partners'), 'blue', fn () => ServiceAgreement::where('state', ServiceAgreement::ACCEPTED)->whereDate('ends_on', '>=', today())->whereDate('ends_on', '<=', today()->addDays(ServiceAgreement::SOON_DAYS))->count(),
            'Service agreements that end within 30 days: :count.', route('agreements.index'));
        $add($user->can('service.partners'), 'blue', fn () => ServiceAgreement::where('holding_id', $holding->id)->where('state', ServiceAgreement::ACCEPTED)->whereDate('ends_on', '<', today())->whereHas('performers')->count(),
            'Ended agreements still chosen for maintenance: :count. Those tests are in-house now.', route('agreements.index'));

        return $lines;
    }

    private function lowConsumables(User $user): int
    {
        $service = app(ConsumableService::class);
        $items = Consumable::whereNotNull('min_stock')->get();

        return $items->isEmpty() ? 0 : $service->lowStock($items, $service->levels($items->pluck('id'), Visibility::warehouseIds($user)))->count();
    }
}
