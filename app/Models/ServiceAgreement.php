<?php

namespace App\Models;

use App\Models\Concerns\SharedWithCenter;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A client's request to a service center and the agreement it becomes (App\Services\ServiceAgreements): services and prices from starts_on to ends_on (the last day). */
class ServiceAgreement extends Model
{
    use HasUlids, SharedWithCenter;

    /** Waits for the center's agreement. */
    public const REQUESTED = 'requested';

    /** The center answered: waits for the client. */
    public const OFFERED = 'offered';

    public const ACCEPTED = 'accepted';

    /** The center can't do it. */
    public const DECLINED = 'declined';

    /** The client refused the offer; the center may send another. */
    public const REJECTED = 'rejected';

    /** Statuses (status()) in which nothing can be outsourced under it. */
    public const DEAD = [self::REQUESTED, self::OFFERED, self::DECLINED, self::REJECTED, 'ended', 'disconnected'];

    /** Warn this many days before the end. */
    public const SOON_DAYS = 30;

    protected $fillable = ['holding_id', 'service_link_id', 'center_holding_id', 'state', 'version', 'number', 'starts_on', 'ends_on', 'all_branches', 'comment', 'note', 'reason', 'accepted_at', 'replaces_id', 'user_id'];

    protected function casts(): array
    {
        return ['starts_on' => 'date', 'ends_on' => 'date', 'all_branches' => 'boolean', 'accepted_at' => 'datetime'];
    }

    public function link(): BelongsTo
    {
        return $this->belongsTo(ServiceLink::class, 'service_link_id');
    }

    /** Only when all_branches is off. */
    public function branches(): BelongsToMany
    {
        return $this->belongsToMany(Branch::class, 'service_agreement_branch')->withoutGlobalScope('tenant');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(ServiceAgreementLine::class)->orderBy('model')->orderBy('service')->orderBy('id');
    }

    /** The agreement whose terms this one renews or changes. */
    public function replaces(): BelongsTo
    {
        return $this->belongsTo(self::class, 'replaces_id');
    }

    /** Maintenance types that run under it. */
    public function performers(): HasMany
    {
        return $this->hasMany(MaintenancePerformer::class)->withoutGlobalScope('tenant');
    }

    /** The agreed line for a maintenance type (null = repair) of a model; without a model, for any model. */
    public function line(?string $templateId, ?string $productId = null): ?ServiceAgreementLine
    {
        return $this->lines->first(fn (ServiceAgreementLine $l) => $l->offered && ($productId === null || $l->product_id === $productId)
            && ($templateId === null ? $l->service === ServiceAgreementLine::REPAIR : $l->maintenance_template_id === $templateId));
    }

    public function covers(?string $branchId): bool
    {
        return $branchId !== null && ($this->all_branches || $this->branches->contains('id', $branchId));
    }

    /** The client may still correct its request. */
    public function canEditRequest(): bool
    {
        return in_array($this->state, [self::REQUESTED, self::DECLINED, self::REJECTED], true);
    }

    public function waitsFor(string $holdingId): bool
    {
        return match ($this->state) {
            self::REQUESTED => ($this->center_holding_id ?? $this->holding_id) === $holdingId,
            self::REJECTED => $this->center_holding_id === $holdingId,
            self::OFFERED => $this->holding_id === $holdingId,
            default => false,
        };
    }

    /** How many wait for this company: the center's answer, or the client's (which also enters the offers of centers outside Ventory). */
    public static function toDo(string $holdingId): int
    {
        return self::where(fn ($q) => $q->where('center_holding_id', $holdingId)->whereIn('state', [self::REQUESTED, self::REJECTED]))
            ->orWhere(fn ($q) => $q->where('holding_id', $holdingId)->where(fn ($w) => $w->where('state', self::OFFERED)
                ->orWhere(fn ($o) => $o->whereNull('center_holding_id')->where('state', self::REQUESTED))))->count();
    }

    /** Accepted and inside the period. From today on, the center must also still be connected. */
    public function inForce(?CarbonInterface $on = null): bool
    {
        $on = ($on ?? today())->copy()->startOfDay();

        if ($this->state !== self::ACCEPTED) {
            return false;
        }

        return $on->betweenIncluded($this->starts_on, $this->ends_on) && ($on->lt(today()) || $this->link?->status === ServiceLink::ACTIVE);
    }

    /** requested, offered, declined, rejected, ended, disconnected, later (not started), soon (ends within 30 days) or active. Text: agreement.* */
    public function status(): string
    {
        return match (true) {
            $this->state !== self::ACCEPTED => $this->state,
            $this->ends_on->lt(today()) => 'ended',
            $this->link?->status !== ServiceLink::ACTIVE => 'disconnected',
            $this->starts_on->gt(today()) => 'later',
            $this->ends_on->lte(today()->addDays(self::SOON_DAYS)) => 'soon',
            default => 'active',
        };
    }

    public function centerName(): string
    {
        return $this->link?->centerName() ?? '—';
    }

    /** "TexServis, № 12, until 31.12.2027" */
    public function label(): string
    {
        return $this->centerName().', № '.($this->number ?? '—').', '.__('until :date', ['date' => $this->ends_on->format('d.m.Y')]);
    }

    /** A center on Ventory by its company, an outside one by its connection. */
    public function performerKey(): string
    {
        return $this->center_holding_id ?? $this->service_link_id;
    }
}
