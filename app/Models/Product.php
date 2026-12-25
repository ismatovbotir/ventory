<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\HasItemCodes;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A model in the company's catalog: equipment ("ATOL 30F") or a spare part
 * ("Print head 203 dpi", type part). Units of both are assets.
 */
class Product extends Model
{
    use BelongsToTenant, HasItemCodes, HasUlids;

    public const EQUIPMENT = 'equipment';

    public const PART = 'part';

    protected $fillable = ['holding_id', 'name', 'type', 'category_id', 'brand_id', 'part_number', 'gtin', 'official_name', 'description', 'erp_code', 'accounting_code', 'class_code', 'package_code', 'price', 'warranty_months', 'resets_counter', 'min_stock', 'on_market', 'depreciation_rate', 'user_id'];

    protected $attributes = ['type' => self::EQUIPMENT];

    protected function casts(): array
    {
        return ['price' => 'decimal:2', 'resets_counter' => 'boolean', 'warranty_months' => 'integer', 'min_stock' => 'integer', 'on_market' => 'boolean'];
    }

    public function isPart(): bool
    {
        return $this->type === self::PART;
    }

    /**
     * A spare part's category is the equipment category it fits: it fits a
     * model of that category, or of one of its subcategories.
     */
    public function fitsModel(Product $model): bool
    {
        $category = $model->category()->withoutGlobalScopes()->first();

        return $category && ($category->id === $this->category_id || $category->parent_id === $this->category_id);
    }

    /** Categories a spare part may have to fit $model: its own and the parent. */
    public static function fittingCategories(Product $model): array
    {
        $category = Category::find($model->category_id);

        return array_values(array_filter([$category?->id, $category?->parent_id]));
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class);
    }

    public function assets(): HasMany
    {
        return $this->hasMany(Asset::class);
    }
}
