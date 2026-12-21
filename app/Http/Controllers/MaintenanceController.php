<?php

namespace App\Http\Controllers;

use App\Models\Asset;
use App\Models\MaintenanceReport;
use App\Models\MaintenanceResult;
use App\Models\MaintenanceTemplate;
use App\Models\ToolUnit;
use App\Services\MaintenanceService;
use App\Services\ServiceRequestService;
use App\Services\StockService;
use App\Services\TelegramMedia;
use App\Support\Tenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/** "Maintenance": overdue and planned tests, running a test, reports, counter readings. */
class MaintenanceController extends Controller
{
    public const TABS = ['overdue', 'soon', 'all', 'reports'];

    public function __construct(private MaintenanceService $maintenance, private ServiceRequestService $services) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        $tab = in_array($request->query('tab'), self::TABS, true) ? $request->query('tab') : 'overdue';
        $q = trim((string) $request->query('q'));

        $assets = Asset::visibleTo($user)->where('status', Asset::INSTALLED)
            ->when($q, fn ($w) => $w->where('serial', 'like', '%'.StockService::normalize($q).'%'))
            ->with(['product.category', 'branch', 'spot'])->get();

        // A service center also tests its clients' devices where they allowed it.
        if ($user->holding?->hasType('service')) {
            $assets = $assets->concat($this->services->maintainableAssets($user)
                ->when($q, fn ($c) => $c->filter(fn ($a) => str_contains($a->serial, StockService::normalize($q)))));
        }

        $plan = Tenant::asSystem(fn () => $this->maintenance->plan($assets));

        $counts = ['overdue' => $plan->where('status', 'overdue')->count(), 'soon' => $plan->where('status', 'soon')->count(), 'all' => $plan->count()];

        $reports = $tab === 'reports'
            ? MaintenanceReport::withoutGlobalScope('tenant')->where(fn ($w) => $w->whereIn('asset_id', Asset::visibleTo($user)->select('id'))->orWhere('performer_holding_id', $user->holding_id))
                ->with(['asset' => fn ($a) => $a->withoutGlobalScope('tenant')->with(['product' => fn ($p) => $p->withoutGlobalScope('tenant')]), 'branch' => fn ($b) => $b->withoutGlobalScope('tenant'), 'user'])->latest('created_at')->paginate(50)->withQueryString()
            : null;

        $rows = match ($tab) {
            'overdue', 'soon' => $plan->where('status', $tab)->values(),
            default => $plan,
        };
        $page = max(1, (int) $request->query('page', 1));
        $rows = new LengthAwarePaginator($rows->forPage($page, 50)->values(), $rows->count(), 50, $page, ['path' => $request->url(), 'query' => $request->query()]);

