@extends('layouts.app')

@section('title', __('Service centers'))

@php($canLink = auth()->user()->can('service.partners'))

@section('content')
    <div class="ph">
        <div>
            <h1>{{ __('Service centers') }}</h1>
            <div class="sub">{{ __('Find a service center for your equipment and connect to send repairs') }}</div>
        </div>
        @if ($canLink)<div class="acts"><button type="button" class="btn p" data-open-modal="outside-modal">＋ {{ __('Center outside Ventory') }}</button></div>@endif
    </div>

    <h3>{{ __('Your service centers') }}</h3>
    <div class="tbl mb16">
        <table>
            <thead><tr><th>{{ __('Service center') }}</th><th>{{ __('Status') }}</th><th>{{ __('Maintenance tests') }}</th><th></th></tr></thead>
            <tbody>
                @forelse ($links as $link)
                    <tr>
                        <td class="b">
                            {{ $link->centerName() }}
                            @if ($link->isOutside())<span class="badge b-gry">{{ __('Outside Ventory') }}</span>@endif
                            @if ($link->phone)<div class="small muted">{{ $link->phone }}@if ($link->address) · {{ $link->address }}@endif</div>@endif
                        </td>
                        <td><span class="badge {{ $link->status === 'active' ? 'b-grn' : 'b-amb' }}">{{ __('link.'.$link->status) }}</span></td>
                        <td>
                            @if ($link->isOutside())
                                <span class="muted">—</span>
                            @elseif ($canLink)
                                <form method="POST" action="{{ route('centers.maintenance', $link) }}" class="link-maint">
                                    @csrf @method('PUT')
                                    <label class="chk"><input type="hidden" name="maintenance" value="0"><input type="checkbox" name="maintenance" value="1" @checked($link->maintenance)> {{ __('Allowed at:') }}</label>
                                    <div class="small">
                                        @foreach ($branches as $b)
                                            <label class="chk" style="display:inline-flex;margin-right:10px"><input type="checkbox" name="branches[]" value="{{ $b->id }}" @checked($link->branches->contains('id', $b->id))> {{ $b->name }}</label>
                                        @endforeach
                                    </div>
                                    <div class="small muted">{{ __('The center runs every test there, unless you choose otherwise on') }} <a href="{{ route('mtemplates.index') }}">{{ __('Maintenance templates') }}</a>.</div>
                                    <button type="submit" class="btn sm">{{ __('Save') }}</button>
                                </form>
                                <form method="POST" action="{{ route('centers.parts', $link) }}" style="margin-top:6px">
                                    @csrf @method('PUT')
                                    <label class="chk"><input type="hidden" name="parts" value="0"><input type="checkbox" name="parts" value="1" @checked($link->parts) onchange="this.form.submit()"> {{ __('May use our spare parts') }}</label>
                                </form>
                            @else
                                {{ $link->maintenance ? $link->branches->pluck('name')->implode(', ') : __('No') }}
                            @endif
                        </td>
                        <td style="text-align:right">
                            @if ($canLink)
                                <form method="POST" action="{{ route('centers.end', $link) }}">@csrf<button type="submit" class="btn sm">{{ __('Disconnect') }}</button></form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="empty">{{ __('No service centers yet. Find one below or add one outside Ventory.') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div>
        <div>
            <h3>{{ __('Find a service center') }}</h3>
            <form method="GET" class="filters">
                <select name="region" aria-label="{{ __('Region') }}">
                    <option value="">{{ __('All regions') }}</option>
                    @foreach ($regions as $r)<option value="{{ $r->id }}" @selected((string) ($filters['region'] ?? '') === (string) $r->id)>{{ $r->label() }}</option>@endforeach
                </select>
                <select name="product" aria-label="{{ __('Model') }}">
                    <option value="">{{ __('Any of your models') }}</option>
                    @foreach ($products as $p)<option value="{{ $p->id }}" @selected(($filters['product'] ?? '') === $p->id)>{{ $p->name }}</option>@endforeach
                </select>
                <select name="category" aria-label="{{ __('Category') }}">
                    <option value="">{{ __('All categories') }}</option>
                    @foreach ($categories as $c)
                        <option value="{{ $c->id }}" @selected((string) ($filters['category'] ?? '') === (string) $c->id)>{{ $c->label() }}</option>
                        @foreach ($c->children as $child)<option value="{{ $child->id }}" @selected((string) ($filters['category'] ?? '') === (string) $child->id)>— {{ $child->label() }}</option>@endforeach
                    @endforeach
                </select>
                <select name="brand" aria-label="{{ __('Brand') }}">
                    <option value="">{{ __('All brands') }}</option>
                    @foreach ($brands as $b)<option value="{{ $b->id }}" @selected((string) ($filters['brand'] ?? '') === (string) $b->id)>{{ $b->name }}</option>@endforeach
                </select>
                <button type="submit" class="btn sm">{{ __('Search') }}</button>
            </form>
            <p class="small muted">{{ __('Ventory checks what each center repairs and sets a support level: Authorized, Certified or Basic. The best match is first.') }}</p>

            @forelse ($results as $row)
                @php($center = $row['center'])
                <div class="card mb16">
                    <div style="display:flex;justify-content:space-between;gap:12px;align-items:flex-start;flex-wrap:wrap">
                        <div>
                            <div class="b" style="font-size:16px">{{ $center->name }} @include('service.level', ['coverage' => $row['coverage']])</div>
                            <div class="small muted">
                                {{ $row['company']?->phone }}@if ($row['company']?->address) · {{ $row['company']->address }}@endif
                                @if ($row['profile']?->hours) · {{ $row['profile']->hours }}@endif
                            </div>
                            <div class="small" style="margin-top:6px">
                                @foreach ($row['items']->sortByDesc(fn ($c) => $c->rank()) as $item)
                                    <span style="margin-right:8px">{{ $item->label() }} @include('service.level', ['coverage' => $item])</span>
                                @endforeach
                            </div>
                            @if ($row['profile']?->description)<p class="small muted" style="margin:6px 0 0">{{ $row['profile']->description }}</p>@endif
                        </div>
                        <div>
                            @if (isset($linked[$center->id]))
                                <span class="badge {{ $linked[$center->id] === 'active' ? 'b-grn' : 'b-amb' }}">{{ __('link.'.$linked[$center->id]) }}</span>
                            @elseif ($canLink)
                                <details class="connect">
                                    <summary class="btn sm p">{{ __('Connect') }}</summary>
                                    <form method="POST" action="{{ route('centers.connect', $center) }}" class="card" style="margin-top:6px;min-width:240px">
                                        @csrf
                                        <label class="chk"><input type="checkbox" name="maintenance" value="1"> {{ __('Also allow maintenance tests at:') }}</label>
                                        @foreach ($branches as $b)
                                            <label class="chk" style="margin-left:18px"><input type="checkbox" name="branches[]" value="{{ $b->id }}"> {{ $b->name }}</label>
                                        @endforeach
                                        <button type="submit" class="btn sm p">{{ __('Send request') }}</button>
                                    </form>
                                </details>
                            @endif
                        </div>
                    </div>
                </div>
            @empty
                <div class="card empty">{{ __('No checked service centers match. Try another region or equipment.') }}</div>
            @endforelse
        </div>

    </div>

    @if ($canLink)
        <x-form-modal id="outside-modal" :title="__('Center outside Ventory')" :action="route('centers.outside')" :back="route('centers.index')">
            <p class="small muted" style="margin-top:0">{{ __('You track the repair statuses yourself.') }}</p>
            @include('partials.field', ['name' => 'name', 'label' => __('Name')])
            @include('partials.field', ['name' => 'phone', 'label' => __('Phone'), 'optional' => true])
            @include('partials.field', ['name' => 'address', 'label' => __('Address'), 'optional' => true])
        </x-form-modal>
    @endif
@endsection
