<?php

namespace App\Models;

use App\Models\Concerns\HasTranslatedName;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One checklist step of a maintenance template. */
class MaintenanceStep extends Model
{
    use HasTranslatedName;

    /** yes/no check; measurement and count pass when inside min/max; photo and text are recorded only. */
    public const TYPES = ['check', 'measure', 'count', 'photo', 'text'];

    protected $fillable = ['maintenance_template_id', 'position', 'uz', 'ru', 'en', 'type', 'unit', 'min', 'max', 'help', 'is_counter', 'test_tool_id'];

    protected function casts(): array
    {
        return ['is_counter' => 'boolean', 'min' => 'float', 'max' => 'float', 'help' => 'array'];
    }

    /** How to do the step, in the current language (kk, tg and gaps fall back to Russian). */
    public function helpText(): string
    {
        return MaintenanceResult::pick($this->help ?? []);
    }

    public function tool(): BelongsTo
    {
        return $this->belongsTo(TestTool::class, 'test_tool_id');
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(MaintenanceTemplate::class, 'maintenance_template_id');
    }
}
