@php($canPrint = auth()->user()->can('stock.manage'))
{{-- Devices of one model, loaded into the window on Model catalog. Params: $product, $devices (the first 100), $total. --}}
<div class="tbl">
    <table>
        <thead><tr>@if ($canPrint)<th style="width:28px"><input type="checkbox" data-pick-all aria-label="{{ __('Select all') }}"></th>@endif<th>{{ __('ID') }}</th><th>{{ __('Serial number') }}</th><th>{{ __('Location') }}</th><th>{{ __('Responsible person') }}</th></tr></thead>
        <tbody>
            @forelse ($devices as $d)
                {{-- Location, spot (or the area when it is not the main one and there is no spot). --}}
                @php($inside = $d->spot?->name ?? ($d->area?->is_main ? null : $d->area?->name))
                <tr>
                    @if ($canPrint)<td><input type="checkbox" name="assets[]" value="{{ $d->id }}" form="devices-pick" aria-label="{{ $d->serial ?? $d->inventory_number }}"></td>@endif
                    <td><a class="mono small" href="{{ route('stock.show', $d) }}">{{ $d->inventory_number }}</a></td>
                    <td class="mono">{{ $d->serial ?? '—' }}</td>
                    <td>@if ($at = $d->warehouse ?? $d->branch)<x-place-link :location="$at" />{{ $inside ? ', '.$inside : '' }}@elseif ($d->parent){{ $d->placeName() }}@else<span class="muted">{{ $d->statusLabel() }}</span>@endif</td>
                    <td>@if ($d->responsible)<a href="{{ route('stock.index', ['employee' => $d->employee_id]) }}">{{ $d->responsible->name }}</a>@else<span class="muted">—</span>@endif</td>
                </tr>
            @empty
                <tr><td colspan="5" class="empty">{{ __('No devices yet.') }}</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
@if ($total > $devices->count())<p class="small muted">{{ __('The first :shown of :total devices are shown.', ['shown' => $devices->count(), 'total' => $total]) }}</p>@endif
