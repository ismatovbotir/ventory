@extends('layouts.guest')

@section('title', __('Reset Password'))

@section('content')
    <h1>{{ __('Reset Password') }}</h1>
    <div class="sub">{{ __('Choose a new password for your account.') }}</div>

    <form method="POST" action="{{ route('password.update') }}">
        @csrf
        <input type="hidden" name="token" value="{{ $token }}">

        @include('partials.field', ['name' => 'email', 'label' => __('Email Address'), 'type' => 'email', 'value' => $email ?? old('email'), 'autocomplete' => 'email', 'autofocus' => true])
        @include('partials.field', ['name' => 'password', 'label' => __('Password'), 'type' => 'password', 'autocomplete' => 'new-password'])
        @include('partials.field', ['name' => 'password_confirmation', 'label' => __('Confirm Password'), 'type' => 'password', 'autocomplete' => 'new-password'])

        <button type="submit" class="btn p">{{ __('Reset Password') }}</button>
    </form>
@endsection
