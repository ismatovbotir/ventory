<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A counter reading of a device, e.g. print head distance in km. is_reset: part replaced, counting starts again. */
class CounterReading extends Model
{
    use BelongsToTenant, HasUlids;

    public const UPDATED_AT = null;

    protected $fillable = ['holding_id', 'asset_id', 'value', 'is_reset', 'maintenance_report_id', 'user_id'];

    protected function casts(): array
    {
        return ['value' => 'float', 'is_reset' => 'boolean'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
