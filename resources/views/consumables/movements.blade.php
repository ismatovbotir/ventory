{{-- Consumable movements table. Params: rows, showItem (bool). --}}
<div class="tbl">
    <table>
        <thead>
            <tr>
                <th>{{ __('Date') }}</th><th>{{ __('Event') }}</th>@if ($showItem)<th>{{ __('Item') }}</th>@endif
                <th>{{ __('From') }}</th><th>{{ __('To') }}</th><th>{{ __('Quantity') }}</th><th>{{ __('User') }}</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($rows as $m)
                <tr>
                    <td class="muted">{{ $m->created_at->format('d.m.Y H:i') }}</td>
                    <td>{{ $m->typeLabel() }}@if ($m->comment)<div class="small muted">{{ $m->comment }}</div>@endif</td>
                    @if ($showItem)<td><a href="{{ route('consumables.show', $m->consumable) }}">{{ $m->consumable->name }}</a></td>@endif
                    <td>
                        {{ $m->fromWarehouse?->name ?? ($m->supplier_inn ? __('INN').' '.$m->supplier_inn : ($m->supplier ?: '—')) }}
                        @if ($m->invoice_number)<div class="small muted">№ {{ $m->invoice_number }}</div>@endif
                    </td>
                    <td>
                        {{ $m->toWarehouse?->name ?? $m->branch?->name ?? '—' }}
                        @if ($m->asset)<div class="small"><a class="mono" href="{{ route('stock.show', $m->asset) }}">{{ $m->asset->serial }}</a></div>@endif
                    </td>
                    <td class="b">{{ \App\Models\Consumable::qty($m->quantity) }} {{ ($m->consumable ?? $item ?? null)?->unit?->label() }}</td>
                    <td class="muted">{{ $m->user->name }}</td>
                </tr>
            @empty
                <tr><td colspan="{{ $showItem ? 7 : 6 }}" class="empty">{{ __('No movements yet.') }}</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
