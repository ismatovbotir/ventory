@extends('layouts.app')

@section('title', $sale->code())

@section('content')
    <div class="ph">
        <div>
            <h1>{{ __('Sale') }} <span class="mono">{{ $sale->code() }}</span> <span class="badge {{ \App\Models\Sale::BADGES[$sale->status] }}">{{ __('sale.'.$sale->status) }}</span></h1>
            <div class="sub">{{ $sale->date->format('d.m.Y') }} · {{ $sale->buyerName() }}</div>
        </div>
        <div class="acts no-print">
            @if ($sale->status === 'draft')<form method="POST" action="{{ route('sales.destroy', $sale) }}">@csrf @method('DELETE')<button type="submit" class="btn">{{ __('Delete draft') }}</button></form>@endif
            @if ($sale->isEditable())<a class="btn" href="{{ route('sales.edit', $sale) }}">{{ __('Edit') }}</a>@endif
            @if ($sale->status === 'draft')<form method="POST" action="{{ route('sales.send', $sale) }}">@csrf<button type="submit" class="btn p">{{ __('Send to the client') }}</button></form>@endif
            @if ($sale->isSent())<form method="POST" action="{{ route('sales.withdraw', $sale) }}">@csrf<button type="submit" class="btn"><x-icon name="undo" size="15" /> {{ __('Take back the sale') }}</button></form>@endif
            <button type="button" class="btn" onclick="window.print()"><x-icon name="printer" size="15" /> {{ __('Print') }}</button>
            <a class="btn" href="{{ route('sales.index') }}"><x-icon name="arrow-left" size="15" /> {{ __('Sales documents') }}</a>
        </div>
    </div>
    <x-doc-steps :steps="['draft' => __('sale.draft'), 'sent' => __('sale.sent'), 'accepted' => __('sale.accepted')]" :current="$sale->status" :end="__('sale.'.$sale->status)" />

    @foreach ($errors->all() as $message)<div class="flash err">{{ $message }}</div>@endforeach
    @if ($sale->status === 'rejected')
        <div class="flash err">{{ __('The client rejected this sale') }}: {{ $sale->reject_reason }}<br>{{ __('Press Edit to correct it, then send it again.') }}</div>
    @elseif ($sale->isSent())
        <p class="small muted no-print">{{ __('Waits for the client. Until they accept, you can take it back.') }}</p>
    @endif

    @include('sales.document')

    <div class="sign-lines">
        <div>{{ __('Handed over') }}: ____________________</div>
        <div>{{ __('Received') }}: ____________________</div>
    </div>
@endsection
