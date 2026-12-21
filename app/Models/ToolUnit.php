<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

/** A company's own test instrument (e.g. its weight set No. 123) with its calibration certificate. */
class ToolUnit extends Model
{
    use BelongsToTenant, HasUlids;

    protected $fillable = ['holding_id', 'test_tool_id', 'serial', 'certificate_number', 'valid_until', 'certificate'];

    protected function casts(): array
    {
        return ['valid_until' => 'date'];
    }

    public function tool(): BelongsTo
    {
        return $this->belongsTo(TestTool::class, 'test_tool_id');
    }

    /** May be used in a test: no certificate needed, or one valid today. */
    public function isApproved(): bool
    {
        return ! $this->tool->needsCertificate()
            || (filled($this->certificate_number) && $this->valid_until && $this->valid_until->gte(today()));
    }

    public function scopeApproved(Builder $query): void
    {
        $query->where(fn ($q) => $q
            ->whereHas('tool', fn ($t) => $t->whereNull('calibration_months')->orWhere('calibration_months', 0))
            ->orWhere(fn ($w) => $w->whereNotNull('certificate_number')->whereDate('valid_until', '>=', today())));
    }

    public function certificateUrl(): ?string
    {
        return $this->certificate ? Storage::disk('public')->url($this->certificate) : null;
    }

    public function label(): string
    {
        return $this->tool->label().' · '.$this->serial;
    }
}
