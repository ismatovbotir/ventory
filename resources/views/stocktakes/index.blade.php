@extends('layouts.app')

@section('title', __('Inventory count'))

@section('content')
    <div class="ph">
        <div>
            <h1>{{ __('Inventory count') }}</h1>
            <div class="sub">{{ __('Scan the devices of one warehouse or branch and compare them with the records') }}</div>
        </div>
        @can('stocktake.count')
            <div class="acts"><button type="button" class="btn p" data-open-modal="count-modal"><x-icon name="plus" size="15" /> {{ __('Start a count') }}</button></div>
        @endcan
    </div>

    <form method="GET" class="filters">
        <select name="status" onchange="this.form.submit()" aria-label="{{ __('Status') }}">
            <option value="">{{ __('All statuses') }}</option>
            @foreach (\App\Models\Stocktake::STATUSES as $s)<option value="{{ $s }}" @selected(($filters['status'] ?? null) === $s)>{{ __('stocktake.'.$s) }}</option>@endforeach
        </select>
        <select name="location" onchange="this.form.submit()" aria-label="{{ __('Location') }}">
            <option value="">{{ __('All locations') }}</option>
            @include('stocktakes.locations', ['selected' => $filters['location'] ?? null])
        </select>
    </form>

    <div class="tbl">
        <table>
            <thead><tr><th>{{ __('Document') }}</th><th>{{ __('Location') }}</th><th>{{ __('Status') }}</th><th>{{ __('Date') }}</th><th>{{ __('Counted') }}</th><th>{{ __('Comment') }}</th><th>{{ __('Who') }}</th></tr></thead>
            <tbody>
                @forelse ($counts as $c)
                    <tr>
                        <td><a class="b mono" href="{{ route('stocktakes.show', $c) }}">{{ $c->code() }}</a></td>
                        <td><x-place-link :location="$c->location" /></td>
                        <td><span class="badge {{ \App\Models\Stocktake::BADGES[$c->status] }}">{{ __('stocktake.'.$c->status) }}</span></td>
                        <td>{{ $c->date->format('d.m.Y') }}</td>
                        <td>{{ $c->scanned_count }} <span class="small muted">/ {{ $c->expected_count }}</span></td>
                        <td class="small muted">{{ $c->comment }}</td>
                        <td class="small">{{ $c->user?->name }}</td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="empty">{{ __('No counts yet.') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    {{ $counts->links('partials.pagination') }}

    @can('stocktake.count')
        <x-form-modal id="count-modal" :title="__('Start a count')" :action="route('stocktakes.store')" :back="route('stocktakes.index')" :submit="__('Start')" :open="$errors->any() || ! empty($filters['start'])">
            <div class="fld">
                <label for="location_id">{{ __('Location') }}</label>
                <select id="location_id" name="location_id" required>
                    <option value="">—</option>
                    @include('stocktakes.locations', ['selected' => old('location_id', $filters['start'] ?? null)])
                </select>
                @error('location_id')<span class="err-text">{{ $message }}</span>@enderror
            </div>
            @include('partials.field', ['name' => 'date', 'label' => __('Date'), 'type' => 'date', 'value' => old('date', today()->toDateString())])
            @include('partials.field', ['name' => 'comment', 'label' => __('Comment'), 'value' => old('comment'), 'optional' => true])
        </x-form-modal>
    @endcan
@endsection
