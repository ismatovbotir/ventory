<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A consumable size (super admin directory "Consumable sizes"): label, price tag, receipt paper or ribbon, e.g. 58 × 40 mm.
 * Companies choose only these sizes; a new one is asked for with Write to Ventory. The width is the whole
 * row: 80 × 40 with 4 columns is four 20 × 40 labels side by side without a gap. Price tags
 * (type price_tag) have a mark between them that the printer's sensor finds.
 */
class LabelTemplate extends Model
{
    /** Marks between price tags (translated as mark.<key>). */
    public const MARKS = ['notch_sides', 'notch_center', 'black_mark'];

    protected $fillable = ['name', 'type', 'width_mm', 'height_mm', 'length_m', 'columns', 'mark', 'mark_mm'];

    protected $attributes = ['type' => 'label', 'columns' => 1];

    protected function casts(): array
    {
        return ['width_mm' => 'integer', 'height_mm' => 'integer', 'columns' => 'integer', 'length_m' => 'integer', 'mark_mm' => 'integer'];
    }

    /** "58 × 40", or "57 mm × 30 m" for receipt paper. */
    public function sizeText(): string
    {
        return in_array($this->type, ['receipt', 'ribbon'], true) ? "{$this->width_mm} ".__('mm')." × {$this->length_m} ".__('m') : "{$this->width_mm} × {$this->height_mm}";
    }

    /** "4 columns of 20 × 40", "Notch in the center, 10 mm"; empty for a plain label. */
    public function detail(): string
    {
        return self::describe($this->type, $this->width_mm, $this->height_mm, $this->columns, $this->mark, $this->mark_mm);
    }

    public static function describe(string $type, float $width, ?float $height, int $columns, ?string $mark, ?int $markMm): string
    {
        if ($type === 'price_tag') {
            return $mark ? __('mark.'.$mark).($markMm && $mark !== 'black_mark' ? ', '.$markMm.' '.__('mm') : '') : '';
        }

        return $columns > 1 ? __(':n columns of :size', ['n' => $columns, 'size' => Consumable::qty($width / $columns).' × '.Consumable::qty($height)]) : '';
    }

    /** Empty in the form = one column. */
    public function setColumnsAttribute(mixed $value): void
    {
        $this->attributes['columns'] = max(1, (int) $value);
    }

    public function label(): string
    {
        return $this->name;
    }
}
