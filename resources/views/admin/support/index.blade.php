@extends('layouts.app')

@section('title', __('Support requests'))

@section('content')
    <div class="ph">
        <div>
            <h1>{{ __('Support requests') }}</h1>
            <div class="sub">{{ __('Messages from company users') }}</div>
        </div>
    </div>

    <div class="tabs">
        <a href="{{ route('admin.support.index') }}" class="{{ $status ? '' : 'on' }}">{{ __('All') }} ({{ $counts->sum() }})</a>
        @foreach (\App\Models\SupportRequest::STATUSES as $s)
            <a href="{{ route('admin.support.index', ['status' => $s]) }}" class="{{ $status === $s ? 'on' : '' }}">{{ __('support.'.$s) }} ({{ $counts[$s] ?? 0 }})</a>
        @endforeach
    </div>

    <div class="tbl">
        <table>
            <thead><tr><th>{{ __('Number') }}</th><th>{{ __('Company') }}</th><th>{{ __('Who') }}</th><th>{{ __('Last message') }}</th><th>{{ __('Status') }}</th><th>{{ __('Date') }}</th></tr></thead>
            <tbody>
                @forelse ($requests as $r)
                    <tr>
                        <td><a class="b mono" href="{{ route('admin.support.show', $r) }}">{{ $r->code() }}</a></td>
                        <td>{{ $r->holding->company->name ?? $r->holding->name }}</td>
                        <td>{{ $r->user?->name }}<div class="small muted">{{ $r->user?->role?->label() }}</div></td>
                        <td>{{ \Illuminate\Support\Str::limit($r->messages->last()?->body, 120) }}</td>
                        <td><span class="badge {{ \App\Models\SupportRequest::BADGES[$r->status] }}">{{ __('support.'.$r->status) }}</span></td>
                        <td class="small muted">{{ $r->updated_at->format('d.m.Y H:i') }}</td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="empty">{{ __('No messages yet.') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    {{ $requests->links('partials.pagination') }}
@endsection
