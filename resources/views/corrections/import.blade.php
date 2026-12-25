@extends('layouts.app')

@section('title', __('Opening balance from Excel'))

{{-- Opening balance from a file (App\Services\CorrectionImport): upload, match the names Ventory doesn't know, preview, make a draft.
     Params: $file (name) and $check (rows, ask, devices, ready, bad, skipped) once a file is uploaded, $map, $products, $places, $employees. --}}
@php
    $asking = $check ? array_filter($check['ask']) : [];
    $kinds = ['model' => __('Models'), 'place' => __('Places'), 'responsible' => __('Responsible people')];
@endphp

@section('content')
    <div class="ph">
        <div>
            <h1>{{ __('Opening balance from Excel') }}</h1>
            <div class="sub">{{ __('Load the devices you already have from a file. You see every row before anything is saved.') }}</div>
        </div>
        <div class="acts">
            <a class="btn" href="{{ route('corrections.template') }}"><x-icon name="download" size="15" /> {{ __('Download the template') }}</a>
            <a class="btn" href="{{ route('corrections.index') }}"><x-icon name="arrow-left" size="15" /> {{ __('Corrections') }}</a>
        </div>
    </div>

    <x-doc-steps :steps="[__('Upload the file'), __('Match the names'), __('Check the rows'), __('Make the draft')]" :current="! $check ? 0 : ($asking ? 1 : 2)" />

    @if (! $check)
        <form method="POST" action="{{ route('corrections.import.upload') }}" enctype="multipart/form-data" class="card">
            @csrf
            <div class="fld">
                <label for="file">{{ __('File (.xlsx or .csv)') }}</label>
                <input id="file" type="file" name="file" accept=".xlsx,.csv" required @class(['is-invalid' => $errors->has('file')])>
                @error('file')<span class="err-text">{{ $message }}</span>@enderror
            </div>
            <div class="hint mb16">
                {{ __('The first row holds the column names: model, quantity, serial, inventory_number, place, responsible, price, faulty. Only the model is required.') }}<br>
                {{ __('One row is one device with its serial number, or several devices of a model: put how many in quantity and leave the serial empty. Their serial numbers can be scanned later in the draft.') }}<br>
                {{ __('Place is the name of a warehouse or a branch. Names that Ventory does not know are matched in the next step, once per name.') }}
            </div>
            <button type="submit" class="btn p"><x-icon name="upload" size="15" /> {{ __('Check file') }}</button>
        </form>
    @else
        <div class="card mb16 import-sum">
            <div><span class="muted">{{ __('File') }}</span> <b>{{ $file }}</b> · {{ __('Rows') }}: {{ count($check['rows']) }}</div>
            <div>
                <span class="badge b-grn">{{ __('Ready') }}: {{ $check['ready'] }} ({{ __('Devices') }}: {{ $check['devices'] }})</span>
                @if ($check['bad'])<span class="badge b-red">{{ __('With errors') }}: {{ $check['bad'] }}</span>@endif
                @if ($check['skipped'])<span class="badge b-gry">{{ __('Left out') }}: {{ $check['skipped'] }}</span>@endif
            </div>
        </div>

        @if ($asking)
            <form method="POST" action="{{ route('corrections.import.match') }}" class="card mb16">
                @csrf
                <h3>{{ __('Match the names') }}</h3>
                <div class="hint mb16">{{ __('These names from the file are not in Ventory. Choose what each one is; the answer is used for every row with that name.') }}</div>
                @php($n = 0)
                @foreach ($asking as $kind => $names)
                    <div class="small b muted import-kind">{{ $kinds[$kind] }}</div>
                    @foreach ($names as $name => $count)
                        <div class="import-match">
                            <div><span class="b">{{ $name !== '' ? $name : __('(empty)') }}</span> <span class="small muted">{{ __('Rows') }}: {{ $count }}</span></div>
                            <input type="hidden" name="{{ $kind }}[{{ $n }}][name]" value="{{ $name }}">
                            <select name="{{ $kind }}[{{ $n }}][to]" aria-label="{{ $name }}">
                                <option value="">{{ __('Choose…') }}</option>
                                @if ($kind === 'model')
                                    @foreach ($products as $p)<option value="{{ $p->id }}">{{ $p->name }}@if ($p->part_number) · {{ $p->part_number }}@endif</option>@endforeach
                                    <option value="{{ \App\Services\CorrectionImport::SKIP }}">{{ __('Leave these rows out') }}</option>
                                @elseif ($kind === 'place')
                                    @foreach ($places as $group => $list)
                                        @if ($list)<optgroup label="{{ $group }}">@foreach ($list as $id => $label)<option value="{{ $id }}">{{ $label }}</option>@endforeach</optgroup>@endif
                                    @endforeach
                                    <option value="{{ \App\Services\CorrectionImport::SKIP }}">{{ __('Leave these rows out') }}</option>
                                @else
                                    @foreach ($employees as $e)<option value="{{ $e->id }}">{{ $e->name }}@if ($e->position) · {{ $e->position }}@endif</option>@endforeach
                                    <option value="{{ \App\Services\CorrectionImport::NOBODY }}">{{ __('Nobody responsible') }}</option>
                                @endif
                            </select>
                        </div>
                        @php($n++)
                    @endforeach
                @endforeach
                <div class="hint mb16">{{ __('A model that is missing from the list is added on Model catalog first; then upload the file again.') }}</div>
                <button type="submit" class="btn">{{ __('Apply and check again') }}</button>
            </form>
        @endif

        <div class="tbl mb16">
            <table>
                <thead><tr><th>{{ __('Line') }}</th><th>{{ __('Model') }}</th><th class="num">{{ __('Quantity') }}</th><th>{{ __('Serial number') }}</th><th>{{ __('Inventory number') }}</th><th>{{ __('Place') }}</th><th>{{ __('Responsible person') }}</th><th class="num">{{ __('Price') }}</th><th>{{ __('Check') }}</th></tr></thead>
                <tbody>
                    @foreach ($check['rows'] as $row)
                        <tr @class(['muted' => $row['skip']])>
                            <td class="muted">{{ $row['line'] }}</td>
                            <td>{{ $row['product'] ?? $row['model'] }}@if ($row['product'] && \App\Services\CorrectionImport::key($row['product']) !== \App\Services\CorrectionImport::key($row['model']))<div class="small muted">{{ $row['model'] }}</div>@endif</td>
                            <td class="num">{{ $row['quantity'] }}</td>
                            <td class="mono">{{ $row['serial'] }}</td>
                            <td class="mono">{{ $row['inventory'] !== '' ? $row['inventory'] : __('auto') }}</td>
                            <td>{{ $row['place_name'] ?? $row['place_text'] }}@if ($row['faulty']) <span class="badge b-amb">{{ __('Faulty') }}</span>@endif</td>
                            <td>{{ $row['employee'] ?? $row['responsible_text'] }}</td>
                            <td class="num">{{ $row['price'] !== null ? number_format($row['price'], 0, '.', ' ') : '' }}</td>
                            <td>
                                @if ($row['skip'])<span class="badge b-gry">{{ __('Left out') }}</span>
                                @elseif ($row['errors'])<span class="red small">{{ implode(' ', $row['errors']) }}</span>
                                @else<span class="badge b-grn">OK</span>@endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <div class="savebar">
            <form method="POST" action="{{ route('corrections.import.forget') }}">@csrf<button type="submit" class="btn">{{ __('Upload another file') }}</button></form>
            @if ($check['bad'])<span class="small muted">{{ __('Rows with errors stay out of the draft.') }}</span>@endif
            <form method="POST" action="{{ route('corrections.import.load') }}">
                @csrf
                <button type="submit" class="btn p" @disabled(! $check['devices'])><x-icon name="check" size="15" /> {{ __('Make a draft with :count devices', ['count' => $check['devices']]) }}</button>
            </form>
        </div>
    @endif
@endsection
