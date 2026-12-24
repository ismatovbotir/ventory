<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ View::hasSection('title') ? trim(View::yieldContent('title')).' · ' : '' }}Ventory</title>
    <link rel="icon" href="{{ asset('favicon.ico') }}">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body>
    <header class="top">
        <button type="button" class="menu-btn" data-nav-toggle aria-label="{{ __('Menu') }}"><x-icon name="menu" size="20" /></button>
        <a href="{{ url('/home') }}" class="logo" style="color:inherit;text-decoration:none"><i>V</i>Ventory</a>
        @if (auth()->user()?->hasActiveCompany() && Route::has('search'))
            {{-- Search everywhere: "/" or Ctrl+K puts the cursor here; typing also offers the menu pages (app.js). --}}
            <form method="GET" action="{{ route('search') }}" class="gsearch" role="search" data-gsearch>
                <x-icon name="search" size="16" />
                <input type="search" name="q" value="{{ request()->routeIs('search') ? request('q') : '' }}" placeholder="{{ __('Device, model, document number…') }}" aria-label="{{ __('Search') }}" autocomplete="off">
                <kbd>/</kbd>
                <div class="gsearch-list" hidden></div>
            </form>
        @endif
        <div style="flex:1"></div>
        @if (\App\Support\DevLogin::enabled())
            {{-- Development only: switch between the players: super admin, retail chain, supplier. --}}
            @php($current = \App\Support\DevLogin::personaOf(auth()->user()))
            <form method="POST" action="{{ route('dev.role') }}" class="chip" title="{{ __('Development only') }}">
                @csrf
                <span class="badge b-amb">DEV</span>
                <select name="persona" onchange="this.form.submit()" aria-label="{{ __('Switch role') }}">
                    @unless (array_key_exists($current, \App\Support\DevLogin::players()))<option value="" selected disabled>{{ auth()->user()?->name }}</option>@endunless
                    @foreach (\App\Support\DevLogin::players() as $key => $label)
                        <option value="{{ $key }}" @selected($current === $key)>{{ $label }}</option>
                    @endforeach
                </select>
            </form>
        @endif
        @if (auth()->user() && ! auth()->user()->isSuperAdmin())
            <button type="button" class="btn sm ask" data-open-modal="support-modal" title="{{ __('Write to Ventory') }}" aria-label="{{ __('Write to Ventory') }}"><x-icon name="mail" size="15" /> <span>{{ __('Write to Ventory') }}</span></button>
        @endif
        @auth
            @include('layouts.profile-menu')
        @else
            @include('partials.lang-switch')
        @endauth
    </header>

    <div class="wrap">
        @include('layouts.sidebar')

        <main class="main">
            {{-- Where am I: section › page, from the menu (layouts/sidebar). --}}
            @php($crumbs = app()->bound('ventory.crumbs') ? app('ventory.crumbs') : [])
            @if ($crumbs)
                <nav class="crumbs no-print" aria-label="{{ __('You are here') }}">
                    @foreach ($crumbs as [$label, $url])
                        @if (! $loop->first)<x-icon name="chevron-right" size="12" />@endif
                        @if ($url && ! ($loop->last && request()->fullUrlIs($url)))<a href="{{ $url }}">{{ $label }}</a>@else<span>{{ $label }}</span>@endif
                    @endforeach
                </nav>
            @endif
            {{-- "Saved" is a toast that goes away by itself; an error stays on the page until read. --}}
            @if (session('status'))
                <div class="flash toast-ok" role="status" data-toast><x-icon name="check-circle" size="18" /><span>{{ session('status') }}</span><button type="button" class="close" data-toast-close aria-label="{{ __('Close') }}">×</button></div>
            @endif
            @if (session('error'))
                <div class="flash err" role="alert"><x-icon name="alert" size="18" /><span>{{ session('error') }}</span></div>
            @endif

            @yield('content')
        </main>
    </div>
    @if (auth()->user() && ! auth()->user()->isSuperAdmin())@include('support.window')@endif
    {{-- Asks before a delete, or before a form marked data-confirm="question" (resources/js/app.js). --}}
    <div class="ov mo" id="confirm-modal" data-modal hidden data-delete-text="{{ __('Delete it? This can’t be undone.') }}" data-delete-label="{{ __('Delete') }}" data-yes-label="{{ __('Yes, continue') }}">
        <div class="modal confirm" role="alertdialog" aria-modal="true" aria-labelledby="confirm-title">
            <div class="mb"><div class="confirm-ic"><x-icon name="alert" size="22" /></div><div><h3 id="confirm-title">{{ __('Are you sure?') }}</h3><div class="muted" data-confirm-text></div></div></div>
            <div class="mf"><button type="button" class="btn" data-close-modal>{{ __('Cancel') }}</button><button type="button" class="btn p" data-confirm-yes>{{ __('Delete') }}</button></div>
        </div>
    </div>
</body>
</html>
