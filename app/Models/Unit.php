<?php

namespace App\Models;

use App\Models\Concerns\HasTranslatedName;
use Illuminate\Database\Eloquent\Model;

/** Unit of measure for consumables (system directory, super admin): pcs, roll, pack… */
class Unit extends Model
{
    use HasTranslatedName;

    protected $fillable = ['uz', 'ru', 'en'];
}
