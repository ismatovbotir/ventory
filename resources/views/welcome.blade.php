@extends('layouts.guest')

@section('content')
    <h1>{{ __('Equipment under control') }}</h1>
    <div class="sub">{{ __('Ventory tracks every device by serial number, from POS terminals and scales to IT and office equipment: stock, installed base, service and maintenance.') }}</div>

    @auth
        <a href="{{ url('/home') }}" class="btn p">{{ __('Go to dashboard') }}</a>
    @else
        <a href="{{ route('login') }}" class="btn p">{{ __('Login') }}</a>
        @if (Route::has('register'))
            <div class="foot">{{ __('No account yet?') }} <a href="{{ route('register') }}">{{ __('Register your company') }}</a></div>
        @endif
    @endauth
    <div class="foot"><a href="{{ route('open-tenders.index') }}">{{ __('Open tenders') }} →</a></div>
@endsection
