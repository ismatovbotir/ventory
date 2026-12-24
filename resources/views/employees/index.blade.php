@extends('layouts.app')

@section('title', __('Employees'))

@section('content')
    <div class="ph">
        <div>
            <h1>{{ __('Employees') }}</h1>
            <div class="sub">{{ __('Who is responsible for devices and areas. A login is not needed.') }}</div>
        </div>
        <div class="acts">
            <button type="submit" form="badges" class="btn" data-needs-pick disabled title="{{ __('Tick at least one employee') }}"><x-icon name="qr-code" size="15" /> {{ __('Print badges') }} <span data-picked></span></button>
            <button type="button" class="btn p" data-open-modal="employee-modal"><x-icon name="plus" size="15" /> {{ __('Add employee') }}</button>
        </div>
    </div>

    <form method="GET" class="filters">
        <input name="q" value="{{ $filters['q'] ?? '' }}" placeholder="{{ __('Name, position or phone') }}" aria-label="{{ __('Search') }}" style="width:260px">
        <select name="location" onchange="this.form.submit()" aria-label="{{ __('Works at') }}">
            <option value="">{{ __('All locations') }}</option>
            @include('stocktakes.locations', ['selected' => $filters['location'] ?? null])
        </select>
        <button type="submit" class="btn sm">{{ __('Search') }}</button>
        <span class="muted small">{{ __('Found') }}: {{ $employees->total() }}</span>
    </form>

    <form id="badges" method="GET" action="{{ route('employees.badges') }}"></form>
    <div class="tbl">
        <table>
            <thead><tr><th style="width:32px"><input type="checkbox" data-pick-all aria-label="{{ __('Select all') }}"></th><th>{{ __('Name') }}</th><th>{{ __('Works at') }}</th><th>{{ __('Responsible for') }}</th><th>{{ __('Login') }}</th><th></th></tr></thead>
            <tbody>
                @forelse ($employees as $e)
                    <tr @if ($e->isDeactivated()) class="muted" @endif>
                        <td>@unless ($e->isDeactivated())<input type="checkbox" name="employees[]" value="{{ $e->id }}" form="badges" aria-label="{{ $e->name }}">@endunless</td>
                        <td><b>{{ $e->name }}</b> @if ($e->isDeactivated())<span class="badge b-red">{{ __('Deactivated') }}</span>@endif
                            <div class="small muted">{{ collect([$e->position, $e->phone])->filter()->implode(' · ') }}</div></td>
                        <td>{{ $e->location?->name ?? '—' }}</td>
                        <td>
                            @if ($e->assets_count)<a href="{{ route('stock.index', ['employee' => $e->id]) }}">{{ __('Devices') }}: {{ $e->assets_count }}</a>
                                @can('handovers.manage') · <a class="small" href="{{ route('handovers.create', ['type' => $e->isDeactivated() ? 'assign' : 'return', 'from' => $e->id]) }}">{{ $e->isDeactivated() ? __('handover.assign') : __('handover.return') }}</a>@endcan
                            @endif
                            @foreach ($e->areas as $a)<div class="small muted">{{ $a->branch?->name }} · {{ $a->name }}</div>@endforeach
                            @if (! $e->assets_count && $e->areas->isEmpty())<span class="muted">—</span>@endif
                        </td>
                        <td>@if ($e->user)<span class="badge b-gry">{{ $e->user->role?->label() }}</span>@else<span class="muted">—</span>@endif</td>
                        <td style="text-align:right">
                            @if (! $e->isDeactivated())
                                <a class="btn sm" href="{{ route('employees.index', ['edit' => $e->id]) }}">{{ __('Edit') }}</a>
                            @elseif (! $e->user_id)
                                <form method="POST" action="{{ route('employees.activate', $e) }}">@csrf<button type="submit" class="btn sm">{{ __('Activate') }}</button></form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="empty">{{ __('No employees yet.') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    {{ $employees->links('partials.pagination') }}

    <x-form-modal id="employee-modal" :title="$editing ? __('Edit').': '.$editing->name : __('Add employee')" :editing="(bool) $editing"
        :action="$editing ? route('employees.update', $editing) : route('employees.store')" :back="route('employees.index')"
        :delete="$editing && ! $editing->user_id ? route('employees.deactivate', $editing) : null" :deleteLabel="__('Deactivate')">
        @if ($editing?->user_id)
            <p class="small muted" style="margin-top:0">{{ __('This person has a login: their name, phone and deactivation are on "Users and roles".') }}</p>
        @else
            @include('partials.field', ['name' => 'name', 'label' => __('Name'), 'value' => old('name', $editing?->name), 'autocomplete' => 'off'])
            @include('partials.field', ['name' => 'phone', 'label' => __('Phone'), 'type' => 'tel', 'value' => old('phone', $editing?->phone), 'optional' => true])
        @endif
        @include('partials.field', ['name' => 'position', 'label' => __('Position'), 'value' => old('position', $editing?->position), 'optional' => true, 'hint' => __('e.g. Cashier, guard, accountant')])
        <div class="fld">
            <label for="location_id">{{ __('Works at') }}</label>
            <select id="location_id" name="location_id">
                <option value="">—</option>
                @include('stocktakes.locations', ['selected' => old('location_id', $editing?->location_id)])
            </select>
        </div>
        @include('partials.field', ['name' => 'badge_code', 'label' => __('Badge code'), 'value' => old('badge_code', $editing?->badge_code), 'optional' => true, 'autocomplete' => 'off',
            'hint' => __('Made by the system. If your company already has badges with a barcode, scan it here.')])
        @if ($editing)
            <button type="submit" class="btn sm" form="renew-badge"><x-icon name="undo" size="15" /> {{ __('New badge code') }}</button> <span class="small muted">{{ __('For a lost badge: the old one stops working.') }}</span>
        @endif
    </x-form-modal>
    @if ($editing)<form id="renew-badge" method="POST" action="{{ route('employees.badge', $editing) }}">@csrf</form>@endif
    <script>
        // A scanner ends with Enter: in the badge field it must not send the form yet.
        document.getElementById('badge_code')?.addEventListener('keydown', e => { if (e.key === 'Enter') e.preventDefault(); });
    </script>
@endsection
