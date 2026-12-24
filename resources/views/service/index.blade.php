@extends('layouts.app')

@section('title', __('Service requests'))

@section('content')
    <div class="ph">
        <div>
            <h1>{{ __('Service requests') }}</h1>
            <div class="sub">{{ __('Devices sent to suppliers for repair') }}</div>
        </div>
        <div class="acts">
            <a class="btn" href="{{ route('centers.index') }}">{{ __('Suppliers') }}</a>
            @can('service.request')<a class="btn p" href="{{ route('service.create') }}"><x-icon name="plus" size="15" /> {{ __('New request') }}</a>@endcan
        </div>
    </div>

    <div class="tabs">
        @foreach (['open' => __('Open'), 'waiting' => __('Waiting for you'), 'all' => __('All')] as $key => $label)
            <a href="{{ route('service.index', ['tab' => $key]) }}" class="{{ $tab === $key ? 'on' : '' }}">{{ $label }} ({{ $counts[$key] }})</a>
        @endforeach
    </div>

    @include('service.list', ['requests' => $requests, 'showClient' => false])
@endsection
