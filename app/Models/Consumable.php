<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\HasItemCodes;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A company's consumable item (thermal paper 57 mm, ribbon 110 mm…), counted
 * in a unit. Spare parts are not consumables: they are catalog items of type
 * "part" whose units are assets.
 */
class Consumable extends Model
{
    use BelongsToTenant, HasItemCodes, HasUlids;

    /** Consumable types (translated as ctype.<key>). */
    public const TYPES = ['label', 'price_tag', 'receipt', 'ribbon'];

    /** Types measured as pieces (width × height, pieces per roll); the others as a strip (width × length). */
    public const PIECES = ['label', 'price_tag'];

    protected $fillable = ['holding_id', 'name', 'type', 'consumable_category_id', 'category_id', 'width_mm', 'height_mm', 'columns', 'mark', 'mark_mm', 'per_roll', 'length_m', 'unit_id', 'sku', 'official_name', 'erp_code', 'accounting_code', 'class_code', 'package_code', 'min_stock', 'on_market', 'user_id'];

    protected $attributes = ['type' => 'receipt', 'columns' => 1];

    protected function casts(): array
    {
        return ['min_stock' => 'float', 'width_mm' => 'float', 'height_mm' => 'float', 'length_m' => 'float', 'per_roll' => 'integer', 'columns' => 'integer', 'mark_mm' => 'integer', 'on_market' => 'boolean'];
    }

    /**
     * The category (master list) decides the type; without one, the first consumable category of the type is taken.
     * Sizes come only from the "Consumable sizes" directory (checked in the form).
     */
    protected static function booted(): void
    {
        static::saving(function (Consumable $item) {
            if ($item->consumable_category_id) {
                $item->type = Category::whereKey($item->consumable_category_id)->value('consumable_type') ?? $item->type;
            } else {
                $item->consumable_category_id = Category::where('consumable_type', $item->type)->whereNull('parent_id')->orderBy('id')->value('id');
            }
        });
    }

    /** Its own category in the master list (Labels, Receipt paper…). */
    public function consumableCategory(): BelongsTo
    {
        return $this->belongsTo(Category::class, 'consumable_category_id');
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    /** The equipment category it fits (subcategories included); null = any device. */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function fitsModel(Product $model): bool
    {
        return $this->category_id === null || in_array($this->category_id, Product::fittingCategories($model), true);
    }

    public function movements(): HasMany
    {
        return $this->hasMany(ConsumableMovement::class)->latest('created_at');
    }

    public function typeLabel(): string
    {
        return __('ctype.'.$this->type);
    }

    public function isPieces(): bool
    {
        return in_array($this->type, self::PIECES, true);
    }

    /** Items with a known size are drawn (x-label-view). */
    public function hasLabelView(): bool
    {
        return $this->width_mm > 0 && ($this->isPieces() ? $this->height_mm > 0 : $this->type === 'ribbon' || $this->length_m > 0);
    }

    /** "58 × 40 mm, 1000 pcs/roll" or "57 mm × 25 m". */
    public function sizeLabel(): ?string
    {
        $n = fn ($v) => self::qty($v);
        if ($this->width_mm === null) {
            return null;
        }
        if ($this->isPieces()) {
            $detail = $this->height_mm !== null ? LabelTemplate::describe($this->type, $this->width_mm, $this->height_mm, $this->columns, $this->mark, $this->mark_mm) : '';

            return $n($this->width_mm).($this->height_mm !== null ? ' × '.$n($this->height_mm) : '').' '.__('mm')
                .($detail ? " ({$detail})" : '')
                .($this->per_roll ? ', '.__(':count pcs/roll', ['count' => $this->per_roll]) : '');
        }

        return $n($this->width_mm).' '.__('mm').($this->length_m !== null ? ' × '.$n($this->length_m).' '.__('m') : '');
    }

    /** "12.5" instead of "12.500". */
    public static function qty(?float $value): string
    {
        return $value === null ? '—' : rtrim(rtrim(number_format($value, 3, '.', ' '), '0'), '.');
    }
}
