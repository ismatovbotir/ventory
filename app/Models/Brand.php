<?php

namespace App\Models;

use App\Models\Concerns\HasImage;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

/**
 * Equipment brand, managed by the super admin. One name for every language.
 * The super admin ticks the categories it makes; a brand is offered only there (a main category covers its subcategories).
 */
class Brand extends Model
{
    use HasImage;

    protected $fillable = ['name', 'image'];

    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }

    public function categories(): BelongsToMany
    {
        return $this->belongsToMany(Category::class);
    }

    /**
     * Brands offered in a category: ticked for it or for its main category; for a main category also
     * those ticked for one of its subcategories.
     */
    public function scopeFor(Builder $query, ?int $category): void
    {
        $parent = $category ? Category::whereKey($category)->value('parent_id') : null;
        $children = $category ? Category::where('parent_id', $category)->pluck('id')->all() : [];
        $query->whereHas('categories', fn ($q) => $q->whereIn('categories.id', array_filter([$category, $parent, ...$children])));
    }

    public static function fits(?int $brand, ?int $category): bool
    {
        return ! $brand || ($category && static::whereKey($brand)->for($category)->exists());
    }

    /** Every brand with the equipment categories it is offered in (subcategories of a ticked main category included), for the pickers. */
    public static function withCategories(): Collection
    {
        $subs = Category::whereNotNull('parent_id')->pluck('parent_id', 'id');
        $children = $subs->keys()->groupBy(fn ($id) => $subs[$id]);

        return static::with('categories:id')->orderBy('name')->get()->map(function (Brand $b) use ($subs, $children) {
            $ids = $b->categories->pluck('id');
            $b->setAttribute('fits', $ids->merge($ids->flatMap(fn ($id) => $children->get($id, collect())))
                ->merge($ids->map(fn ($id) => $subs[$id] ?? null)->filter())->unique()->values()->all());

            return $b;
        });
    }

    public function label(): string
    {
        return $this->name;
    }
}
