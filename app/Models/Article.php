<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * An article on the public site (/articles), written by the super admin in one language. No tenant: it belongs
 * to the platform. A draft has no published_at and is never shown to guests.
 */
class Article extends Model
{
    use HasUlids;

    /** Languages an article can be written in (the guest languages, SetLocale::VISIBLE). */
    public const LOCALES = ['uz', 'ru', 'en'];

    protected $fillable = ['locale', 'title', 'slug', 'summary', 'body', 'cover', 'published_at', 'user_id'];

    protected function casts(): array
    {
        return ['published_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::deleted(fn (Article $a) => $a->cover && Storage::disk('public')->delete($a->cover));
    }

    public function scopePublished(Builder $query): void
    {
        $query->whereNotNull('published_at')->where('published_at', '<=', now());
    }

    /** Articles a reader of this interface language gets: Kazakh and Tajik readers get the Russian ones. */
    public function scopeFor(Builder $query, string $locale): void
    {
        $query->where('locale', in_array($locale, self::LOCALES, true) ? $locale : 'ru');
    }

    public function isPublished(): bool
    {
        return (bool) $this->published_at?->lte(now());
    }

    public function coverUrl(): ?string
    {
        return $this->cover ? Storage::disk('public')->url($this->cover) : null;
    }

    /** A slug from the title that no other article has. */
    public static function slugFor(string $title, ?string $except = null): string
    {
        $base = Str::limit(Str::slug($title), 80, '') ?: 'article';
        for ($slug = $base, $i = 2; self::where('slug', $slug)->when($except, fn ($q) => $q->whereKeyNot($except))->exists(); $i++) {
            $slug = "{$base}-{$i}";
        }

        return $slug;
    }
}
