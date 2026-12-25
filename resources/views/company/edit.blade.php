@extends('layouts.app')

@section('title', __('Company profile'))

@section('content')
    <div class="ph">
        <div>
            <h1>{{ __('Company profile') }}</h1>
            <div class="sub">{{ $holding->typeLabel() }} · @include('partials.status-badge', ['status' => $holding->status])</div>
        </div>
    </div>

    @if ($holding->status === 'draft')
        <div class="card mb16">
            {{ __('Fill in your company details and send them for review. The panel opens after the Ventory team approves your company.') }}
            @if ($canEdit)
                <a href="{{ route('help.index') }}">{{ __('Read the instructions') }} →</a>
            @endif
        </div>
    @elseif ($holding->status === 'pending')
        <div class="card mb16">{{ __('Your company is waiting for approval. You can still correct the details below.') }}</div>
    @elseif ($holding->status === 'rejected')
        <div class="flash err">{{ __('Your company was not approved. Please check the details and send them again.') }}</div>
    @endif

    <form method="POST" action="{{ route('company.update') }}" class="card" enctype="multipart/form-data">
        @csrf
        @method('PUT')

        <fieldset class="fields" @disabled(! $canEdit)>
            {{-- Logo: a preview on the left, the buttons beside it; the chosen file is shown before saving (app.js, [data-image-pick]). --}}
            <div class="fld wide logo-pick" data-image-pick>
                <div class="logo-box" data-image-box>
                    <img data-image-preview src="{{ $company->logo ? \App\Support\Logo::url($company->logo) : '' }}" alt="" @unless ($company->logo) hidden @endunless>
                    <span class="logo-empty" data-image-empty @if ($company->logo) hidden @endif><x-icon name="building" size="28" /></span>
                </div>
                <div class="logo-side">
                    <div class="b">{{ __('Logo') }} <span class="muted" style="font-weight:400">({{ __('optional') }})</span></div>
                    <span class="hint">{{ __('PNG or JPG. It is made small and shown on your sale documents, offers and in the companies list.') }}</span>
                    <div class="logo-acts">
                        <label class="btn sm" for="logo"><x-icon name="upload" size="15" /> <span data-image-label data-new="{{ __('Upload a logo') }}" data-change="{{ __('Change the logo') }}">{{ $company->logo ? __('Change the logo') : __('Upload a logo') }}</span></label>
                        <button type="button" class="btn sm" data-image-remove @unless ($company->logo) hidden @endunless><x-icon name="x" size="15" /> {{ __('Remove') }}</button>
                        <span class="small muted" data-image-name></span>
                    </div>
                    <input id="logo" class="visually-hidden" type="file" name="logo" accept="image/png,image/jpeg,image/webp" data-image-input>
                    <input type="checkbox" name="remove_logo" value="1" hidden data-image-flag>
                    @error('logo')<span class="err-text">{{ $message }}</span>@enderror
                </div>
            </div>
            @include('partials.field', ['name' => 'name', 'label' => __('Company name'), 'value' => old('name', $company->name)])
            <div class="row2">
                @include('partials.field', ['name' => 'tax_id', 'label' => __('INN (STIR)'), 'value' => old('tax_id', $company->tax_id), 'hint' => __('9 digits, or a 14-digit PINFL')])
                @include('partials.field', ['name' => 'brand', 'label' => __('Brand'), 'value' => old('brand', $company->brand), 'optional' => true])
            </div>
            <div class="row2">
                @include('partials.field', ['name' => 'phone', 'label' => __('Contact phone'), 'type' => 'tel', 'value' => old('phone', $company->phone), 'autocomplete' => 'tel'])
                @include('partials.field', ['name' => 'email', 'label' => __('Contact email'), 'type' => 'email', 'value' => old('email', $company->email), 'optional' => true])
            </div>
            @include('partials.place-fields', ['value' => $company])
            @include('partials.field', ['name' => 'map_url', 'label' => __('Yandex Maps link'), 'type' => 'url', 'value' => old('map_url', $company->map_url), 'optional' => true, 'hint' => __('In Yandex Maps, find the place and press Share, then paste the link.')])
            <div class="fld wide">
                <input type="hidden" name="hidden" value="0">
                <label class="chk"><input type="checkbox" name="hidden" value="1" @checked(old('hidden', $holding->hidden))> {{ __('Hide my company from other companies') }}</label>
                <span class="hint">{{ __('Off: other companies on Ventory find your name, type, region and contacts in Companies. They never see your devices or stock. On: only companies you already work with know you are here.') }}</span>
                <span class="hint">{{ __('A company approved to sell is also shown on the public site: name, logo, region, rating and Marketplace items, never a phone or an email. Hiding the company takes it off there too.') }}</span>
            </div>
            @if ($holding->isActive() && $holding->hasType('retail'))
                <div class="fld wide">
                    <input type="hidden" name="handover_badge" value="0">
                    <label class="chk"><input type="checkbox" name="handover_badge" value="1" @checked(old('handover_badge', $holding->handover_badge))> {{ __('Confirm handovers with a badge') }}</label>
                    <span class="hint">{{ __('On: the person scans their badge, and only then the devices move. Off: choose the person from the list, and the devices move as soon as you save.') }}</span>
                </div>
            @endif
        </fieldset>

        @if ($canEdit)
            <button type="submit" class="btn p">
                {{ in_array($holding->status, ['draft', 'rejected'], true) ? __('Send for review') : __('Save') }}
            </button>
        @else
            <div class="muted">{{ __('Only the company owner can change these details.') }}</div>
        @endif
    </form>

    @if ($holding->isActive())
        @include('company.capabilities')
        @include('company.telegram')
    @endif
@endsection
