{{--
    Country → region → city (system directories) and a typed district (optional).
    The address is put together from them (App\Support\Address) and only shown here. Regions of the chosen country only; the city opens
    after a region is chosen and offers that region's cities. Filtering: [data-place] in app.js.
    Needs $regions (with country and cities); optional $value (a record with region_id, city_id, district) and
    $defaultCountry (id) for a new record. The country itself is not saved, it follows from the region.
--}}
@php
    $regionId = (string) old('region_id', $value?->region_id ?? '');
    $cityId = (string) old('city_id', $value?->city_id ?? '');
    $countries = $regions->pluck('country')->filter()->unique('id')->values();
    $countryId = (string) old('country_id', $regions->firstWhere('id', (int) $regionId)?->country_id ?? $defaultCountry ?? $countries->first()?->id);
    $regionCities = $regions->firstWhere('id', (int) $regionId)?->cities ?? collect();
@endphp
<div data-place>
    <div class="fld">
        <label for="country_id">{{ __('Country') }}</label>
        <select id="country_id" name="country_id">
            @foreach ($countries as $c)<option value="{{ $c->id }}" @selected($countryId === (string) $c->id)>{{ $c->label() }}</option>@endforeach
        </select>
    </div>
    <div class="row2">
        <div class="fld">
            <label for="region_id">{{ __('Region') }}</label>
            <select id="region_id" name="region_id" required>
                <option value="">—</option>
                @foreach ($regions as $r)<option value="{{ $r->id }}" data-parent="{{ $r->country_id }}" @selected($regionId === (string) $r->id)>{{ $r->label() }}</option>@endforeach
            </select>
            @error('region_id')<span class="err-text">{{ $message }}</span>@enderror
        </div>
        <div class="fld">
            <label for="city_id">{{ __('City') }}</label>
            <select id="city_id" name="city_id" @disabled($regionCities->isEmpty())>
                <option value="">—</option>
                @foreach ($regions as $r)
                    @foreach ($r->cities as $c)<option value="{{ $c->id }}" data-parent="{{ $r->id }}" @selected($cityId === (string) $c->id)>{{ $c->label() }}</option>@endforeach
                @endforeach
            </select>
            @error('city_id')<span class="err-text">{{ $message }}</span>@enderror
        </div>
    </div>
    @include('partials.field', ['name' => 'district', 'label' => __('District'), 'value' => old('district', $value?->district), 'optional' => true, 'hint' => __('Also the street and building, e.g. Chilonzor, 1-mavze, 5')])
    <div class="fld">
        <label for="address">{{ __('Address') }}</label>
        <input id="address" value="{{ \App\Support\Address::compose($regionId, $cityId, old('district', $value?->district)) }}" disabled>
        <span class="hint">{{ __('Filled in from the fields above.') }}</span>
    </div>
</div>
