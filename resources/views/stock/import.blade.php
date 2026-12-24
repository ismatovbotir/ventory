@extends('layouts.app')

@section('title', __('Import devices'))

@section('content')
    <div class="ph">
        <div>
            <h1>{{ __('Import devices') }}</h1>
            <div class="sub">{{ __('Receive many devices from a CSV or Excel file. You will see every row before anything is saved.') }}</div>
        </div>
        <div class="acts">
            <a class="btn" href="{{ route('stock.import.template') }}"><x-icon name="download" size="15" /> {{ __('Download template') }}</a>
        </div>
    </div>

    @if ($rows === null)
        <form method="POST" action="{{ route('stock.import.preview') }}" enctype="multipart/form-data" class="card">
            @csrf
            <div class="fields">
            <div class="fld">
                <label for="warehouse_id">{{ __('Warehouse') }}</label>
                <select id="warehouse_id" name="warehouse_id" required>
                    @foreach ($warehouses as $warehouse)
                        <option value="{{ $warehouse->id }}">{{ $warehouse->name }}</option>
                    @endforeach
                </select>
                @error('warehouse_id')<span class="err-text">{{ $message }}</span>@enderror
            </div>
            <div class="fld">
                <label for="file">{{ __('File (.xlsx or .csv)') }}</label>
                <input id="file" type="file" name="file" accept=".xlsx,.csv" required>
                <span class="hint">{{ __('Columns: model, serial; optional: inventory_number, purchase_date, purchase_price, warranty_until, supplier, invoice_number. The model must be in the catalog (name or part number). Dates like 31.12.2026.') }}</span>
                @error('file')<span class="err-text">{{ $message }}</span>@enderror
            </div>
            </div>
            <button type="submit" class="btn p">{{ __('Check file') }}</button>
        </form>
    @else
        @php($bad = collect($rows)->filter(fn ($r) => $r['errors']))
        <div class="card mb16">
            <b>{{ $warehouse->name }}</b>:
            {{ count($rows) - $bad->count() }} {{ __('ready') }}@if ($bad->isNotEmpty()), <span class="red">{{ $bad->count() }} {{ __('with errors (will be skipped)') }}</span>@endif
        </div>

        <div class="tbl mb16">
            <table>
                <thead>
                    <tr><th>{{ __('Line') }}</th><th>{{ __('Model') }}</th><th>{{ __('Serial number') }}</th><th>{{ __('Inventory number') }}</th><th>{{ __('Warranty until') }}</th><th>{{ __('Check') }}</th></tr>
                </thead>
                <tbody>
                    @forelse ($rows as $row)
                        <tr>
                            <td class="muted">{{ $row['line'] }}</td>
                            <td>{{ $row['model'] ?? ($row['data']['model'] ?? '') }}</td>
                            <td class="mono">{{ $row['data']['serial'] }}</td>
                            <td class="mono">{{ $row['data']['inventory_number'] ?? __('auto') }}</td>
                            <td>{{ $row['data']['warranty_until'] ? \Illuminate\Support\Carbon::parse($row['data']['warranty_until'])->format('d.m.Y') : '' }}</td>
                            <td>
                                @if ($row['errors'])
                                    <span class="red small">{{ implode(' ', $row['errors']) }}</span>
                                @else
                                    <span class="badge b-grn">OK</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="empty">{{ __('The file has no rows.') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div style="display:flex;gap:8px">
            <a class="btn" href="{{ route('stock.import') }}">{{ __('Upload another file') }}</a>
            @if (count($rows) > $bad->count())
                <form method="POST" action="{{ route('stock.import.store') }}">
                    @csrf
                    <input type="hidden" name="token" value="{{ $token }}">
                    <button type="submit" class="btn p">{{ __('Receive :count devices', ['count' => count($rows) - $bad->count()]) }}</button>
                </form>
            @endif
        </div>
    @endif
@endsection
