<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One step's result inside a maintenance report (reached through the report). */
class MaintenanceResult extends Model
{
    public $timestamps = false;

    protected $fillable = ['maintenance_report_id', 'position', 'title', 'type', 'unit', 'min', 'max', 'value', 'passed', 'photo_id', 'tool_unit_id'];

    protected function casts(): array
    {
        return ['title' => 'array', 'passed' => 'boolean', 'min' => 'float', 'max' => 'float'];
    }

    public function toolUnit(): BelongsTo
    {
        return $this->belongsTo(ToolUnit::class);
    }

    public function label(): string
    {
        return self::pick($this->title);
    }

    /** Shown through the app (the photo is kept in Telegram). */
    public function photoUrl(): ?string
    {
        return $this->photo_id ? route('maintenance.photo', $this) : null;
    }

    /** Text in the current language from a {"uz","ru","en"} snapshot (kk, tg and gaps fall back to Russian). */
    public static function pick(array $names): string
    {
        $locale = app()->getLocale();

        return ($names[$locale] ?? null) ?: ($names['ru'] ?? null) ?: ($names['en'] ?? null) ?: ($names['uz'] ?? '');
    }
}
