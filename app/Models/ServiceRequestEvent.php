<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/** History of a service request (append-only), reached through the request. */
class ServiceRequestEvent extends Model
{
    use HasUlids;

    public const UPDATED_AT = null;

    protected $fillable = ['service_request_id', 'type', 'status', 'comment', 'data', 'user_id', 'actor_holding_id'];

    protected function casts(): array
    {
        return ['data' => 'array'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Request history is append-only.'));
        static::deleting(fn () => throw new LogicException('Request history is append-only.'));
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(Holding::class, 'actor_holding_id');
    }

    public function label(): string
    {
        return $this->type === 'status' ? __('sr.'.$this->status) : __('sre.'.$this->type);
    }
}
