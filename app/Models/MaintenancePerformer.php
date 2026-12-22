<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Who runs a maintenance type, for every branch (branch_id null) or as an exception at one. See App\Services\MaintenancePerformers. */
class MaintenancePerformer extends Model
{
    use BelongsToTenant, HasUlids;

    protected $fillable = ['holding_id', 'maintenance_template_id', 'branch_id', 'service_agreement_id', 'user_id'];

    public function template(): BelongsTo
    {
        return $this->belongsTo(MaintenanceTemplate::class, 'maintenance_template_id')->withoutGlobalScope('tenant');
    }
}
