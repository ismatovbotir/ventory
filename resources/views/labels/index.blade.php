@extends('layouts.app')

@section('title', __('Labels'))

@php
    $w = $template?->width_mm ?? 58;
    $h = $template?->height_mm ?? 40;
    // ID across the whole width on top; below it the QR on the left, serial, ERP number and model on the right.
    $pad = 1.5;
    $inner = $w - 2 * $pad;
    $qr = floor(min($h - 2 * $pad - $inner / 15.6 - 1, $inner / 2) * 10) / 10; // 15.6 = 26 characters (ULID) × 0.6
    $pt = round(max(5, min(14, ($inner - $qr) / 3)), 1); // text grows with the label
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
        @if ($assets->isNotEmpty())<button type="button" class="btn p" onclick="window.print()"><x-icon name="printer" size="15" /> {{ __('Print :count labels', ['count' => $assets->count() * $copies]) }}</button>@endif
    </form>

    @if ($assets->isEmpty())
        <div class="card empty">{{ __('Tick devices on Devices, models on Model catalog or receipts on Receipts, then press Print labels.') }}</div>
    @else
        <p class="small muted no-print">{{ __('In the print dialog choose the label printer and set margins to none. "Save as PDF" makes a file.') }}</p>
        <div class="label-sheet {{ $layout }}">
            @foreach ($assets as $asset)
                @for ($i = 0; $i < $copies; $i++)
                    <div class="lbl" style="width:{{ $w }}mm;height:{{ $h }}mm;padding:{{ $pad }}mm">
                        {{-- Font size in mm so that the ID fills the width; a short number stops at a fifth of the height. --}}
                        <div class="lbl-id" style="font-size:{{ round(min($inner / (max(1, mb_strlen($asset->inventory_number)) * 0.605), $h / 5), 2) }}mm">{{ $asset->inventory_number }}</div>
                        <div class="lbl-row">
                            <div class="lbl-qr" style="width:{{ $qr }}mm;height:{{ $qr }}mm">{!! \App\Support\Qr::svg(\App\Services\LabelService::url($asset), 240) !!}</div>
                            <div class="lbl-text" style="font-size:{{ $pt }}pt">
                                @if ($asset->serial)<div><small>S/N</small> <b>{{ $asset->serial }}</b></div>@endif
                                @if ($asset->erp_number)<div><small>ERP</small> <b>{{ $asset->erp_number }}</b></div>@endif
                                <div>{{ $asset->product->name }}</div>
                            </div>
                        </div>
                    </div>
                @endfor
            @endforeach
        </div>
    @endif

    <style>
        .label-sheet{display:flex;flex-wrap:wrap;gap:3mm}
        .lbl{box-sizing:border-box;outline:1px dashed #cbd5e1;background:#fff;overflow:hidden;color:#000;font-family:Arial,sans-serif}
        .lbl-id{font-family:"Courier New",Courier,monospace;font-weight:700;line-height:1;text-align:center;white-space:nowrap;margin-bottom:1mm}
        .lbl-row{display:flex;gap:1.5mm;align-items:flex-start}
        .lbl-qr{flex:none}
        .lbl-qr svg{width:100%;height:100%;display:block}
        .lbl-text{flex:1;min-width:0;line-height:1.2;overflow-wrap:anywhere}
        .lbl-text div+div{margin-top:.6mm}
        .lbl-text small{font-size:.8em}
        @media print{
            .lbl{outline:0}
            .label-sheet.roll{display:block}
            .label-sheet.roll .lbl{break-after:page;page-break-after:always}
            .label-sheet.a4{gap:2mm}
            .label-sheet.a4 .lbl{outline:.2mm dashed #ddd}
        }
        @if ($layout === 'roll') @page{size:{{ $w }}mm {{ $h }}mm;margin:0} @else @page{size:A4;margin:8mm} @endif
    </style>
@endsection
