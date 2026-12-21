@extends('layouts.app')

@section('title', __('Service centers'))

@section('content')
    <div class="ph">
        <div>
            <h1>{{ __('Service centers') }}</h1>
            <div class="sub">{{ __('Check what each center repairs and set its support level. Chains see only checked items, best first.') }}</div>
        </div>
        <div class="acts">
            <a class="btn {{ $onlyWaiting ? '' : 'p' }}" href="{{ route('admin.centers.index') }}">{{ __('All') }}</a>
            <a class="btn {{ $onlyWaiting ? 'p' : '' }}" href="{{ route('admin.centers.index', ['waiting' => 1]) }}">{{ __('Waiting for check') }} ({{ $waiting }})</a>
        </div>
    </div>

    @forelse ($centers as $center)
        @php($company = $companies[$center->id] ?? null)
        <div class="card mb16">
            <div style="display:flex;justify-content:space-between;gap:12px;flex-wrap:wrap">
                <div>
                    <div class="b" style="font-size:16px">{{ $center->name }} <span class="badge {{ $center->status === 'active' ? 'b-grn' : 'b-amb' }}">{{ __('company.'.$center->status) }}</span></div>
                    <div class="small muted">
                        {{ $company?->phone }}@if ($company?->address) · {{ $company->address }}@endif
                        @if ($profiles[$center->id]->hours ?? null) · {{ $profiles[$center->id]->hours }}@endif
                    </div>
                    <div class="small">{{ __('Regions you serve') }}: {{ ($regions[$center->id] ?? collect())->map(fn ($r) => $r->{in_array(app()->getLocale(), ['uz', 'ru', 'en']) ? app()->getLocale() : 'ru'})->implode(', ') ?: '—' }}</div>
                </div>
            </div>
            <div class="tbl" style="margin-top:10px">
                <table>
                    <thead><tr><th>{{ __('Equipment') }}</th><th>{{ __('Support level') }}</th><th>{{ __('Checked') }}</th><th></th></tr></thead>
                    <tbody>
                        @forelse ($coverage[$center->id] ?? [] as $item)
                            <tr>
                                <td>{{ $item->label() }}</td>
                                <td>@include('service.level', ['coverage' => $item])</td>
                                <td class="muted small">{{ $item->checked_at?->format('d.m.Y') ?? '—' }}</td>
                                <td>
                                    <form method="POST" action="{{ route('admin.centers.level', $item) }}" style="display:flex;gap:6px;flex-wrap:wrap;justify-content:flex-end">
                                        @csrf @method('PUT')
                                        <select name="level" aria-label="{{ __('Support level') }}">
                                            @foreach (array_keys(\App\Models\ServiceCoverage::RANK) as $level)
                                                <option value="{{ $level }}" @selected($item->level === $level)>{{ __('support.'.$level) }}</option>
                                            @endforeach
                                        </select>
                                        <input name="note" value="{{ $item->note }}" placeholder="{{ __('Note, e.g. certificate №') }}" maxlength="1000">
                                        <button type="submit" class="btn sm p">{{ __('Save') }}</button>
                                    </form>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="empty">{{ __('Nothing declared yet.') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    @empty
        <div class="card empty">{{ __('No service centers yet.') }}</div>
    @endforelse
@endsection
