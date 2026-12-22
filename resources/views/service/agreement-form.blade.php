{{-- The client's request: center, dates, branches, and the services for its models. Params: $agreement, $replaces, $from, $options, $branches, $centers, $to. --}}
@extends('layouts.app')

@section('title', __('Request to a service center'))

@php
    $covered = old('branches', $from?->branches->pluck('id')->all() ?? []);
    $all = (bool) old('all_branches', $from?->all_branches ?? true);
    $items = old('items', $from?->lines->map->key()->all() ?? []);
    $start = $replaces ? today() : ($from?->starts_on ?? today());
    $end = $replaces ? $replaces->ends_on->copy()->addYear() : ($from?->ends_on ?? today()->addYear());
@endphp

@section('content')
    <div class="ph">
        <div>
            <h1>{{ $replaces ? __('New terms for agreement № :number', ['number' => $replaces->number]) : __('Request to a service center') }}</h1>
            <div class="sub">{{ __('Tick the services you need. The center sees the model names and quantities, not your devices, and sets a price for each service.') }}</div>
        </div>
        <div class="acts"><a class="btn" href="{{ route('agreements.index') }}">← {{ __('Service agreements') }}</a></div>
    </div>
    @foreach (['agreement', 'center', 'items', 'items.0'] as $key) @error($key)<div class="flash err" role="alert">{{ $message }}</div>@enderror @endforeach

    @if ($options->isEmpty())
        <div class="card">{{ __('No devices are installed at your branches yet.') }} <a href="{{ route('stock.index') }}">{{ __('Devices') }} →</a></div>
    @elseif (! $from && $centers->isEmpty())
        <div class="card">{{ __('Choose a service center first, or add one outside Ventory.') }} <a href="{{ route('centers.index') }}">{{ __('Service centers') }} →</a></div>
    @else
        <form method="POST" action="{{ $agreement ? route('agreements.update', $agreement) : route('agreements.store') }}">
            @csrf
            @if ($agreement) @method('PUT') @endif
            @if ($replaces)<input type="hidden" name="replaces" value="{{ $replaces->id }}">@endif
            <div class="card mb16">
                <div class="fields">
                    @if ($from)
                        <div class="fld"><label>{{ __('Service center') }}</label><div class="b">{{ $from->centerName() }}</div></div>
                    @else
                        <div class="fld">
                            <label for="to">{{ __('Service center') }}</label>
                            <select id="to" name="to" required>
                                <option value="">—</option>
                                @foreach ($centers as $id => $name)<option value="{{ $id }}" @selected(old('to', $to) === (string) $id)>{{ $name }}</option>@endforeach
                            </select>
                            <span class="hint"><a href="{{ route('centers.index') }}">{{ __('Find a service center') }}</a></span>
                            @error('to')<span class="err">{{ $message }}</span>@enderror
                        </div>
                    @endif
                    @include('partials.field', ['name' => 'starts_on', 'label' => __('Valid from'), 'type' => 'date', 'value' => old('starts_on', $start->toDateString())])
                    @include('partials.field', ['name' => 'ends_on', 'label' => __('Until (last day)'), 'type' => 'date', 'value' => old('ends_on', $end->toDateString())])
                    @include('partials.field', ['name' => 'comment', 'label' => __('Comment'), 'optional' => true, 'value' => old('comment', $agreement?->comment)])
                    <div class="fld">
                        <label for="all_branches">{{ __('Branches') }}</label>
                        <select id="all_branches" name="all_branches">
                            <option value="1" @selected($all)>{{ __('All branches') }}</option>
                            <option value="0" @selected(! $all)>{{ __('Only the ticked ones') }}</option>
                        </select>
                        <div id="request-branches" @if ($all) hidden @endif style="margin-top:8px;max-height:200px;overflow:auto">
                            @foreach ($branches as $b)<label class="chk"><input type="checkbox" name="branches[]" value="{{ $b->id }}" @checked(in_array($b->id, $covered, true))> {{ $b->name }}</label>@endforeach
                        </div>
                        @error('branches')<span class="err">{{ $message }}</span>@enderror
                    </div>
                </div>
            </div>
            <div class="tbl mb16">
                <table>
                    <thead><tr><th>{{ __('Model') }}</th><th>{{ __('Category') }}</th><th class="num">{{ __('Installed') }}</th><th>{{ __('Services needed') }}</th></tr></thead>
                    <tbody>
                        @foreach ($options as $id => $o)
                            <tr>
                                <td class="b">{{ $o['product']->name }}</td>
                                <td>{{ $o['product']->category?->label() ?? '—' }}</td>
                                <td class="num">{{ $o['quantity'] }}</td>
                                <td>
                                    @foreach ($o['templates'] as $t)
                                        <label class="chk"><input type="checkbox" name="items[]" value="{{ $id }}|{{ $t->id }}" @checked(in_array($id.'|'.$t->id, $items, true))> {{ $t->label() }} <span class="muted small">{{ $t->intervalLabel() }}</span></label>
                                    @endforeach
                                    <label class="chk"><input type="checkbox" name="items[]" value="{{ $id }}|repair" @checked(in_array($id.'|repair', $items, true))> {{ __('Repair') }}</label>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <button type="submit" class="btn p">{{ $from?->link?->isOutside() ? __('Save') : __('Send request') }}</button>
        </form>
        <script>
            document.getElementById('all_branches').addEventListener('change', e => { document.getElementById('request-branches').hidden = e.target.value === '1'; });
        </script>
    @endif
@endsection
