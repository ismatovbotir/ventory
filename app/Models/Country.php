<?php

namespace App\Models;

use App\Models\Concerns\HasTranslatedName;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Country extends Model
{
    use HasTranslatedName;

    protected $fillable = ['uz', 'ru', 'en'];

    public function regions(): HasMany
    {
        return $this->hasMany(Region::class);
    }
}
