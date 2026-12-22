@extends('layouts.guest')

@section('title', __('Register'))

@section('content')
    <h1>{{ __('Register') }}</h1>
    <div class="sub">{{ __('Create a Ventory account for your company') }}</div>

    <form method="POST" action="{{ route('register') }}">
        @csrf

        <div class="fld">
            <label for="company_type">{{ __('Company type') }}</label>
            <select id="company_type" name="company_type" required>
                @foreach (['retail' => __('Client'), 'supplier' => __('Seller'), 'both' => __('Client and seller')] as $key => $label)
                    <option value="{{ $key }}" @selected(old('company_type', request('type') === 'supplier' ? 'supplier' : 'retail') === $key)>{{ $label }}</option>
                @endforeach
            </select>
            <span class="hint">{{ __('Client: buys equipment, consumables and service') }}. {{ __('Seller: sells, repairs and maintains equipment') }}.</span>
            @error('company_type')
                <span class="err-text">{{ $message }}</span>
            @enderror
        </div>

        @include('partials.field', ['name' => 'name', 'label' => __('Your name'), 'autocomplete' => 'name', 'autofocus' => true])
        @include('partials.field', ['name' => 'email', 'label' => __('Email Address'), 'type' => 'email', 'autocomplete' => 'email'])
        <div class="row2">
            @include('partials.field', ['name' => 'password', 'label' => __('Password'), 'type' => 'password', 'autocomplete' => 'new-password'])
            @include('partials.field', ['name' => 'password_confirmation', 'label' => __('Confirm Password'), 'type' => 'password', 'autocomplete' => 'new-password'])
        </div>

        <button type="submit" class="btn p">{{ __('Register') }}</button>
    </form>

    <div class="foot">{{ __('Already have an account?') }} <a href="{{ route('login') }}">{{ __('Login') }}</a></div>
@endsection
