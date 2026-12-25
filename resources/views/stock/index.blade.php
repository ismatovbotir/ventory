@extends('layouts.app')

@section('title', __('Devices'))

@php
    $user = auth()->user();
    $canManage = $user->can('stock.manage');
    $canVerify = $user->can('installed.verify');
    $canBranches = $user->can('branches.manage');
    $here = fn (array $p = []) => route('stock.index', array_filter($p + array_intersect_key($filters, array_flip(['q', 'status', 'product', 'days']))));
    $at = fn (array $p) => route('stock.index', $p); // tree links reset the filters
@endphp

@section('content')
    <div class="ph">
        <div>
            <h1>{{ __('Devices') }}</h1>
            <div class="sub">{{ __('Every device by serial number: where it is and what happened to it') }}</div>
        </div>
        <div class="acts">
            @if ($canBranches)<a class="btn" href="{{ route('locations.index', ['add' => 'branch']) }}">＋ {{ __('Add branch') }}</a>@endif
            @if ($canManage)
                <a class="btn" href="{{ route('stock.import') }}"><x-icon name="upload" size="15" /> {{ __('Import') }}</a>
                <a class="btn p" href="{{ route('stock.create') }}"><x-icon name="plus" size="15" /> {{ __('Receive devices') }}</a>
            @endif
        </div>
    </div>

    <div class="grid g5 mb16">
        @foreach (['in_wh', 'installed', 'faulty', 'in_service'] as $st)
            <a class="card kpi" href="{{ $here(['status' => $st, 'place' => $filters['place'] ?? null, 'region' => $filters['region'] ?? null]) }}">
                <div class="l">{{ __('status.'.$st) }}</div><div class="v">{{ $perStatus[$st] ?? 0 }}</div>
            </a>
        @endforeach
        <a class="card kpi" href="{{ route('stock.index', ['status' => 'installed', 'days' => 30]) }}">
            <div class="l">{{ __('Not verified for 30+ days') }}</div><div class="v {{ $unverified ? 'red' : '' }}">{{ $unverified }}</div>
        </a>
    </div>

    <div class="grid" style="grid-template-columns:260px minmax(0,1fr);align-items:start">
        <nav class="card tree" aria-label="{{ __('Places') }}">
            <a href="{{ $at([]) }}" class="{{ empty($filters['place']) && ! $region ? 'on' : '' }}"><span class="b">{{ __('All devices') }}</span></a>
            @if ($tree['warehouses']->isNotEmpty())
                <div class="tree-sec">{{ __('Warehouses') }}</div>
                @foreach ($tree['warehouses'] as $w)
                    <a href="{{ $at(['place' => 'wh:'.$w->id]) }}" class="br {{ $warehouse?->id === $w->id ? 'on' : '' }}"><span>{{ $w->name }}</span><span class="muted small">{{ $tree['perWarehouse'][$w->id] ?? 0 }}</span></a>
                @endforeach
            @endif
            <div class="tree-sec">{{ __('Regions and branches') }}</div>
            @forelse ($tree['regions'] as $r)
                @php($inRegion = $tree['branches']->where('region_id', $r->id))
                <a href="{{ $at(['region' => $r->id]) }}" class="{{ $region?->id === $r->id ? 'on' : '' }}">
                    <span>{{ $r->label() }}</span><span class="muted small">{{ $inRegion->sum(fn ($b) => $tree['perBranch'][$b->id] ?? 0) }}</span>
                </a>
                @foreach ($inRegion as $b)
                    <a href="{{ $at(['place' => 'br:'.$b->id]) }}" class="br {{ $branch?->id === $b->id ? 'on' : '' }}"><span>{{ $b->name }}</span><span class="muted small">{{ $tree['perBranch'][$b->id] ?? 0 }}</span></a>
                    @if ($branch?->id === $b->id && $b->areas->count() > 1)
                        @foreach ($b->areas as $a)<a href="{{ $at(['place' => 'br:'.$b->id, 'area' => $a->id]) }}" class="br {{ $area?->id === $a->id ? 'on' : '' }}" style="padding-left:34px"><span class="small">{{ $a->name }}</span><span class="muted small">{{ $perArea[$a->id] ?? 0 }}</span></a>@endforeach
                    @endif
                @endforeach
            @empty
                <div class="muted small">{{ __('No branches yet.') }}</div>
            @endforelse
        </nav>

        <div>
            @if ($branch)
                <div class="card mb16">
                    <div class="ph" style="margin:0 0 10px">
                        <h3 style="margin:0"><x-place-link :location="$branch" /></h3>
                        @if ($canBranches)<a class="btn sm" href="{{ route('locations.index', ['edit' => $branch->id]) }}">{{ __('Edit') }}</a>@endif
                    </div>
                    <div class="kv" style="margin:0">
                        <div>{{ __('Region') }}</div><div>{{ $branch->region->label() }}@if ($branch->city) · {{ $branch->city->label() }}@endif</div>
                        <div>{{ __('Address') }}</div><div>{{ $branch->address ?? '—' }}@if ($branch->map_url) · <a href="{{ $branch->map_url }}" target="_blank" rel="noopener noreferrer">{{ __('Open on map') }} ↗</a>@endif</div>
                        <div>{{ __('Served by warehouse') }}</div><div><x-place-link :location="$branch->servingWarehouse" /></div>
                        <div>{{ __('Responsible person') }}</div><div>{{ $branch->responsible?->label() ?? '—' }}</div>
                        <div>{{ __('Areas and spots') }}</div>
                        <div>
                            @foreach ($branch->areas as $a)
                                <div><b>{{ $a->name }}</b> <span class="small muted">{{ collect([$a->size !== null ? (float) $a->size.' '.__('m²') : null, $a->responsible?->name, $a->spots->pluck('name')->implode(', ')])->filter()->implode(' · ') }}</span></div>
                            @endforeach
                            <a class="small" href="{{ route('locations.show', $branch) }}">{{ $canBranches ? __('Change') : __('Open') }}</a>
                        </div>
                    </div>
                </div>
            @elseif ($region)
                <div class="card mb16">
                    <h3 style="margin:0 0 6px">{{ $region->label() }}</h3>
                    <div class="small muted">{{ __('Branches') }}: {{ $tree['branches']->where('region_id', $region->id)->count() }} · {{ __('Warehouses in the region') }}: {{ $tree['warehouses']->where('region_id', $region->id)->pluck('name')->implode(', ') ?: '—' }}</div>
                </div>
            @elseif ($warehouse)
                <div class="card mb16"><h3 style="margin:0"><x-place-link :location="$warehouse" /></h3></div>
            @endif

            <form method="GET" class="filters">
                @if (! empty($filters['place']))<input type="hidden" name="place" value="{{ $filters['place'] }}">@endif
                @if ($area)<input type="hidden" name="area" value="{{ $area->id }}">@endif
                @if ($spot)<input type="hidden" name="spot" value="{{ $spot->id }}"><a class="badge b-acc" href="{{ $at(['place' => 'br:'.$branch->id, 'area' => $area->id]) }}" title="{{ __('Reset') }}">{{ $area->name }} · {{ $spot->name }} ✕</a>@endif
                @if ($person)<input type="hidden" name="employee" value="{{ $person->id }}"><span class="badge b-acc">{{ __('Responsible person') }}: {{ $person->name }} <a href="{{ $at([]) }}" aria-label="{{ __('Remove') }}">×</a></span>@endif
                @if (! empty($filters['region']))<input type="hidden" name="region" value="{{ $filters['region'] }}">@endif
                <input name="q" value="{{ $filters['q'] ?? '' }}" placeholder="{{ __('Serial, inventory number, model or person') }}" style="width:260px" autofocus>
                <select name="status" onchange="this.form.submit()" aria-label="{{ __('Status') }}">
                    <option value="">{{ __('All statuses') }}</option>
                    @foreach (\App\Models\Asset::STATUSES as $status)
                        <option value="{{ $status }}" @selected(($filters['status'] ?? '') === $status)>{{ __('status.'.$status) }}</option>
                    @endforeach
                </select>
                <select name="product" onchange="this.form.submit()" aria-label="{{ __('Model') }}">
                    <option value="">{{ __('All models') }}</option>
                    @foreach ($products as $product)
                        <option value="{{ $product->id }}" @selected(($filters['product'] ?? '') === $product->id)>{{ $product->name }}</option>
                    @endforeach
                </select>
                <label class="check">{{ __('Not verified for') }} <input type="number" name="days" min="1" max="3650" value="{{ $filters['days'] ?? '' }}" style="width:70px"> {{ __('days') }}</label>
                <button type="submit" class="btn sm">{{ __('Search') }}</button>
                <span class="muted small">{{ __('Found') }}: {{ $assets->total() }}</span>
            </form>

            <div class="tbl">
                <table class="nw">
                    <thead>
                        <tr>
                            @if ($canManage || $canVerify)<th class="pin pin-box"></th>@endif
                            <th class="pin {{ $canManage || $canVerify ? 'pin-2' : '' }}">{{ __('Serial number') }}</th><th>{{ __('Model') }}</th><th>{{ __('Status') }}</th><th>{{ __('Location') }}</th>
                            <th>{{ __('Responsible person') }}</th><th>{{ __('Last verified') }}</th><th>{{ __('Last event') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($assets as $asset)
                            @php($last = $asset->movements->first())
                            <tr>
                                @if ($canManage || $canVerify)<td class="pin pin-box"><input type="checkbox" name="assets[]" value="{{ $asset->id }}" form="bulk" aria-label="{{ $asset->serial ?? $asset->inventory_number }}"></td>@endif
                                <td class="pin {{ $canManage || $canVerify ? 'pin-2' : '' }}"><a class="mono b" href="{{ route('stock.show', $asset) }}">{{ $asset->serial ?? '—' }}</a><div class="small muted mono">{{ $asset->inventory_number }}</div></td>
                                <td>{{ $asset->product->name }}<div class="small muted">{{ $asset->product->category?->label() }}</div></td>
                                <td><span class="badge {{ \App\Models\Asset::BADGES[$asset->status] }}">{{ $asset->statusLabel() }}</span></td>
                                <td>{{ $asset->placeName() }}@if ($asset->branch)<div class="small muted">{{ $asset->branch->region?->label() }}</div>@endif</td>
                                <td>{{ $asset->responsible?->name ?? '—' }}</td>
                                @if ($asset->status === 'installed')@include('installed.seen')@else<td class="muted">—</td>@endif
                                <td class="small">@if ($last){{ $last->typeLabel() }}<div class="muted">{{ $last->created_at->format('d.m.Y H:i') }}</div>@endif</td>
                            </tr>
                        @empty
                            <tr><td colspan="8" class="empty">{{ __('No devices yet.') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            {{ $assets->links('partials.pagination') }}

            @if (($canManage || $canVerify) && $assets->isNotEmpty())
                <form id="bulk" method="POST" action="{{ route('stock.move') }}" class="card move-form bulk-bar">
                    @csrf
                    <div class="b">{{ __('With selected devices') }}</div>
                    @if ($canManage)
                        @include('stock.move-fields', ['allowed' => $actions, 'prefix' => 'bulk'])
                        <button type="submit" class="btn p">{{ __('Apply') }}</button>
                        @can('handovers.manage')<button type="submit" class="btn" formaction="{{ route('handovers.create') }}" formmethod="get" formnovalidate><x-icon name="handover" size="15" /> {{ __('Hand over') }}</button>@endcan
                        <button type="submit" class="btn" formaction="{{ route('labels.index') }}" formmethod="get" formnovalidate><x-icon name="qr-code" size="15" /> {{ __('Print labels') }}</button>
                    @endif
                    @if ($canVerify)
                        <div class="fld"><label for="verify-comment">{{ __('On-site check') }}</label><input id="verify-comment" name="comment" maxlength="1000" placeholder="{{ __('Comment') }}"></div>
                        <button type="submit" class="btn" formaction="{{ route('stock.verify') }}" formnovalidate><x-icon name="check" size="15" /> {{ __('Verify selected') }}</button>
                    @endif
                </form>
            @endif

            @if ($branch && $issues->isNotEmpty())
                <h3 style="margin-top:18px">{{ __('Consumables issued') }}</h3>
                @include('consumables.movements', ['rows' => $issues, 'showItem' => true])
            @endif
        </div>
    </div>
@endsection
