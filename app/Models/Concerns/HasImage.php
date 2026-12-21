<?php

namespace App\Models\Concerns;

use Illuminate\Support\Facades\Storage;

/** An optional picture stored on the "public" disk in the `image` column. */
trait HasImage
{
    public function imageUrl(): ?string
    {
        return $this->image ? Storage::disk('public')->url($this->image) : null;
    }

    protected static function bootHasImage(): void
    {
        static::deleted(function ($model) {
            if ($model->image) {
                Storage::disk('public')->delete($model->image);
            }
        });
    }
}
