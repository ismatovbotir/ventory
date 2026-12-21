@extends('layouts.app')

@section('title', __('Spare part replacements'))

@section('content')
    <div class="ph">
        <div>
            <h1>{{ __('Spare part replacements') }}</h1>
            <div class="sub">{{ __('Every part replaced in a device, by your staff or a service center') }}</div>
        </div>
    </div>

    @if ($ending)
        <div class="flash err">{{ __('Part warranty ends within 30 days: :count.', ['count' => $ending]) }} <a href="{{ route('parts.index', ['warranty' => 1]) }}">{{ __('Show') }}</a></div>
    @endif

    <form method="GET" class="filters">
        <input name="q" value="{{ $filters['q'] ?? '' }}" placeholder="{{ __('Part, part number or serial') }}" style="width:240px">
        <label class="chk"><input type="checkbox" name="warranty" value="1" @checked($filters['warranty'] ?? false) onchange="this.form.submit()"> {{ __('Warranty ends within 30 days') }}</label>
        <button type="submit" class="btn sm">{{ __('Search') }}</button>
        <span class="muted" style="margin-left:auto">{{ __('Total cost') }}: <b>{{ number_format((float) $total, 0, '.', ' ') }}</b></span>
    </form>

    @include('parts.rows', ['rows' => $rows, 'showDevice' => true])
    {{ $rows->links('partials.pagination') }}
@endsection
