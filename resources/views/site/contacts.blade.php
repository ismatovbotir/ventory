@extends('layouts.site')

@section('title', __('Contacts'))

{{-- Contacts: the details the super admin set (App\Support\SiteSettings) and a message form. Param: $contacts. --}}
@php($telegram = \App\Support\SiteSettings::telegramUrl())
@section('content')
    <div class="ph">
        <div>
            <h1>{{ __('Contacts') }}</h1>
            <div class="sub">{{ __('A question about Ventory, a demonstration or help with getting started: write or call us.') }}</div>
        </div>
    </div>

    <div class="grid g2 site-contacts">
        <div class="card">
            <h3>{{ __('Contact details') }}</h3>
            @if (! array_filter($contacts))
                <p class="muted">{{ __('Leave a message in the form: we will call you back.') }}</p>
            @else
                <dl class="contact-list">
                    @if ($contacts['phone'])<dt><x-icon name="desk-phone" size="18" /> {{ __('Phone') }}</dt><dd><a href="tel:{{ preg_replace('/[^\d+]/', '', $contacts['phone']) }}">{{ $contacts['phone'] }}</a></dd>@endif
                    @if ($contacts['email'])<dt><x-icon name="mail" size="18" /> {{ __('Email') }}</dt><dd><a href="mailto:{{ $contacts['email'] }}">{{ $contacts['email'] }}</a></dd>@endif
                    @if ($telegram)<dt><x-icon name="send" size="18" /> Telegram</dt><dd><a href="{{ $telegram }}" rel="noopener">{{ $contacts['telegram'] }}</a></dd>@endif
                    @if ($contacts['address'])<dt><x-icon name="map-pin" size="18" /> {{ __('Address') }}</dt><dd>{{ $contacts['address'] }}</dd>@endif
                    @if ($contacts['hours'])<dt><x-icon name="clock" size="18" /> {{ __('Working hours') }}</dt><dd>{{ $contacts['hours'] }}</dd>@endif
                </dl>
            @endif
        </div>

        <form method="POST" action="{{ route('site.contacts.send') }}" class="card">
            @csrf
            <h3>{{ __('Write to us') }}</h3>
            <div class="fields">
                @include('partials.field', ['name' => 'name', 'label' => __('Your name'), 'value' => old('name')])
                @include('partials.field', ['name' => 'phone', 'label' => __('Phone'), 'type' => 'tel', 'value' => old('phone')])
                @include('partials.field', ['name' => 'email', 'label' => __('Email'), 'type' => 'email', 'value' => old('email'), 'optional' => true])
            </div>
            <div class="fld">
                <label for="message">{{ __('Message') }}</label>
                <textarea id="message" name="message" rows="5" maxlength="2000" required @class(['is-invalid' => $errors->has('message')])>{{ old('message') }}</textarea>
                @error('message')<span class="err-text">{{ $message }}</span>@enderror
            </div>
            {{-- Not for people: a filled "website" marks an automatic sender. --}}
            <div class="visually-hidden" aria-hidden="true"><label>Website <input type="text" name="website" tabindex="-1" autocomplete="off"></label></div>
            <button class="btn p"><x-icon name="send" size="15" /> {{ __('Send message') }}</button>
        </form>
    </div>
@endsection
