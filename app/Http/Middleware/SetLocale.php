<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SetLocale
{
    /**
     * Every language the app is translated into. Each one must have a
     * complete lang/{code}.json file (checked by tests/Feature/LanguagesTest).
     * kk = Kazakh, tg = Tajik.
     */
    public const LOCALES = ['uz', 'en', 'ru', 'kk', 'tg'];

    /** Languages shown in the switcher. kk and tg are kept up to date but hidden for now. */
    public const VISIBLE = ['uz', 'en', 'ru'];

    /** Each language's own name, for language pickers. */
    public const NAMES = ['uz' => 'Oʻzbekcha', 'en' => 'English', 'ru' => 'Русский', 'kk' => 'Қазақша', 'tg' => 'Тоҷикӣ'];

    /** Language used when none is chosen. */
    public const DEFAULT = 'uz';

    public function handle(Request $request, Closure $next): Response
    {
        // Web: the language chosen in the switcher (session), else the
        // signed-in user's own language (users.locale), else Uzbek.
        // API (mobile app): the Accept-Language header, e.g. "uz" or "ru-RU".
        // A guest's link may carry the language (?lang=ru): the public site's pages have one address per
        // language, so search engines can index each (App\Support\Seo). It is kept like a switcher choice.
        if ($request->hasSession() && ! $request->user() && in_array($request->query('lang'), self::VISIBLE, true)) {
            $request->session()->put('locale', $request->query('lang'));
        }
        $locale = $request->hasSession()
            ? $request->session()->get('locale', $request->user()?->locale ?? self::DEFAULT)
            : ($request->getPreferredLanguage(self::LOCALES) ?? self::DEFAULT);

        app()->setLocale(in_array($locale, self::LOCALES, true) ? $locale : self::DEFAULT);

        return $next($request);
    }
}
