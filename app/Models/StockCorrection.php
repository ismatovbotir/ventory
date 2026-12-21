<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A correction document: an opening balance (devices the company already has)
 * or a write-off of missing devices. Draft -> posted, like receipts.
 */
class StockCorrection extends Model
{
    use BelongsToTenant, HasUlids;

    public const OPENING = 'opening';

    public const WRITE_OFF = 'writeoff';

    public const TYPES = [self::OPENING, self::WRITE_OFF];

    public const DRAFT = 'draft';

    public const POSTED = 'posted';

    protected $fillable = ['holding_id', 'number', 'type', 'status', 'date', 'comment', 'lines', 'user_id', 'posted_at'];

    protected $attributes = ['status' => self::DRAFT];

    protected function casts(): array
    {
        return ['date' => 'date', 'lines' => 'array', 'posted_at' => 'datetime'];
    }

    public function lines(): HasMany
    {
        return $this->hasMany(StockCorrectionLine::class, 'correction_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function code(): string
    {
        return sprintf('CR-%06d', $this->number);
    }

    public function isDraft(): bool
    {
        return $this->status === self::DRAFT;
    }

    /** "Opening balance" / "Write-off" in the current language. */
    public function typeLabel(): string
    {
        return __('correction.'.$this->type);
    }

    /** Devices in the document: draft lines or posted lines. */
    public function deviceCount(): int
    {
        return $this->isDraft() ? count($this->lines ?? []) : $this->lines()->count();
    }
}
