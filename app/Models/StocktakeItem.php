<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One device (or unknown code) of an inventory count. Reached through its tenant-scoped count. */
class StocktakeItem extends Model
{
    use HasUlids;

    /** Seen, and registered here. */
    public const FOUND = 'found';

    /** Registered here, not seen. */
    public const MISSING = 'missing';

    /** Seen here, registered at another place (or not in use any more). */
    public const ELSEWHERE = 'elsewhere';

    /** Seen here and moved here when the count was finished. */
    public const MOVED = 'moved';

    /** No device of the company has this code. */
    public const UNKNOWN = 'unknown';

    /** Was here when the count started, moved away since: not missing. */
    public const LEFT = 'left';

    public const RESULTS = [self::MISSING, self::ELSEWHERE, self::MOVED, self::UNKNOWN, self::LEFT, self::FOUND];

    public $timestamps = false;

    protected $fillable = ['stocktake_id', 'asset_id', 'code', 'expected', 'scanned_at', 'user_id', 'result', 'place'];

    protected function casts(): array
    {
        return ['expected' => 'boolean', 'scanned_at' => 'datetime'];
    }

    public function asset(): BelongsTo
    {
        return $this->belongsTo(Asset::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** The result as of now, or the fixed one of a finished count. */
    public function state(string $locationId): string
    {
        if ($this->result) {
            return $this->result;
        }
        if (! $this->asset) {
            return self::UNKNOWN;
        }
        $here = $this->asset->isAt($locationId);

        return $this->scanned_at ? ($here ? self::FOUND : self::ELSEWHERE) : ($here ? self::MISSING : self::LEFT);
    }
}
