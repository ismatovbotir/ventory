<?php

namespace App\Services;

use App\Models\Asset;
use App\Models\Branch;
use App\Models\MaintenancePerformer;
use App\Models\MaintenanceReport;
use App\Models\MaintenanceTemplate;
use App\Models\ServiceAgreement;
use App\Models\ServiceAgreementLine;
use App\Models\ServiceLink;
use App\Models\User;
use App\Support\Tenant;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Who runs each maintenance type: the company's own staff (in-house, the default) or a service center (outsourced).
 *
 * - Outsourcing needs a service agreement the center accepted (ServiceAgreements); it gives the center, the period and the branches.
 * - One rule per type for every branch, with exceptions for single branches.
 * - Before the center accepts, outside the agreement's period or branches, or when the center is disconnected: in-house.
 *
 * The company may still run any test itself; a center only the ones outsourced to it. A center outside Ventory
 * can't sign in, so the company enters its results.
 */
class MaintenancePerformers
{
    /** @var array<string, Collection<string, ServiceAgreement>> */
    private array $agreements = [];

    /** @var array<string, Collection<string, MaintenancePerformer>> */
    private array $rules = [];

    /** @var array<string, Collection<string, ?string>> a company's own templates and the global ones they were copied from */
    private array $sources = [];

    private ?Request $for = null;

    /** Agreements and rules are remembered for one request only. */
    private function load(string $holdingId): void
    {
        if ($this->for !== request()) {
            [$this->for, $this->agreements, $this->rules, $this->sources] = [request(), [], [], []];
        }
        if (isset($this->rules[$holdingId])) {
            return;
        }
        Tenant::asSystem(function () use ($holdingId) {
            $this->agreements[$holdingId] = ServiceAgreement::where('holding_id', $holdingId)->with(['link.center', 'branches', 'lines'])->orderBy('ends_on')->get()->keyBy('id');
            $this->sources[$holdingId] = MaintenanceTemplate::where('holding_id', $holdingId)->pluck('source_id', 'id');
            $this->rules[$holdingId] = MaintenancePerformer::where('holding_id', $holdingId)->get()->keyBy(fn ($p) => $p->maintenance_template_id.'|'.$p->branch_id);
        });
    }

    /** @return Collection<string, ServiceAgreement> a company's agreements as the client, by id */
    public function agreements(string $holdingId): Collection
    {
        $this->load($holdingId);

        return $this->agreements[$holdingId];
    }

    /** The saved rule of a type: for every branch, or the exception at one. */
    public function rule(string $holdingId, string $templateId, ?string $branchId = null): ?MaintenancePerformer
    {
        $this->load($holdingId);

        return $this->rules[$holdingId][$templateId.'|'.$branchId] ?? null;
    }

    /** At how many branches a type has its own rule. */
    public function exceptions(string $holdingId, string $templateId): int
    {
        $this->load($holdingId);

        return $this->rules[$holdingId]->filter(fn ($p) => $p->maintenance_template_id === $templateId && $p->branch_id)->count();
    }

    /** The agreement a test of a model runs under on a day; null = in-house. Without a model: of any model. */
    public function at(string $holdingId, string $templateId, ?string $branchId, ?CarbonInterface $on = null, ?string $productId = null): ?ServiceAgreement
    {
        $rule = ($branchId ? $this->rule($holdingId, $templateId, $branchId) : null) ?? $this->rule($holdingId, $templateId);
        $agreement = $rule?->service_agreement_id ? $this->agreements[$holdingId][$rule->service_agreement_id] ?? null : null;
        // Before a renewal starts, the agreement it replaces still counts.
        for ($steps = 0; $agreement && $steps < 20; $steps++) {
            if ($agreement->covers($branchId) && $agreement->inForce($on) && $this->lineOf($agreement, $templateId, $productId)) {
                return $agreement;
            }
            $agreement = $this->agreements[$holdingId][$agreement->replaces_id ?? ''] ?? null;
        }

        return null;
    }

    /** The agreed line of a maintenance type; a company's copy of a global template counts as the original. */
    public function lineOf(ServiceAgreement $agreement, string $templateId, ?string $productId = null): ?ServiceAgreementLine
    {
        $this->load($agreement->holding_id);
        $source = $this->sources[$agreement->holding_id][$templateId] ?? null;

        return $agreement->line($templateId, $productId) ?? ($source ? $agreement->line($source, $productId) : null);
    }

    /** Service centers with an agreement, for the "Performed by" filter. */
    public function links(string $holdingId): Collection
    {
        return $this->agreements($holdingId)->pluck('link')->filter()->unique('id')->values();
    }

    // ---------------------------------------------------------------- the center's side

    public function runsHere(string $centerHoldingId, Asset $asset, MaintenanceTemplate $template): bool
    {
        return $this->at($asset->holding_id, $template->id, $asset->branch_id, null, $asset->product_id)?->center_holding_id === $centerHoldingId;
    }

