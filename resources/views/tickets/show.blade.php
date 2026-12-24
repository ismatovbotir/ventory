@extends('layouts.app')

@section('title', $ticket->code())

@php($open = $ticket->isOpen())

@section('content')
    <div class="ph">
        <div>
            <h1>{{ __('Ticket') }} {{ $ticket->code() }} <span class="badge {{ \App\Models\Ticket::BADGES[$ticket->status] }}">{{ __('ticket.'.$ticket->status) }}</span>
                @if ($ticket->priority === 'high')<span class="badge b-red">{{ __('priority.high') }}</span>@endif</h1>
            <div class="sub">{{ __('ticket.type.'.$ticket->type) }} · <x-place-link :location="$ticket->branch" />@if ($ticket->warehouse) → <x-place-link :location="$ticket->warehouse" />@endif · {{ $ticket->created_at->format('d.m.Y H:i') }}</div>
        </div>
        <div class="acts"><a class="btn" href="{{ route('tickets.index') }}"><x-icon name="arrow-left" size="15" /> {{ __('Tickets') }}</a></div>
    </div>

    @foreach ($errors->all() as $message)<div class="flash err">{{ $message }}</div>@endforeach

    <div class="grid" style="grid-template-columns:minmax(0,1fr) 340px;align-items:start">
        <div>
            <div class="card mb16">
                <div class="kv" style="margin:0">
                    <div>{{ __('Type') }}</div><div class="b">{{ __('ticket.type.'.$ticket->type) }}</div>
                    @if ($ticket->type === 'consumables')
                        {{-- From a scanned device: just its ID; the item is chosen when issuing. --}}
                        @if ($ticket->asset)<div>{{ __('Scanned device ID') }}</div><div class="mono"><a href="{{ route('stock.show', $ticket->asset) }}">{{ $ticket->asset->inventory_number }}</a></div>@endif
                        @if ($ticket->consumable)<div>{{ __('Item') }}</div><div>{{ $ticket->consumable->name }}@if ($ticket->quantity) × {{ $ticket->quantity + 0 }}@endif</div>@endif
                    @elseif ($ticket->type === 'equipment')
                        <div>{{ __('Model') }}</div><div>{{ $ticket->subject() }}</div>
                    @endif
                    <div>{{ __('Description') }}</div><div style="white-space:pre-line">{{ $ticket->description ?? '—' }}</div>
                    <div>{{ __('Opened by') }}</div>
                    <div>{{ $ticket->opener?->name ?? $ticket->contact_name ?? '—' }} · {{ __('source.'.$ticket->source) }}@if ($ticket->contact_phone) · {{ $ticket->contact_phone }}@endif</div>
                    <div>{{ __('Responsible') }}</div><div class="b">{{ $ticket->assignee?->name ?? '—' }}</div>
                    @if ($ticket->serviceRequest)
                        <div>{{ __('Service request') }}</div><div><a href="{{ route('service.show', $ticket->serviceRequest) }}">{{ $ticket->serviceRequest->code() }}</a> · {{ $ticket->serviceRequest->statusLabel() }}</div>
                    @endif
                    @if ($ticket->closed_at)<div>{{ __('Closed') }}</div><div>{{ $ticket->closed_at->format('d.m.Y H:i') }}</div>@endif
                </div>
            </div>

            @if ($ticket->type === 'device' && $ticket->asset)
                @php($a = $ticket->asset)
                <div class="card mb16">
                    <h3>{{ __('Device') }}</h3>
                    <div class="kv" style="margin:0">
                        <div>{{ __('Model') }}</div><div><a href="{{ route('stock.show', $a) }}">{{ $a->product->name }}</a>@if ($a->product->brand) · {{ $a->product->brand->name }}@endif</div>
                        <div>{{ __('Category') }}</div><div>{{ $a->product->category?->label() ?? '—' }}</div>
                        <div>{{ __('Serial number') }}</div><div class="mono">{{ $a->serial ?? '—' }}</div>
                        <div>{{ __('Inventory number') }}</div><div class="mono">{{ $a->inventory_number }}</div>
                        @if ($a->erp_number)<div>{{ __('ERP number') }}</div><div class="mono">{{ $a->erp_number }}</div>@endif
                        <div>{{ __('Status') }}</div><div><span class="badge {{ \App\Models\Asset::BADGES[$a->status] ?? 'b-gry' }}">{{ $a->statusLabel() }}</span></div>
                        <div>{{ __('Location') }}</div><div>{{ $a->placeName() }}</div>
                        @if ($a->responsible)<div>{{ __('Responsible') }}</div><div>{{ $a->responsible->label() }}</div>@endif
                        @if ($a->installed_at)<div>{{ __('Installed') }}</div><div>{{ $a->installed_at->format('d.m.Y') }}</div>@endif
                        <div>{{ __('Warranty until') }}</div><div>{{ $a->warranty_until?->format('d.m.Y') ?? '—' }}@if ($a->warranty_until?->isFuture()) <span class="badge b-grn">{{ __('Under warranty') }}</span>@endif</div>
                    </div>
                </div>
            @endif

            <h3>{{ __('History') }}</h3>
            <div class="tbl mb16">
                <table>
                    <thead><tr><th>{{ __('Date') }}</th><th>{{ __('Event') }}</th><th>{{ __('Comment') }}</th><th>{{ __('User') }}</th></tr></thead>
                    <tbody>
                        @foreach ($ticket->events as $e)
                            <tr>
                                <td class="muted small">{{ $e->created_at->format('d.m.Y H:i') }}</td>
                                <td>{{ $e->label() }}</td>
                                <td class="small" style="white-space:pre-line">{{ $e->comment }}</td>
                                <td class="muted">{{ $e->user?->name ?? ($e->type === 'created' ? ($ticket->contact_name ?? __('source.'.$ticket->source)) : __('Automatically')) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            @if (auth()->user()->can('tickets.open') || $manage)
                <form method="POST" action="{{ route('tickets.comment', $ticket) }}" class="card">
                    @csrf
                    <div class="fld"><label for="comment">{{ __('Add a comment') }}</label><textarea id="comment" name="comment" rows="2" maxlength="2000" required></textarea></div>
                    <button type="submit" class="btn">{{ __('Send') }}</button>
                </form>
            @endif
        </div>

        @if ($manage)
            <div>
                <div class="card mb16">
                    <h3>{{ __('Responsible') }}</h3>
                    @if ($ticket->assignee_id !== auth()->id() || $ticket->status === 'new')
                        <form method="POST" action="{{ route('tickets.take', $ticket) }}" class="mb16">@csrf<button type="submit" class="btn p" style="width:100%"><x-icon name="user" size="15" /> {{ __('Take responsibility') }}</button></form>
                    @endif
                    <form method="POST" action="{{ route('tickets.assign', $ticket) }}" style="display:flex;gap:6px">
                        @csrf
                        <select name="assignee_id" aria-label="{{ __('Responsible') }}" style="flex:1">
                            @foreach ($handlers as $h)<option value="{{ $h->id }}" @selected($ticket->assignee_id === $h->id)>{{ $h->name }}</option>@endforeach
                        </select>
                        <button type="submit" class="btn sm">{{ __('Assign') }}</button>
                    </form>
                </div>

                @if ($next)
                    <form method="POST" action="{{ route('tickets.status', $ticket) }}" class="card mb16">
                        @csrf
                        <h3>{{ __('Status') }}</h3>
                        <select name="status" aria-label="{{ __('Status') }}" style="width:100%;margin-bottom:8px">
                            @foreach ($next as $s)<option value="{{ $s }}">{{ __('ticket.'.$s) }}</option>@endforeach
                        </select>
                        <input name="comment" placeholder="{{ __('Comment (required to reject)') }}" maxlength="2000" style="width:100%;margin-bottom:8px">
                        <button type="submit" class="btn" style="width:100%">{{ __('Change status') }}</button>
                    </form>
                @endif

                @if ($open && $ticket->type === 'consumables')
                    <form method="POST" action="{{ route('tickets.issue', $ticket) }}" class="card mb16">
                        @csrf
                        <h3>{{ __('Issue to the branch') }}</h3>
                        @if ($stock->isEmpty())
                            <p class="small red">{{ __('Not in stock in any warehouse.') }}</p>
                        @else
                            <select name="from" aria-label="{{ __('Item') }}" style="width:100%;margin-bottom:8px">
                                @foreach ($stock as $row)<option value="{{ $row['item']->id }}|{{ $row['warehouse']->id }}">{{ $row['item']->name }} — {{ $row['warehouse']->name }} · {{ $row['qty'] + 0 }}</option>@endforeach
                            </select>
                            <input name="quantity" type="number" min="0.01" step="any" value="{{ ($ticket->quantity ?? 1) + 0 }}" aria-label="{{ __('Quantity') }}" style="width:100%;margin-bottom:8px">
                            <button type="submit" class="btn p" style="width:100%">{{ __('Issue and close') }}</button>
                        @endif
                    </form>
                @endif

                @if ($open && $ticket->type === 'equipment')
                    <form method="POST" action="{{ route('tickets.issue', $ticket) }}" class="card mb16">
                        @csrf
                        <h3>{{ __('Issue to the branch') }}</h3>
                        @forelse ($available as $a)
                            <label class="small" style="display:block"><input type="checkbox" name="assets[]" value="{{ $a->id }}"> <span class="mono">{{ $a->serial ?? $a->inventory_number }}</span> · {{ $a->warehouse?->name }}</label>
                        @empty
                            <p class="small red">{{ __('No devices of this model in stock.') }}</p>
                        @endforelse
                        @if ($available->isNotEmpty())<button type="submit" class="btn p" style="width:100%;margin-top:8px">{{ __('Issue and close') }}</button>@endif
                    </form>
                @endif

                @if ($open && $ticket->type === 'device' && $ticket->asset)
                    <div class="card mb16">
                        <h3>{{ __('Fix the device') }}</h3>
                        @can('parts.replace')
                            <a class="btn" style="width:100%;margin-bottom:8px" href="{{ route('parts.create', $ticket->asset) }}">⛭ {{ __('Replace a spare part') }}</a>
                        @endcan
                        @if ($links->isNotEmpty())
                            <form method="POST" action="{{ route('tickets.service', $ticket) }}">
                                @csrf
                                <select name="service_link_id" aria-label="{{ __('Supplier') }}" style="width:100%;margin-bottom:8px">
                                    @foreach ($links as $l)<option value="{{ $l->id }}">{{ $l->centerName() }}</option>@endforeach
                                </select>
                                <label class="small" style="display:block;margin-bottom:8px"><input type="checkbox" name="is_warranty" value="1"> {{ __('Warranty repair') }}</label>
                                <button type="submit" class="btn" style="width:100%"><x-icon name="wrench" size="15" /> {{ __('Send to a supplier') }}</button>
                            </form>
                        @endif
                    </div>
                @endif
            </div>
        @endif
    </div>
@endsection
