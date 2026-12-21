<?php

namespace App\Models;

use App\Models\Concerns\HasTranslatedName;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class City extends Model
{
    use HasTranslatedName;

    protected $fillable = ['region_id', 'uz', 'ru', 'en'];

    public function region(): BelongsTo
    {
        return $this->belongsTo(Region::class);
    }
}
