<?php

namespace App\Support;

use App\Http\Middleware\SetLocale;
use Illuminate\Support\Facades\Storage;

/**
 * What search engines and AI assistants read on the public site (decided 2026-12-25): the head tags of every
 * page, robots.txt, sitemap.xml and llms.txt. The super admin's choices are in SiteSettings::seo() (/admin/seo).
 */
class Seo
{
    /** Languages a page has an address in (?lang=): the guest languages. */
    public const LOCALES = SetLocale::VISIBLE;

    /** Crawlers of AI assistants and AI search, named in robots.txt so the choice is explicit for each. */
    public const AI_BOTS = ['GPTBot', 'OAI-SearchBot', 'ChatGPT-User', 'ClaudeBot', 'Claude-User', 'Claude-SearchBot', 'PerplexityBot',
        'Perplexity-User', 'Google-Extended', 'Applebot-Extended', 'CCBot', 'Bytespider', 'Amazonbot', 'Meta-ExternalAgent', 'YandexAdditional'];

    /** Addresses no robot needs: pages behind the login, one-device and one-place pages, the API. */
    public const CLOSED = ['/admin/', '/api/', '/login', '/register', '/password/', '/d/', '/p/', '/locale/', '/dev/'];

    /** Search engines may index the site (on until the super admin switches it off). */
    public static function indexed(): bool
    {
        return SiteSettings::seo()['seo_index'] !== '0';
    }

    /** AI robots may read the site (on until switched off; off too when nothing may be indexed). */
    public static function aiAllowed(): bool
    {
        return self::indexed() && SiteSettings::seo()['seo_ai'] !== '0';
    }

    /** The language whose texts a reader gets: Kazakh and Tajik readers get Russian, as with articles. */
    public static function locale(): string
    {
        return in_array(app()->getLocale(), self::LOCALES, true) ? app()->getLocale() : 'ru';
    }

    public static function defaultDescription(): string
    {
        return __('Ventory tracks equipment by serial number across warehouses and branches: who is responsible, where it is, what was repaired and what needs buying.');
    }

    /** This address in a language: the default language has no ?lang=. */
    public static function url(string $url, string $locale): string
    {
        return $locale === SetLocale::DEFAULT ? $url : $url.'?lang='.$locale;
    }

    /**
     * Head tags of the page being shown.
     *
     * @return array{title: string, description: string, canonical: string, alternates: array<string, string>, robots: string, image: ?string, google: ?string, yandex: ?string, jsonld: array}
     */
    public static function head(?string $title, ?string $description, ?string $image = null): array
    {
        $seo = SiteSettings::seo();
        $locale = self::locale();
        $home = request()->routeIs('site.home');
        $here = url()->current();
        // An article is written in one language, so it has one address; every other page has one per language.
        $translated = ! request()->routeIs('site.article');
        $description = $description ?: ($home ? $seo["seo_description_$locale"] : null) ?: self::defaultDescription();

        return [
            'title' => $home ? ($seo["seo_title_$locale"] ?: 'Ventory · '.__('Equipment inventory for any business')) : $title.' · Ventory',
            'description' => str($description)->squish()->limit(200)->toString(),
            'canonical' => $translated ? self::url($here, app()->getLocale()) : $here,
            'alternates' => $translated ? collect(self::LOCALES)->mapWithKeys(fn ($l) => [$l => self::url($here, $l)])->all() : [],
            'robots' => self::indexed() ? 'index, follow, max-image-preview:large' : 'noindex, nofollow',
            'image' => $image ?: ($seo['seo_image'] ? Storage::disk('public')->url($seo['seo_image']) : null),
            'google' => $seo['seo_google'],
            'yandex' => $seo['seo_yandex'],
            'jsonld' => self::organization(),
        ];
    }

    /** The company behind the site, for schema.org: only the contact details the super admin filled in. */
    public static function organization(): array
    {
        $contacts = SiteSettings::all();

        return array_filter([
            '@context' => 'https://schema.org',
            '@type' => 'Organization',
            'name' => 'Ventory',
            'url' => route('site.home'),
            'description' => self::defaultDescription(),
            'email' => $contacts['email'],
            'telephone' => $contacts['phone'],
            'address' => $contacts['address'],
            'sameAs' => SiteSettings::telegramUrl() ? [SiteSettings::telegramUrl()] : null,
        ]);
    }

    public static function robots(): string
    {
        if (! self::indexed()) {
            return "User-agent: *\nDisallow: /\n";
        }
        $closed = implode("\n", array_map(fn ($path) => 'Disallow: '.$path, self::CLOSED));
        $ai = implode("\n", array_map(fn ($bot) => 'User-agent: '.$bot, self::AI_BOTS));

        return "User-agent: *\n{$closed}\n\n{$ai}\n".(self::aiAllowed() ? $closed : 'Disallow: /')."\n\nSitemap: ".route('seo.sitemap')."\n";
    }
}
