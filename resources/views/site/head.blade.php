{{-- Head tags of a public page for search engines, AI assistants and link previews. Params: $seo (App\Support\Seo::head()). --}}
    <title>{{ $seo['title'] }}</title>
    <meta name="description" content="{{ $seo['description'] }}">
    <meta name="robots" content="{{ $seo['robots'] }}">
    <link rel="canonical" href="{{ $seo['canonical'] }}">
    @foreach ($seo['alternates'] as $code => $url)
        <link rel="alternate" hreflang="{{ $code }}" href="{{ $url }}">
    @endforeach
    @if ($seo['alternates'])<link rel="alternate" hreflang="x-default" href="{{ $seo['alternates'][\App\Http\Middleware\SetLocale::DEFAULT] }}">@endif
    <meta property="og:site_name" content="Ventory">
    <meta property="og:type" content="{{ request()->routeIs('site.article') ? 'article' : 'website' }}">
    <meta property="og:title" content="{{ $seo['title'] }}">
    <meta property="og:description" content="{{ $seo['description'] }}">
    <meta property="og:url" content="{{ $seo['canonical'] }}">
    <meta property="og:locale" content="{{ app()->getLocale() }}">
    @if ($seo['image'])<meta property="og:image" content="{{ $seo['image'] }}">@endif
    <meta name="twitter:card" content="{{ $seo['image'] ? 'summary_large_image' : 'summary' }}">
    @if ($seo['google'])<meta name="google-site-verification" content="{{ $seo['google'] }}">@endif
    @if ($seo['yandex'])<meta name="yandex-verification" content="{{ $seo['yandex'] }}">@endif
    <link rel="alternate" type="text/markdown" href="{{ route('seo.llms') }}" title="llms.txt">
    <script type="application/ld+json">{!! json_encode($seo['jsonld'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) !!}</script>
