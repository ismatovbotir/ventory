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

    /** Seen in this branch, but at another area or spot than registered. */
    public const MISPLACED = 'misplaced';

    /** The same, and its area or spot was corrected when the count was finished. */
    public const RELOCATED = 'relocated';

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

    public const RESULTS = [self::MISSING, self::MISPLACED, self::RELOCATED, self::ELSEWHERE, self::MOVED, self::UNKNOWN, self::LEFT, self::FOUND];

    /** Seen, and registered at this location. */
    public const PRESENT = [self::FOUND, self::MISPLACED, self::RELOCATED];

    public $timestamps = false;

    protected $fillable = ['stocktake_id', 'asset_id', 'code', 'expected', 'scanned_at', 'user_id', 'area_id', 'spot_id', 'result', 'place'];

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

    public function area(): BelongsTo
    {
        return $this->belongsTo(Area::class);
    }

    public function spot(): BelongsTo
    {
        return $this->belongsTo(Spot::class);
    }

    /** The area or spot where it was seen, if the counter said it. */
    public function seenAt(): ?string
    {
        return collect([$this->area?->name, $this->spot?->name])->filter()->implode(' · ') ?: null;
    }

    /** Seen in an area: any spot of that area is right. Seen at a spot: exactly that spot. */
    private function misplaced(): bool
    {
        return $this->area_id !== null && ($this->spot_id !== null
            ? $this->asset->spot_id !== $this->spot_id
            : $this->asset->area_id !== $this->area_id);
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

        return match (true) {
            ! $this->scanned_at => $here ? self::MISSING : self::LEFT,
            ! $here => self::ELSEWHERE,
            default => $this->misplaced() ? self::MISPLACED : self::FOUND,
        };
    }
}
