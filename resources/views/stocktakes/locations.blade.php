{{-- Options: warehouses and branches the user may see. Needs $warehouses, $branches, $selected. --}}
@foreach (['Warehouses' => $warehouses, 'Branches' => $branches] as $label => $places)
    @if ($places->isNotEmpty())
        <optgroup label="{{ __($label) }}">
            @foreach ($places as $p)<option value="{{ $p->id }}" @selected($selected === $p->id)>{{ $p->name }}</option>@endforeach
        </optgroup>
    @endif
@endforeach
