@extends('layouts.app')

@section('title', __('Repair requests'))

@php($canLink = auth()->user()->can('service.partners'))

@section('content')
    <div class="ph">
        <div>
            <h1>{{ __('Repair requests') }}</h1>
            <div class="sub">{{ __('Devices your clients sent for repair') }}</div>
        </div>
        <div class="acts"><a class="btn" href="{{ route('coverage.index') }}">{{ __('Service area and models') }}</a></div>
    </div>

    @if ($pending->isNotEmpty())
        <div class="card mb16">
            <h3>{{ __('New clients want to connect') }}</h3>
            @foreach ($pending as $link)
                <div class="barrow" style="justify-content:space-between;flex-wrap:wrap;gap:8px">
                    <div>
                        <b>{{ $link->chainName() }}</b>
                        @if ($link->maintenance)<div class="small muted">{{ __('Also maintenance tests at:') }} {{ $link->branches->pluck('name')->implode(', ') }}</div>@endif
                    </div>
                    @if ($canLink)
                        <div style="display:flex;gap:6px">
                            <form method="POST" action="{{ route('repairs.link', $link) }}">@csrf<button name="answer" value="accept" class="btn sm p">{{ __('Accept') }}</button></form>
                            <form method="POST" action="{{ route('repairs.link', $link) }}">@csrf<button name="answer" value="decline" class="btn sm">{{ __('Decline') }}</button></form>
                        </div>
                    @endif
                </div>
            @endforeach
        </div>
    @endif

    <div class="tabs">
        <a href="{{ route('repairs.index') }}" class="{{ $tab === 'open' ? 'on' : '' }}">{{ __('Open') }}</a>
        <a href="{{ route('repairs.index', ['tab' => 'all']) }}" class="{{ $tab === 'all' ? 'on' : '' }}">{{ __('All') }}</a>
    </div>
    @include('service.list', ['requests' => $requests, 'showClient' => true])

    <h3 style="margin-top:18px">{{ __('Clients') }}</h3>
    <div class="tbl">
        <table>
            <thead><tr><th>{{ __('Client') }}</th><th>{{ __('Maintenance tests') }}</th><th></th></tr></thead>
            <tbody>
                @forelse ($clients as $link)
                    <tr>
                        <td class="b">{{ $link->chainName() }}</td>
                        <td>{{ $link->maintenance ? $link->branches->pluck('name')->implode(', ') : __('No') }}</td>
                        <td style="text-align:right">@if ($canLink)<form method="POST" action="{{ route('repairs.link', $link) }}">@csrf<button name="answer" value="end" class="btn sm">{{ __('Disconnect') }}</button></form>@endif</td>
                    </tr>
                @empty
                    <tr><td colspan="3" class="empty">{{ __('No clients yet. Chains find you by region and equipment once Ventory has checked your service area.') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
@endsection
