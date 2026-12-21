<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/** One line of a correction (immutable): reached through its tenant-scoped document. */
class StockCorrectionLine extends Model
{
    use HasUlids;

    public const ADD = 'add';

    public const WRITE_OFF = 'writeoff';

    public const UPDATED_AT = null;

    protected $fillable = ['correction_id', 'asset_id', 'type', 'changes', 'reason'];

    protected function casts(): array
    {
        return ['changes' => 'array'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Correction lines are immutable.'));
        static::deleting(fn () => throw new LogicException('Correction lines are immutable.'));
    }

    public function correction(): BelongsTo
    {
        return $this->belongsTo(StockCorrection::class, 'correction_id');
    }

    public function asset(): BelongsTo
    {
        return $this->belongsTo(Asset::class);
    }
}
