<?php

namespace App\Services;

use App\Models\Asset;
use App\Models\CounterReading;
use App\Models\Holding;
use App\Models\MaintenanceReport;
use App\Models\MaintenanceStep;
use App\Models\MaintenanceTemplate;
use App\Models\ToolUnit;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Periodic maintenance tests (module 09): templates, due dates, running a
 * test and counter readings. Web, API and bot controllers all call this.
 *
 * Due date per device and template: the last test (or the install date)
 * plus interval_days, and/or when the counter (e.g. print head km) has
 * grown by counter_every since the last test: whichever comes first. The
 * counter date is predicted from the average growth per day of the last
 * two readings.
 */
class MaintenanceService
{
    public function __construct(private TelegramMedia $media) {}

    /** "Due soon" window, in days. */
    public const SOON_DAYS = 14;

    /** Warn when the counter reaches this share of the part's life (counter step max). */
    public const LIFE_WARN = 0.9;

    // ---------------------------------------------------------------- templates

    /** Validation rules for a template form (super admin and company forms). */
    public function rules(bool $global, ?string $holdingId = null): array
    {
        return [
            'uz' => ['required', 'string', 'max:255'],
            'ru' => ['required', 'string', 'max:255'],
            'en' => ['required', 'string', 'max:255'],
            'interval_days' => ['nullable', 'integer', 'min:1', 'max:3650', 'required_without:counter_every'],
            'counter_every' => ['nullable', 'numeric', 'gt:0', 'max:9999999'],
            'counter_unit' => ['nullable', 'string', 'max:20', 'required_with:counter_every'],
            'reference' => ['nullable', 'string', 'max:2000'],
            'is_active' => ['nullable', 'boolean'],
            'categories' => ['array', $global ? 'required' : 'nullable'],
            'categories.*' => ['integer', 'exists:categories,id'],
            'products' => ['array', $global ? 'prohibited' : 'nullable'],
            'products.*' => ['string', Rule::exists('products', 'id')->where('holding_id', $holdingId)],
            'steps' => ['required', 'array', 'max:50'],
            'steps.*.uz' => ['nullable', 'string', 'max:255'],
            'steps.*.ru' => ['nullable', 'string', 'max:255'],
            'steps.*.en' => ['nullable', 'string', 'max:255'],
            'steps.*.type' => ['nullable', Rule::in(MaintenanceStep::TYPES)],
            'steps.*.unit' => ['nullable', 'string', 'max:20'],
            'steps.*.min' => ['nullable', 'numeric'],
            'steps.*.max' => ['nullable', 'numeric'],
            'steps.*.is_counter' => ['nullable', 'boolean'],
            'steps.*.test_tool_id' => ['nullable', 'integer', 'exists:test_tools,id'],
            'steps.*.help' => ['nullable', 'array'],
            'steps.*.help.*' => ['nullable', 'string', 'max:2000'],
        ];
    }

