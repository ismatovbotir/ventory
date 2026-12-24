<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/** A Marketplace fee the super admin recorded (App\Services\Marketplace::pay()). Not tenant-scoped: only the super admin reads it. */
class MarketPayment extends Model
{
    use HasUlids;

    protected $fillable = ['holding_id', 'months', 'amount', 'paid_until', 'comment', 'user_id'];

    protected function casts(): array
    {
        return ['months' => 'integer', 'amount' => 'decimal:2', 'paid_until' => 'date'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Payments are never changed.'));
        static::deleting(fn () => throw new LogicException('Payments are never changed.'));
    }

    public function holding(): BelongsTo
    {
        return $this->belongsTo(Holding::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
