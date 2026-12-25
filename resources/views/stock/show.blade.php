@extends('layouts.app')

@section('title', $asset->serial)

@php
    $allowed = collect(\App\Services\StockService::ACTIONS)->filter(fn ($from) => in_array($asset->status, $from, true))->keys()->all();
@endphp

@section('content')
    <div class="ph">
        <div>
            <h1 class="mono">{{ $asset->serial ?? $asset->inventory_number }}</h1>
            <div class="sub">{{ $asset->product->name }} · {{ $asset->product->category?->label() }}</div>
        </div>
        <div class="acts">
            <span class="badge {{ \App\Models\Asset::BADGES[$asset->status] }}">{{ $asset->statusLabel() }}</span>
            @can('stock.manage')
                <a class="btn" href="{{ route('labels.index', ['assets' => [$asset->id]]) }}">▦ {{ __('Print label') }}</a>
                @if ($asset->label_token)
                    <form method="POST" action="{{ route('labels.renew', $asset) }}" style="display:inline">@csrf<button type="submit" class="btn" title="{{ __('The old label stops working; print a new one.') }}"><x-icon name="undo" size="15" /> {{ __('New QR code') }}</button></form>
                @endif
            @endcan
            @can('handovers.manage')
                @if (! $reserved && in_array($asset->status, ['in_wh', 'installed'], true))<a class="btn" href="{{ route('handovers.create', ['assets' => [$asset->id]]) }}">⇆ {{ __('Hand over') }}</a>@endif
            @endcan
            @can('tickets.open')
                @if (! in_array($asset->status, ['written_off', 'returned'], true))<a class="btn" href="{{ route('tickets.index', ['new' => 1, 'asset' => $asset->inventory_number]) }}">✉ {{ __('Report a problem') }}</a>@endif
            @endcan
            @can('parts.replace')
                @if (! in_array($asset->status, ['written_off', 'returned'], true))<a class="btn" href="{{ route('parts.create', $asset) }}"><x-icon name="spare-part" size="15" /> {{ __('Replace part') }}</a>@endif
            @endcan
            <a class="btn" href="{{ route('stock.index') }}"><x-icon name="arrow-left" size="15" /> {{ __('Serial stock') }}</a>
        </div>
    </div>

    @if ($reserved)<div class="card mb16">{{ __('Waits for a badge in handover') }}: <a class="b" href="{{ route('handovers.show', $reserved) }}">{{ $reserved->code() }}</a> · {{ $reserved->employee?->name }}</div>@endif

    <div class="grid" style="grid-template-columns:minmax(0,1fr) 340px;align-items:start">
        <div>
            <div class="card">
                <div class="kv">
                    <div>{{ __('Inventory number') }}</div>
                    <div>
                        <span class="mono">{{ $asset->inventory_number }}</span>
                        @can('stock.manage')
                            <details class="inline-edit">
                                <summary class="small">{{ __('Change') }}</summary>
                                <form method="POST" action="{{ route('stock.renumber', $asset) }}" style="display:flex;gap:6px;margin-top:6px">
                                    @csrf @method('PUT')
                                    <input name="inventory_number" value="{{ old('inventory_number', $asset->inventory_number) }}" class="mono" maxlength="50" required aria-label="{{ __('Inventory number') }}">
                                    <button type="submit" class="btn sm">{{ __('Save') }}</button>
                                </form>
                                @error('inventory_number')<span class="err-text">{{ $message }}</span>@enderror
                            </details>
                        @endcan
                    </div>
                    <div>{{ __('ERP number') }}</div>
                    <div><span class="mono">{{ $asset->erp_number ?? '—' }}</span>
                        @can('stock.manage') <a class="small" href="{{ route('stock.erp', ['q' => $asset->inventory_number]) }}">{{ __('Change') }}</a>@endcan</div>
                    <div>{{ __('Brand') }}</div><div>{{ $asset->product->brand?->name ?? '—' }}</div>
                    <div>{{ __('Location') }}</div><div>{{ $asset->placeName() }}@if ($at = $asset->warehouse ?? $asset->branch) @if (\App\Support\Visibility::reaches(auth()->user(), $at->id))<a class="small" href="{{ route('locations.show', $at) }}">{{ __('Open') }} →</a>@endif @endif</div>
                    @if ($asset->status === \App\Models\Asset::INSTALLED)
                        <div>{{ __('Region') }}</div><div>{{ $asset->branch?->region?->label() }}</div>
                        <div>{{ __('Responsible person') }}</div><div>{{ $asset->responsible?->label() ?? '—' }}</div>
                        <div>{{ __('Install date') }}</div><div>{{ $asset->installed_at?->format('d.m.Y') ?? '—' }}</div>
                        <div>{{ __('Last verified') }}</div>
                        <div class="{{ $asset->lastSeen() && $asset->lastSeen() < now()->subDays(30) ? 'red b' : '' }}">
                            {{ $asset->verified_at ? $asset->verified_at->format('d.m.Y H:i') : __('Never') }}
                        </div>
                    @endif
                    <div>{{ __('Purchase date') }}</div><div>{{ $asset->purchase_date?->format('d.m.Y') ?? '—' }}</div>
                    <div>{{ __('Purchase price') }}</div><div>{{ $asset->purchase_price !== null ? number_format((float) $asset->purchase_price, 0, '.', ' ').' '.__('sum') : '—' }}</div>
                    @if ($asset->product->type !== \App\Models\Product::PART)
                        <div>{{ __('Put into use') }}</div>
                        <div>
                            {{ $asset->in_use_from?->format('d.m.Y') ?? '—' }}
                            @can('stock.manage')
                                <details class="inline-edit" @if ($errors->has('in_use_from')) open @endif>
                                    <summary class="small">{{ __('Change') }}</summary>
                                    <form method="POST" action="{{ route('stock.in-use', $asset) }}" style="display:flex;gap:6px;margin-top:6px">
                                        @csrf @method('PUT')
                                        <input type="date" name="in_use_from" value="{{ old('in_use_from', $asset->in_use_from?->toDateString()) }}" max="{{ today()->toDateString() }}" aria-label="{{ __('Put into use') }}">
                                        <button type="submit" class="btn sm">{{ __('Save') }}</button>
                                    </form>
                                    <span class="hint">{{ __('Filled by itself at the first install. Depreciation starts the month after.') }}</span>
                                    @error('in_use_from')<span class="err-text">{{ $message }}</span>@enderror
                                </details>
                            @endcan
                        </div>
                    @endif
                    @if ($wear = app(\App\Services\Depreciation::class)->of($asset))
                        <div>{{ __('Depreciation') }}</div><div>{{ rtrim(rtrim(number_format($wear['rate'], 2, '.', ''), '0'), '.') }}% {{ __('per year') }} · {{ number_format($wear['accumulated'], 0, '.', ' ') }} {{ __('sum') }}</div>
                        <div>{{ __('Residual value') }}</div><div class="b">{{ number_format($wear['residual'], 0, '.', ' ') }} {{ __('sum') }}@if ($wear['residual'] <= 0) <span class="badge b-gry">{{ __('Fully depreciated') }}</span>@endif</div>
                    @endif
                    <div>{{ __('Warranty until') }}</div>
                    <div class="{{ $asset->warranty_until?->isPast() ? 'red' : '' }}">{{ $asset->warranty_until?->format('d.m.Y') ?? '—' }}</div>
                    @if ($asset->receipt_id && $asset->receipt)
                        <div>{{ __('Receipt document') }}</div><div><a href="{{ route('receipts.show', $asset->receipt) }}">{{ $asset->receipt->code() }}</a> · {{ $asset->receipt->date->format('d.m.Y') }}</div>
                    @endif
                    <div>{{ __('Supplier') }}</div><div>@if ($asset->supplier_inn){{ __('INN') }} <span class="mono">{{ $asset->supplier_inn }}</span>@else{{ $asset->supplier ?? '—' }}@endif</div>
                    <div>{{ __('Invoice number') }}</div><div>{{ $asset->invoice_number ?? '—' }}</div>
                </div>
            </div>

            @include('maintenance.device', ['asset' => $asset, 'plan' => $plan, 'reports' => $reports])

            @if ($replacements->isNotEmpty())
                <h3 style="margin:18px 0 10px">{{ __('Replaced parts') }}</h3>
                @include('parts.rows', ['rows' => $replacements, 'showDevice' => false])
            @endif

            @if ($supplies->isNotEmpty())
                <h3 style="margin:18px 0 10px">{{ __('Consumables issued') }}</h3>
                @include('consumables.movements', ['rows' => $supplies, 'showItem' => true])
            @endif

            <h3 style="margin:18px 0 10px">{{ __('History') }}</h3>
            <div class="tbl">
                <table>
                    <thead>
                        <tr><th>{{ __('Date') }}</th><th>{{ __('Event') }}</th><th>{{ __('From') }}</th><th>{{ __('To') }}</th><th>{{ __('User') }}</th></tr>
                    </thead>
                    <tbody>
                        @foreach ($asset->movements as $move)
                            <tr>
                                <td class="small">{{ $move->created_at->format('d.m.Y H:i') }}</td>
                                <td>
                                    {{ $move->typeLabel() }}
                                    @if ($move->reason)<span class="badge b-gry">{{ __('return.'.$move->reason) }}</span>@endif
                                    @if ($move->comment)<div class="small muted">{{ $move->comment }}</div>@endif
                                </td>
                                <td>{{ $move->fromName() }}</td>
                                <td>{{ $move->toName() }}@if ($move->toEmployee)<div class="small muted">☺ {{ $move->toEmployee->name }}</div>@endif</td>
                                <td class="small">{{ $move->user?->name ?? '—' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>

        <div>
        @if ($asset->status === \App\Models\Asset::INSTALLED)
            @can('installed.verify')
                <form method="POST" action="{{ route('stock.verify') }}" class="card">
                    @csrf
                    <input type="hidden" name="assets[]" value="{{ $asset->id }}">
                    <h3>{{ __('On-site check') }}</h3>
                    <p class="small muted">{{ __('Press when you see the device in its place.') }}</p>
                    <button type="submit" class="btn p"><x-icon name="check" size="15" /> {{ __('Verify') }}</button>
                </form>
            @endcan
        @endif
        @can('stock.manage')
            @if ($allowed && ! $reserved)
                <form method="POST" action="{{ route('stock.move') }}" class="card move-form">
                    @csrf
                    <input type="hidden" name="assets[]" value="{{ $asset->id }}">
                    <h3>{{ __('Move or change') }}</h3>
                    @include('stock.move-fields', ['prefix' => 'one'])
                    <button type="submit" class="btn p">{{ __('Apply') }}</button>
                </form>
            @endif
        @endcan
        </div>
    </div>
@endsection