    /** Does the center run any test of this device today? Then it may also enter its counter readings. */
    public function mayMaintain(string $centerHoldingId, Asset $asset): bool
    {
        $this->load($asset->holding_id);

        return $asset->status === Asset::INSTALLED && $this->rules[$asset->holding_id]->pluck('maintenance_template_id')->unique()
            ->contains(fn ($t) => $this->at($asset->holding_id, $t, $asset->branch_id, null, $asset->product_id)?->center_holding_id === $centerHoldingId);
    }

    /** Clients' installed devices at the branches of agreements that still ran on $since; assign() keeps the center's own tests. */
    public function clientDevices(string $centerHoldingId, ?CarbonInterface $since = null): EloquentCollection
    {
        return Tenant::asSystem(function () use ($centerHoldingId, $since) {
            $agreements = ServiceAgreement::where('center_holding_id', $centerHoldingId)->where('state', ServiceAgreement::ACCEPTED)->whereDate('ends_on', '>=', $since ?? today())->whereHas('performers')
                ->whereHas('link', fn ($q) => $q->where('status', ServiceLink::ACTIVE))->with('branches')->get();

            return $agreements->isEmpty() ? new EloquentCollection : Asset::where('status', Asset::INSTALLED)
                ->where(fn ($q) => $agreements->each(fn (ServiceAgreement $a) => $q->orWhere(fn ($w) => $w->where('holding_id', $a->holding_id)
                    ->when(! $a->all_branches, fn ($b) => $b->whereIn('branch_id', $a->branches->pluck('id'))))))
                ->with(['product.category', 'branch', 'area', 'spot', 'holding'])->get();
        });
    }

    /**
     * Adds 'agreement' to plan rows (null = in-house) for the day the test is due: one due after the agreement's end is in-house.
     * Other companies' rows stay only when this company runs them.
     */
    public function assign(Collection $plan, string $holdingId): Collection
    {
        return $plan->map(fn (array $row) => $row + ['agreement' => $this->at($row['asset']->holding_id, $row['template']->id, $row['asset']->branch_id,
            $row['due']?->gt(today()) ? $row['due'] : null, $row['asset']->product_id)])
            ->filter(fn (array $row) => $row['asset']->holding_id === $holdingId || $row['agreement']?->center_holding_id === $holdingId)->values();
    }

    // ---------------------------------------------------------------- choosing

    /**
     * Save who runs a type.
     *
     * @param  string|null  $agreementId  for every branch; null = in-house
     * @param  Collection<int, Branch>  $branches  the branches the user may change
     * @param  array<string, ?string>  $exceptions  branch id => agreement id, "own" (in-house), or empty (as every branch)
     */
    public function save(MaintenanceTemplate $template, ?string $agreementId, Collection $branches, array $exceptions, User $by): void
    {
        $this->for = null; // read again after saving
        DB::transaction(function () use ($template, $agreementId, $branches, $exceptions, $by) {
            $this->put($template, null, $agreementId, $by);
            foreach ($branches as $branch) {
                $choice = ($exceptions[$branch->id] ?? null) ?: null;
                $choice === null
                    ? MaintenancePerformer::where($this->key($template, $branch->id, $by))->delete()
                    : $this->put($template, $branch, $choice === 'own' ? null : $choice, $by);
            }
        });
        $this->for = null;
    }

    private function put(MaintenanceTemplate $template, ?Branch $branch, ?string $agreementId, User $by): void
    {
        $key = $this->key($template, $branch?->id, $by);
        $rule = MaintenancePerformer::where($key)->first();
        if ($agreementId && $rule?->service_agreement_id !== $agreementId) {
            $agreement = $this->agreements($by->holding_id)[$agreementId] ?? null;
            if (! $agreement || in_array($agreement->status(), ServiceAgreement::DEAD, true)) {
                throw ValidationException::withMessages(['agreement' => __('Choose an agreement that has not ended.')]);
            }
            if (! $this->lineOf($agreement, $template->id)) {
                throw ValidationException::withMessages(['agreement' => __('This agreement does not include :name.', ['name' => $template->label()])]);
            }
            if ($branch && ! $agreement->covers($branch->id)) {
                throw ValidationException::withMessages(['agreement' => __('This agreement does not cover :branch.', ['branch' => $branch->name])]);
            }
        }
        MaintenancePerformer::updateOrCreate($key, ['service_agreement_id' => $agreementId, 'user_id' => $by->id]);
    }

    private function key(MaintenanceTemplate $template, ?string $branchId, User $by): array
    {
        return ['holding_id' => $by->holding_id, 'maintenance_template_id' => $template->id, 'branch_id' => $branchId];
    }

