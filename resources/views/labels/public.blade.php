@extends('layouts.guest')

@section('title', $asset->product->name)

@section('content')
    {{-- Opened from a device's QR label: no login. --}}
    <div class="small muted">{{ $company?->brand ?: $company?->name }}</div>
    <h2 style="margin:4px 0">{{ $asset->product->name }}</h2>
    <div class="small"><span class="mono b">{{ $asset->inventory_number }}</span>@if ($asset->branch) · {{ $asset->branch->name }}@endif</div>
    @if ($company?->phone)<p class="small">{{ __('Support') }}: <a href="tel:{{ preg_replace('/[^+\d]/', '', $company->phone) }}">{{ $company->phone }}</a></p>@endif

    @if ($usable)
        <form method="POST" action="{{ route('device.public.store', $asset->label_token) }}" style="margin-top:14px">
            @csrf
            <div class="fld">
                <label>{{ __('What do you need?') }}</label>
                <label class="opt"><input type="radio" name="type" value="device" @checked(old('type', 'device') === 'device')> {{ __('Report a problem') }}</label>
                <label class="opt"><input type="radio" name="type" value="consumables" @checked(old('type') === 'consumables')> {{ __('Order consumables') }}</label>
                @error('type')<span class="err-text">{{ $message }}</span>@enderror
            </div>
            @include('partials.field', ['name' => 'contact_name', 'label' => __('Your name'), 'autocomplete' => 'name'])
            @include('partials.field', ['name' => 'contact_phone', 'label' => __('Phone'), 'type' => 'tel', 'autocomplete' => 'tel'])
            <div class="fld">
                <label for="description">{{ __('Message') }}</label>
                <textarea id="description" name="description" rows="3" maxlength="2000" placeholder="{{ __('What happened, or what is needed') }}">{{ old('description') }}</textarea>
                @error('description')<span class="err-text">{{ $message }}</span>@enderror
            </div>
            <button type="submit" class="btn p" style="width:100%">{{ __('Send') }}</button>
        </form>
    @else
        <p class="muted">{{ __('This device is not in use at a branch now, so requests cannot be sent from it.') }}</p>
    @endif
@endsection
