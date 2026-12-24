@extends('layouts.app')

@section('title', $sale->code())

@section('content')
    <div class="ph">
        <div>
            <h1>{{ __('Incoming sale') }} <span class="mono">{{ $sale->code() }}</span> <span class="badge {{ \App\Models\Sale::BADGES[$sale->status] }}">{{ __('sale.'.$sale->status) }}</span></h1>
            <div class="sub">{{ $sale->date->format('d.m.Y') }} · {{ $sale->sellerName() }}</div>
        </div>
        <div class="acts no-print">
            @if ($sale->stockReceipt)<a class="btn" href="{{ route('receipts.show', $sale->stockReceipt) }}">{{ __('Receipt document') }}</a>@endif
            @if ($sale->consumableReceipt)<a class="btn" href="{{ route('consumable-receipts.show', $sale->consumableReceipt) }}">{{ __('Consumable receipt') }}</a>@endif
            <button type="button" class="btn" onclick="window.print()"><x-icon name="printer" size="15" /> {{ __('Print') }}</button>
            <a class="btn" href="{{ route('purchases.index') }}"><x-icon name="arrow-left" size="15" /> {{ __('Incoming sales') }}</a>
        </div>
    </div>

    @foreach ($errors->all() as $message)<div class="flash err">{{ $message }}</div>@endforeach
    @if ($sale->status === 'rejected')<div class="flash err">{{ __('You rejected this sale') }}: {{ $sale->reject_reason }}</div>@endif

    @include('sales.document')

    @if ($sale->isSent())
        <div class="card mb16 no-print">
            <h3>{{ __('Accept') }}</h3>
            @if ($warehouses->isEmpty())
                {{ __('No warehouse is open to you: ask an administrator to accept this.') }}
            @else
                <p class="small muted" style="margin-top:0">{{ __('Check the devices and serial numbers against the delivery. After you accept, everything is in the warehouse and the document is closed.') }}</p>
                <form method="POST" action="{{ route('purchases.accept', $sale) }}">
                    @csrf
                    <input type="hidden" name="version" value="{{ $sale->version }}">
                    <div class="fld" style="max-width:360px">
                        <label for="warehouse_id">{{ __('To warehouse') }}</label>
                        <select id="warehouse_id" name="warehouse_id" required>@foreach ($warehouses as $w)<option value="{{ $w->id }}" @selected(old('warehouse_id') === $w->id)>{{ $w->name }}</option>@endforeach</select>
                    </div>
                    <div class="tbl mb16"><table>
                        <thead><tr><th>{{ __('In the seller’s document') }}</th><th>{{ __('In your company') }}</th></tr></thead>
                        <tbody>
                            @foreach (['products' => 'products', 'consumables' => 'goods'] as $kind => $field)
                                @foreach ($match[$kind] as $id => $m)
                                    @php($chosen = old($field.'.'.$id, $m['selected']))
                                    <tr>
                                        <td>{{ $items[$kind][$id]['name'] }}@if (! empty($items[$kind][$id]['brand'])) <span class="small muted">{{ $items[$kind][$id]['brand'] }}</span>@endif</td>
                                        <td><select name="{{ $field }}[{{ $id }}]" required aria-label="{{ $items[$kind][$id]['name'] }}">
                                            <option value="">—</option>
                                            @can('catalog.manage')<option value="new" @selected($chosen === 'new')>＋ {{ $kind === 'products' ? __('Add to the Model catalog') : __('Add to Consumables') }}</option>@endcan
                                            {{-- Only the client's items of the same category: an HP line can't become a scanner. --}}
                                            @foreach ($m['options'] as $o)<option value="{{ $o->id }}" @selected($chosen === $o->id)>{{ $o->name }}@if ($o instanceof \App\Models\Product && $o->brand) · {{ $o->brand->name }}@endif</option>@endforeach
                                        </select></td>
                                    </tr>
                                @endforeach
                            @endforeach
                        </tbody>
                    </table></div>
                    <button type="submit" class="btn p">{{ __('Accept') }}</button>
                </form>
            @endif
        </div>
        <div class="card no-print">
            <h3>{{ __('Reject') }}</h3>
            <form method="POST" action="{{ route('purchases.reject', $sale) }}">
                @csrf
                <input type="hidden" name="version" value="{{ $sale->version }}">
                <div class="fld" style="max-width:560px"><label for="reason">{{ __('Reason') }}</label><input id="reason" name="reason" value="{{ old('reason') }}" maxlength="1000" required><span class="hint">{{ __('The seller sees it, corrects the document and can send it again.') }}</span></div>
                <button type="submit" class="btn">{{ __('Reject') }}</button>
            </form>
        </div>
    @endif

    <div class="sign-lines">
        <div>{{ __('Handed over') }}: ____________________</div>
        <div>{{ __('Received') }}: ____________________</div>
    </div>
@endsection
