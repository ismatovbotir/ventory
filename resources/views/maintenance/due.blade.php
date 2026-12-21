{{-- Due cell for a plan row: date and/or counter. Params: row (from MaintenanceService::due). --}}
@php($c = $row['counter'])
<td class="{{ $row['status'] === 'overdue' ? 'red b' : ($row['status'] === 'soon' ? 'b' : 'muted') }}">
    {{ $row['due']?->format('d.m.Y') ?? '—' }}
    @if ($c && $c['current'] !== null)
        <div class="small">{{ $c['since'] + 0 }} / {{ $row['template']->counter_every + 0 }} {{ $c['unit'] }}</div>
    @endif
</td>
