@extends('layouts.app')

@section('title', __('Service area and models'))

@php($canEdit = auth()->user()->can('service.partners'))

@section('content')
    <div class="ph">
        <div>
            <h1>{{ __('Service area and models') }}</h1>
            <div class="sub">{{ __('Where you work and what you repair. Chains find you by these.') }}</div>
        </div>
        @if ($canEdit)
            <div class="acts">
                <button type="button" class="btn" data-open-modal="profile-modal">{{ __('Hours and regions') }}</button>
                <button type="button" class="btn p" data-open-modal="coverage-modal"><x-icon name="plus" size="15" /> {{ __('Add equipment') }}</button>
            </div>
        @endif
    </div>

    <div class="card mb16 small">
        <b>{{ __('Working hours') }}:</b> {{ $profile->hours ?: '—' }} ·
        <b>{{ __('Regions you serve') }}:</b> {{ $regions->whereIn('id', $served)->map->label()->implode(', ') ?: '—' }}
    </div>

    <div>
        <div>
            <h3>{{ __('Equipment you repair') }}</h3>
            <p class="small muted">{{ __('Ventory checks each item and sets the support level: Authorized (official partner), Certified, Basic. Chains see only checked items, best first.') }}</p>
            <div class="tbl mb16">
                <table>
                    <thead><tr><th>{{ __('Equipment') }}</th><th>{{ __('Support level') }}</th><th></th></tr></thead>
                    <tbody>
                        @forelse ($items as $item)
                            <tr>
                                <td>{{ $item->label() }}@if ($item->note)<div class="small muted">{{ $item->note }}</div>@endif</td>
                                <td>@include('service.level', ['coverage' => $item])</td>
                                <td style="text-align:right">
                                    @if ($canEdit)<form method="POST" action="{{ route('coverage.destroy', $item) }}">@csrf @method('DELETE')<button type="submit" class="btn sm"><x-icon name="x" size="15" /></button></form>@endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="3" class="empty">{{ __('Nothing yet. Add the equipment you repair.') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    @if ($canEdit)
        <x-form-modal id="coverage-modal" :title="__('Add equipment')" :action="route('coverage.store')" :back="route('coverage.index')" :open="$errors->has('category_id') || $errors->has('brand_id')">
        <div class="row2">
            <div class="fld">
                <label for="category_id">{{ __('Category') }}</label>
                <select id="category_id" name="category_id" data-brand-category>
                    @foreach ($categories as $c)
                        <option value="{{ $c->id }}">{{ $c->label() }}</option>
                        @foreach ($c->children as $child)<option value="{{ $child->id }}">— {{ $child->label() }}</option>@endforeach
                    @endforeach
                </select>
                @error('category_id')<span class="err-text">{{ $message }}</span>@enderror
            </div>
            <div class="fld">
                <label for="brand_id">{{ __('Brand') }}</label>
                <select id="brand_id" name="brand_id" data-brand-filter>
                    @include('partials.brand-options', ['brands' => $brands, 'selected' => old('brand_id'), 'blank' => __('all brands')])
                </select>
            </div>
        </div>
        </x-form-modal>

        <x-form-modal id="profile-modal" :title="__('Hours and regions')" :action="route('coverage.profile')" :back="route('coverage.index')" :submit="__('Save')"
            :open="$errors->hasAny(['hours', 'description', 'regions', 'regions.*'])">
            @method('PUT')
        @include('partials.field', ['name' => 'hours', 'label' => __('Working hours'), 'value' => old('hours', $profile->hours), 'optional' => true, 'hint' => __('e.g. Mon–Sat 9:00–18:00')])
        <div class="fld">
            <label for="description">{{ __('About the supplier') }}</label>
            <textarea id="description" name="description" rows="3" maxlength="2000">{{ old('description', $profile->description) }}</textarea>
        </div>
        <div class="fld">
            <label>{{ __('Regions you serve') }}</label>
            <div class="grid g2">
                @foreach ($regions as $r)
                    <label class="chk"><input type="checkbox" name="regions[]" value="{{ $r->id }}" @checked(in_array($r->id, $served))> {{ $r->label() }}</label>
                @endforeach
            </div>
        </div>
        </x-form-modal>
    @endif
@endsection
