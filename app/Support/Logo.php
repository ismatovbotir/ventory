<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Company logos: an uploaded PNG, JPEG or WebP is redrawn as a small PNG (at most 256 px on the longer side,
 * transparency kept) on the public disk. Redrawing also drops anything else the file carried. SVG is refused.
 */
class Logo
{
    public const SIZE = 256;

    public static function rules(): array
    {
        return ['nullable', 'file', 'image', 'mimes:png,jpg,jpeg,webp', 'max:5120', 'dimensions:max_width=8000,max_height=8000'];
    }

    /** Store a new logo for the company; the old file is deleted. Returns the path on the public disk. */
    public static function store(UploadedFile $file, string $holdingId, ?string $old = null): string
    {
        $source = @imagecreatefromstring((string) file_get_contents($file->getRealPath()));
        if (! $source) {
            throw ValidationException::withMessages(['logo' => __('This picture can’t be read. Upload a PNG or JPG.')]);
        }
        [$w, $h] = [imagesx($source), imagesy($source)];
        $scale = min(1, self::SIZE / max($w, $h));
        [$nw, $nh] = [max(1, (int) round($w * $scale)), max(1, (int) round($h * $scale))];
        $logo = imagecreatetruecolor($nw, $nh);
        imagealphablending($logo, false);
        imagesavealpha($logo, true);
        imagefill($logo, 0, 0, imagecolorallocatealpha($logo, 255, 255, 255, 127));
        imagecopyresampled($logo, $source, 0, 0, 0, 0, $nw, $nh, $w, $h);

        ob_start();
        imagepng($logo, null, 9);
        $png = (string) ob_get_clean();

        $path = 'logos/'.strtolower($holdingId).'-'.Str::lower(Str::random(8)).'.png';
        Storage::disk('public')->put($path, $png);
        self::delete($old);

        return $path;
    }

    public static function delete(?string $path): void
    {
        if ($path && str_starts_with($path, 'logos/')) {
            Storage::disk('public')->delete($path);
        }
    }

    public static function url(?string $path): ?string
    {
        return $path ? Storage::disk('public')->url($path) : null;
    }
}
