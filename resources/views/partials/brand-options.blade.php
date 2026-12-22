{{-- Brand options that follow the category (data-brand-filter on the select, data-brand-category on the category select).
     Params: $brands (Brand::withCategories()), $selected, $blank (text of the empty option). --}}
<option value="">{{ $blank }}</option>
@foreach ($brands as $b)
    <option value="{{ $b->id }}" data-fits="{{ implode(',', $b->fits) }}" @selected((string) ($selected ?? '') === (string) $b->id)>{{ $b->name }}</option>
@endforeach
