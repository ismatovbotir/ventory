@extends('layouts.app')

@section('title', __('Replace part'))

@section('content')
    <div class="ph">
        <div>
            <h1>{{ __('Replace part') }}</h1>
            <div class="sub">{{ $asset->product->name }} · <span class="mono">{{ $asset->serial ?? $asset->inventory_number }}</span></div>
        </div>
        <div class="acts"><a class="btn" href="{{ route('stock.show', $asset) }}"><x-icon name="arrow-left" size="15" /> {{ __('Device') }}</a></div>
    </div>

    <form method="POST" action="{{ route('parts.store', $asset) }}" class="card">
        @csrf
        @if ($report)
            <input type="hidden" name="maintenance_report_id" value="{{ $report->id }}">
            <p class="hint">{{ __('Linked to the maintenance test of :date.', ['date' => $report->created_at->format('d.m.Y')]) }}</p>
        @endif

        <h3>{{ __('New part') }}</h3>
        <div class="fld">
            <label for="new_part_id">{{ __('From stock') }}</label>
            <select id="new_part_id" name="new_part_id">
                <option value="">— {{ __('Not from stock (bought separately)') }} —</option>
                @foreach ($units->groupBy('product_id') as $group)
                    <optgroup label="{{ $group->first()->product->name }}">
                        @foreach ($group as $unit)
                            <option value="{{ $unit->id }}" data-item="{{ $unit->product_id }}" @selected(old('new_part_id') === $unit->id)>{{ $unit->serial ? $unit->serial.' · ' : '' }}{{ $unit->inventory_number }} · {{ $unit->warehouse?->name }}</option>
                        @endforeach
                    </optgroup>
                @endforeach
            </select>
            @if ($units->isEmpty())<span class="hint">{{ __('No compatible spare parts in your warehouses.') }}</span>@endif
            @error('new_part_id')<span class="err-text">{{ $message }}</span>@enderror
        </div>
        <div class="row2">
            <div class="fld">
                <label for="part_id">{{ __('Spare part') }}</label>
                <select id="part_id" name="part_id">
                    <option value="">— {{ __('Type the name') }} —</option>
                    @foreach ($items as $it)<option value="{{ $it->id }}" @selected(old('part_id') === $it->id)>{{ $it->name }}@if ($it->part_number) · {{ $it->part_number }}@endif</option>@endforeach
                </select>
                @error('part_id')<span class="err-text">{{ $message }}</span>@enderror
            </div>
            @include('partials.field', ['name' => 'part_name', 'label' => __('Part name (not in the list)'), 'value' => old('part_name'), 'optional' => true])
        </div>
        <div class="row2">
            @include('partials.field', ['name' => 'new_serial', 'label' => __('New serial number (not from stock)'), 'value' => old('new_serial'), 'optional' => true])
            @include('partials.field', ['name' => 'part_number', 'label' => __('Part number'), 'value' => old('part_number'), 'optional' => true])
        </div>

        <h3>{{ __('Removed part') }}</h3>
        <div class="row2">
            <div class="fld">
                <label for="old_serial">{{ __('Old serial number') }}</label>
                <input id="old_serial" name="old_serial" value="{{ old('old_serial') }}" class="mono" maxlength="100" list="installed-parts">
                <datalist id="installed-parts">@foreach ($installed as $u)<option value="{{ $u->serial ?? $u->inventory_number }}">{{ $u->product->name }}</option>@endforeach</datalist>
            </div>
            <div class="fld">
                <label for="removed">{{ __('What happens to it') }}</label>
                <select id="removed" name="removed">
                    <option value="">— {{ __('Not recorded') }} —</option>
                    <option value="faulty" @selected(old('removed') === 'faulty')>{{ __('removed.faulty') }}</option>
                    <option value="scrapped" @selected(old('removed') === 'scrapped')>{{ __('removed.scrapped') }}</option>
                </select>
                @error('removed')<span class="err-text">{{ $message }}</span>@enderror
            </div>
        </div>
        <div class="fld">
            <label for="old_warehouse_id">{{ __('Warehouse for the faulty part') }}</label>
            <select id="old_warehouse_id" name="old_warehouse_id">
                <option value=""></option>
                @foreach ($warehouses as $wh)<option value="{{ $wh->id }}" @selected(old('old_warehouse_id') === $wh->id)>{{ $wh->name }}</option>@endforeach
            </select>
            @error('old_warehouse_id')<span class="err-text">{{ $message }}</span>@enderror
        </div>

        <h3>{{ __('Details') }}</h3>
        <div class="grid g4">
            <div class="fld">
                <label for="reason">{{ __('Reason') }}</label>
                <select id="reason" name="reason">
                    @foreach (\App\Models\PartReplacement::REASONS as $r)<option value="{{ $r }}" @selected(old('reason', $report ? 'test' : 'failure') === $r)>{{ __('reason.'.$r) }}</option>@endforeach
                </select>
            </div>
            @include('partials.field', ['name' => 'replaced_at', 'label' => __('Date'), 'type' => 'date', 'value' => old('replaced_at', today()->toDateString())])
            @include('partials.field', ['name' => 'cost', 'label' => __('Cost'), 'type' => 'number', 'step' => 'any', 'value' => old('cost'), 'optional' => true])
            @include('partials.field', ['name' => 'warranty_months', 'label' => __('Warranty, months'), 'type' => 'number', 'value' => old('warranty_months'), 'optional' => true])
        </div>
        <p class="hint">{{ __('Empty cost and warranty take the spare part\'s price and warranty.') }}</p>
        <button type="submit" class="btn p">{{ __('Save replacement') }}</button>
    </form>
    <script>
        // Choosing a unit from stock fills in its spare part.
        document.getElementById('new_part_id').addEventListener('change', e => {
            const item = e.target.selectedOptions[0]?.dataset.item;
            if (item) document.getElementById('part_id').value = item;
        });
    </script>
@endsection
