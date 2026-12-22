@extends('layouts.public')

@section('title', __('Tender').' '.$tender->code())

@section('content')
    <div class="ph">
        <div>
            <h1>{{ __('Tender') }} <span class="mono">{{ $tender->code() }}</span></h1>
            <div class="sub">{{ __('Retail chain') }}@if ($region) · {{ $region }}@endif · {{ __('Published') }} {{ $tender->sent_at?->format('d.m.Y') }}@if ($tender->reply_by) · {{ __('Reply by') }} {{ $tender->reply_by->format('d.m.Y') }}@endif</div>
        </div>
        <div class="acts">
            @if ($who === 'supplier')
                <form method="POST" action="{{ route('open-tenders.answer', $tender) }}">@csrf<button type="submit" class="btn p">{{ __('Make an offer') }}</button></form>
            @elseif ($who === 'guest')
                <a class="btn" href="{{ route('login') }}">{{ __('Login') }}</a>
                <a class="btn p" href="{{ route('register', ['type' => 'supplier']) }}">{{ __('Register as a supplier') }}</a>
            @endif
            <a class="btn" href="{{ route('open-tenders.index') }}">← {{ __('Open tenders') }}</a>
        </div>
    </div>

    @if ($who === 'guest')
        <div class="flash">{{ __('To make an offer, register your company as a supplier. After Ventory approves the company, open this tender again.') }}</div>
    @elseif ($who === 'pending')
        <div class="flash">{{ __('Your company is waiting for approval. After Ventory approves it, you can make an offer.') }}</div>
    @elseif ($who === 'other')
        <div class="flash">{{ __('Only suppliers answer tenders.') }}</div>
    @endif

    @if ($tender->comment)<div class="card mb16"><h3>{{ __('Terms of the tender') }}</h3><div style="white-space:pre-line">{{ $tender->comment }}</div></div>@endif

    @foreach (['lines' => __('Models'), 'goods' => __('Consumables'), 'services' => __('Services')] as $kind => $heading)
        @continue(empty($tender->{$kind}))
        <div class="card mb16">
            <h3>{{ $heading }}@if ($kind === 'services' && $tender->service_from) <span class="small muted">{{ $tender->service_from->format('d.m.Y') }} – {{ $tender->service_to?->format('d.m.Y') }}</span>@endif</h3>
            <div class="tbl"><table><tbody>
                @foreach ($tender->{$kind} as $line)
                    <tr><td>@include('tenders.line', ['line' => $line, 'kind' => $kind])@if ($kind === 'services')<div class="small muted">{{ __('devices; price per device, each time') }}</div>@endif</td></tr>
                @endforeach
            </tbody></table></div>
        </div>
    @endforeach
@endsection
