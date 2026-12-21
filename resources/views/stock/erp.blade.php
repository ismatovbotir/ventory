@extends('layouts.app')

@section('title', __('ERP numbers'))

@section('content')
    <div class="ph">
        <div>
            <h1>{{ __('ERP numbers') }}</h1>
            <div class="sub">{{ __('Match devices with the inventory numbers of your ERP: find a device by serial or ID, enter its ERP number.') }}</div>
        </div>
    </div>

    <form method="GET" class="filters">
        <input name="q" value="{{ $q }}" class="mono" style="width:360px" placeholder="{{ __('Serial, inventory number or ID: scan or type') }}" aria-label="{{ __('Search') }}" @if ($found->isEmpty()) autofocus @endif autocomplete="off">
        <button type="submit" class="btn sm">{{ __('Search') }}</button>
    </form>

    @if ($q !== '')
        <div class="tbl mb16">
            <table>
                <thead><tr><th>{{ __('Model') }}</th><th>{{ __('Serial number') }}</th><th>{{ __('Inventory number') }}</th><th>{{ __('Location') }}</th><th style="width:340px">{{ __('ERP number') }}</th></tr></thead>
                <tbody>
                    @forelse ($found as $asset)
                        <tr>
                            <td>{{ $asset->product->name }}</td>
                            <td class="mono">{{ $asset->serial ?? '—' }}</td>
                            <td class="mono"><a href="{{ route('stock.show', $asset) }}">{{ $asset->inventory_number }}</a></td>
                            <td>{{ $asset->placeName() }}</td>
                            <td>
                                <form method="POST" action="{{ route('stock.erp.update', $asset) }}" style="display:flex;gap:6px">
                                    @csrf @method('PUT')
                                    <input name="erp_number" value="{{ old('erp_number', $asset->erp_number) }}" class="mono" maxlength="100" aria-label="{{ __('ERP number') }}" @if ($loop->first) autofocus @endif autocomplete="off">
                                    <button type="submit" class="btn sm p">{{ __('Save') }}</button>
                                </form>
                                @error('erp_number')<span class="err-text">{{ $message }}</span>@enderror
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="empty">{{ __('No device found for :code.', ['code' => $q]) }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    @endif

    <div class="card">
        <h3>{{ __('Recently matched') }}</h3>
        @if ($recent->isEmpty())
            <p class="muted small">{{ __('Nothing matched yet.') }}</p>
        @else
            <div class="tbl"><table>
                <thead><tr><th>{{ __('Date') }}</th><th>{{ __('Model') }}</th><th>{{ __('Serial number') }}</th><th>{{ __('Inventory number') }}</th><th>{{ __('ERP number') }}</th><th>{{ __('User') }}</th></tr></thead>
                <tbody>
                    @foreach ($recent as $m)
                        <tr>
                            <td class="small muted">{{ $m->created_at->format('d.m.Y H:i') }}</td>
                            <td>{{ $m->asset->product->name }}</td>
                            <td class="mono">{{ $m->asset->serial ?? '—' }}</td>
                            <td class="mono"><a href="{{ route('stock.show', $m->asset) }}">{{ $m->asset->inventory_number }}</a></td>
                            <td class="mono">{{ $m->comment }}</td>
                            <td class="muted small">{{ $m->user?->name }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table></div>
        @endif
    </div>
@endsection
