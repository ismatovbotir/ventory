<?php

namespace App\Models;

use App\Models\Concerns\HasTranslatedName;
use Illuminate\Database\Eloquent\Model;

/**
 * Kind of instrument used in maintenance tests (system directory, super
 * admin), e.g. "Reference weight set M1". A company's own instrument of
 * this kind (ToolUnit) may be used only while its calibration certificate
 * is valid; calibration_months = null means no certificate is needed.
 */
class TestTool extends Model
{
    use HasTranslatedName;

    protected $fillable = ['uz', 'ru', 'en', 'calibration_months'];

    public function needsCertificate(): bool
    {
        return (int) $this->calibration_months > 0;
    }
}
