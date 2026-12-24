{{-- Progress and the lists of a count, redrawn after every scan. Needs $doc, $groups. --}}
@php
    $found = collect(\App\Models\StocktakeItem::PRESENT)->sum(fn ($r) => $groups[$r]->count());
    $places = $groups->flatten(1)->contains(fn ($i) => $i->area_id !== null); // somebody scanned areas or spots
    $total = $found + $groups['missing']->count();
    $canScan = $doc->isCounting() && auth()->user()->can('stocktake.count');
    $canMove = ! $doc->isFinished() && auth()->user()->can('stocktake.finish');
    $badges = ['found' => 'b-grn', 'missing' => 'b-red', 'misplaced' => 'b-amb', 'relocated' => 'b-acc', 'elsewhere' => 'b-amb', 'moved' => 'b-acc', 'unknown' => 'b-gry', 'left' => 'b-gry'];
    $titles = ['missing' => $doc->isCounting() ? __('Not counted yet') : __('count.missing')];
@endphp
<div class="card mb16">
    <div style="display:flex;justify-content:space-between;align-items:baseline;gap:12px;flex-wrap:wrap">
        <div><b style="font-size:24px">{{ $found }}</b> <span class="muted">/ {{ $total }} {{ __('devices found') }}</span></div>
        <div class="small">
            @foreach ($groups as $key => $items)
                @if ($items->isNotEmpty() && $key !== 'found')<span class="badge {{ $badges[$key] }}">{{ $titles[$key] ?? __('count.'.$key) }}: {{ $items->count() }}</span>@endif
            @endforeach
        </div>
    </div>
    <progress value="{{ $found }}" max="{{ max(1, $total) }}" class="count-bar" aria-label="{{ __('devices found') }}"></progress>
</div>

@foreach ($groups as $key => $items)
    @continue($items->isEmpty())
    <h3 style="margin:18px 0 8px">{{ $titles[$key] ?? __('count.'.$key) }} <span class="badge {{ $badges[$key] }}">{{ $items->count() }}</span></h3>
    @if ($key === 'elsewhere' && $canMove)<p class="small muted" style="margin:0 0 8px">{{ __('Tick the devices that stay here: finishing moves them to this location.') }}</p>@endif
    @if ($key === 'misplaced' && $canMove)<p class="small muted" style="margin:0 0 8px">{{ __('Finishing the count gives the ticked devices the area or spot where they were seen.') }}</p>@endif
    @if ($key === 'unknown')<p class="small muted" style="margin:0 0 8px">{{ __('No device has this number. Add it with an opening balance if it is yours.') }}</p>@endif
    <div class="tbl mb16">
        <table>
            <thead><tr>
                @if (in_array($key, ['elsewhere', 'misplaced'], true) && $canMove)<th style="width:32px"></th>@endif
                <th>{{ __('Device') }}</th><th>{{ __('Inventory number') }}</th><th>{{ __('Status') }}</th><th>{{ __('Registered at') }}</th>@if ($places)<th>{{ __('Seen at') }}</th>@endif<th>{{ __('Counted') }}</th>
                @if ($canScan)<th class="no-print"></th>@endif
            </tr></thead>
            <tbody>
                @foreach ($items as $item)
                    @php($a = $item->asset)
                    <tr>
                        @if ($key === 'elsewhere' && $canMove)
                            <td>@if (in_array($a->status, \App\Models\Asset::PLACED, true))<input type="checkbox" form="finish-form" name="move[]" value="{{ $item->id }}" aria-label="{{ __('Move here') }}">@endif</td>
                        @endif
                        @if ($key === 'misplaced' && $canMove)
                            <td><input type="checkbox" form="finish-form" name="relocate[]" value="{{ $item->id }}" @checked(! old('reviewed') || in_array($item->id, old('relocate', []), true)) aria-label="{{ __('Correct the area or spot') }}"></td>
                        @endif
                        <td>@if ($a)<a href="{{ route('stock.show', $a) }}">{{ $a->product?->name }}</a> <span class="mono small">{{ $a->serial }}</span>@else<span class="mono">{{ $item->code }}</span>@endif</td>
                        <td class="mono small">{{ $a?->inventory_number ?? '—' }}</td>
                        <td>@if ($a)<span class="badge {{ \App\Models\Asset::BADGES[$a->status] }}">{{ $a->statusLabel() }}</span>@else — @endif</td>
                        <td class="small">{{ $item->place ?? $a?->placeName() ?? '—' }}</td>
                        @if ($places)<td class="small">{{ $item->seenAt() ?? '—' }}</td>@endif
                        <td class="small muted">{{ $item->scanned_at ? $item->scanned_at->format('d.m.Y H:i').' · '.$item->user?->name : '—' }}</td>
                        @if ($canScan)
                            <td class="no-print" style="text-align:right">
                                @if ($item->scanned_at)
                                    <form method="POST" action="{{ route('stocktakes.undo', [$doc, $item]) }}" data-scan>@csrf @method('DELETE')<button type="submit" class="btn sm" title="{{ __('Take back') }}" aria-label="{{ __('Take back') }}"><x-icon name="x" size="15" /></button></form>
                                @elseif ($key === 'missing')
                                    <form method="POST" action="{{ route('stocktakes.scan', $doc) }}" data-scan>@csrf<input type="hidden" name="item" value="{{ $item->id }}"><button type="submit" class="btn sm"><x-icon name="check" size="15" /> {{ __('Seen') }}</button></form>
                                @endif
                            </td>
                        @endif
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
@endforeach
@if ($groups->every->isEmpty())<div class="card empty">{{ __('No devices are registered here. Scan what you find.') }}</div>@endif
