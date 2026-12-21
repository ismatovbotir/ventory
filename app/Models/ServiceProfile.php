<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

/** A service center's hours and description (one per holding). */
class ServiceProfile extends Model
{
    use BelongsToTenant;

    protected $primaryKey = 'holding_id';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = ['holding_id', 'hours', 'description'];
}
