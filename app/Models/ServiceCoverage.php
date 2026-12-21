<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Equipment a service center repairs: a category, optionally one brand.
 * The center declares it; the super admin checks it and sets the support
 * level. Only checked items (basic and up) are shown to chains, best first.
 */
class ServiceCoverage extends Model
{
    use BelongsToTenant, HasUlids;

    protected $table = 'service_coverage';

    public const DECLARED = 'declared';

    public const BASIC = 'basic';

    public const CERTIFIED = 'certified';

    public const AUTHORIZED = 'authorized';

    public const REJECTED = 'rejected';

    /** Level => rank (higher is better); declared and rejected are not shown to chains. */
    public const RANK = [self::AUTHORIZED => 3, self::CERTIFIED => 2, self::BASIC => 1, self::DECLARED => 0, self::REJECTED => -1];

    public const BADGES = [self::AUTHORIZED => 'b-grn', self::CERTIFIED => 'b-blue', self::BASIC => 'b-gry', self::DECLARED => 'b-amb', self::REJECTED => 'b-red'];

    protected $fillable = ['holding_id', 'category_id', 'brand_id', 'level', 'note', 'checked_by', 'checked_at'];

    protected function casts(): array
    {
        return ['checked_at' => 'datetime'];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class);
    }

    public function scopeChecked(Builder $query): void
    {
        $query->whereIn('level', [self::BASIC, self::CERTIFIED, self::AUTHORIZED]);
    }

    public function rank(): int
    {
        return self::RANK[$this->level] ?? 0;
    }

    public function levelLabel(): string
    {
        return __('support.'.$this->level);
    }

    /** "Scale · CAS" or "Scale · all brands" */
    public function label(): string
    {
        return $this->category->label().' · '.($this->brand?->name ?? __('all brands'));
    }
}
