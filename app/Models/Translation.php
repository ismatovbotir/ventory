<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A super admin's version of one interface text in one language (overrides lang/{locale}.json). */
class Translation extends Model
{
    protected $fillable = ['locale', 'key', 'key_hash', 'value', 'user_id'];
}
