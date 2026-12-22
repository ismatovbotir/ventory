{{-- Public pages of the site (open tenders): a slim top bar, full width content. --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ View::hasSection('title') ? trim(View::yieldContent('title')).' · ' : '' }}{{ config('app.name', 'Ventory') }}</title>
    <link rel="icon" href="{{ asset('favicon.ico') }}">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body>
    <header class="pub-top">
        <a href="{{ url('/') }}" class="logo" style="color:inherit;text-decoration:none"><i>V</i>Ventory</a>
        <a href="{{ route('open-tenders.index') }}">{{ __('Open tenders') }}</a>
        <span style="flex:1"></span>
        @include('partials.lang-switch')
        @auth
            <a class="btn sm" href="{{ url('/home') }}">{{ __('Go to dashboard') }}</a>
        @else
            <a class="btn sm" href="{{ route('login') }}">{{ __('Login') }}</a>
            <a class="btn sm p" href="{{ route('register', ['type' => 'supplier']) }}">{{ __('Register as a supplier') }}</a>
        @endauth
    </header>
    <main class="pub-main">
        @if (session('status'))<div class="flash">{{ session('status') }}</div>@endif
        @yield('content')
    </main>
</body>
</html>
