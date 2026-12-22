<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A chain's tender (TN-000001) to several connected suppliers. Only the chain sees it;
 * each supplier reads its own offer's copy. Changes go through App\Services\OfferService.
 */
class Tender extends Model
{
    use BelongsToTenant, HasUlids;

    public const DRAFT = 'draft';

    /** The suppliers answer; the chain compares and picks. */
    public const SENT = 'sent';

    /** Picked or closed without buying. Final. */
    public const CLOSED = 'closed';

    public const STATUSES = [self::DRAFT, self::SENT, self::CLOSED];

    public const BADGES = [self::DRAFT => 'b-gry', self::SENT => 'b-amb', self::CLOSED => 'b-grn'];

    protected $fillable = ['holding_id', 'number', 'status', 'reply_by', 'comment', 'lines', 'goods', 'services', 'service_from', 'service_to', 'suppliers', 'open', 'user_id', 'sent_at', 'closed_at'];

    protected $attributes = ['status' => self::DRAFT];

    protected function casts(): array
    {
        return ['reply_by' => 'date', 'service_from' => 'date', 'service_to' => 'date', 'services' => 'array', 'sent_at' => 'datetime', 'closed_at' => 'datetime', 'lines' => 'array', 'goods' => 'array', 'suppliers' => 'array', 'open' => 'boolean'];
    }

    public function offers(): HasMany
    {
        return $this->hasMany(Offer::class);
    }

    public function code(): string
    {
        return sprintf('TN-%06d', $this->number);
    }
}
