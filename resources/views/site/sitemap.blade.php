{!! '<'.'?xml version="1.0" encoding="UTF-8"?>' !!}
<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:xhtml="http://www.w3.org/1999/xhtml">
@foreach ($pages as $page)
    <url>
        <loc>{{ $page['url'] }}</loc>
@if ($page['changed'])
        <lastmod>{{ $page['changed'] }}</lastmod>
@endif
@if ($page['languages'])
@foreach (\App\Support\Seo::LOCALES as $code)
        <xhtml:link rel="alternate" hreflang="{{ $code }}" href="{{ \App\Support\Seo::url($page['url'], $code) }}"/>
@endforeach
@endif
    </url>
@endforeach
</urlset>
