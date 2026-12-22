<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Company extends Model
{
    use BelongsToTenant, HasUlids;

    protected $fillable = ['holding_id', 'user_id', 'name', 'tax_id', 'phone', 'email', 'region_id', 'city_id', 'district', 'address', 'map_url', 'location', 'brand', 'logo'];

    protected function casts(): array
    {
        return ['location' => 'array'];
    }

    public function region(): BelongsTo
    {
        return $this->belongsTo(Region::class);
    }

    public function city(): BelongsTo
    {
        return $this->belongsTo(City::class);
    }
}
