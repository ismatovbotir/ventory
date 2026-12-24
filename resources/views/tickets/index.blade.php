@extends('layouts.app')

@section('title', __('Tickets'))

@php($types = collect(\App\Models\Ticket::TYPES)->mapWithKeys(fn ($t) => [$t => __('ticket.type.'.$t)]))

@section('content')
    <div class="ph">
        <div>
            <h1>{{ __('Tickets') }}</h1>
            <div class="sub">{{ __('Requests from branches: device problems, consumables and new equipment') }}</div>
        </div>
        @can('tickets.open')
            <div class="acts"><button type="button" class="btn p" data-open-modal="ticket-modal"><x-icon name="plus" size="15" /> {{ __('New ticket') }}</button></div>
        @endcan
    </div>

    <div class="tabs">
        @foreach (['open' => __('Open'), 'mine' => __('Mine'), 'unassigned' => __('Nobody responsible'), 'closed' => __('Closed'), 'all' => __('All')] as $key => $label)
            <a href="{{ route('tickets.index', ['tab' => $key] + array_filter(\Illuminate\Support\Arr::except($filters, 'tab'))) }}" class="{{ $tab === $key ? 'on' : '' }}">{{ $label }} ({{ $counts[$key] }})</a>
        @endforeach
    </div>

    <form method="GET" class="filters">
        <input type="hidden" name="tab" value="{{ $tab }}">
        <select name="type" onchange="this.form.submit()" aria-label="{{ __('Type') }}">
            <option value="">{{ __('All types') }}</option>
            @foreach ($types as $key => $label)<option value="{{ $key }}" @selected(($filters['type'] ?? '') === $key)>{{ $label }}</option>@endforeach
        </select>
        <select name="branch" onchange="this.form.submit()" aria-label="{{ __('Branch') }}">
            <option value="">{{ __('All branches') }}</option>
            @foreach ($branches as $b)<option value="{{ $b->id }}" @selected(($filters['branch'] ?? '') === $b->id)>{{ $b->name }}</option>@endforeach
        </select>
        <select name="warehouse" onchange="this.form.submit()" aria-label="{{ __('Warehouse') }}">
            <option value="">{{ __('All warehouses') }}</option>
            @foreach ($warehouses as $w)<option value="{{ $w->id }}" @selected(($filters['warehouse'] ?? '') === $w->id)>{{ $w->name }}</option>@endforeach
        </select>
        <input name="q" value="{{ $filters['q'] ?? '' }}" placeholder="{{ __('Number, serial or text') }}" style="width:220px">
        <button type="submit" class="btn sm">{{ __('Search') }}</button>
    </form>

    <div class="tbl">
        <table>
            <thead>
                <tr><th>№</th><th>{{ __('Type') }}</th><th>{{ __('Subject') }}</th><th>{{ __('Branch') }}</th><th>{{ __('Status') }}</th><th>{{ __('Responsible') }}</th><th>{{ __('Opened') }}</th></tr>
            </thead>
            <tbody>
                @forelse ($tickets as $t)
                    <tr>
                        <td><a class="b" href="{{ route('tickets.show', $t) }}">{{ $t->code() }}</a>@if ($t->priority === 'high') <span class="badge b-red">{{ __('priority.high') }}</span>@endif</td>
                        <td>{{ $types[$t->type] }}</td>
                        <td>{{ $t->subject() }}@if ($t->description)<div class="small muted">{{ \Illuminate\Support\Str::limit($t->description, 80) }}</div>@endif</td>
                        <td><x-place-link :location="$t->branch" />@if ($t->warehouse)<div class="small muted"><x-place-link :location="$t->warehouse" /></div>@endif</td>
                        <td><span class="badge {{ \App\Models\Ticket::BADGES[$t->status] }}">{{ __('ticket.'.$t->status) }}</span></td>
                        <td>{{ $t->assignee?->name ?? '—' }}</td>
                        <td class="small muted">{{ $t->created_at->format('d.m.Y H:i') }}<div>{{ $t->opener?->name ?? $t->contact_name ?? __('source.'.$t->source) }}</div></td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="empty">{{ __('No tickets.') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    {{ $tickets->links('partials.pagination') }}

    @can('tickets.open')
        @php($type = old('type', request('type_new', 'device')))
        <x-form-modal id="ticket-modal" :title="__('New ticket')" :action="route('tickets.store')" :back="route('tickets.index')" :submit="__('Open ticket')"
            :open="$errors->any() || request()->has('new')">
            <div class="fld">
                <label for="type">{{ __('Type') }}</label>
                <select id="type" name="type" data-ticket-type>
                    @foreach ($types as $key => $label)<option value="{{ $key }}" @selected($type === $key)>{{ $label }}</option>@endforeach
                </select>
            </div>
            <div data-for="device consumables" @if ($type === 'equipment') hidden @endif>
                @include('partials.field', ['name' => 'asset', 'label' => __('Device: serial or inventory number'), 'value' => old('asset', request('asset')), 'optional' => true,
                    'hint' => __('Branch: taken from where the device is installed. For consumables the device is optional.')])
            </div>
            <div class="fld" data-for="consumables equipment" @if ($type === 'device') hidden @endif>
                <label for="branch_id">{{ __('Branch') }}</label>
                <select id="branch_id" name="branch_id">
                    @foreach ($branches as $b)<option value="{{ $b->id }}" @selected(old('branch_id', $filters['new'] ?? null) === $b->id)>{{ $b->name }}</option>@endforeach
                </select>
                @error('branch_id')<span class="err-text">{{ $message }}</span>@enderror
            </div>
            <div class="fld" data-for="consumables" @if ($type !== 'consumables') hidden @endif>
                <label for="consumable_id">{{ __('Item') }}</label>
                <select id="consumable_id" name="consumable_id">
                    <option value="">{{ __('Any that fits the device') }}</option>
                    @foreach ($consumables as $c)<option value="{{ $c->id }}" @selected(old('consumable_id') === $c->id)>{{ $c->name }}</option>@endforeach
                </select>
                @error('consumable_id')<span class="err-text">{{ $message }}</span>@enderror
            </div>
            <div class="fld" data-for="equipment" @if ($type !== 'equipment') hidden @endif>
                <label for="product_id">{{ __('Model') }}</label>
                <select id="product_id" name="product_id">
                    @foreach ($products as $p)<option value="{{ $p->id }}" @selected(old('product_id') === $p->id)>{{ $p->name }}</option>@endforeach
                </select>
                @error('product_id')<span class="err-text">{{ $message }}</span>@enderror
            </div>
            <div class="fld" data-for="consumables equipment" @if ($type === 'device') hidden @endif>
                <label for="quantity">{{ __('Quantity') }}</label>
                <input id="quantity" name="quantity" type="number" min="0.01" step="any" value="{{ old('quantity') }}" placeholder="{{ __('optional') }}">
                @error('quantity')<span class="err-text">{{ $message }}</span>@enderror
            </div>
            <div class="fld">
                <label for="priority">{{ __('Priority') }}</label>
                <select id="priority" name="priority">
                    @foreach (\App\Models\Ticket::PRIORITIES as $p)<option value="{{ $p }}" @selected(old('priority', 'normal') === $p)>{{ __('priority.'.$p) }}</option>@endforeach
                </select>
            </div>
            <div class="fld">
                <label for="description">{{ __('Description') }}</label>
                <textarea id="description" name="description" rows="3" maxlength="2000" placeholder="{{ __('What happened, or what is needed') }}">{{ old('description') }}</textarea>
                @error('description')<span class="err-text">{{ $message }}</span>@enderror
            </div>
        </x-form-modal>
        <script>
            document.querySelector('[data-ticket-type]')?.addEventListener('change', e => {
                document.querySelectorAll('#ticket-modal [data-for]').forEach(el => el.hidden = !el.dataset.for.split(' ').includes(e.target.value));
            });
        </script>
    @endcan
@endsection
