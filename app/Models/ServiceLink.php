<?php

namespace App\Models;

use App\Models\Concerns\SharedWithCenter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * A chain's service center: one on Ventory (requested by the chain, accepted
 * by the center) or an outside one the chain tracks itself (name, phone).
 */
class ServiceLink extends Model
{
    use HasUlids, SharedWithCenter;

    public const PENDING = 'pending';

    public const ACTIVE = 'active';

    public const DECLINED = 'declined';

    public const ENDED = 'ended';

    protected $fillable = ['holding_id', 'center_holding_id', 'name', 'phone', 'address', 'status', 'maintenance', 'parts', 'user_id'];

    protected function casts(): array
    {
        return ['maintenance' => 'boolean', 'parts' => 'boolean'];
    }

    public function isOutside(): bool
    {
        return $this->center_holding_id === null;
    }

    /** Branches where the center may run maintenance tests. */
    public function branches(): BelongsToMany
    {
        return $this->belongsToMany(Branch::class, 'service_link_branch')->withoutGlobalScope('tenant');
    }

    public function scopeActive(Builder $query): void
    {
        $query->where('status', self::ACTIVE);
    }

    public function centerName(): string
    {
        return $this->isOutside() ? (string) $this->name : ($this->center?->name ?? '—');
    }

    public function chainName(): string
    {
        return $this->holding?->name ?? '—';
    }
}
