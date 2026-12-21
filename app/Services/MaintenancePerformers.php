<?php

namespace App\Services;

use App\Models\Asset;
use App\Models\Branch;
use App\Models\MaintenancePerformer;
use App\Models\MaintenanceReport;
use App\Models\MaintenanceTemplate;
use App\Models\ServiceLink;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Who runs each maintenance test: exactly one performer per test and branch.
 *
 * - Only a connected center with maintenance allowed at the branch (Service centers) can be chosen.
 * - Nothing chosen: that center does every test there (the first connected, if several are allowed).
 * - The chosen center is no longer allowed there: the company's own staff.
 *
 * The company may still run any test itself; a center only the ones that are its own.
 */
class MaintenancePerformers
{
    /** @var array<string, Collection<int, ServiceLink>> */
    private array $links = [];

    /** @var array<string, Collection<string, MaintenancePerformer>> */
    private array $chosen = [];

    private ?Request $for = null;

    /** Links and choices are remembered for one request only. */
    private function forget(): void
    {
        if ($this->for !== request()) {
            [$this->for, $this->links, $this->chosen] = [request(), [], []];
        }
    }

    /** Connected centers of a company that may run tests, with their branches. */
    public function links(string $holdingId): Collection
    {
        $this->forget();

        return $this->links[$holdingId] ??= ServiceLink::withoutGlobalScope('tenant')->where('holding_id', $holdingId)
            ->whereNotNull('center_holding_id')->active()->where('maintenance', true)->with(['branches', 'center'])->orderBy('id')->get();
    }

    /** Centers that can be chosen at a branch. */
    public function candidates(string $holdingId, ?string $branchId): Collection
    {
        return $this->links($holdingId)->filter(fn (ServiceLink $l) => $l->branches->contains('id', $branchId))->values();
    }

    /** The center that runs a test at a branch; null = own staff. */
    public function at(string $holdingId, string $templateId, ?string $branchId): ?ServiceLink
    {
        $candidates = $this->candidates($holdingId, $branchId);
        if ($candidates->isEmpty()) {
            return null;
        }
        $this->chosen[$holdingId] ??= MaintenancePerformer::withoutGlobalScope('tenant')->where('holding_id', $holdingId)->get()
            ->keyBy(fn ($p) => $p->maintenance_template_id.'|'.$p->branch_id);
        $chosen = $this->chosen[$holdingId][$templateId.'|'.$branchId] ?? null;

        return $chosen ? $candidates->firstWhere('id', $chosen->service_link_id) : $candidates->first();
    }

    public function runsHere(string $centerHoldingId, Asset $asset, MaintenanceTemplate $template): bool
    {
        return $this->at($asset->holding_id, $template->id, $asset->branch_id)?->center_holding_id === $centerHoldingId;
    }

    /** Adds 'link' (the center, or null) to plan rows; other companies' rows stay only when this company runs them. */
    public function assign(Collection $plan, string $holdingId): Collection
    {
        return $plan->map(fn (array $row) => $row + ['link' => $this->at($row['asset']->holding_id, $row['template']->id, $row['asset']->branch_id)])
            ->filter(fn (array $row) => $row['asset']->holding_id === $holdingId || $row['link']?->center_holding_id === $holdingId)->values();
    }

    /**
     * Save the choice for a template.
     *
     * @param  Collection<int, Branch>  $branches  the branches the user may change
     * @param  array<string, ?string>  $choices  branch id => service link id, empty = own staff
     */
    public function save(MaintenanceTemplate $template, Collection $branches, array $choices, User $by): void
    {
        DB::transaction(function () use ($template, $branches, $choices, $by) {
            foreach ($branches as $branch) {
                if (! array_key_exists($branch->id, $choices)) {
                    continue;
                }
                $link = $choices[$branch->id] ?: null;
                $candidates = $this->candidates($by->holding_id, $branch->id);
                if ($link && ! $candidates->contains('id', $link)) {
                    throw ValidationException::withMessages(['performers' => __('This service center may not run tests at :branch. Allow it on Service centers first.', ['branch' => $branch->name])]);
                }
                $key = ['holding_id' => $by->holding_id, 'maintenance_template_id' => $template->id, 'branch_id' => $branch->id];
                // No center there: nothing to choose, so a center allowed later starts with every test.
                $candidates->isEmpty()
                    ? MaintenancePerformer::where($key)->delete()
                    : MaintenancePerformer::updateOrCreate($key, ['service_link_id' => $link, 'user_id' => $by->id]);
            }
        });
        unset($this->chosen[$by->holding_id]);
    }

