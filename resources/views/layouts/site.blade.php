{{-- The public site (home, Marketplace, Sellers, Open tenders, Articles, Contacts): a nav bar on top, the page,
     a footer with the contact details. A full-bleed page fills @section('wide'); any other fills 'content'. --}}
@php
    $contacts = \App\Support\SiteSettings::all();
    $menu = [
        [route('site.home').'#features', __('Features'), false],
        [route('site.market'), __('Marketplace'), request()->routeIs('site.market')],
        [route('site.sellers'), __('Sellers'), request()->routeIs('site.sellers', 'site.seller')],
        [route('open-tenders.index'), __('Open tenders'), request()->routeIs('open-tenders.*')],
        [route('site.articles'), __('Articles'), request()->routeIs('site.articles', 'site.article')],
        [route('site.contacts'), __('Contacts'), request()->routeIs('site.contacts')],
    ];
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ View::hasSection('title') ? trim(View::yieldContent('title')).' · ' : '' }}Ventory</title>
    <meta name="description" content="@yield('description', __('Ventory tracks equipment by serial number across warehouses and branches: who is responsible, where it is, what was repaired and what needs buying.'))">
    <link rel="icon" href="{{ asset('favicon.ico') }}">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="site">
    <header class="site-top">
        <div class="sw">
            <a href="{{ route('site.home') }}" class="logo"><i>V</i>Ventory</a>
            <button type="button" class="btn site-burger" data-site-menu aria-controls="site-nav" aria-expanded="false" aria-label="{{ __('Menu') }}"><x-icon name="menu" size="18" /></button>
            <nav id="site-nav" class="site-nav" aria-label="{{ __('Menu') }}">
                @foreach ($menu as [$href, $label, $on])
                    <a href="{{ $href }}" @class(['on' => $on]) @if ($on) aria-current="page" @endif>{{ $label }}</a>
                @endforeach
                <div class="site-acts">
                    @include('partials.lang-switch')
                    @auth
                        <a href="{{ url('/home') }}" class="btn p">{{ __('Go to dashboard') }}</a>
                    @else
                        <a href="{{ route('login') }}" class="btn">{{ __('Login') }}</a>
                        <a href="{{ route('register') }}" class="btn p">{{ __('Register your company') }}</a>
                    @endauth
                </div>
            </nav>
        </div>
    </header>

    <main>
        @hasSection('wide')
            @yield('wide')
        @else
            <div class="sw site-page">
                @if (session('status'))<div class="flash" role="status">{{ session('status') }}</div>@endif
                @yield('content')
            </div>
        @endif
    </main>

    <footer class="site-foot">
        <div class="sw">
            <div>
                <a href="{{ route('site.home') }}" class="logo"><i>V</i>Ventory</a>
                <p>{{ __('Equipment inventory for any business.') }}</p>
            </div>
            <nav aria-label="{{ __('Product') }}">
                <div class="foot-h">{{ __('Product') }}</div>
                @foreach ($menu as [$href, $label])
                    <a href="{{ $href }}">{{ $label }}</a>
                @endforeach
            </nav>
            <div>
                <div class="foot-h">{{ __('Contacts') }}</div>
                @if ($contacts['phone'])<a href="tel:{{ preg_replace('/[^\d+]/', '', $contacts['phone']) }}">{{ $contacts['phone'] }}</a>@endif
                @if ($contacts['email'])<a href="mailto:{{ $contacts['email'] }}">{{ $contacts['email'] }}</a>@endif
                @if (\App\Support\SiteSettings::telegramUrl())<a href="{{ \App\Support\SiteSettings::telegramUrl() }}" rel="noopener">Telegram</a>@endif
                @if ($contacts['address'])<span>{{ $contacts['address'] }}</span>@endif
                <a href="{{ route('site.contacts') }}">{{ __('Write to us') }}</a>
            </div>
        </div>
        <div class="sw foot-end">© {{ date('Y') }} Ventory</div>
    </footer>
</body>
</html>
