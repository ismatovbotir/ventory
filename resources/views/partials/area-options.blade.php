{{-- Areas and spots of every branch, grouped by branch: "a:<area>" / "s:<spot>" (App\Models\Area::split). Params: $branches (with areas.spots), $selected.
     On the select, data-inside="<branch select id>" shows only the chosen branch (resources/js/app.js). --}}
<option value="">—</option>
@foreach ($branches as $b)
    <optgroup label="{{ $b->name }}" data-branch="{{ $b->id }}">
        @foreach ($b->areas as $area)
            <option value="a:{{ $area->id }}" @selected(($selected ?? null) === 'a:'.$area->id)>{{ $area->name }}</option>
            @foreach ($area->spots as $spot)<option value="s:{{ $spot->id }}" @selected(($selected ?? null) === 's:'.$spot->id)>{{ $area->name }} · {{ $spot->name }}</option>@endforeach
        @endforeach
    </optgroup>
@endforeach
