<?php

namespace App\Models\Concerns;

/**
 * For tables with uz / ru / en name columns (roles, categories, countries,
 * regions, cities). kk, tg and other languages fall back to Russian.
 */
trait HasTranslatedName
{
    /** Name in the current language. */
    public function label(): string
    {
        $locale = app()->getLocale();
        $column = in_array($locale, ['uz', 'ru', 'en'], true) ? $locale : 'ru';

        return $this->{$column} ?: ($this->ru ?: ($this->en ?: (string) $this->uz));
    }
}
