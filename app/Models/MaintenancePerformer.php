<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/** Chosen performer of one test at one branch; service_link_id null = own staff. See App\Services\MaintenancePerformers. */
class MaintenancePerformer extends Model
{
    use BelongsToTenant, HasUlids;

    protected $fillable = ['holding_id', 'maintenance_template_id', 'branch_id', 'service_link_id', 'user_id'];
}
