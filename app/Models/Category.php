<?php

namespace App\Models;

use App\Models\Concerns\HasImage;
use App\Models\Concerns\HasTranslatedName;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

/**
 * Equipment category (cash register, scanner, computer…), managed by the
 * super admin. Two levels: a category and its subcategories.
 */
class Category extends Model
{
    use HasImage, HasTranslatedName;

    protected $fillable = ['parent_id', 'uz', 'ru', 'en', 'rate', 'image', 'icon', 'uses_consumables'];

    protected $casts = ['uses_consumables' => 'boolean'];

    /**
     * Categories offered in the consumable form: main categories that use
     * consumables or have subcategories that do, with only those subcategories.
     * A main category that doesn't use them is shown as a group heading.
     */
    public static function forConsumables(): Collection
    {
        return self::whereNull('parent_id')->with(['children' => fn ($q) => $q->where('uses_consumables', true)->orderBy('ru')])->orderBy('ru')->get()
            ->filter(fn ($c) => $c->uses_consumables || $c->children->isNotEmpty())->values();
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
