@extends('layouts.app')

@section('title', __('Labels'))

@php
    $w = $template?->width_mm ?? 58;
    $h = $template?->height_mm ?? 40;
    $qr = min($h - 4, (int) floor($w / 2)); // QR square on the left, text on the right
    $small = $h < 35;
    $who = $company?->brand ?: $company?->name;
@endphp

@section('content')
    <div class="ph no-print">
        <div>
            <h1>{{ __('Labels') }}</h1>
            <div class="sub">{{ __('QR labels for devices: the QR opens the device page where staff can report a problem or ask for consumables.') }}</div>
        </div>
    </div>

    <form method="GET" class="filters no-print">
        @foreach ($query as $key => $ids)@foreach ((array) $ids as $id)<input type="hidden" name="{{ $key }}[]" value="{{ $id }}">@endforeach @endforeach
        <select name="template" onchange="this.form.submit()" aria-label="{{ __('Label size') }}">
            @foreach ($templates as $t)<option value="{{ $t->id }}" @selected($template?->id === $t->id)>{{ $t->name }}</option>@endforeach
        </select>
        <select name="layout" onchange="this.form.submit()" aria-label="{{ __('Print on') }}">
            <option value="roll" @selected($layout === 'roll')>{{ __('Label printer (roll)') }}</option>
            <option value="a4" @selected($layout === 'a4')>{{ __('A4 sheet') }}</option>
        </select>
        <label class="small">{{ __('Copies') }} <input type="number" name="copies" value="{{ $copies }}" min="1" max="10" style="width:60px" onchange="this.form.submit()"></label>
        @if ($assets->isNotEmpty())<button type="button" class="btn p" onclick="window.print()">⎙ {{ __('Print :count labels', ['count' => $assets->count() * $copies]) }}</button>@endif
    </form>

    @if ($assets->isEmpty())
        <div class="card empty">{{ __('Tick devices on Devices, models on Model catalog or receipts on Receipts, then press Print labels.') }}</div>
    @else
        <p class="small muted no-print">{{ __('In the print dialog choose the label printer and set margins to none. "Save as PDF" makes a file.') }}</p>
        <div class="label-sheet {{ $layout }}">
            @foreach ($assets as $asset)
                @for ($i = 0; $i < $copies; $i++)
                    <div class="lbl" style="width:{{ $w }}mm;height:{{ $h }}mm">
                        <div class="lbl-qr" style="width:{{ $qr }}mm;height:{{ $qr }}mm">{!! \App\Support\Qr::svg(\App\Services\LabelService::url($asset), 240) !!}</div>
                        <div class="lbl-text {{ $small ? 'sm' : '' }}">
                            @if ($who)<div class="lbl-co">{{ $who }}</div>@endif
                            <div class="lbl-inv">{{ $asset->inventory_number }}</div>
                            <div>{{ $asset->product->name }}</div>
                            @if ($asset->serial)<div>S/N {{ $asset->serial }}</div>@endif
                            @if ($company?->phone && ! $small)<div class="lbl-ph">☎ {{ $company->phone }}</div>@endif
                        </div>
                    </div>
                @endfor
            @endforeach
        </div>
    @endif

    <style>
        .label-sheet{display:flex;flex-wrap:wrap;gap:3mm}
        .lbl{box-sizing:border-box;display:flex;gap:1.5mm;align-items:center;padding:1.5mm;border:1px dashed #cbd5e1;background:#fff;overflow:hidden;color:#000;font-family:Arial,sans-serif}
        .lbl-qr svg{width:100%;height:100%;display:block}
        .lbl-text{flex:1;min-width:0;font-size:7pt;line-height:1.2;overflow:hidden}
        .lbl-text div{white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
        .lbl-text.sm{font-size:6pt}
        .lbl-co{font-weight:700;text-transform:uppercase}
        .lbl-inv{font-family:ui-monospace,Menlo,monospace;font-weight:700;font-size:1.25em}
        .lbl-ph{margin-top:.5mm}
        @media print{
            .lbl{border:0}
            .label-sheet.roll{display:block}
            .label-sheet.roll .lbl{break-after:page;page-break-after:always}
            .label-sheet.a4{gap:2mm}
            .label-sheet.a4 .lbl{border:.2mm dashed #ddd}
        }
        @if ($layout === 'roll') @page{size:{{ $w }}mm {{ $h }}mm;margin:0} @else @page{size:A4;margin:8mm} @endif
    </style>
@endsection
