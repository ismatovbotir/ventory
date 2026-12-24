@extends('layouts.app')

@section('title', $doc->code())

@php($opening = $doc->type === \App\Models\StockCorrection::OPENING)

@section('content')
    <div class="ph">
        <div>
            <h1>{{ $doc->typeLabel() }} <span class="mono">{{ $doc->code() }}</span> <span class="badge {{ $doc->isDraft() ? 'b-amb' : 'b-grn' }}">{{ __('receipt.'.$doc->status) }}</span></h1>
            <div class="sub">{{ $doc->date->format('d.m.Y') }} · {{ $doc->user?->name }}@if ($doc->comment) · {{ $doc->comment }}@endif</div>
        </div>
        <div class="acts no-print">
            @can('stock.correct')
                @if ($doc->isDraft())
                    <form method="POST" action="{{ route('corrections.destroy', $doc) }}">@csrf @method('DELETE')<button type="submit" class="btn">{{ __('Delete draft') }}</button></form>
                    <a class="btn" href="{{ route('corrections.edit', $doc) }}">{{ __('Edit') }}</a>
                    <form method="POST" action="{{ route('corrections.post', $doc) }}">@csrf<button type="submit" class="btn p">{{ __('Post') }}</button></form>
                @else
                    <form method="POST" action="{{ route('corrections.unpost', $doc) }}">@csrf<button type="submit" class="btn" title="{{ __('Possible only while none of its devices was moved or used.') }}"><x-icon name="undo" size="15" /> {{ __('Return to draft') }}</button></form>
                @endif
            @endcan
            <button type="button" class="btn" onclick="window.print()"><x-icon name="printer" size="15" /> {{ __('Print') }}</button>
            <a class="btn" href="{{ route('corrections.index') }}"><x-icon name="arrow-left" size="15" /> {{ __('Corrections') }}</a>
        </div>
    </div>
    <x-doc-steps :steps="['draft' => __('receipt.draft'), 'posted' => __('receipt.posted')]" :current="$doc->status" />
    @error('lines')<div class="card mb16 err-text">{{ $message }}</div>@enderror

    <div class="tbl mb16">
        <table>
            <thead><tr><th>#</th><th>{{ __('Device') }}</th><th>{{ __('Inventory number') }}</th><th>{{ $opening ? __('Place') : __('Was at') }}</th>
                @if ($opening)<th>{{ __('Price') }}</th>@else<th>{{ __('Reason') }}</th>@endif</tr></thead>
            <tbody>
                @if ($doc->isDraft())
                    @foreach ($doc->lines ?? [] as $i => $l)
                        @php($a = $opening ? null : $draftAssets->get($l['asset_id']))
                        <tr>
                            <td>{{ $i + 1 }}</td>
                            <td>{{ $opening ? ($names[$l['product_id']] ?? '—') : $a?->product?->name }} <span class="mono small">{{ $opening ? $l['serial'] : $a?->serial }}</span></td>
                            <td class="mono small">{{ $opening ? $l['inventory'] : $a?->inventory_number }}</td>
                            <td class="small">{{ $opening ? ($places[$l['place'] ?? ''] ?? '—').(! empty($l['faulty']) ? ' · '.__('Faulty') : '').(! empty($l['employee_id']) ? ' · '.($people[$l['employee_id']] ?? '—') : '') : ($a?->warehouse?->name ?? $a?->branch?->name) }}</td>
                            <td class="small">{{ $opening ? ($l['price'] ?? '') : ($l['reason'] ?? '') }}</td>
                        </tr>
                    @endforeach
                @else
                    @foreach ($lines as $i => $line)
                        <tr>
                            <td>{{ $i + 1 }}</td>
                            <td><a href="{{ route('stock.show', $line->asset_id) }}">{{ $line->asset?->product?->name }}</a> <span class="mono small">{{ $line->asset?->serial }}</span></td>
                            <td class="mono small">{{ $line->asset?->inventory_number }}</td>
                            <td class="small">{{ $opening ? ($line->asset?->warehouse?->name ?? $line->asset?->branch?->name) : ($line->changes['place'][0] ?? '—') }}</td>
                            <td class="small">{{ $opening ? $line->asset?->purchase_price : $line->reason }}</td>
                        </tr>
                    @endforeach
                @endif
            </tbody>
        </table>
    </div>

    <div class="sign-lines">
        <div>{{ __('Compiled by') }}: ____________________</div>
        <div>{{ __('Approved') }}: ____________________</div>
    </div>
@endsection
