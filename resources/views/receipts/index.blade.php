@extends('layouts.app')

@section('title', __('Receipts'))

@php($canManage = auth()->user()->can('stock.manage'))

@section('content')
    <div class="ph">
        <div>
            <h1>{{ __('Receipts') }}</h1>
            <div class="sub">{{ __('Receipt documents: every delivery with its devices') }}</div>
        </div>
        <div class="acts">
            {{-- Labels for the devices of the ticked (posted) receipts. --}}
            @if (Route::has('labels.index'))
                <button type="submit" form="receipts-pick" formaction="{{ route('labels.index') }}" class="btn" data-needs-pick disabled title="{{ __('Tick at least one receipt') }}">▦ {{ __('Print labels') }} <span data-picked></span></button>
            @endif
            @if ($canManage)<a class="btn p" href="{{ route('stock.create') }}">＋ {{ __('Receive devices') }}</a>@endif
        </div>
    </div>

    <form method="GET" class="filters">
        <select name="status" onchange="this.form.submit()" aria-label="{{ __('Status') }}">
            <option value="">{{ __('All statuses') }}</option>
            <option value="draft" @selected(($filters['status'] ?? '') === 'draft')>{{ __('receipt.draft') }}</option>
            <option value="posted" @selected(($filters['status'] ?? '') === 'posted')>{{ __('receipt.posted') }}</option>
        </select>
        <select name="warehouse" onchange="this.form.submit()" aria-label="{{ __('Warehouse') }}">
            <option value="">{{ __('All warehouses') }}</option>
            @foreach ($warehouses as $w)<option value="{{ $w->id }}" @selected(($filters['warehouse'] ?? '') === $w->id)>{{ $w->name }}</option>@endforeach
        </select>
        <input name="q" value="{{ $filters['q'] ?? '' }}" placeholder="{{ __('Number, invoice or INN') }}" style="width:220px">
        <button type="submit" class="btn sm">{{ __('Search') }}</button>
        @if (array_filter($filters))<a class="btn sm" href="{{ route('receipts.index') }}">{{ __('Reset') }}</a>@endif
    </form>

    <form id="receipts-pick" method="GET"></form>
    <div class="tbl">
        <table>
            <thead>
                <tr>
                    <th style="width:32px"><input type="checkbox" data-pick-all aria-label="{{ __('Select all') }}"></th>
                    <th>№</th><th>{{ __('Status') }}</th><th>{{ __('Date') }}</th><th>{{ __('Warehouse') }}</th><th>{{ __('Supplier INN') }}</th>
                    <th>{{ __('Invoice number') }}</th><th>{{ __('Devices') }}</th><th>{{ __('Amount') }}</th><th>{{ __('User') }}</th><th></th>
                </tr>
            </thead>
            <tbody>
                @forelse ($receipts as $r)
                    <tr>
                        <td>@unless ($r->isDraft())<input type="checkbox" name="receipts[]" value="{{ $r->id }}" form="receipts-pick" aria-label="{{ $r->code() }}">@endunless</td>
                        <td><a class="b" href="{{ route('receipts.show', $r) }}">{{ $r->code() }}</a></td>
                        <td><span class="badge {{ $r->isDraft() ? 'b-amb' : 'b-grn' }}">{{ __('receipt.'.$r->status) }}</span></td>
                        <td>{{ $r->date->format('d.m.Y') }}</td>
                        <td>{{ $r->warehouse->name }}</td>
                        <td class="mono">{{ $r->supplier_inn ?? '—' }}</td>
                        <td>{{ $r->invoice_number ?? '—' }}</td>
                        <td class="b">{{ $r->deviceCount() }}</td>
                        <td>{{ $r->total() ? number_format($r->total(), 0, '.', ' ') : '—' }}</td>
                        <td class="muted">{{ $r->user->name }}</td>
                        <td style="text-align:right">
                            @if ($canManage && $r->isDraft())<a class="btn sm" href="{{ route('receipts.edit', $r) }}">{{ __('Edit') }}</a>@endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="11" class="empty">{{ __('No receipts yet.') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    {{ $receipts->links('partials.pagination') }}
    <script>
        // Ticked receipts drive "Print labels".
        (() => {
            const boxes = () => [...document.querySelectorAll('input[name="receipts[]"]')];
            const show = () => { const n = boxes().filter(b => b.checked).length; document.querySelectorAll('[data-picked]').forEach(s => s.textContent = n ? `(${n})` : '');
                document.querySelectorAll('[data-needs-pick]').forEach(b => b.disabled = n === 0); };
            document.querySelector('[data-pick-all]')?.addEventListener('change', e => { boxes().forEach(b => b.checked = e.target.checked); show(); });
            boxes().forEach(b => b.addEventListener('change', show));
            show();
        })();
    </script>
@endsection
