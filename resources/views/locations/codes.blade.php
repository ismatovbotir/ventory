@extends('layouts.app')

@section('title', __('QR codes of places'))

@section('content')
    <div class="ph no-print">
        <div>
            <h1>{{ __('QR codes of places') }}</h1>
            <div class="sub">{{ $branch->name }} · {{ __('Stick them at the place. Scanned with a phone, a code opens what is there and who is responsible; on Handover it chooses the place.') }}</div>
        </div>
        <div class="acts">
            <button type="button" class="btn p" onclick="window.print()"><x-icon name="printer" size="15" /> {{ __('Print') }}</button>
            @if ($single)<a class="btn" href="{{ route('locations.codes', $branch) }}">{{ __('All') }}</a>@endif
            <a class="btn" href="{{ route('locations.show', $branch) }}"><x-icon name="arrow-left" size="15" /> {{ $branch->name }}</a>
        </div>
    </div>

    <div class="plcs">
        @foreach ($places as [$place, $area])
            <div class="plc">
                <div class="plc-qr">{!! \App\Support\Qr::svg(\App\Support\PlaceCode::of($place), 200) !!}</div>
                <div class="plc-text">
                    <div class="plc-co">{{ $company?->brand ?: $company?->name }}</div>
                    @if ($area)<div>{{ $branch->name }}</div>@endif
                    @if ($area && $place->id !== $area->id)<div>{{ $area->name }}</div>@endif
                    <div class="plc-name">{{ $place->name }}</div>
                    <div class="plc-id">{{ strtoupper($place->id) }}</div>
                </div>
            </div>
        @endforeach
    </div>

    <style>
        .plcs{display:flex;flex-wrap:wrap;gap:4mm}
        .plc{box-sizing:border-box;width:85.6mm;height:42mm;padding:4mm;border:1px dashed #cbd5e1;border-radius:3mm;background:#fff;color:#000;font-family:Arial,sans-serif;display:flex;gap:4mm;align-items:center;break-inside:avoid}
        .plc-qr{width:32mm;height:32mm;flex:none}
        .plc-qr svg{width:100%;height:100%;display:block}
        .plc-text{min-width:0;font-size:8.5pt;line-height:1.3;overflow-wrap:anywhere}
        .plc-co{font-weight:700;text-transform:uppercase;font-size:7.5pt}
        .plc-name{font-weight:700;font-size:13pt;margin:1mm 0}
        .plc-id{font-family:monospace;font-size:6.5pt}
        @media print{@page{size:A4;margin:10mm}.plc{border:.2mm dashed #bbb}}
    </style>
@endsection
