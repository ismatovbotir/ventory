@extends('layouts.app')

@section('title', __('Messages to Ventory'))

@section('content')
    <div class="ph">
        <div>
            <h1>{{ __('Messages to Ventory') }}</h1>
            <div class="sub">{{ __('Your questions to the Ventory administrator and the answers') }}</div>
        </div>
        <div class="acts"><button type="button" class="btn p" data-open-modal="support-modal"><x-icon name="mail" size="15" /> {{ __('Write to Ventory') }}</button></div>
    </div>

    <div class="tbl">
        <table>
            <thead><tr><th>{{ __('Number') }}</th><th>{{ __('Message') }}</th><th>{{ __('Status') }}</th><th>{{ __('Who') }}</th><th>{{ __('Date') }}</th></tr></thead>
            <tbody>
                @forelse ($requests as $r)
                    <tr>
                        <td><a class="b mono" href="{{ route('support.show', $r) }}">{{ $r->code() }}</a></td>
                        <td>{{ \Illuminate\Support\Str::limit($r->messages->first()?->body, 120) }}</td>
                        <td><span class="badge {{ \App\Models\SupportRequest::BADGES[$r->status] }}">{{ __('support.'.$r->status) }}</span>
                            @if ($r->user_id === auth()->id() && $r->isUnread())<span class="badge b-red">{{ __('Unread answer') }}</span>@endif</td>
                        <td class="small">{{ $r->user?->name }}</td>
                        <td class="small muted">{{ $r->updated_at->format('d.m.Y H:i') }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="empty">{{ __('No messages yet.') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    {{ $requests->links('partials.pagination') }}
@endsection
