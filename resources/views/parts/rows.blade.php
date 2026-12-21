{{-- Replacement rows: $rows (PartReplacement), $showDevice. --}}
<div class="tbl">
    <table>
        <thead>
            <tr>
                <th>{{ __('Date') }}</th>
                @if ($showDevice)<th>{{ __('Device') }}</th>@endif
                <th>{{ __('Part') }}</th><th>{{ __('Old → new') }}</th><th>{{ __('Reason') }}</th><th>{{ __('Who') }}</th><th>{{ __('Cost') }}</th><th>{{ __('Warranty until') }}</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($rows as $r)
                <tr>
                    <td>{{ $r->replaced_at->format('d.m.Y') }}</td>
                    @if ($showDevice)
                        <td>@if ($r->asset)<a href="{{ route('stock.show', $r->asset) }}">{{ $r->asset->product?->name }}</a><div class="small muted mono">{{ $r->asset->serial ?? $r->asset->inventory_number }}</div>@endif</td>
                    @endif
                    <td class="b">{{ $r->part_name }}@if ($r->part_number)<div class="small muted mono">{{ $r->part_number }}</div>@endif</td>
                    <td class="mono small">{{ $r->old_serial ?? '—' }} → {{ $r->new_serial ?? '—' }}
                        @if ($r->removed)<div><span class="badge {{ $r->removed === 'faulty' ? 'b-amb' : 'b-gry' }}">{{ __('removed.'.$r->removed) }}</span></div>@endif</td>
                    <td>{{ __('reason.'.$r->reason) }}</td>
                    <td class="small">{{ $r->performer?->name ?? $r->user?->name }}
                        @if ($r->service_request_id)<div class="muted">{{ __('Repair request') }}</div>@elseif ($r->maintenance_report_id)<div class="muted">{{ __('Maintenance') }}</div>@endif</td>
                    <td>{{ $r->cost !== null ? number_format((float) $r->cost, 0, '.', ' ') : '—' }}</td>
                    <td>@if ($r->warranty_until)<span class="{{ $r->warrantyEndsSoon() ? 'red' : '' }}">{{ $r->warranty_until->format('d.m.Y') }}</span>@else — @endif</td>
                </tr>
            @empty
                <tr><td colspan="8" class="empty">{{ __('No replacements yet.') }}</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
