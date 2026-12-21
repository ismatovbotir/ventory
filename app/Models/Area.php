<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A part of a branch with its own size and responsible person: the main area (created with the
 * branch; its responsible person is the branch's), finance, management, security… Contains spots.
 */
class Area extends Model
{
    use BelongsToTenant, HasUlids;

    protected $fillable = ['holding_id', 'branch_id', 'name', 'size', 'employee_id', 'is_main'];

    protected function casts(): array
    {
        return ['size' => 'decimal:2', 'is_main' => 'boolean'];
    }

    /** Selects offer areas and spots together: "a:<area id>" or "s:<spot id>". */
    public static function split(?string $place): array
    {
        [$kind, $id] = array_pad(explode(':', (string) $place, 2), 2, null);

        return ['area_id' => $kind === 'a' ? $id : null, 'spot_id' => $kind === 's' ? $id : null];
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function responsible(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'employee_id');
    }

    public function spots(): HasMany
    {
        return $this->hasMany(Spot::class)->orderBy('name');
    }

    public function assets(): HasMany
    {
        return $this->hasMany(Asset::class);
    }
}
