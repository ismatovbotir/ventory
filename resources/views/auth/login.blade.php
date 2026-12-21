@extends('layouts.guest')

@section('title', __('Login'))

@section('content')
    <h1>{{ __('Sign in') }}</h1>
    <div class="sub">{{ __('Sign in to your Ventory account') }}</div>

    <form method="POST" action="{{ route('login') }}">
        @csrf

        @include('partials.field', ['name' => 'email', 'label' => __('Email Address'), 'type' => 'email', 'autocomplete' => 'email', 'autofocus' => true])
        @include('partials.field', ['name' => 'password', 'label' => __('Password'), 'type' => 'password', 'autocomplete' => 'current-password'])

        <div class="between" style="margin-bottom:16px">
            <label class="check" style="margin:0">
                <input type="checkbox" name="remember" id="remember" {{ old('remember') ? 'checked' : '' }}>
                {{ __('Remember Me') }}
            </label>
            @if (Route::has('password.request'))
                <a class="small" href="{{ route('password.request') }}">{{ __('Forgot Your Password?') }}</a>
            @endif
        </div>

        <button type="submit" class="btn p">{{ __('Login') }}</button>
    </form>

    @if (Route::has('register'))
        <div class="foot">{{ __('No account yet?') }} <a href="{{ route('register') }}">{{ __('Register your company') }}</a></div>
    @endif
@endsection
