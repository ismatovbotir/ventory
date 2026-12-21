<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use App\Support\Visibility;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** An inventory count of one warehouse or branch. Changes go through App\Services\StocktakeService. */
class Stocktake extends Model
{
    use BelongsToTenant, HasUlids;

    public const COUNTING = 'counting';

    /** Counted; waits for an administrator. */
    public const REVIEW = 'review';

    public const FINISHED = 'finished';

    public const STATUSES = [self::COUNTING, self::REVIEW, self::FINISHED];

    public const BADGES = [self::COUNTING => 'b-blue', self::REVIEW => 'b-amb', self::FINISHED => 'b-grn'];

    protected $fillable = ['holding_id', 'number', 'location_id', 'status', 'date', 'comment', 'user_id', 'submitted_at', 'finished_by', 'finished_at', 'correction_id'];

    protected $attributes = ['status' => self::COUNTING];

    protected function casts(): array
    {
        return ['date' => 'date', 'submitted_at' => 'datetime', 'finished_at' => 'datetime'];
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(StocktakeItem::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function finisher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'finished_by');
    }

    public function correction(): BelongsTo
    {
        return $this->belongsTo(StockCorrection::class, 'correction_id');
    }

    /** Counts of the locations the user may see (App\Support\Visibility). */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        if (Visibility::limited($user)) {
            $query->whereIn('location_id', [...Visibility::branchIds($user), ...Visibility::warehouseIds($user)]);
        }
    }

    public function code(): string
    {
        return sprintf('IC-%06d', $this->number);
    }

    public function isCounting(): bool
    {
        return $this->status === self::COUNTING;
    }

    public function isFinished(): bool
    {
        return $this->status === self::FINISHED;
    }
}
