<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One device of a handover (reached through the tenant-scoped Handover). */
class HandoverItem extends Model
{
    use HasUlids;

    public $timestamps = false;

    protected $fillable = ['handover_id', 'asset_id', 'from_employee_id', 'faulty'];

    protected function casts(): array
    {
        return ['faulty' => 'boolean'];
    }

    public function handover(): BelongsTo
    {
        return $this->belongsTo(Handover::class);
    }

    public function asset(): BelongsTo
    {
        return $this->belongsTo(Asset::class);
    }

    public function fromEmployee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'from_employee_id');
    }
}
