@extends('layouts.app')

@section('title', $sr->code())

@php
    $Q = fn ($v) => number_format((float) $v, 0, '.', ' ');
    $flow = [\App\Models\ServiceRequest::CREATED, 'sent', 'received', 'in_repair', $sr->status === 'not_repaired' ? 'not_repaired' : 'repaired', 'returned'];
    $reached = collect($sr->events)->where('type', 'status')->pluck('status')->all();
@endphp

@section('content')
    <div class="ph">
        <div>
            <h1>{{ $sr->code() }} · {{ $sr->asset->product->name }}</h1>
            <div class="sub">
                <span class="mono">{{ $sr->asset->serial }}</span> · {{ $isChain ? $sr->link->centerName() : $sr->holding->name }}
                @if ($sr->is_warranty) · <span class="badge b-blue">{{ __('Warranty') }}</span>@endif
            </div>
        </div>
        <div class="acts">
            <span class="badge {{ \App\Models\ServiceRequest::BADGES[$sr->status] }}">{{ $sr->statusLabel() }}</span>
            <a class="btn" href="{{ $isChain ? route('service.index') : route('repairs.index') }}"><x-icon name="arrow-left" size="15" /> {{ __('Back') }}</a>
        </div>
    </div>

    @if ($sr->status !== 'cancelled')
        <div class="sr-flow mb16">
            @foreach ($flow as $step)
                <div class="{{ in_array($step, $reached, true) ? 'done' : '' }} {{ $sr->status === $step ? 'now' : '' }}">{{ __('sr.'.$step) }}</div>
            @endforeach
        </div>
    @endif

    <div class="grid" style="grid-template-columns:minmax(0,1fr) 340px;align-items:start">
        <div>
            <div class="card mb16">
                <div class="kv" style="margin:0">
                    <div>{{ __('Device') }}</div>
                    <div>
                        @if ($isChain)<a href="{{ route('stock.show', $sr->asset) }}">{{ $sr->asset->product->name }}</a>@else{{ $sr->asset->product->name }}@endif
                        · <span class="mono">{{ $sr->asset->serial }}</span>
                        <div class="small muted">{{ $sr->asset->product->category?->label() }}@if ($sr->asset->product->brand) · {{ $sr->asset->product->brand->name }}@endif</div>
                    </div>
                    <div>{{ __('Fault') }}</div><div style="white-space:pre-line">{{ $sr->fault }}</div>
                    <div>{{ __('From') }}</div><div>{{ $sr->fromName() }}</div>
                    <div>{{ __('Created') }}</div><div>{{ $sr->created_at->format('d.m.Y H:i') }} · {{ $sr->user->name }}</div>
                    @if ($sr->quote_amount !== null)
                        <div>{{ __('Quote') }}</div>
                        <div>
                            <b>{{ $Q($sr->quote_amount) }} {{ __('sum') }}</b>
                            <span class="badge {{ ['pending' => 'b-amb', 'approved' => 'b-grn', 'declined' => 'b-red'][$sr->quote_status] ?? 'b-gry' }}">{{ __('quote.'.$sr->quote_status) }}</span>
                            @if ($sr->quote_note)<div class="small muted">{{ $sr->quote_note }}</div>@endif
                        </div>
                    @endif
                    @if ($sr->repair_note)
                        <div>{{ __('Repair note') }}</div><div style="white-space:pre-line">{{ $sr->repair_note }}</div>
                    @endif
                    @if ($sr->parts)
                        <div>{{ __('Replaced parts') }}</div>
                        <div>@foreach ($sr->parts as $part)<div>{{ $part['name'] }} × {{ $part['qty'] + 0 }}@if ($part['serial']) · <span class="mono">{{ $part['serial'] }}</span>@endif</div>@endforeach</div>
                    @endif
                </div>
            </div>

            <h3>{{ __('History') }}</h3>
            <div class="tbl mb16">
                <table>
                    <thead><tr><th>{{ __('Date') }}</th><th>{{ __('Event') }}</th><th>{{ __('Comment') }}</th><th>{{ __('User') }}</th></tr></thead>
                    <tbody>
                        @foreach ($sr->events as $e)
                            <tr>
                                <td class="muted">{{ $e->created_at->format('d.m.Y H:i') }}</td>
                                <td>{{ $e->label() }}@if ($e->type === 'quote') · {{ $Q($e->data['amount'] ?? 0) }} {{ __('sum') }}@endif</td>
                                <td class="small" style="white-space:pre-line">{{ $e->comment }}</td>
                                <td class="muted">{{ $e->user->name }}<div class="small">{{ $e->actor->name }}</div></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>

        <div>
            @foreach ($actions as $action)
                <form method="POST" action="{{ route('service.action', $sr) }}" class="card mb16 sr-act">
                    @csrf
                    <input type="hidden" name="action" value="{{ $action }}">
                    @switch($action)
                        @case('send')
                            <h3>{{ __('Send to the supplier') }}</h3>
                            <p class="small muted">{{ __('The device leaves its place and shows as "at service".') }}</p>
                            <input name="comment" placeholder="{{ __('Comment') }}" maxlength="2000">
                            <button type="submit" class="btn p">{{ __('Mark as sent') }}</button>
                            @break
                        @case('cancel')
                            <button type="submit" class="btn">{{ __('Cancel request') }}</button>
                            @break
                        @case('receive')
                            <h3>{{ __('Device received') }}</h3>
                            <input name="comment" placeholder="{{ __('Comment, e.g. condition on arrival') }}" maxlength="2000">
                            <button type="submit" class="btn p">{{ __('Confirm receipt') }}</button>
                            @break
                        @case('quote')
                            <h3>{{ __('Send a quote') }}</h3>
                            <p class="small muted">{{ __('The chain approves it before repair starts. Skip it for free or warranty repairs.') }}</p>
                            <div class="fld"><label>{{ __('Amount, sum') }}</label><input name="quote_amount" inputmode="decimal" required value="{{ $agreedPrice }}">@if ($agreedPrice !== null)<span class="hint">{{ __('Price in the service agreement') }}: {{ $Q($agreedPrice) }} {{ __('sum') }}</span>@endif</div>
                            <input name="comment" placeholder="{{ __('What the price includes') }}" maxlength="2000">
                            <button type="submit" class="btn">{{ __('Send quote') }}</button>
                            @break
                        @case('decide_quote')
                            <h3>{{ __('Quote') }}: {{ $Q($sr->quote_amount) }} {{ __('sum') }}</h3>
                            @if ($agreedPrice !== null)<p class="small">{{ __('Price in the service agreement') }}: {{ $Q($agreedPrice) }} {{ __('sum') }}</p>@endif
                            @if ($sr->quote_note)<p class="small">{{ $sr->quote_note }}</p>@endif
                            <input name="comment" placeholder="{{ __('Comment') }}" maxlength="2000">
                            <div style="display:flex;gap:8px">
                                <button type="submit" name="approve" value="1" class="btn p">{{ __('Approve') }}</button>
                                <button type="submit" name="approve" value="0" class="btn">{{ __('Decline') }}</button>
                            </div>
                            @break
                        @case('start')
                            <h3>{{ __('Start repair') }}</h3>
                            <input name="comment" placeholder="{{ __('Comment') }}" maxlength="2000">
                            <button type="submit" class="btn p">{{ __('Start repair') }}</button>
                            @break
                        @case('repaired')
                            <h3>{{ __('Repair done') }}</h3>
                            <div class="fld"><label>{{ __('Repair note') }}</label><textarea name="repair_note" rows="3" required maxlength="2000"></textarea></div>
                            <div class="fld">
                                <label>{{ __('Replaced parts') }}</label>
                                @for ($i = 0; $i < 3; $i++)
                                    <div class="part-row">
                                        <input name="parts[{{ $i }}][name]" placeholder="{{ __('Part') }}" maxlength="255">
                                        <input name="parts[{{ $i }}][qty]" placeholder="{{ __('Qty') }}" inputmode="decimal" style="width:56px">
                                        <input name="parts[{{ $i }}][serial]" placeholder="{{ __('Serial number') }}" class="mono" maxlength="100">
                                        <input name="parts[{{ $i }}][cost]" placeholder="{{ __('Cost') }}" inputmode="decimal" style="width:90px">
                                    </div>
                                @endfor
                                @if ($clientParts->isNotEmpty())
                                    <label style="margin-top:8px">{{ __('From the client\'s spare parts') }}</label>
                                    @for ($i = 3; $i < 5; $i++)
                                        <div class="part-row">
                                            <select name="parts[{{ $i }}][new_part_id]" aria-label="{{ __('Spare part') }}">
                                                <option value="">—</option>
                                                @foreach ($clientParts as $unit)<option value="{{ $unit->id }}">{{ $unit->product->name }} · {{ $unit->serial ?? $unit->inventory_number }} · {{ $unit->warehouse?->name }}</option>@endforeach
                                            </select>
                                            <select name="parts[{{ $i }}][removed]" aria-label="{{ __('Removed part') }}">
                                                <option value="">{{ __('Removed part') }}: —</option>
                                                <option value="faulty">{{ __('removed.faulty') }}</option>
                                                <option value="scrapped">{{ __('removed.scrapped') }}</option>
                                            </select>
                                        </div>
                                    @endfor
                                @endif
                            </div>
                            <button type="submit" class="btn p">{{ __('Mark as repaired') }}</button>
                            @break
                        @case('not_repaired')
                            <h3>{{ __('Cannot repair') }}</h3>
                            <div class="fld"><label>{{ __('Reason') }}</label><textarea name="repair_note" rows="2" required maxlength="2000"></textarea></div>
                            <button type="submit" class="btn">{{ __('Mark as not repaired') }}</button>
                            @break
                        @case('return')
                            <h3>{{ __('Device is back') }}</h3>
                            <p class="small muted">{{ __('Choose where it goes now.') }}</p>
                            <div class="fld">
                                <select name="target" aria-label="{{ __('Where to') }}">
                                    @if ($sr->status === 'repaired')<option value="branch">{{ __('Install at a branch') }}</option>@endif
                                    <option value="warehouse">{{ __('To a warehouse, working') }}</option>
                                    <option value="faulty" @selected($sr->status === 'not_repaired')>{{ __('To a warehouse, faulty') }}</option>
                                    <option value="writeoff">{{ __('Write off') }}</option>
                                </select>
                            </div>
                            <div class="fld t-branch">
                                <select name="branch_id" id="return-branch" aria-label="{{ __('Branch') }}">
                                    @foreach ($branches as $b)<option value="{{ $b->id }}" @selected($sr->from_branch_id === $b->id)>{{ $b->name }}</option>@endforeach
                                </select>
                                <select name="place" aria-label="{{ __('Area or spot') }}" style="margin-top:6px" data-inside="return-branch">
                                    @include('partials.area-options', ['selected' => $sr->from_spot_id ? 's:'.$sr->from_spot_id : null])
                                </select>
                                <p class="small muted" style="margin:6px 0 0">@if ($sr->fromEmployee){{ __('Before the repair') }}: {{ $sr->fromEmployee->name }}. @endif{{ __('A person receives devices only with a handover.') }}</p>
                            </div>
                            <div class="fld t-wh">
                                <select name="warehouse_id" aria-label="{{ __('Warehouse') }}">
                                    @foreach ($warehouses as $wh)<option value="{{ $wh->id }}" @selected($sr->from_warehouse_id === $wh->id)>{{ $wh->name }}</option>@endforeach
                                </select>
                            </div>
                            <input name="comment" placeholder="{{ __('Comment') }}" maxlength="2000">
                            <button type="submit" class="btn p">{{ __('Confirm return') }}</button>
                            @break
                    @endswitch
                </form>
            @endforeach

            <form method="POST" action="{{ route('service.action', $sr) }}" class="card">
                @csrf
                <input type="hidden" name="action" value="comment">
                <h3>{{ __('Comment') }}</h3>
                <textarea name="comment" rows="2" required maxlength="2000"></textarea>
                <button type="submit" class="btn sm" style="margin-top:6px">{{ __('Add comment') }}</button>
            </form>
        </div>
    </div>
@endsection
