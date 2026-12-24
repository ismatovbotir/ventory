@extends('layouts.app')

@section('title', __('New request'))

@section('content')
    <div class="ph">
        <div>
            <h1>{{ __('New request') }}</h1>
            <div class="sub">{{ __('Send a device to a supplier') }}</div>
        </div>
        <div class="acts"><a class="btn" href="{{ route('service.index') }}"><x-icon name="arrow-left" size="15" /> {{ __('Back') }}</a></div>
    </div>

    @if ($links->isEmpty())
        <div class="card empty">{{ __('Connect a supplier first.') }} <a href="{{ route('centers.index') }}">{{ __('Suppliers') }} →</a></div>
    @else
        <form method="POST" action="{{ route('service.store') }}" class="card">
            @csrf
            <div class="fields">
            @include('partials.field', ['name' => 'serial', 'label' => __('Serial number'), 'value' => old('serial', $serial), 'autofocus' => true])
            <div class="fld">
                <label for="service_link_id">{{ __('Supplier') }}</label>
                <select id="service_link_id" name="service_link_id">
                    @foreach ($links as $link)
                        <option value="{{ $link->id }}" @selected(old('service_link_id') === $link->id)>{{ $link->centerName() }}{{ $link->isOutside() ? ' ('.__('Outside Ventory').')' : '' }}</option>
                    @endforeach
                </select>
            </div>
            </div>
            <div class="fld">
                <label for="fault">{{ __('Fault') }}</label>
                <textarea id="fault" name="fault" rows="4" required maxlength="2000" placeholder="{{ __('What is wrong, when it started, what was tried') }}">{{ old('fault') }}</textarea>
                @error('fault')<span class="err-text">{{ $message }}</span>@enderror
            </div>
            <label class="chk"><input type="checkbox" name="is_warranty" value="1" @checked(old('is_warranty'))> {{ __('Warranty repair') }}</label>
            <label class="chk"><input type="checkbox" name="send" value="1" @checked(old('send', true))> {{ __('The device leaves now (mark as sent)') }}</label>
            <button type="submit" class="btn p" style="margin-top:8px">{{ __('Create request') }}</button>
        </form>
    @endif
@endsection
