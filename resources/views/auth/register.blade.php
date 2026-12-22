@extends('layouts.guest')

@section('title', __('Register'))

@section('content')
    <h1>{{ __('Register') }}</h1>
    <div class="sub">{{ __('Create a Ventory account for your company') }}</div>

    <form method="POST" action="{{ route('register') }}">
        @csrf

        <div class="fld">
            <label>{{ __('Company type') }}</label>
            <span class="hint">{{ __('Tick everything your company does. A supplier repairs, maintains and sells equipment.') }}</span>
            @foreach (config('ventory.company_types') as $key => $label)
                <label class="opt">
                    <input type="checkbox" name="types[]" value="{{ $key }}" @checked(in_array($key, old('types', request('type') === 'supplier' ? ['supplier'] : ['retail']), true))>
                    <span><span class="b">{{ __($label) }}</span></span>
                </label>
            @endforeach
            @error('types')
                <span class="err-text">{{ $message }}</span>
            @enderror
            @error('types.*')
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
