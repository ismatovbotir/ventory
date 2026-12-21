@extends('layouts.guest')

@section('title', __('Reset Password'))

@section('content')
    <h1>{{ __('Reset Password') }}</h1>
    <div class="sub">{{ __('We will email you a link to set a new password.') }}</div>

    <form method="POST" action="{{ route('password.email') }}">
        @csrf

        @include('partials.field', ['name' => 'email', 'label' => __('Email Address'), 'type' => 'email', 'autocomplete' => 'email', 'autofocus' => true])

        <button type="submit" class="btn p">{{ __('Send Password Reset Link') }}</button>
    </form>

    <div class="foot"><a href="{{ route('login') }}">{{ __('Back to login') }}</a></div>
@endsection
