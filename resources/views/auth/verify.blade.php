@extends('layouts.guest')

@section('title', __('Verify Your Email Address'))

@section('content')
    <h1>{{ __('Verify Your Email Address') }}</h1>

    @if (session('resent'))
        <div class="flash">{{ __('A fresh verification link has been sent to your email address.') }}</div>
    @endif

    <p class="sub">{{ __('Before proceeding, please check your email for a verification link.') }}</p>

    <form method="POST" action="{{ route('verification.resend') }}">
        @csrf
        <p class="small muted">{{ __('If you did not receive the email') }}:</p>
        <button type="submit" class="btn p">{{ __('Send the link again') }}</button>
    </form>
@endsection
