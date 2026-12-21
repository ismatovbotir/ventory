<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/** One line of a ticket's history: who did what and when. Append-only. */
class TicketEvent extends Model
{
    use HasUlids;

    public const UPDATED_AT = null;

    protected $fillable = ['ticket_id', 'user_id', 'type', 'from', 'to', 'comment', 'data'];

    protected function casts(): array
    {
        return ['data' => 'array'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Ticket history is append-only.'));
        static::deleting(fn () => throw new LogicException('Ticket history is append-only.'));
    }

    public function ticket(): BelongsTo
    {
        return $this->belongsTo(Ticket::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** The line shown in the history. */
    public function label(): string
    {
        $d = $this->data ?? [];

        return match ($this->type) {
            'created' => __('Opened the ticket'),
            'taken' => __('Took responsibility'),
            'assigned' => __('Made :name responsible', ['name' => $d['to_name'] ?? '—']),
            'released' => __('Nobody is responsible: :name was deactivated', ['name' => $d['from_name'] ?? '—']),
            'status' => __(':from → :to', ['from' => __('ticket.'.$this->from), 'to' => __('ticket.'.$this->to)]),
            'comment' => __('Comment'),
            'issued' => __('Issued to the branch: :what', ['what' => $d['what'] ?? '']),
            'service' => __('Sent to a service center: :code', ['code' => $d['code'] ?? '']),
            default => $this->type,
        };
    }
}