    /** A company's copy of a template keeps the performers of the original. */
    public static function copy(MaintenanceTemplate $from, MaintenanceTemplate $to): void
    {
        MaintenancePerformer::withoutGlobalScope('tenant')->where('holding_id', $to->holding_id)->where('maintenance_template_id', $from->id)->get()
            ->each(fn (MaintenancePerformer $p) => $p->replicate()->fill(['maintenance_template_id' => $to->id])->save());
    }

    // ---------------------------------------------------------------- monthly summary

    /**
     * Planned and done tests of one month, per branch and performer.
     *
     * Planned: the days each installed device is due in the month (counter tests can't be planned ahead), by the performer on that day.
     * Not done: planned minus the days it was tested on, whoever did it; the latest ones are counted as open.
     * Done: by who really did it; what the company entered for an outside center counts as that center's.
     * The past is counted with today's devices and rules, and the agreements' dates.
     *
     * @param  Collection  $plan  rows from MaintenanceService::plan()
     * @param  Builder  $reports  the reports the user may see
     * @return Collection<int, array> performer: ServiceAgreement::performerKey(), null = in-house
     */
    public function summary(Collection $plan, Builder $reports, CarbonInterface $month, string $holdingId): Collection
    {
        $start = $month->copy()->startOfMonth();
        $end = $month->copy()->endOfMonth();
        $ids = $plan->map(fn ($r) => $r['asset']->id)->unique()->values();

        $history = MaintenanceReport::withoutGlobalScope('tenant')->whereIn('asset_id', $ids)->where('created_at', '<=', $end)
            ->orderBy('created_at')->get(['id', 'asset_id', 'maintenance_template_id', 'created_at'])->groupBy(fn ($r) => $r->asset_id.'|'.$r->maintenance_template_id);

        $rows = [];
        $row = function (string $client, ?string $branch, ?string $performer) use (&$rows): string {
            $rows[$id = $client.'|'.$branch.'|'.$performer] ??= ['holding_id' => $client, 'branch_id' => $branch, 'performer' => $performer, 'planned' => 0, 'done' => 0, 'not_done' => 0, 'failed' => 0, 'amount' => 0.0];

            return $id;
        };

        foreach ($plan as $p) {
            $asset = $p['asset'];
            $tests = $history[$asset->id.'|'.$p['template']->id] ?? collect();
            $days = $tests->filter(fn ($r) => $r->created_at->gte($start))->unique(fn ($r) => $r->created_at->toDateString())->count();
            $dates = $this->plannedDates($asset, $p['template'], $tests->last(fn ($r) => $r->created_at->lt($start))?->created_at, $start, $end);
            foreach ($dates as $i => $date) {
                $performer = $this->at($asset->holding_id, $p['template']->id, $asset->branch_id, $date, $asset->product_id)?->performerKey();
                if ($asset->holding_id !== $holdingId && $performer !== $holdingId) {
                    continue; // a client's test that isn't ours
                }
                $id = $row($asset->holding_id, $asset->branch_id, $performer);
                $rows[$id]['planned']++;
                $rows[$id]['not_done'] += $i >= $days ? 1 : 0;
            }
        }

        $done = $reports->whereBetween('created_at', [$start, $end])->get(['id', 'holding_id', 'asset_id', 'branch_id', 'maintenance_template_id', 'performer_holding_id', 'passed', 'created_at']);
        $models = Asset::withoutGlobalScope('tenant')->whereKey($done->pluck('asset_id')->unique())->pluck('product_id', 'id');
        foreach ($done as $r) {
            $product = $models[$r->asset_id] ?? null;
            $agreement = $r->maintenance_template_id ? $this->at($r->holding_id, $r->maintenance_template_id, $r->branch_id, $r->created_at, $product) : null;
            // Done by the agreement's center, or entered by the company for a center outside Ventory: at the agreed price.
            $agreement = $agreement?->center_holding_id === $r->performer_holding_id ? $agreement : null;
            $id = $row($r->holding_id, $r->branch_id, $r->performer_holding_id ?? $agreement?->performerKey());
            $rows[$id]['done']++;
            $rows[$id]['failed'] += $r->passed ? 0 : 1;
            $rows[$id]['amount'] += $agreement ? (float) $this->lineOf($agreement, $r->maintenance_template_id, $product)?->price : 0;
        }

        return collect(array_values($rows));
    }

    /** @return CarbonInterface[] the days a device is due between two dates */
    private function plannedDates(Asset $asset, MaintenanceTemplate $template, ?CarbonInterface $last, CarbonInterface $start, CarbonInterface $end): array
    {
        if (! $template->interval_days || $template->created_at?->gt($end)) {
            return [];
        }
        $first = ($last ?? $asset->installed_at ?? $asset->created_at)->copy()->startOfDay()->addDays($template->interval_days);
        $dates = [];
        for ($date = $first->lt($start) ? $start->copy() : $first; $date->lte($end); $date = $date->copy()->addDays($template->interval_days)) {
            $dates[] = $date; // overdue from before: due at once
        }

        return $dates;
    }
}
