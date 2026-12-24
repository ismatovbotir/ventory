@extends('layouts.app')

@section('title', __('Users and roles'))

@php($me = auth()->user())

@section('content')
    <div class="ph">
        <div>
            <h1>{{ __('Users and roles') }}</h1>
            <div class="sub">{{ __('Your team in :company', ['company' => $me->holding->name]) }}</div>
        </div>
        <div class="acts"><button type="button" class="btn p" data-open-modal="member-modal"><x-icon name="plus" size="15" /> {{ __('Add team member') }}</button></div>
    </div>

    <div>
        <div class="tbl">
            <table>
                <thead>
                    <tr>
                        <th>{{ __('Name') }}</th>
                        <th>{{ __('Role') }}</th>
                        <th style="text-align:right"></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($users as $member)
                        <tr @if ($member->isDeactivated()) class="muted" @endif>
                            <td class="b">
                                {{ $member->name }}
                                <div class="small muted">{{ $member->email }}@if ($member->phone) · {{ $member->phone }}@endif</div>
                            </td>
                            <td>
                                <span class="badge {{ $member->isOwner() ? 'b-acc' : 'b-gry' }}">{{ $member->role?->label() }}</span>
                                @if ($member->isDeactivated())<span class="badge b-red">{{ __('Deactivated') }}</span>@endif
                                @if ($member->branches->isNotEmpty())
                                    <div class="small muted">{{ $member->branches->pluck('name')->implode(', ') }}</div>
                                @endif
                                @if ($member->regions->isNotEmpty())
                                    <div class="small muted">{{ $member->regions->map->label()->implode(', ') }}</div>
                                @endif
                            </td>
                            <td style="text-align:right">
                                @unless ($member->isOwner() || $member->is($me))
                                    @if ($member->isDeactivated())
                                        <form method="POST" action="{{ route('users.activate', $member) }}">@csrf<button type="submit" class="btn sm">{{ __('Activate') }}</button></form>
                                    @else
                                        <a class="btn sm" href="{{ route('users.index', ['edit' => $member->id]) }}">{{ __('Change') }}</a>
                                    @endif
                                @endunless
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

    </div>

    <x-form-modal id="member-modal" class="team-form" :title="__('Add team member')" :action="route('users.store')" :back="route('users.index')" :open="! $editing && $errors->any()">
        @if ($employees->isNotEmpty())
            <div class="fld">
                <label for="employee_id">{{ __('Employee') }}</label>
                <select id="employee_id" name="employee_id" onchange="if (this.value) document.getElementById('name').value = this.selectedOptions[0].dataset.name">
                    <option value="">{{ __('New person') }}</option>
                    @foreach ($employees as $e)<option value="{{ $e->id }}" data-name="{{ $e->name }}" @selected(old('employee_id') === $e->id)>{{ $e->label() }}</option>@endforeach
                </select>
                <span class="hint">{{ __('Choose someone from Employees to give them a login.') }}</span>
                @error('employee_id')<span class="err-text">{{ $message }}</span>@enderror
            </div>
        @endif
        @include('partials.field', ['name' => 'name', 'label' => __('Name'), 'autocomplete' => 'off'])
        @include('partials.field', ['name' => 'email', 'label' => __('Email Address'), 'type' => 'email', 'autocomplete' => 'off'])
        @include('partials.field', ['name' => 'phone', 'label' => __('Phone'), 'type' => 'tel', 'optional' => true])
        @include('team.role-fields', ['selected' => old('role', 'viewer'), 'checked' => old('branches', []), 'checkedRegions' => old('regions', []), 'locale' => old('locale'), 'prefix' => 'new'])
        <div class="row2">
            @include('partials.field', ['name' => 'password', 'label' => __('Password'), 'type' => 'password', 'autocomplete' => 'new-password'])
            @include('partials.field', ['name' => 'password_confirmation', 'label' => __('Confirm Password'), 'type' => 'password', 'autocomplete' => 'new-password'])
        </div>
    </x-form-modal>

    @if ($editing)
        <x-form-modal id="member-edit" class="team-form" :title="__('Change') . ': ' . $editing->name" :editing="true" :action="route('users.update', $editing)"
            :back="route('users.index')" :delete="route('users.deactivate', $editing)" :deleteLabel="__('Deactivate')">
            @include('team.role-fields', ['selected' => old('role', $editing->role?->key), 'checked' => old('branches', $editing->branches->pluck('id')->all()), 'checkedRegions' => old('regions', $editing->regions->pluck('id')->all()), 'locale' => old('locale', $editing->locale), 'prefix' => 'edit-'.$editing->id])
        </x-form-modal>
    @endif
@endsection