        return view('maintenance.index', compact('tab', 'counts', 'rows', 'reports', 'q'));
    }

    /** Checklist form of one template for one device. */
    public function create(Request $request, string $asset, string $template): View
    {
        Gate::authorize('maintenance.run');
        [$asset, $foreign] = $this->asset($request, $asset);
        $template = $this->template($asset, $template);

        return view('maintenance.run', [
            'asset' => $asset,
            'template' => $template,
            'foreign' => $foreign,
            'due' => $this->maintenance->due($asset, $template),
            // The performer's own instruments (a service center uses its own).
            'tools' => ToolUnit::with('tool')->whereIn('test_tool_id', $template->steps->pluck('test_tool_id')->filter())->orderBy('serial')->get()->groupBy('test_tool_id'),
        ]);
    }

    public function store(Request $request, string $asset, string $template): RedirectResponse
    {
        Gate::authorize('maintenance.run');
        [$asset, $foreign] = $this->asset($request, $asset);
        $template = $this->template($asset, $template);
        $request->validate([
            'steps' => ['array'], 'tools' => ['array'], 'photos' => ['array'],
            'comment' => ['nullable', 'string', 'max:2000'],
        ]);

        $input = [
            'steps' => $request->input('steps', []),
            'tools' => $request->input('tools', []),
            'photos' => $request->file('photos', []),
            'comment' => $request->input('comment'),
        ];
        $user = $request->user();

        // A service center writes into its client's records: the report belongs to the chain.
        $report = $foreign
            ? Tenant::asSystem(fn () => $this->maintenance->record($asset, $template, $input, $user, $user->holding_id))
            : $this->maintenance->record($asset, $template, $input, $user);

        return redirect()->route('maintenance.report', $report->id)->with('status', $report->passed ? __('Test passed.') : __('Test failed.'));
    }

    public function report(Request $request, string $report): View
    {
        $report = $this->reportFor($request, $report);

        return view('maintenance.report', [
            'report' => Tenant::asSystem(fn () => $report->load(['asset.product', 'branch', 'user', 'results.toolUnit.tool'])),
            'foreign' => $report->holding_id !== $request->user()->holding_id,
        ]);
    }

    /** A test photo, streamed from Telegram (the bot token stays on the server). */
    public function photo(Request $request, MaintenanceResult $result, TelegramMedia $media): Response
    {
        $this->reportFor($request, $result->maintenance_report_id);
        abort_unless($result->photo_id, 404);

        $file = Cache::remember('mphoto:'.$result->id, now()->addHour(), fn () => ($f = $media->fetch($result->photo_id)) ? ['body' => base64_encode($f['body']), 'type' => $f['type']] : null);
        abort_unless($file, 404);

        return response(base64_decode($file['body']), 200, ['Content-Type' => $file['type'], 'Cache-Control' => 'private, max-age=3600']);
    }

    /** Enter a counter reading (e.g. print head km) without a full test, or record a part replacement. */
    public function reading(Request $request, string $asset): RedirectResponse
    {
        Gate::authorize('maintenance.run');
        [$asset, $foreign] = $this->asset($request, $asset);
        $data = $request->validate(['value' => ['required', 'numeric', 'min:0', 'max:9999999'], 'is_reset' => ['nullable', 'boolean']]);
        $save = fn () => $this->maintenance->addReading($asset, (float) $data['value'], (bool) ($data['is_reset'] ?? false), $request->user());

        $foreign ? Tenant::asSystem($save) : $save();

        return back()->with('status', ($data['is_reset'] ?? false) ? __('Part replacement recorded.') : __('Reading saved.'));
    }

    /**
     * The device, if the user may test it: one of the company's visible
     * devices, or (service center) a client's device at a branch where the
     * client allowed maintenance. Returns [asset, foreign].
     */
    private function asset(Request $request, string $id): array
    {
        $user = $request->user();
        if ($asset = Asset::visibleTo($user)->find($id)) {
            return [$asset->load(['product.category', 'branch', 'spot']), false];
        }

        $foreign = $user->holding?->hasType('service') ? Tenant::asSystem(fn () => Asset::with(['product.category', 'branch', 'spot', 'holding'])->find($id)) : null;
        abort_unless($foreign && $this->services->mayMaintain($user, $foreign), 404);

        return [$foreign, true];
    }

    private function template(Asset $asset, string $id): MaintenanceTemplate
    {
        return $this->maintenance->templatesFor($asset)->firstWhere('id', $id)?->load('steps.tool') ?? abort(404);
    }

    /** A report the user may see: of their company's visible devices, or performed by their service center. */
    private function reportFor(Request $request, string $id): MaintenanceReport
    {
        $user = $request->user();
        $report = MaintenanceReport::withoutGlobalScope('tenant')->findOrFail($id);
        $own = $report->holding_id === $user->holding_id && Asset::visibleTo($user)->whereKey($report->asset_id)->exists();
        abort_unless($own || ($report->performer_holding_id && $report->performer_holding_id === $user->holding_id), 404);

        return $report;
    }
}
