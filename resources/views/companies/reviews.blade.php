@extends('layouts.app')

@section('title', __('Ratings'))

@php($name = $company?->name ?? $supplier->name)

@section('content')
    <div class="ph">
        <div>
            <h1><x-logo :path="$company?->logo" size="40" /> {{ $name }}</h1>
            <div class="sub">
                @if ($summary)<x-stars :value="$summary['avg']" /> <span class="b">{{ $summary['avg'] }}</span> · {{ __('Ratings') }}: {{ $summary['count'] }}@else{{ __('No ratings yet.') }}@endif
            </div>
        </div>
        <div class="acts"><a class="btn" href="{{ route('companies.index') }}"><x-icon name="arrow-left" size="15" /> {{ __('Companies') }}</a></div>
    </div>

    @foreach ($errors->all() as $message)<div class="flash err">{{ $message }}</div>@endforeach

    @if ($mayRate)
        <form method="POST" action="{{ route('companies.reviews.store', $supplier->id) }}" class="card mb16">
            @csrf
            <h3>{{ $mine ? __('Your rating') : __('Rate this supplier') }}</h3>
            <div class="fld">
                <label>{{ __('Stars') }}</label>
                <div style="display:flex;gap:14px">
                    @for ($i = 1; $i <= 5; $i++)<label class="chk"><input type="radio" name="stars" value="{{ $i }}" @checked((int) old('stars', $mine?->stars ?? 5) === $i) required> {{ str_repeat('★', $i) }}</label>@endfor
                </div>
            </div>
            <div class="fld"><label for="comment">{{ __('Comment') }}</label><textarea id="comment" name="comment" rows="3" maxlength="2000" placeholder="{{ __('Quality, prices, delivery, service: what other buyers should know') }}">{{ old('comment', $mine?->comment) }}</textarea></div>
            <button type="submit" class="btn p">{{ __('Save') }}</button>
        </form>
    @elseif (auth()->user()->holding->hasType('retail') && $supplier->id !== auth()->user()->holding_id)
        <p class="small muted">{{ __('You can rate a supplier after you accept a sale from it.') }}</p>
    @endif

    <div class="card">
        @forelse ($reviews as $r)
            <div style="padding:10px 0;border-bottom:1px solid var(--line, #eee)">
                <div><x-stars :value="$r->stars" /> <span class="b">{{ $authors[$r->holding_id]?->name ?? '—' }}</span> <span class="small muted">{{ $r->updated_at->format('d.m.Y') }}</span></div>
                @if ($r->comment)<div style="white-space:pre-line">{{ $r->comment }}</div>@endif
                @if ($r->reply)<div class="small" style="margin:6px 0 0 18px;white-space:pre-line"><span class="b">{{ $name }}:</span> {{ $r->reply }}</div>@endif
                @if ($mayReply)
                    <form method="POST" action="{{ route('reviews.reply', $r) }}" style="margin:6px 0 0 18px;display:flex;gap:8px">
                        @csrf
                        <input name="reply" value="{{ $r->reply }}" maxlength="2000" placeholder="{{ __('Your reply') }}" style="flex:1" aria-label="{{ __('Your reply') }}">
                        <button type="submit" class="btn sm">{{ __('Reply') }}</button>
                    </form>
                @endif
            </div>
        @empty
            <div class="empty">{{ __('No ratings yet.') }}</div>
        @endforelse
    </div>
@endsection