    /** Create or update a template with its categories, models and steps (rows without any title are skipped). */
    public function saveTemplate(MaintenanceTemplate $template, array $data, User $by): MaintenanceTemplate
    {
        $steps = collect($data['steps'] ?? [])
            ->filter(fn ($s) => filled($s['uz'] ?? null) || filled($s['ru'] ?? null) || filled($s['en'] ?? null))
            ->values();

        $errors = [];
        if ($steps->isEmpty()) {
            $errors['steps'] = __('Add at least one step.');
        }
        foreach ($steps as $i => $s) {
            $type = $s['type'] ?? 'check';
            if (in_array($type, ['measure', 'count'], true) && ! filled($s['min'] ?? null) && ! filled($s['max'] ?? null)) {
                $errors["steps.$i.min"] = __('A measurement or count step needs a minimum or a maximum.');
            }
            if (filled($s['min'] ?? null) && filled($s['max'] ?? null) && $s['min'] > $s['max']) {
                $errors["steps.$i.max"] = __('The maximum must not be less than the minimum.');
            }
        }
        $counterSteps = $steps->filter(fn ($s) => ! empty($s['is_counter']));
        if ($counterSteps->count() > 1) {
            $errors['steps'] = __('Only one step can be the counter.');
        }
        if (filled($data['counter_every'] ?? null) && $counterSteps->isEmpty()) {
            $errors['counter_every'] = __('Mark the step whose value is the counter (e.g. print head distance).');
        }
        if ($counterSteps->contains(fn ($s) => ($s['type'] ?? 'check') !== 'measure')) {
            $errors['steps'] = __('The counter step must be a measurement.');
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        return DB::transaction(function () use ($template, $data, $steps, $by) {
            $template->fill([
                'uz' => $data['uz'], 'ru' => $data['ru'], 'en' => $data['en'],
                'interval_days' => $data['interval_days'] ?? null,
                'counter_every' => $data['counter_every'] ?? null,
                'counter_unit' => filled($data['counter_every'] ?? null) ? $data['counter_unit'] : null,
                'reference' => $data['reference'] ?? null,
                'is_active' => (bool) ($data['is_active'] ?? true),
            ]);
            $template->user_id ??= $by->id;
            $template->save();

            $template->categories()->sync($data['categories'] ?? []);
            $template->products()->sync($data['products'] ?? []);

            $template->steps()->delete();
            foreach ($steps as $i => $s) {
                $type = $s['type'] ?? 'check';
                $ranged = in_array($type, ['measure', 'count'], true);
                $template->steps()->create([
                    'position' => $i + 1,
                    'uz' => $s['uz'] ?? null, 'ru' => $s['ru'] ?? null, 'en' => $s['en'] ?? null,
                    'type' => $type,
                    'unit' => $ranged ? ($s['unit'] ?? null) : null,
                    'min' => $ranged ? ($s['min'] ?? null) : null,
                    'max' => $ranged ? ($s['max'] ?? null) : null,
                    'is_counter' => ! empty($s['is_counter']),
                    'test_tool_id' => $s['test_tool_id'] ?? null,
                    'help' => array_filter(array_intersect_key($s['help'] ?? [], array_flip(['uz', 'ru', 'en'])), 'filled') ?: null,
                ]);
            }

            return $template->load(['steps', 'categories', 'products']);
        });
    }

    /** Copy a global template into the company to change it; the global one is switched off there. */
    public function clone(MaintenanceTemplate $global, User $by): MaintenanceTemplate
    {
        abort_unless($global->isGlobal(), 422);

        return DB::transaction(function () use ($global, $by) {
            $copy = $global->replicate(['holding_id', 'source_id', 'user_id']);
            $copy->holding_id = $by->holding_id;
            $copy->source_id = $global->id;
            $copy->user_id = $by->id;
            $copy->save();

            $copy->categories()->sync($global->categories->pluck('id'));
            foreach ($global->steps as $step) {
                $copy->steps()->create($step->only(['position', 'uz', 'ru', 'en', 'type', 'unit', 'min', 'max', 'help', 'is_counter', 'test_tool_id']));
            }

            $global->disabledBy()->syncWithoutDetaching([$by->holding_id]);

            return $copy;
        });
    }

    /** Switch a global template off (or on again) for one company. */
    public function setDisabled(MaintenanceTemplate $global, Holding $holding, bool $disabled): void
    {
        abort_unless($global->isGlobal(), 422);
        $disabled ? $global->disabledBy()->syncWithoutDetaching([$holding->id]) : $global->disabledBy()->detach($holding->id);
    }

    /** Active templates a company uses: its own plus global ones it has not switched off. */
    public function activeTemplates(string $holdingId): Collection
    {
        return MaintenanceTemplate::withoutGlobalScope('tenant')
            ->where('is_active', true)
            ->where(fn ($q) => $q->where('holding_id', $holdingId)->orWhere(fn ($g) => $g->whereNull('holding_id')
                ->whereDoesntHave('disabledBy', fn ($d) => $d->where('holdings.id', $holdingId))))
            ->with(['categories', 'products', 'steps.tool'])
            ->get();
    }

    /** Templates that apply to a device: by its model, its category or the category's parent. */
    public function templatesFor(Asset $asset, ?Collection $templates = null): Collection
    {
        $templates ??= $this->activeTemplates($asset->holding_id);
        $product = $asset->product;
        $categories = array_filter([$product->category_id, $product->category?->parent_id]);

        return $templates->filter(fn (MaintenanceTemplate $t) => $t->products->contains('id', $product->id)
            || $t->categories->pluck('id')->intersect($categories)->isNotEmpty())->values();
    }

    // ---------------------------------------------------------------- due dates

    /**
     * Due state of one device for one template.
     *
     * @return array{template: MaintenanceTemplate, last: ?MaintenanceReport, due: ?CarbonInterface, status: string, counter: ?array}
     */
    public function due(Asset $asset, MaintenanceTemplate $template, ?MaintenanceReport $last = null, ?Collection $readings = null): array
    {
        $last ??= MaintenanceReport::where('asset_id', $asset->id)->where('maintenance_template_id', $template->id)->latest('created_at')->first();
        $base = $last?->created_at ?? $asset->installed_at ?? $asset->created_at;

        $dates = [];
        if ($template->interval_days) {
            $dates[] = $base->copy()->startOfDay()->addDays($template->interval_days);
        }

        $counter = $template->counter_every ? $this->counterState($asset, $template, $last, $readings) : null;
        if ($counter && $counter['due']) {
            $dates[] = $counter['due'];
        }

        $due = $dates ? collect($dates)->min() : null;
        $status = match (true) {
            $due === null => 'ok',
            $due->lt(today()) || ($counter && $counter['remaining'] <= 0) => 'overdue',
            $due->lte(today()->addDays(self::SOON_DAYS)) => 'soon',
            default => 'ok',
        };

        return compact('template', 'last', 'due', 'status', 'counter');
    }

    /** Counter since the last test, the remaining amount, the predicted date and the part life. */
    public function counterState(Asset $asset, MaintenanceTemplate $template, ?MaintenanceReport $last, ?Collection $readings = null): array
    {
        $readings ??= CounterReading::where('asset_id', $asset->id)->orderBy('created_at')->get();
        $readings = $readings->sortBy('created_at')->values();
        $lastReset = $readings->last(fn ($r) => $r->is_reset);
        $sinceReset = $lastReset ? $readings->filter(fn ($r) => $r->created_at->gte($lastReset->created_at))->values() : $readings;

        $current = $readings->last()?->value;
        $atLastTest = ($last && $last->counter_value !== null && (! $lastReset || $last->created_at->gte($lastReset->created_at)))
            ? $last->counter_value
            : ($lastReset?->value ?? 0.0);

        $since = $current !== null ? max(0, $current - $atLastTest) : 0.0;
        $remaining = (float) $template->counter_every - $since;

        // Average growth per day from the last two readings (since the last reset).
        $rate = null;
        if ($sinceReset->count() >= 2) {
            [$a, $b] = [$sinceReset[$sinceReset->count() - 2], $sinceReset->last()];
            $days = max(1, $a->created_at->diffInDays($b->created_at));
            $rate = $b->value > $a->value ? ($b->value - $a->value) / $days : null;
        }

        $due = match (true) {
            $remaining <= 0 => today(),
            $rate !== null => today()->addDays((int) ceil($remaining / $rate)),
            default => null,
        };

        $life = $template->counterStep()?->max;

        return [
            'current' => $current,
            'since' => $since,
            'remaining' => $remaining,
            'rate' => $rate,
            'due' => $due,
            'unit' => $template->counter_unit,
            'life' => $life,
            'worn' => $life && $current !== null && $current >= $life * self::LIFE_WARN,
        ];
    }

    /**
     * Due state of many devices at once (lists, dashboard).
     *
     * @return Collection<int, array> one row per device and template, soonest first
     */
    public function plan(Collection $assets, ?string $holdingId = null): Collection
    {
        if ($assets->isEmpty()) {
            return collect();
        }

        // Each device follows its own company's templates (a service center sees several clients).
        $templatesBy = $assets->pluck('holding_id')->unique()->mapWithKeys(fn ($h) => [$h => $this->activeTemplates($h)]);
        $ids = $assets->pluck('id');
        $lastReports = MaintenanceReport::withoutGlobalScope('tenant')->whereIn('asset_id', $ids)
            ->orderBy('created_at')->get()->keyBy(fn ($r) => $r->asset_id.'|'.$r->maintenance_template_id);
        $readings = CounterReading::withoutGlobalScope('tenant')->whereIn('asset_id', $ids)->orderBy('created_at')->get()->groupBy('asset_id');

        return $assets->flatMap(fn (Asset $asset) => $this->templatesFor($asset, $templatesBy[$asset->holding_id])->map(fn ($t) => ['asset' => $asset] + $this->due(
            $asset, $t, $lastReports[$asset->id.'|'.$t->id] ?? null, $readings[$asset->id] ?? collect(),
        )))->sortBy(fn ($row) => $row['due']?->timestamp ?? PHP_INT_MAX)->values();
    }

    // ---------------------------------------------------------------- running a test

    /**
     * Save a test of a device. $input: steps[position] => value, tools[position] => tool unit id,
     * photos[position] => UploadedFile, comment.
     */
    public function record(Asset $asset, MaintenanceTemplate $template, array $input, User $by, ?string $performerHoldingId = null): MaintenanceReport
    {
        abort_unless($this->templatesFor($asset)->contains('id', $template->id), 404);
        if (in_array($asset->status, [Asset::WRITTEN_OFF, Asset::RETURNED], true)) {
            throw ValidationException::withMessages(['asset' => __('This device is no longer in use.')]);
        }

        $template->loadMissing('steps.tool');
        $errors = [];
        $results = [];

        foreach ($template->steps as $step) {
            $p = $step->position;
            $value = $input['steps'][$p] ?? null;
            $value = is_string($value) ? trim($value) : $value;
            $passed = null;
            $photo = null;

            switch ($step->type) {
                case 'check':
                    if (! in_array($value, ['yes', 'no'], true)) {
                        $errors["steps.$p"] = __('Answer yes or no.');
                    }
                    $passed = $value === 'yes';
                    break;
                case 'measure':
                case 'count':
                    if (! is_numeric($value) || ($step->type === 'count' && (string) (int) $value !== (string) $value)) {
                        $errors["steps.$p"] = $step->type === 'count' ? __('Enter a whole number.') : __('Enter a number.');
                        break;
                    }
                    $v = (float) $value;
                    $passed = ($step->min === null || $v >= $step->min) && ($step->max === null || $v <= $step->max);
                    break;
                case 'photo':
                    $file = $input['photos'][$p] ?? null;
                    if (! $file instanceof UploadedFile || ! in_array(strtolower($file->getClientOriginalExtension()), ['jpg', 'jpeg', 'png', 'webp'], true) || $file->getSize() > 5 * 1024 * 1024) {
                        $errors["photos.$p"] = __('Add a photo (JPG, PNG or WEBP, up to 5 MB).');
                    } else {
                        $photo = $file;
                    }
                    break;
                case 'text':
                    $value = $value !== null ? mb_substr((string) $value, 0, 1000) : null;
                    break;
            }

            $toolUnit = null;
            if ($step->test_tool_id) {
                // Only the performer's own instruments (a service center uses its own).
                $toolUnit = ToolUnit::withoutGlobalScope('tenant')->where('holding_id', $by->holding_id)->with('tool')->find($input['tools'][$p] ?? null);
                if (! $toolUnit || $toolUnit->test_tool_id !== $step->test_tool_id) {
                    $errors["tools.$p"] = __('Choose the instrument used: :tool.', ['tool' => $step->tool->label()]);
                } elseif (! $toolUnit->isApproved()) {
                    $errors["tools.$p"] = __('The calibration certificate of :tool has expired.', ['tool' => $toolUnit->label()]);
                }
            }

            $results[] = compact('step', 'value', 'passed', 'photo', 'toolUnit');
        }

        $counterStep = $template->counterStep();
        $counterValue = null;
        if ($counterStep && is_numeric($input['steps'][$counterStep->position] ?? null)) {
            $counterValue = (float) $input['steps'][$counterStep->position];
            $previous = CounterReading::where('asset_id', $asset->id)->latest('created_at')->value('value');
            if ($previous !== null && $counterValue < $previous) {
                $errors["steps.{$counterStep->position}"] = __('The reading is lower than the previous one (:value). Record a part replacement first.', ['value' => $previous + 0]);
            }
        }

        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        // Photos go to the Telegram media group first; only their ids are saved.
        foreach ($results as $i => $r) {
            if ($r['photo']) {
                $results[$i]['photo'] = $this->media->store($r['photo'], implode(' · ', array_filter([
                    'Ventory', $asset->holding?->name, $asset->serial.' '.$asset->product->name, $asset->branch?->name,
                    $template->en, $r['step']->position.'. '.$r['step']->en, $by->name, now()->format('d.m.Y H:i'),
                ])));
            }
        }

        return DB::transaction(function () use ($asset, $template, $input, $by, $results, $counterValue, $performerHoldingId) {
            $report = MaintenanceReport::create([
                'holding_id' => $asset->holding_id,
                'asset_id' => $asset->id,
                'maintenance_template_id' => $template->id,
                'template' => $this->snapshot($template),
                'passed' => collect($results)->every(fn ($r) => $r['passed'] !== false),
                'counter_value' => $counterValue,
                'branch_id' => $asset->branch_id,
                'branch_responsible' => $asset->responsible?->name,
                'user_id' => $by->id,
                'performer_name' => $by->name,
                'performer_holding_id' => $performerHoldingId,
                'comment' => $input['comment'] ?? null,
            ]);

            foreach ($results as $r) {
                $step = $r['step'];
                $report->results()->create([
                    'position' => $step->position,
                    'title' => ['uz' => $step->uz, 'ru' => $step->ru, 'en' => $step->en],
                    'type' => $step->type,
                    'unit' => $step->unit,
                    'min' => $step->min,
                    'max' => $step->max,
                    'value' => $r['value'] === null ? null : (string) $r['value'],
                    'passed' => $r['passed'],
                    'photo_id' => $r['photo'],
                    'tool_unit_id' => $r['toolUnit']?->id,
                ]);
            }

            if ($counterValue !== null) {
                CounterReading::create([
                    'holding_id' => $asset->holding_id, 'asset_id' => $asset->id, 'value' => $counterValue,
                    'maintenance_report_id' => $report->id, 'user_id' => $by->id,
                ]);
            }

            return $report;
        });
    }

    /** A counter reading without a full test; is_reset = the part was replaced (new print head). */
    public function addReading(Asset $asset, float $value, bool $isReset, User $by): CounterReading
    {
        $previous = CounterReading::where('asset_id', $asset->id)->latest('created_at')->value('value');
        if (! $isReset && $previous !== null && $value < $previous) {
            throw ValidationException::withMessages([
                'value' => __('The reading is lower than the previous one (:value). Record a part replacement first.', ['value' => $previous + 0]),
            ]);
        }

        return CounterReading::create([
            'holding_id' => $asset->holding_id, 'asset_id' => $asset->id, 'value' => $value, 'is_reset' => $isReset, 'user_id' => $by->id,
        ]);
    }

    /** What the report keeps of the template, so later edits do not change old reports. */
    private function snapshot(MaintenanceTemplate $template): array
    {
        return [
            'name' => ['uz' => $template->uz, 'ru' => $template->ru, 'en' => $template->en],
            'global' => $template->isGlobal(),
            'interval_days' => $template->interval_days,
            'counter_every' => $template->counter_every !== null ? (float) $template->counter_every : null,
            'counter_unit' => $template->counter_unit,
            'reference' => $template->reference,
            'steps' => $template->steps->map(fn ($s) => $s->only(['position', 'uz', 'ru', 'en', 'type', 'unit', 'min', 'max', 'help', 'is_counter', 'test_tool_id']))->all(),
        ];
    }
}
