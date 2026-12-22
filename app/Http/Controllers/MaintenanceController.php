<?php

namespace App\Http\Controllers;

use App\Models\Asset;
use App\Models\Branch;
use App\Models\Holding;
use App\Models\MaintenanceReport;
use App\Models\MaintenanceResult;
use App\Models\MaintenanceTemplate;
use App\Models\ServiceLink;
use App\Services\MaintenancePerformers;
use App\Services\MaintenanceService;
use App\Services\StockService;
use App\Services\TelegramMedia;
use App\Support\Tenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/** "Maintenance": overdue and planned tests, running a test, reports, counter readings. */
class MaintenanceController extends Controller
{
    public const TABS = ['overdue', 'soon', 'all', 'summary', 'reports'];

    public function __construct(private MaintenanceService $maintenance, private MaintenancePerformers $performers) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        $tab = in_array($request->query('tab'), self::TABS, true) ? $request->query('tab') : 'overdue';
        $q = trim((string) $request->query('q'));

        $assets = Asset::visibleTo($user)->where('status', Asset::INSTALLED)
            ->when($q, fn ($w) => $w->where('serial', 'like', '%'.StockService::normalize($q).'%'))
            ->with(['product.category', 'branch', 'spot'])->get();

        $month = $this->month($request);
        // A service center also runs the tests its clients outsourced to it.
        if ($user->holding?->hasType('supplier')) {
            $assets = $assets->concat($this->performers->clientDevices($user->holding_id, $tab === 'summary' ? $month : null)
                ->when($q, fn ($c) => $c->filter(fn ($a) => str_contains($a->serial, StockService::normalize($q)))));
        }

        // Each test is in-house or outsourced (MaintenancePerformers).
        $all = Tenant::asSystem(fn () => $this->maintenance->plan($assets));
        $plan = $this->performers->assign($all, $user->holding_id);
        $links = $this->performers->links($user->holding_id);
        $by = $request->query('by') === 'own' ? 'own' : $links->firstWhere('id', $request->query('by'))?->id;
        if ($by) {
            $plan = $plan->filter(fn ($row) => ($row['agreement']?->service_link_id ?? 'own') === $by)->values();
        }

        $counts = ['overdue' => $plan->where('status', 'overdue')->count(), 'soon' => $plan->where('status', 'soon')->count(), 'all' => $plan->count()];

        // The performer's key in the summary; an outside center has no reports of its own.
        $link = $links->firstWhere('id', $by);
        $performer = $link?->center_holding_id ?? $link?->id;
        $seen = MaintenanceReport::withoutGlobalScope('tenant')->where(fn ($w) => $w->whereIn('asset_id', Asset::visibleTo($user)->select('id'))->orWhere('performer_holding_id', $user->holding_id))
            ->when($by && $tab === 'reports', fn ($w) => $w->where('performer_holding_id', $link?->center_holding_id));
        $reports = $tab === 'reports'
            ? $seen->clone()->with(['performerHolding', 'asset' => fn ($a) => $a->withoutGlobalScope('tenant')->with(['product' => fn ($p) => $p->withoutGlobalScope('tenant')]), 'branch' => fn ($b) => $b->withoutGlobalScope('tenant'), 'user'])->latest('created_at')->paginate(50)->withQueryString()
            : null;

        $rows = match ($tab) {
            'overdue', 'soon' => $plan->where('status', $tab)->values(),
            default => $plan,
        };
        $page = max(1, (int) $request->query('page', 1));
        $rows = new LengthAwarePaginator($rows->forPage($page, 50)->values(), $rows->count(), 50, $page, ['path' => $request->url(), 'query' => $request->query()]);

        return view('maintenance.index', compact('tab', 'counts', 'rows', 'reports', 'q', 'links', 'by') + ($tab === 'summary' ? $this->summary($request, $all, $seen, $month, $by ? fn ($r) => $r['performer'] === $performer : null) : []));
    }

    private function month(Request $request): Carbon
    {
        $month = preg_match('/^20\d\d-(0[1-9]|1[0-2])$/', (string) $request->query('month')) ? Carbon::createFromFormat('Y-m-d', $request->query('month').'-01')->startOfDay() : today()->startOfMonth();

        return $month->min(today()->startOfMonth());
    }

    /** Monthly summary: planned and done tests per branch and performer. */
    private function summary(Request $request, Collection $plan, Builder $reports, Carbon $month, ?callable $only): array
    {
        $rows = $this->performers->summary($plan, $reports, $month, $request->user()->holding_id)->when($only, fn ($c) => $c->filter($only)->values());
        // Only companies and branches of rows the user may see.
        $names = Holding::whereKey($rows->flatMap(fn ($r) => [$r['holding_id'], $r['performer']])->filter()->unique())->pluck('name', 'id')
            ->union(ServiceLink::where('holding_id', $request->user()->holding_id)->whereNull('center_holding_id')->pluck('name', 'id'));
        $branches = Branch::withoutGlobalScope('tenant')->whereKey($rows->pluck('branch_id')->filter()->unique())->pluck('name', 'id');

        return ['month' => $month, 'summary' => $rows->map(fn ($r) => $r + [
            'client' => $r['holding_id'] === $request->user()->holding_id ? null : ($names[$r['holding_id']] ?? '—'),
            'branch' => $branches[$r['branch_id']] ?? '—',
            'performed_by' => $r['performer'] ? ($names[$r['performer']] ?? '—') : __('In-house'),
        ])->sortBy([['client', 'asc'], ['branch', 'asc'], ['performed_by', 'asc']])->values()];
    }

    /** Checklist form of one template for one device. */
    public function create(Request $request, string $asset, string $template): View
    {
        Gate::authorize('maintenance.run');
        [$asset, $foreign] = $this->asset($request, $asset);
        $template = $this->template($request, $asset, $template, $foreign);

        return view('maintenance.run', [
            'asset' => $asset,
            'template' => $template,
            'foreign' => $foreign,
            'due' => $this->maintenance->due($asset, $template),
        ]);
    }

    public function store(Request $request, string $asset, string $template): RedirectResponse
    {
        Gate::authorize('maintenance.run');
        [$asset, $foreign] = $this->asset($request, $asset);
        $template = $this->template($request, $asset, $template, $foreign);
        $request->validate([
            'steps' => ['array'], 'photos' => ['array'],
            'comment' => ['nullable', 'string', 'max:2000'],
        ]);

        $input = [
            'steps' => $request->input('steps', []),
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
            'report' => Tenant::asSystem(fn () => $report->load(['asset.product', 'branch', 'user', 'results'])),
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

        $foreign = $user->holding?->hasType('supplier') ? Tenant::asSystem(fn () => Asset::with(['product.category', 'branch', 'spot', 'holding'])->find($id)) : null;
        abort_unless($foreign && $this->performers->mayMaintain($user->holding_id, $foreign), 404);

        return [$foreign, true];
    }

    private function template(Request $request, Asset $asset, string $id, bool $foreign): MaintenanceTemplate
    {
        $template = $this->maintenance->templatesFor($asset)->firstWhere('id', $id)?->load('steps.tool') ?? abort(404);
        // A center runs only the tests that are its own at that branch.
        abort_if($foreign && ! $this->performers->runsHere($request->user()->holding_id, $asset, $template), 404);

        return $template;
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
