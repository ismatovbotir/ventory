@extends('layouts.app')

@section('title', __('Locations'))

@php
    $form = $editing;
    $can = ['warehouse' => auth()->user()->can('warehouses.manage'), 'branch' => auth()->user()->can('branches.manage')];
    $canManage = in_array(true, $can, true);
    $formType = $form?->type ?? old('type', $adding ?? ($can['branch'] ? 'branch' : 'warehouse'));
    $central = $warehouses->firstWhere('is_central', true);
@endphp

@section('content')
    <div class="ph">
        <div>
            <h1>{{ __('Locations') }}</h1>
            <div class="sub">{{ __('Warehouses and branches; every branch is served by a warehouse') }}</div>
        </div>
        @if ($canManage)<div class="acts"><button type="button" class="btn p" data-open-modal="location-modal"><x-icon name="plus" size="15" /> {{ __('Add location') }}</button></div>@endif
    </div>

    <form method="GET" class="filters">
        <select name="type" onchange="this.form.submit()" aria-label="{{ __('Type') }}">
            <option value="">{{ __('All types') }}</option>
            @foreach (\App\Models\Location::TYPES as $t)<option value="{{ $t }}" @selected(($filters['type'] ?? null) === $t)>{{ __('location.'.$t) }}</option>@endforeach
        </select>
        <select name="warehouse" onchange="this.form.submit()" aria-label="{{ __('Served by warehouse') }}">
            <option value="">{{ __('Served by warehouse') }}: {{ __('any') }}</option>
            @foreach ($warehouses as $w)<option value="{{ $w->id }}" @selected(($filters['warehouse'] ?? null) === $w->id)>{{ $w->name }}</option>@endforeach
        </select>
    </form>

    <div class="tbl">
        <table>
            <thead><tr><th>{{ __('Name') }}</th><th>{{ __('Type') }}</th><th>{{ __('Region') }}</th><th>{{ __('Served by warehouse') }}</th><th>{{ __('Responsible person') }}</th><th>{{ __('Devices') }}</th><th></th></tr></thead>
            <tbody>
                @forelse ($locations as $l)
                    @php
                        $wh = $l->isWarehouse();
                        $rows = $stock[$l->id] ?? collect();
                    @endphp
                    <tr>
                        <td>
                            <a class="b" href="{{ route('locations.show', $l) }}">{{ $l->name }}</a>
                            @if ($l->is_central)<span class="badge b-acc">{{ __('Central') }}</span>@endif
                            <div class="small muted">{{ $l->address }}@if ($l->map_url) <a href="{{ $l->map_url }}" target="_blank" rel="noopener noreferrer">{{ __('Open on map') }} ↗</a>@endif</div>
                        </td>
                        <td><span class="badge {{ $wh ? 'b-blue' : 'b-gry' }}">{{ __('location.'.$l->type) }}</span></td>
                        <td>{{ $l->region->label() }}@if ($l->city)<div class="small muted">{{ $l->city->label() }}</div>@endif</td>
                        <td>
                            @if ($wh)
                                @if ($serves[$l->id] ?? 0)<a class="small" href="{{ route('locations.index', ['warehouse' => $l->id]) }}">{{ __('Serves branches: :count', ['count' => $serves[$l->id]]) }}</a>@else<span class="muted">—</span>@endif
                                @if ($l->branch)<div class="small muted">{{ __('At branch') }}: <x-place-link :location="$l->branch" /></div>@endif
                            @else
                                <x-place-link :location="$l->servingWarehouse" />
                            @endif
                        </td>
                        <td>{{ $l->responsible?->name ?? '—' }}@if ($l->area)<div class="small muted">{{ (float) $l->area }} {{ __('m²') }}</div>@endif</td>
                        <td><a class="b" href="{{ route('stock.index', ['place' => ($wh ? 'wh:' : 'br:').$l->id]) }}">{{ $rows->sum('total') }}</a>@if ($rows->isNotEmpty())<div class="small muted">{{ $rows->take(3)->map(fn ($r) => $r->product?->name.' '.$r->total)->implode(' · ') }}</div>@endif</td>
                        <td style="white-space:nowrap">
                            @unless ($wh)<a class="btn sm" href="{{ route('locations.show', $l) }}">{{ __('Areas and spots') }} ({{ $l->areas->count() }})</a>@endunless
                            @if ($can[$l->type])<a class="btn sm" href="{{ route('locations.index', ['edit' => $l->id]) }}">{{ __('Edit') }}</a>@endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="empty">{{ __('No locations yet.') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if ($form ? $can[$form->type] : $canManage)
        <x-form-modal id="location-modal" :title="$form ? __('Edit').': '.$form->name : __('Add location')" :editing="(bool) $form" :open="$form || $adding || $errors->any()"
            :action="$form ? route('locations.update', $form) : route('locations.store')" :back="$back"
            :delete="$form && ! $form->is_central ? route('locations.destroy', $form) : null">
            @unless ($form)
                <div class="fld">
                    <label for="type">{{ __('Type') }}</label>
                    <select id="type" name="type">
                        @foreach (\App\Models\Location::TYPES as $t)@if ($can[$t])<option value="{{ $t }}" @selected($formType === $t)>{{ __('location.'.$t) }}</option>@endif @endforeach
                    </select>
                    @error('type')<span class="err-text">{{ $message }}</span>@enderror
                </div>
            @endunless
            @include('partials.field', ['name' => 'name', 'label' => __('Name'), 'value' => old('name', $form?->name)])
            @include('partials.place-fields', ['value' => $form, 'defaultCountry' => $central?->region?->country_id])

            <fieldset data-for="branch" style="border:0;padding:0;margin:0" @if ($formType !== 'branch') hidden disabled @endif>
                <div class="fld">
                    <label for="warehouse_id">{{ __('Served by warehouse') }}</label>
                    <select id="warehouse_id" name="warehouse_id" required>
                        @foreach ($warehouses as $w)<option value="{{ $w->id }}" @selected(old('warehouse_id', $form?->warehouse_id ?? $central?->id) === $w->id)>{{ $w->name }}</option>@endforeach
                    </select>
                    <span class="hint">{{ __('Supplies the branch; its tickets go to this warehouse and its responsible person.') }}</span>
                    @error('warehouse_id')<span class="err-text">{{ $message }}</span>@enderror
                </div>
                <div class="fld">
                    <label for="employee_id">{{ __('Responsible person') }}</label>
                    <select id="employee_id" name="employee_id">
                        @include('partials.employee-options', ['selected' => old('employee_id', $formType === 'branch' && $form ? $branches->firstWhere('id', $form->id)?->mainArea?->employee_id : null)])
                    </select>
                    <span class="hint">{{ __('Responsible for the main area. Other areas are set in "Areas and spots".') }}</span>
                    @error('employee_id')<span class="err-text">{{ $message }}</span>@enderror
                </div>
            </fieldset>

            @include('partials.field', ['name' => 'map_url', 'label' => __('Yandex Maps link'), 'type' => 'url', 'value' => old('map_url', $form?->map_url), 'optional' => true, 'hint' => __('In Yandex Maps, find the place and press Share, then paste the link.')])

            <fieldset data-for="warehouse" style="border:0;padding:0;margin:0" @if ($formType !== 'warehouse') hidden disabled @endif>
                <div class="fld">
                    <label for="user_id">{{ __('Responsible person') }}</label>
                    <select id="user_id" name="user_id">
                        @foreach ($people as $person)<option value="{{ $person->id }}" @selected(old('user_id', $form?->user_id ?? $owner) === $person->id)>{{ $person->name }}</option>@endforeach
                    </select>
                    <span class="hint">{{ __('Needs a login: tickets of the served branches go to this person.') }}</span>
                    @error('user_id')<span class="err-text">{{ $message }}</span>@enderror
                </div>
                @include('partials.field', ['name' => 'area', 'label' => __('Area, m²'), 'type' => 'number', 'step' => 'any', 'value' => old('area', $form?->area !== null ? (float) $form->area : ''), 'optional' => true])
                <div class="fld">
                    <label for="branch_id">{{ __('At branch') }}</label>
                    <select id="branch_id" name="branch_id">
                        <option value="">—</option>
                        @foreach ($branches as $b)<option value="{{ $b->id }}" @selected(old('branch_id', $form?->branch_id) === $b->id)>{{ $b->name }}</option>@endforeach
                    </select>
                    <span class="hint">{{ __('Only if the warehouse is a store room inside a branch.') }}</span>
                </div>
            </fieldset>
        </x-form-modal>
        <script>
            // The type decides which fields are shown and sent.
            document.getElementById('type')?.addEventListener('change', e => document.querySelectorAll('#location-modal [data-for]')
                .forEach(f => { f.hidden = f.disabled = f.dataset.for !== e.target.value; }));
        </script>
    @endif
@endsection
