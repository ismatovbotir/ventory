{{-- Role select; branches show only for branch staff, regions only for regional managers (CSS :has, see .team-form). --}}
<div class="fld">
    <label for="{{ $prefix }}-role">{{ __('Role') }}</label>
    <select id="{{ $prefix }}-role" name="role">
        @foreach ($roles as $role)
            <option value="{{ $role->key }}" @selected($selected === $role->key)>{{ $role->label() }}</option>
        @endforeach
    </select>
    <span class="hint">{{ __('role.hint') }}</span>
    @error('role')<span class="err-text">{{ $message }}</span>@enderror
</div>
<div class="fld">
    <label for="{{ $prefix }}-locale">{{ __('Language') }}</label>
    <select id="{{ $prefix }}-locale" name="locale">
        @foreach (\App\Http\Middleware\SetLocale::NAMES as $code => $langName)
            <option value="{{ $code }}" @selected(($locale ?? \App\Http\Middleware\SetLocale::DEFAULT) === $code)>{{ $langName }}</option>
        @endforeach
    </select>
</div>
<div class="fld branch-pick">
    <label>{{ __('Branches') }}</label>
    @forelse ($branches as $branch)
        <label class="chk"><input type="checkbox" name="branches[]" value="{{ $branch->id }}" @checked(in_array($branch->id, $checked, true))> {{ $branch->name }}</label>
    @empty
        <span class="hint">{{ __('No branches yet.') }}</span>
    @endforelse
    @error('branches')<span class="err-text">{{ $message }}</span>@enderror
</div>
<div class="fld region-pick">
    <label>{{ __('Regions') }}</label>
    @foreach ($regions as $region)
        <label class="chk"><input type="checkbox" name="regions[]" value="{{ $region->id }}" @checked(in_array($region->id, $checkedRegions ?? [], false))> {{ $region->label() }}</label>
    @endforeach
    @error('regions')<span class="err-text">{{ $message }}</span>@enderror
</div>
