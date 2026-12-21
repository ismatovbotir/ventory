{{-- Areas of a branch and the spots inside them (on the location's page). Params: $branch, $employees, $canEdit. --}}
@php
    $errArea = $errors->getBag('area');
    $errSpot = $errors->getBag('spot');
@endphp
<p class="small muted" style="margin:0 0 12px">{{ __('An area has its own size and responsible person: finance, management, security. A spot is an exact place inside it: a lane, room or desk.') }}</p>
@if ($errArea->any())<div class="flash err">{{ $errArea->first() }}</div>@endif
@if ($errSpot->any())<div class="flash err">{{ $errSpot->first() }}</div>@endif

@foreach ($branch->areas as $area)
    <div class="card mb16" data-area>
        @if ($canEdit)
            <form method="POST" action="{{ route('areas.update', $area) }}" class="add-lines" style="margin:0;grid-template-columns:minmax(0,1fr) 110px minmax(0,1fr) auto auto">
                @csrf @method('PUT')
                <div class="fld"><label for="a-name-{{ $area->id }}">{{ __('Area') }}@if ($area->is_main) <span class="badge b-acc">{{ __('Main') }}</span>@endif</label><input id="a-name-{{ $area->id }}" name="name" value="{{ $area->name }}" required maxlength="100"></div>
                <div class="fld"><label for="a-size-{{ $area->id }}">{{ __('Area, m²') }}</label><input id="a-size-{{ $area->id }}" type="number" step="any" min="0" name="size" value="{{ $area->size !== null ? (float) $area->size : '' }}"></div>
                <div class="fld"><label for="a-emp-{{ $area->id }}">{{ __('Responsible person') }}</label>
                    <select id="a-emp-{{ $area->id }}" name="employee_id">@include('partials.employee-options', ['selected' => $area->employee_id])</select></div>
                <button type="submit" class="btn sm">{{ __('Save') }}</button>
                @unless ($area->is_main)<button type="submit" class="btn sm" form="a-del-{{ $area->id }}">{{ __('Delete') }}</button>@endunless
            </form>
            @unless ($area->is_main)<form id="a-del-{{ $area->id }}" method="POST" action="{{ route('areas.destroy', $area) }}">@csrf @method('DELETE')</form>@endunless
        @else
            <b>{{ $area->name }}</b> <span class="small muted">@if ($area->size !== null){{ (float) $area->size }} {{ __('m²') }} · @endif{{ $area->responsible?->label() ?? '—' }}</span>
        @endif
        <div class="spots" style="margin-top:10px">
            <span class="small muted"><a href="{{ route('locations.codes', [$branch, 'place' => 'a:'.$area->id]) }}" title="{{ __('QR code') }}" aria-label="{{ __('QR code') }}: {{ $area->name }}" style="color:inherit;text-decoration:none">▦</a> {{ __('Spots') }}:</span>
            @forelse ($area->spots as $spot)
                <span class="badge b-gry"><a href="{{ route('locations.codes', [$branch, 'place' => 's:'.$spot->id]) }}" title="{{ __('QR code') }}" aria-label="{{ __('QR code') }}: {{ $spot->name }}" style="color:inherit;text-decoration:none">▦</a> {{ $spot->name }}
                    @if ($canEdit)<form method="POST" action="{{ route('spots.destroy', $spot) }}" style="display:inline">@csrf @method('DELETE')<button type="submit" class="x" title="{{ __('Delete') }}" aria-label="{{ __('Delete') }}: {{ $spot->name }}">×</button></form>@endif
                </span>
            @empty
                <span class="muted small">{{ __('No spots yet.') }}</span>
            @endforelse
            @if ($canEdit)
                <form method="POST" action="{{ route('spots.store', $branch) }}" style="display:inline-flex;gap:6px">
                    @csrf
                    <input type="hidden" name="area_id" value="{{ $area->id }}">
                    <input name="name" placeholder="{{ __('e.g. Lane 3') }}" aria-label="{{ __('New spot') }}" required maxlength="100" style="width:130px">
                    <button type="submit" class="btn sm">{{ __('Add') }}</button>
                </form>
            @endif
        </div>
    </div>
@endforeach

@if ($canEdit)
    <form method="POST" action="{{ route('areas.store', $branch) }}" class="card add-lines" style="margin:0;grid-template-columns:minmax(0,1fr) 110px minmax(0,1fr) auto">
        @csrf
        <div class="fld"><label for="a-name-new">{{ __('New area') }}</label><input id="a-name-new" name="name" required maxlength="100" placeholder="{{ __('e.g. Finance') }}"></div>
        <div class="fld"><label for="a-size-new">{{ __('Area, m²') }}</label><input id="a-size-new" type="number" step="any" min="0" name="size"></div>
        <div class="fld"><label for="a-emp-new">{{ __('Responsible person') }}</label><select id="a-emp-new" name="employee_id">@include('partials.employee-options', ['selected' => null])</select></div>
        <button type="submit" class="btn p">＋ {{ __('Add area') }}</button>
    </form>
@endif
