<?php

namespace App\Models;

use App\Models\Concerns\HasImage;
use App\Models\Concerns\HasTranslatedName;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

/**
 * Category of equipment (cash register, scanner, computer…) or of consumables (labels, receipt paper…: `consumable_type`
 * set), managed by the super admin: the master list every company uses. Two levels: a category and its subcategories.
 */
class Category extends Model
{
    use HasImage, HasTranslatedName;

    protected $fillable = ['parent_id', 'uz', 'ru', 'en', 'rate', 'image', 'icon', 'uses_consumables', 'consumable_type'];

    protected $casts = ['uses_consumables' => 'boolean'];

    /**
     * Categories offered in the consumable form: main categories that use
     * consumables or have subcategories that do, with only those subcategories.
     * A main category that doesn't use them is shown as a group heading.
     */
    public static function forConsumables(): Collection
    {
        return self::equipment()->whereNull('parent_id')->with(['children' => fn ($q) => $q->where('uses_consumables', true)->orderBy('ru')])->orderBy('ru')->get()
            ->filter(fn ($c) => $c->uses_consumables || $c->children->isNotEmpty())->values();
    }

    /** Equipment categories (models, spare parts, coverage, maintenance). */
    public function scopeEquipment(Builder $query): void
    {
        $query->whereNull('consumable_type');
    }

    /** Consumable categories, for a company's consumables. */
    public function scopeConsumable(Builder $query): void
    {
        $query->whereNotNull('consumable_type');
    }

    /** Consumable categories with their subcategories, for the consumable form. */
    public static function consumableTree(): Collection
    {
        return self::consumable()->whereNull('parent_id')->with(['children' => fn ($q) => $q->orderBy('ru')])->orderBy('id')->get();
    }

    /** A subcategory is always of its parent's kind. */
    protected static function booted(): void
    {
        static::saving(function (Category $category) {
            if ($category->parent_id) {
                $category->consumable_type = self::whereKey($category->parent_id)->value('consumable_type');
            }
        });
        static::saved(function (Category $category) {
            if ($category->wasChanged('consumable_type') && ! $category->parent_id) {
                self::where('parent_id', $category->id)->update(['consumable_type' => $category->consumable_type]);
            }
        });
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(Category::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(Category::class, 'parent_id');
    }
}
