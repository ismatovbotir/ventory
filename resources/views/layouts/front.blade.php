{{-- Front pages of the public site with the welcome page's design (logo, card, language below), but the card
     takes the full width. Used by Open tenders. --}}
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
    <div class="auth front">
        <div class="front-top">
            <a href="{{ url('/') }}" class="logo" style="color:inherit;text-decoration:none"><i>V</i>Ventory</a>
            <nav class="front-nav">
                <a href="{{ route('open-tenders.index') }}" @class(['on' => request()->routeIs('open-tenders.*')])>{{ __('Open tenders') }}</a>
                @auth
                    <a href="{{ url('/home') }}">{{ __('Go to dashboard') }}</a>
                @else
                    <a href="{{ route('login') }}">{{ __('Login') }}</a>
                    <a href="{{ route('register', ['type' => 'supplier']) }}" class="btn sm p">{{ __('Register as a supplier') }}</a>
                @endauth
            </nav>
        </div>

        <div class="card">
            @if (session('status'))<div class="flash">{{ session('status') }}</div>@endif
            @yield('content')
        </div>

        <div class="lang">@include('partials.lang-switch')</div>
    </div>
</body>
</html>
