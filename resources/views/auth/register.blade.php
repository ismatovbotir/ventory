@extends('layouts.guest')

@section('title', __('Register'))

@section('content')
    <h1>{{ __('Register') }}</h1>
    <div class="sub">{{ __('Create a Ventory account for your company') }}</div>

    <form method="POST" action="{{ route('register') }}">
        @csrf

        <div class="fld">
            <label for="company_type">{{ __('What does your company want to do in Ventory?') }}</label>
            <select id="company_type" name="company_type" required>
                @foreach (['retail' => __('Manage our equipment inventory'), 'supplier' => __('Sell and service equipment'), 'both' => __('Both')] as $key => $label)
                    <option value="{{ $key }}" @selected(old('company_type', request('type') === 'supplier' ? 'supplier' : 'retail') === $key)>{{ $label }}</option>
                @endforeach
            </select>
            <span class="hint">{{ __('Inventory: your devices, warehouses, branches, service and purchases. Selling: products, sales, tenders, repairs and maintenance for your clients.') }}</span>
            @error('company_type')
                <span class="err-text">{{ $message }}</span>
            @enderror
        </div>

        <div class="fld">
            <label for="locale">{{ __('Language') }}</label>
            {{-- Choosing one switches this page too; the account keeps it (any of the 5). --}}
            <select id="locale" name="locale" required data-signup-locale>
                @foreach (\App\Http\Middleware\SetLocale::NAMES as $code => $langName)
                    <option value="{{ $code }}" @selected(old('locale', app()->getLocale()) === $code)>{{ $langName }}</option>
                @endforeach
            </select>
            @error('locale')<span class="err-text">{{ $message }}</span>@enderror
        </div>

        @include('partials.field', ['name' => 'name', 'label' => __('Your name'), 'autocomplete' => 'name', 'autofocus' => true])
        @include('partials.field', ['name' => 'email', 'label' => __('Email Address'), 'type' => 'email', 'autocomplete' => 'email'])
        <div class="row2">
            @include('partials.field', ['name' => 'password', 'label' => __('Password'), 'type' => 'password', 'autocomplete' => 'new-password'])
            @include('partials.field', ['name' => 'password_confirmation', 'label' => __('Confirm Password'), 'type' => 'password', 'autocomplete' => 'new-password'])
        </div>

        <button type="submit" class="btn p">{{ __('Register') }}</button>
    </form>

    <script>
        // Choosing a language switches this page too. Name, email and company type are kept; passwords never are.
        (() => {
            const form = document.querySelector('[data-signup-locale]').form, keep = ['name', 'email', 'company_type'];
            try {
                const saved = JSON.parse(sessionStorage.getItem('signup') || 'null');
                sessionStorage.removeItem('signup');
                if (saved) keep.forEach(k => { if (saved[k]) form.elements[k].value = saved[k]; });
            } catch {}
            form.elements.locale.addEventListener('change', async e => {
                sessionStorage.setItem('signup', JSON.stringify(Object.fromEntries(keep.map(k => [k, form.elements[k].value]))));
                await fetch('{{ url('/locale') }}/' + e.target.value, { credentials: 'same-origin' });
                location.reload();
            });
        })();
    </script>

    <div class="foot">{{ __('Already have an account?') }} <a href="{{ route('login') }}">{{ __('Login') }}</a></div>
@endsection
