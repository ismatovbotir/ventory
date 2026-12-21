@extends('layouts.guest')

@section('title', __('Confirm Password'))

@section('content')
    <h1>{{ __('Confirm Password') }}</h1>
    <div class="sub">{{ __('Please confirm your password before continuing.') }}</div>

    <form method="POST" action="{{ route('password.confirm') }}">
        @csrf

        @include('partials.field', ['name' => 'password', 'label' => __('Password'), 'type' => 'password', 'autocomplete' => 'current-password', 'autofocus' => true])

        <button type="submit" class="btn p">{{ __('Confirm Password') }}</button>
    </form>

    @if (Route::has('password.request'))
        <div class="foot"><a href="{{ route('password.request') }}">{{ __('Forgot Your Password?') }}</a></div>
    @endif
@endsection
