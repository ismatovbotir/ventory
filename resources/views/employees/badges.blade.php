@extends('layouts.app')

@section('title', __('Badges'))

@section('content')
    <div class="ph no-print">
        <div>
            <h1>{{ __('Badges') }}</h1>
            <div class="sub">{{ __('Credit card size. Cut them out or print on plastic cards; scan either code to confirm a handover.') }}</div>
        </div>
        <div class="acts">
            @if ($employees->isNotEmpty())<button type="button" class="btn p" onclick="window.print()"><x-icon name="printer" size="15" /> {{ __('Print') }}</button>@endif
            <a class="btn" href="{{ route('employees.index') }}"><x-icon name="arrow-left" size="15" /> {{ __('Employees') }}</a>
        </div>
    </div>

    @if ($employees->isEmpty())
        <div class="card empty">{{ __('Tick employees on Employees, then press Print badges.') }}</div>
    @endif
    <div class="badges">
        @foreach ($employees as $e)
            <div class="bdg">
                <div class="bdg-top">
                    <div class="bdg-qr">{!! \App\Support\Qr::svg($e->badge_code, 200) !!}</div>
                    <div class="bdg-text">
                        <div class="bdg-co">{{ $company?->brand ?: $company?->name }}</div>
                        <div class="bdg-name">{{ $e->name }}</div>
                        <div>{{ $e->position }}</div>
                        <div>{{ $e->location?->name }}</div>
                    </div>
                </div>
                <div class="bdg-bar">{!! \App\Support\Barcode::svg($e->badge_code) !!}</div>
            </div>
        @endforeach
    </div>

    <style>
        .badges{display:flex;flex-wrap:wrap;gap:4mm}
        .bdg{box-sizing:border-box;width:85.6mm;height:54mm;padding:4mm;border:1px dashed #cbd5e1;border-radius:3mm;background:#fff;color:#000;font-family:Arial,sans-serif;display:flex;flex-direction:column;justify-content:space-between;break-inside:avoid}
        .bdg-top{display:flex;gap:3mm}
        .bdg-qr{width:28mm;height:28mm;flex:none}
        .bdg-qr svg,.bdg-bar svg{width:100%;height:100%;display:block}
        .bdg-text{min-width:0;font-size:8.5pt;line-height:1.3;overflow-wrap:anywhere}
        .bdg-co{font-weight:700;text-transform:uppercase;font-size:7.5pt}
        .bdg-name{font-weight:700;font-size:12pt;margin:1.5mm 0 .5mm}
        .bdg-bar{height:12mm}
        @media print{@page{size:A4;margin:10mm}.bdg{border:.2mm dashed #bbb}}
    </style>
@endsection
