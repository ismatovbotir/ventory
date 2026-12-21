<?php

namespace App\Models;

use App\Models\Concerns\HasTranslatedName;
use Illuminate\Database\Eloquent\Model;

/**
 * Kind of instrument a maintenance step needs (system directory, super admin),
 * e.g. "Reference weight set M1". Shown on the test form as information only.
 */
class TestTool extends Model
{
    use HasTranslatedName;

    protected $fillable = ['uz', 'ru', 'en'];
}