    /** A company's copy of a template keeps the performers of the original. */
    public static function copy(MaintenanceTemplate $from, MaintenanceTemplate $to): void
    {
        MaintenancePerformer::withoutGlobalScope('tenant')->where('holding_id', $to->holding_id)->where('maintenance_template_id', $from->id)->get()
            ->each(fn (MaintenancePerformer $p) => $p->replicate()->fill(['maintenance_template_id' => $to->id])->save());
    }

    /**
     * Planned and done tests of one month, per branch and performer.
     *
     * Planned: how often each installed device is due in the month, by days (counter tests can't be planned ahead).
     * Not done: planned minus the days it was tested on, whoever did it. Done: by who really did it.
     * The past is counted with today's devices and performers.
     *
     * @param  Collection  $plan  rows from assign()
     * @param  Builder  $reports  the reports the user may see
     */
    public function summary(Collection $plan, Builder $reports, CarbonInterface $month, string $holdingId): Collection
    {
        $start = $month->copy()->startOfMonth();
        $end = $month->copy()->endOfMonth();
        $ids = $plan->map(fn ($r) => $r['asset']->id)->unique()->values();
        $key = fn ($r) => $r->asset_id.'|'.$r->maintenance_template_id;

        $history = MaintenanceReport::withoutGlobalScope('tenant')->whereIn('asset_id', $ids)->where('created_at', '<=', $end)
            ->orderBy('created_at')->get(['id', 'asset_id', 'maintenance_template_id', 'created_at'])->groupBy($key);

        $rows = [];
        $row = function (string $client, ?string $branch, ?string $center) use (&$rows): string {
            $rows[$id = $client.'|'.$branch.'|'.$center] ??= ['holding_id' => $client, 'branch_id' => $branch, 'center_id' => $center, 'planned' => 0, 'done' => 0, 'not_done' => 0, 'failed' => 0];

            return $id;
        };

        foreach ($plan as $p) {
            $asset = $p['asset'];
            $link = $p['link'] && $p['link']->created_at->lte($end) ? $p['link'] : null; // connected later: not their month
            if (! $link && $asset->holding_id !== $holdingId) {
                continue;
            }
            $tests = $history[$asset->id.'|'.$p['template']->id] ?? collect();
            $planned = $this->plannedIn($asset, $p['template'], $tests->last(fn ($r) => $r->created_at->lt($start))?->created_at, $start, $end);
            if ($planned) {
                $days = $tests->filter(fn ($r) => $r->created_at->gte($start))->unique(fn ($r) => $r->created_at->toDateString())->count();
                $id = $row($asset->holding_id, $asset->branch_id, $link?->center_holding_id);
                $rows[$id]['planned'] += $planned;
                $rows[$id]['not_done'] += max(0, $planned - $days);
            }
        }

        foreach ($reports->whereBetween('created_at', [$start, $end])->get(['id', 'holding_id', 'branch_id', 'performer_holding_id', 'passed']) as $r) {
            $id = $row($r->holding_id, $r->branch_id, $r->performer_holding_id);
            $rows[$id]['done']++;
            $rows[$id]['failed'] += $r->passed ? 0 : 1;
        }

        return collect(array_values($rows));
    }

    /** How many times a device is due between two dates. */
    private function plannedIn(Asset $asset, MaintenanceTemplate $template, ?CarbonInterface $last, CarbonInterface $start, CarbonInterface $end): int
    {
        if (! $template->interval_days || $template->created_at?->gt($end)) {
            return 0;
        }
        $first = ($last ?? $asset->installed_at ?? $asset->created_at)->copy()->startOfDay()->addDays($template->interval_days);
        if ($first->gt($end)) {
            return 0;
        }
        $from = $first->lt($start) ? $start : $first; // overdue from before: due at once

        return 1 + intdiv((int) floor($from->diffInDays($end)), $template->interval_days);
    }
}
