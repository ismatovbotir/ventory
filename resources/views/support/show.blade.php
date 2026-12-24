{{-- One request with its messages, for both sides. Params: $doc, $admin (super admin's side). --}}
@extends('layouts.app')

@section('title', $doc->code())

@section('content')
    <div class="ph">
        <div>
            <h1>{{ $admin ? __('Support request') : __('Messages to Ventory') }} <span class="mono">{{ $doc->code() }}</span> <span class="badge {{ \App\Models\SupportRequest::BADGES[$doc->status] }}">{{ __('support.'.$doc->status) }}</span></h1>
            <div class="sub">
                @if ($admin)
                    {{ $doc->holding->company->name ?? $doc->holding->name }} · {{ $doc->user?->name }} ({{ $doc->user?->role?->label() }}) · {{ $doc->user?->email }}@if ($doc->user?->phone) · {{ $doc->user->phone }}@endif ·
                @endif
                {{ $doc->created_at->format('d.m.Y H:i') }}@if ($doc->page) · {{ __('Page') }}: <span class="mono">{{ $doc->page }}</span>@endif
            </div>
        </div>
        <div class="acts">
            @if ($admin && $doc->status !== 'closed')
                <form method="POST" action="{{ route('admin.support.close', $doc) }}">@csrf<button type="submit" class="btn">{{ __('Close request') }}</button></form>
            @endif
            <a class="btn" href="{{ $admin ? route('admin.support.index') : route('support.index') }}"><x-icon name="arrow-left" size="15" /> {{ $admin ? __('Support requests') : __('Messages to Ventory') }}</a>
        </div>
    </div>

    <div>
        @foreach ($doc->messages as $m)
            {{-- The reader's own side is on the right. --}}
            <div class="card mb16" style="{{ $m->from_admin === $admin ? 'margin-left:60px;background:#f0fdfa' : 'margin-right:60px' }}">
                <div class="small muted" style="margin-bottom:6px"><b>{{ $m->from_admin ? 'Ventory' : $m->user?->name }}</b> · {{ $m->created_at->format('d.m.Y H:i') }}</div>
                <div style="white-space:pre-line;overflow-wrap:anywhere">{{ $m->body }}</div>
            </div>
        @endforeach

        <form method="POST" action="{{ $admin ? route('admin.support.answer', $doc) : route('support.reply', $doc) }}" class="card">
            @csrf
            <div class="fld">
                <label for="body">{{ $admin ? __('Answer') : __('Write again') }}</label>
                <textarea id="body" name="body" rows="4" required maxlength="5000">{{ old('body') }}</textarea>
                @error('body')<span class="err-text">{{ $message }}</span>@enderror
                @if (! $admin && $doc->status === 'closed')<span class="hint">{{ __('Writing again reopens the request.') }}</span>@endif
            </div>
            <button type="submit" class="btn p">{{ __('Send') }}</button>
        </form>
    </div>
@endsection
