<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** An exact place inside an area of a branch: a checkout lane, room or desk. */
class Spot extends Model
{
    use BelongsToTenant, HasUlids;

    protected $fillable = ['holding_id', 'branch_id', 'area_id', 'name'];

    protected static function booted(): void
    {
        static::creating(function (Spot $spot): void {
            $spot->area_id ??= Area::withoutGlobalScope('tenant')->where('branch_id', $spot->branch_id)->where('is_main', true)->value('id');
        });
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function area(): BelongsTo
    {
        return $this->belongsTo(Area::class);
    }
}
