@extends('layouts.app')

@section('title', __('Test tools'))

@php($canManage = auth()->user()->can('maintenance.manage'))

@section('content')
    <div class="ph">
        <div>
            <h1>{{ __('Test tools') }}</h1>
            <div class="sub">{{ __('Your instruments for tests. One that needs calibration can be used only while its certificate is valid.') }}</div>
        </div>
        @if ($canManage)<div class="acts"><button type="button" class="btn p" data-open-modal="tool-modal">＋ {{ __('Add instrument') }}</button></div>@endif
    </div>

    <div>
        <div class="tbl">
            <table>
                <thead><tr><th>{{ __('Tool') }}</th><th>{{ __('Serial number') }}</th><th>{{ __('Certificate') }}</th><th>{{ __('Valid until') }}</th><th>{{ __('Status') }}</th><th></th></tr></thead>
                <tbody>
                    @forelse ($units as $unit)
                        <tr>
                            <td>{{ $unit->tool->label() }}</td>
                            <td class="mono">{{ $unit->serial }}</td>
                            <td>@if ($unit->certificateUrl())<a href="{{ $unit->certificateUrl() }}" target="_blank">{{ $unit->certificate_number ?? __('File') }}</a>@else{{ $unit->certificate_number ?? '—' }}@endif</td>
                            <td>{{ $unit->valid_until?->format('d.m.Y') ?? '—' }}</td>
                            <td>
                                @if (! $unit->isApproved())<span class="badge b-red">{{ __('Expired') }}</span>
                                @elseif ($unit->valid_until && $unit->valid_until->lte(today()->addDays(30)))<span class="badge b-amb">{{ __('Expires soon') }}</span>
                                @else<span class="badge b-grn">{{ __('Approved') }}</span>
                                @endif
                            </td>
                            <td style="text-align:right">
                                @if ($canManage)
                                    <form method="POST" action="{{ route('tools.destroy', $unit) }}">@csrf @method('DELETE')<button type="submit" class="btn sm">{{ __('Delete') }}</button></form>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="empty">{{ __('No instruments yet.') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

    </div>

    @if ($canManage)
        <x-form-modal id="tool-modal" :title="__('Add instrument')" :action="route('tools.store')" :back="route('tools.index')" enctype="multipart/form-data">
        <div class="fld">
            <label for="test_tool_id">{{ __('Tool') }}</label>
            <select id="test_tool_id" name="test_tool_id" required>
                @foreach ($tools as $tool)
                    <option value="{{ $tool->id }}" @selected((string) old('test_tool_id') === (string) $tool->id)>
                        {{ $tool->label() }}{{ $tool->needsCertificate() ? ' · '.__('calibration every :n months', ['n' => $tool->calibration_months]) : '' }}
                    </option>
                @endforeach
            </select>
        </div>
        @include('partials.field', ['name' => 'serial', 'label' => __('Serial number')])
        @include('partials.field', ['name' => 'certificate_number', 'label' => __('Certificate number'), 'optional' => true])
        @include('partials.field', ['name' => 'valid_until', 'label' => __('Valid until'), 'type' => 'date', 'optional' => true])
        <div class="fld">
            <label for="certificate">{{ __('Certificate file') }}</label>
            <input id="certificate" type="file" name="certificate" accept="application/pdf,image/jpeg,image/png,image/webp">
            @error('certificate')<span class="err-text">{{ $message }}</span>@enderror
        </div>
        </x-form-modal>
    @endif
@endsection
