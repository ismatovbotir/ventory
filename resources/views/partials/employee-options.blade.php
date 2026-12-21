{{-- Params: $employees (active ones), $selected. --}}
<option value="">—</option>
@foreach ($employees as $e)<option value="{{ $e->id }}" @selected(($selected ?? null) === $e->id)>{{ $e->label() }}</option>@endforeach
