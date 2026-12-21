<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A company user's message to the super admin, with the replies. Changes go through App\Services\SupportService. */
class SupportRequest extends Model
{
    use BelongsToTenant, HasUlids;

    /** Waits for the super admin. */
    public const NEW = 'new';

    public const ANSWERED = 'answered';

    public const CLOSED = 'closed';

    public const STATUSES = [self::NEW, self::ANSWERED, self::CLOSED];

    public const BADGES = [self::NEW => 'b-amb', self::ANSWERED => 'b-grn', self::CLOSED => 'b-gry'];

    protected $fillable = ['holding_id', 'number', 'user_id', 'status', 'page', 'answered_at', 'read_at'];

    protected function casts(): array
    {
        return ['answered_at' => 'datetime', 'read_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function messages(): HasMany
    {
        return $this->hasMany(SupportMessage::class)->orderBy('created_at')->orderBy('id');
    }

    /** Own requests; the owner and administrators see the whole company's. */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        $query->where('holding_id', $user->holding_id);
        if (! $user->can('support.all')) {
            $query->where('user_id', $user->id);
        }
    }

    /** Answers their author has not opened yet. */
    public function scopeUnreadFor(Builder $query, User $user): void
    {
        $query->where('user_id', $user->id)->whereNotNull('answered_at')
            ->where(fn ($q) => $q->whereNull('read_at')->orWhereColumn('read_at', '<', 'answered_at'));
    }

    public function isUnread(): bool
    {
        return $this->answered_at !== null && ($this->read_at === null || $this->read_at < $this->answered_at);
    }

    public function code(): string
    {
        return sprintf('SR-%06d', $this->number);
    }
}
