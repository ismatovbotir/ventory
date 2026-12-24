{{-- Areas of a branch and the spots inside them (on the location's page). Names open their devices.
     Params: $branch, $employees, $canEdit, $devices (link builder), $perArea, $perSpot, $editingArea, $editingSpot. --}}
@php
    $errArea = $errors->getBag('area');
    $errSpot = $errors->getBag('spot');
    $was = fn ($key, $value) => $errArea->any() ? old($key) : $value;
@endphp
<div class="between mb8">
    <h3>{{ __('Areas and spots') }}</h3>
    <div style="display:flex;gap:8px;flex-wrap:wrap">
        <a class="btn sm" href="{{ route('locations.codes', $branch) }}"><x-icon name="qr-code" size="15" /> {{ __('Print QR codes') }}</a>
        @if ($canEdit)<button type="button" class="btn sm" data-open-modal="area-modal"><x-icon name="plus" size="15" /> {{ __('Add area') }}</button>@endif
    </div>
</div>
@if ($errSpot->any() && ! $editingSpot)<div class="flash err">{{ $errSpot->first() }}</div>@endif

<div class="tbl mb16">
    <table>
        <thead><tr><th>{{ __('Area or spot') }}</th><th>{{ __('Responsible person') }}</th><th class="num">{{ __('Area, m²') }}</th><th class="num">{{ __('Devices') }}</th><th></th></tr></thead>
        <tbody>
            @foreach ($branch->areas as $area)
                <tr class="area">
                    <td><a class="b" href="{{ $devices(['area' => $area->id]) }}">{{ $area->name }}</a>@if ($area->is_main) <span class="badge b-acc">{{ __('Main') }}</span>@endif</td>
                    <td>@if ($area->responsible)<a href="{{ route('stock.index', ['employee' => $area->employee_id]) }}">{{ $area->responsible->label() }}</a>@else — @endif</td>
                    <td class="num">{{ $area->size !== null ? (float) $area->size : '—' }}</td>
                    <td class="num b">{{ $perArea[$area->id] ?? 0 }}</td>
                    <td class="row-acts">
                        <a class="btn sm" href="{{ route('locations.codes', [$branch, 'place' => 'a:'.$area->id]) }}" title="{{ __('QR code') }}" aria-label="{{ __('QR code') }}: {{ $area->name }}">▦</a>
                        @if ($canEdit)<a class="btn sm" href="{{ route('locations.show', [$branch, 'area' => $area->id]) }}">{{ __('Edit') }}</a>@endif
                    </td>
                </tr>
                @foreach ($area->spots as $spot)
                    @php($n = $perSpot[$spot->id] ?? 0)
                    <tr class="spot">
                        <td colspan="3"><a href="{{ $devices(['area' => $area->id, 'spot' => $spot->id]) }}">{{ $spot->name }}</a></td>
                        <td class="num">{{ $n }}</td>
                        <td class="row-acts">
                            <a class="btn sm" href="{{ route('locations.codes', [$branch, 'place' => 's:'.$spot->id]) }}" title="{{ __('QR code') }}" aria-label="{{ __('QR code') }}: {{ $spot->name }}">▦</a>
                            @if ($canEdit)<a class="btn sm" href="{{ route('locations.show', [$branch, 'spot' => $spot->id]) }}" aria-label="{{ __('Rename') }}: {{ $spot->name }}">{{ __('Rename') }}</a>@endif
                            @if ($canEdit && ! $n)<form method="POST" action="{{ route('spots.destroy', $spot) }}">@csrf @method('DELETE')<button type="submit" class="btn sm" title="{{ __('Delete') }}" aria-label="{{ __('Delete') }}: {{ $spot->name }}">✕</button></form>@endif
                        </td>
                    </tr>
                @endforeach
                @if ($canEdit)
                    <tr class="spot">
                        <td colspan="5">
                            <form method="POST" action="{{ route('spots.store', $branch) }}" style="display:flex;gap:6px">
                                @csrf
                                <input type="hidden" name="area_id" value="{{ $area->id }}">
                                <input name="name" placeholder="{{ __('e.g. Lane 3') }}" aria-label="{{ __('New spot') }}: {{ $area->name }}" required maxlength="100" style="width:180px;padding:5px 9px">
                                <button type="submit" class="btn sm"><x-icon name="plus" size="15" /> {{ __('Add spot') }}</button>
                            </form>
                        </td>
                    </tr>
                @endif
            @endforeach
        </tbody>
    </table>
</div>

@if ($canEdit)
    <x-form-modal id="area-modal" :title="$editingArea ? __('Edit').': '.$editingArea->name : __('Add area')" :editing="(bool) $editingArea" :open="$editingArea || $errArea->any()"
        :action="$editingArea ? route('areas.update', $editingArea) : route('areas.store', $branch)" :back="route('locations.show', $branch)"
        :delete="$editingArea && ! $editingArea->is_main ? route('areas.destroy', $editingArea) : null">
        @if ($errArea->any())<div class="flash err">{{ $errArea->first() }}</div>@endif
        <p class="small muted" style="margin:0 0 12px">{{ __('An area has its own size and responsible person: finance, management, security. A spot is an exact place inside it: a lane, room or desk.') }}</p>
        @include('partials.field', ['name' => 'name', 'label' => __('Name'), 'value' => (string) $was('name', $editingArea?->name)])
        @include('partials.field', ['name' => 'size', 'label' => __('Area, m²'), 'type' => 'number', 'step' => 'any', 'optional' => true, 'value' => (string) $was('size', $editingArea?->size !== null ? (float) $editingArea->size : '')])
        <div class="fld">
            <label for="area-employee">{{ __('Responsible person') }}</label>
            <select id="area-employee" name="employee_id">@include('partials.employee-options', ['selected' => $was('employee_id', $editingArea?->employee_id)])</select>
        </div>
    </x-form-modal>
@endif

@if ($canEdit && $editingSpot)
    <x-form-modal id="spot-modal" :title="__('Rename').': '.$editingSpot->name" :editing="true" :action="route('spots.update', $editingSpot)" :back="route('locations.show', $branch)">
        @if ($errSpot->any())<div class="flash err">{{ $errSpot->first() }}</div>@endif
        @include('partials.field', ['name' => 'name', 'label' => __('Name'), 'autofocus' => true, 'value' => $errSpot->any() ? (string) old('name') : $editingSpot->name,
            'hint' => __('A printed QR code keeps working, but still shows the old name.')])
    </x-form-modal>
@endif
