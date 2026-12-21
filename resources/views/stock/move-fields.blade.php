{{--
    Action + target fields for moving units. Params: $allowed (action keys), $warehouses, $branches, $returnReasons.
    The target fields show for the chosen action only (CSS :has, see .move-form in app.css).
--}}
<div class="fld">
    <label for="{{ $prefix }}-action">{{ __('Action') }}</label>
    <select id="{{ $prefix }}-action" name="action" required>
        <option value="">—</option>
        @foreach ($allowed as $action)
            <option value="{{ $action }}">{{ __('move.'.$action) }}</option>
        @endforeach
    </select>
</div>
<div class="fld tgt t-wh">
    <label for="{{ $prefix }}-wh">{{ __('Warehouse') }}</label>
    <select id="{{ $prefix }}-wh" name="warehouse_id">
        <option value="">—</option>
        @foreach ($warehouses as $warehouse)
            <option value="{{ $warehouse->id }}">{{ $warehouse->name }}</option>
        @endforeach
    </select>
</div>
<div class="fld tgt t-br">
    <label for="{{ $prefix }}-br">{{ __('Branch') }}</label>
    <select id="{{ $prefix }}-br" name="branch_id">
        <option value="">—</option>
        @foreach ($branches as $branch)
            <option value="{{ $branch->id }}">{{ $branch->name }}</option>
        @endforeach
    </select>
</div>
<div class="fld tgt t-loc">
    <label for="{{ $prefix }}-loc">{{ __('Area or spot') }}</label>
    <select id="{{ $prefix }}-loc" name="place" data-inside="{{ $prefix }}-br">
        @include('partials.area-options')
    </select>
</div>
<div class="fld tgt t-date">
    <label for="{{ $prefix }}-date">{{ __('Install date') }}</label>
    <input id="{{ $prefix }}-date" type="date" name="installed_at" value="{{ today()->toDateString() }}" max="{{ today()->toDateString() }}">
</div>
<div class="fld tgt t-reason">
    <label for="{{ $prefix }}-reason">{{ __('Condition') }}</label>
    <select id="{{ $prefix }}-reason" name="reason">
        @foreach ($returnReasons as $reason)
            <option value="{{ $reason }}">{{ __('return.'.$reason) }}</option>
        @endforeach
    </select>
</div>
<div class="fld">
    <label for="{{ $prefix }}-comment">{{ __('Comment') }}</label>
    <input id="{{ $prefix }}-comment" name="comment" maxlength="1000" placeholder="{{ __('Required for write-off and return to supplier') }}">
</div>
<p class="small muted tgt t-inst" style="margin:0;flex-basis:100%">{{ __('A person receives devices only with a handover.') }}@can('handovers.manage') <a href="{{ route('handovers.create', ['type' => 'give']) }}">{{ __('Handover') }} →</a>@endcan</p>
