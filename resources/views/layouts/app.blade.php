<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ View::hasSection('title') ? trim(View::yieldContent('title')).' · ' : '' }}{{ config('app.name', 'Ventory') }}</title>
    <link rel="icon" href="{{ asset('favicon.ico') }}">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body>
    <header class="top">
        <button type="button" class="menu-btn" data-nav-toggle aria-label="{{ __('Menu') }}">☰</button>
        <a href="{{ url('/home') }}" class="logo" style="color:inherit;text-decoration:none"><i>V</i>Ventory</a>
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
            <button type="button" class="btn sm ask" data-open-modal="support-modal" title="{{ __('Write to Ventory') }}" aria-label="{{ __('Write to Ventory') }}">✉ <span>{{ __('Write to Ventory') }}</span></button>
        @endif
        @include('partials.lang-switch')
        @auth
            @php($initials = collect(explode(' ', auth()->user()->name))->map(fn ($p) => mb_substr($p, 0, 1))->take(2)->implode(''))
            <div class="chip">
                <div class="av">{{ mb_strtoupper($initials) }}</div>
                <div class="who">
                    <div class="b">{{ auth()->user()->name }}</div>
                    <div class="small muted">{{ auth()->user()->role?->label() ?? auth()->user()->email }}</div>
                </div>
            </div>
        @endauth
    </header>

    <div class="wrap">
        @include('layouts.sidebar')

        <main class="main">
            @if (session('status'))
                <div class="flash">{{ session('status') }}</div>
            @endif
            @if (session('error'))
                <div class="flash err">{{ session('error') }}</div>
            @endif

            @yield('content')
        </main>
    </div>
    @if (auth()->user() && ! auth()->user()->isSuperAdmin())@include('support.window')@endif
</body>
</html>
