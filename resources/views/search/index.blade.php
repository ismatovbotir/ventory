{{-- Results of the search box in the top bar (SearchController). Params: $q, $groups. --}}
@extends('layouts.app')

@section('title', __('Search'))

@section('content')
    <div class="ph">
        <div>
            <h1>{{ __('Search') }}</h1>
            <div class="sub">{{ __('A serial or inventory number opens the device, a document number (RC-000012) opens the document.') }}</div>
        </div>
    </div>

    <form method="GET" action="{{ route('search') }}" class="filters">
        <input type="search" name="q" value="{{ $q }}" placeholder="{{ __('Device, model, document number…') }}" aria-label="{{ __('Search') }}" style="flex:1;min-width:240px" autofocus>
        <button type="submit" class="btn p">{{ __('Search') }}</button>
    </form>

    @if ($q !== '' && ! $groups)
        <div class="card empty">{{ __('Nothing found for “:q”.', ['q' => $q]) }}</div>
    @endif

    <div class="grid g2">
        @foreach ($groups as $group)
            <div class="card found">
                <div class="between mb8">
                    <h3 style="margin:0"><x-icon :name="$group['icon']" size="16" /> {{ __($group['label']) }}</h3>
                    @if ($group['all'])<a class="small" href="{{ $group['all'] }}">{{ $group['more'] ? __('Show all') : __('Open the list') }} →</a>@endif
                </div>
                @foreach ($group['rows'] as $row)
                    <a class="found-row" href="{{ $row['url'] }}">
                        <span class="b">{{ $row['title'] }}</span>
                        @if ($row['sub'])<span class="muted small">{{ $row['sub'] }}</span>@endif
                    </a>
                @endforeach
            </div>
        @endforeach
    </div>
@endsection
