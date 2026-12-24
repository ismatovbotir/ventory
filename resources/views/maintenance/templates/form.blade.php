{{-- Template form, shared by the super admin (global templates) and companies (their own).
     Params: template, global, action, back, categories (tree), products, tools. --}}
@extends('layouts.app')

@section('title', $template->exists ? __('Edit template') : __('New template'))

@php
    $steps = old('steps', $template->steps->map(fn ($s) => $s->only(['uz', 'ru', 'en', 'type', 'unit', 'min', 'max', 'help', 'is_counter', 'test_tool_id']))->all());
    $steps = array_values($steps);
    // Room for new steps: 5 empty rows (rows without a title are ignored).
    for ($i = 0; $i < 5; $i++) { $steps[] = []; }
    $checkedCats = array_map('intval', old('categories', $template->categories->pluck('id')->all()));
    $checkedProducts = old('products', $template->products->pluck('id')->all());
    $types = ['check' => __('Yes / no'), 'measure' => __('Measurement'), 'count' => __('Count'), 'photo' => __('Photo'), 'text' => __('Text')];
@endphp

@section('content')
    <div class="ph">
        <div>
            <h1>{{ $template->exists ? __('Edit template') : __('New template') }}</h1>
            <div class="sub">{{ $global ? __('Global template: offered to every company') : __('Your company’s own template') }}</div>
        </div>
        <div class="acts"><a class="btn" href="{{ $back }}"><x-icon name="arrow-left" size="15" /> {{ __('Back') }}</a></div>
    </div>

    @if ($errors->any())
        <div class="flash err">{{ $errors->first() }}</div>
    @endif

    <form method="POST" action="{{ $action }}" class="mt-form">
        @csrf
        @if ($template->exists) @method('PUT') @endif

        <div class="card mb16">
            <h3>{{ __('Template') }}</h3>
            <div class="grid g3">
                @include('partials.field', ['name' => 'uz', 'label' => __('Name').' (UZ)', 'value' => old('uz', $template->uz)])
                @include('partials.field', ['name' => 'ru', 'label' => __('Name').' (RU)', 'value' => old('ru', $template->ru)])
                @include('partials.field', ['name' => 'en', 'label' => __('Name').' (EN)', 'value' => old('en', $template->en)])
            </div>
            <div class="grid g3">
                @include('partials.field', ['name' => 'interval_days', 'label' => __('Every N days'), 'type' => 'number', 'value' => old('interval_days', $template->interval_days), 'optional' => true, 'hint' => __('e.g. 7 = every week')])
                @include('partials.field', ['name' => 'counter_every', 'label' => __('Or every N of a counter'), 'type' => 'number', 'step' => 'any', 'value' => old('counter_every', $template->counter_every !== null ? (float) $template->counter_every : ''), 'optional' => true, 'hint' => __('e.g. 25 km of print head; whichever comes first')])
                @include('partials.field', ['name' => 'counter_unit', 'label' => __('Counter unit'), 'value' => old('counter_unit', $template->counter_unit), 'optional' => true, 'hint' => __('e.g. km')])
            </div>
            <div class="fld">
                <label for="reference">{{ __('Reference') }}</label>
                <textarea id="reference" name="reference" rows="2" placeholder="{{ __('Standard or manufacturer guidance, e.g. OIML R 76') }}">{{ old('reference', $template->reference) }}</textarea>
            </div>
            <label class="chk"><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1" @checked(old('is_active', $template->is_active ?? true))> {{ __('Active') }}</label>
        </div>

        <div class="card mb16">
            <h3>{{ __('Applies to') }}</h3>
            <p class="small muted">{{ __('A category also covers its subcategories.') }}</p>
            <div class="grid g3">
                @foreach ($categories as $category)
                    <div>
                        <label class="chk b"><input type="checkbox" name="categories[]" value="{{ $category->id }}" @checked(in_array($category->id, $checkedCats, true))> {{ $category->label() }}</label>
                        @foreach ($category->children as $child)
                            <label class="chk" style="margin-left:18px"><input type="checkbox" name="categories[]" value="{{ $child->id }}" @checked(in_array($child->id, $checkedCats, true))> {{ $child->label() }}</label>
                        @endforeach
                    </div>
                @endforeach
            </div>
            @if (! $global && $products->isNotEmpty())
                <h3 style="margin-top:14px">{{ __('Or specific models') }}</h3>
                <div class="grid g3">
                    @foreach ($products as $product)
                        <label class="chk"><input type="checkbox" name="products[]" value="{{ $product->id }}" @checked(in_array($product->id, $checkedProducts, true))> {{ $product->name }}</label>
                    @endforeach
                </div>
            @endif
        </div>

        <div class="card mb16">
            <h3>{{ __('Steps') }}</h3>
            <p class="small muted">{{ __('In order. A measurement or count passes when it is between the minimum and maximum. Leave a row empty to skip it.') }}</p>
            <div class="tbl">
                <table class="steps-tbl">
                    <thead>
                        <tr>
                            <th>#</th><th>{{ __('Step') }} (UZ / RU / EN)</th><th>{{ __('Type') }}</th><th>{{ __('Unit') }}</th>
                            <th>{{ __('Min') }}</th><th>{{ __('Max') }}</th><th>{{ __('Test tool') }}</th><th title="{{ __('Its value is the counter reading') }}">{{ __('Counter') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($steps as $i => $s)
                            <tr>
                                <td class="muted">{{ $i + 1 }}</td>
                                <td>
                                    @foreach (['uz', 'ru', 'en'] as $lang)
                                        <input name="steps[{{ $i }}][{{ $lang }}]" value="{{ $s[$lang] ?? '' }}" placeholder="{{ strtoupper($lang) }}" maxlength="255" aria-label="{{ __('Step') }} {{ $i + 1 }} {{ strtoupper($lang) }}">
                                    @endforeach
                                    <details class="step-help" @if (array_filter($s['help'] ?? [])) open @endif>
                                        <summary class="small">{{ __('Instruction (how to do it)') }}</summary>
                                        @foreach (['uz', 'ru', 'en'] as $lang)
                                            <textarea name="steps[{{ $i }}][help][{{ $lang }}]" rows="2" maxlength="2000" placeholder="{{ strtoupper($lang) }}" aria-label="{{ __('Instruction (how to do it)') }} {{ strtoupper($lang) }}">{{ $s['help'][$lang] ?? '' }}</textarea>
                                        @endforeach
                                    </details>
                                    @error("steps.$i.min")<span class="err-text">{{ $message }}</span>@enderror
                                    @error("steps.$i.max")<span class="err-text">{{ $message }}</span>@enderror
                                </td>
                                <td>
                                    <select name="steps[{{ $i }}][type]" aria-label="{{ __('Type') }}">
                                        @foreach ($types as $key => $label)
                                            <option value="{{ $key }}" @selected(($s['type'] ?? 'check') === $key)>{{ $label }}</option>
                                        @endforeach
                                    </select>
                                </td>
                                <td><input name="steps[{{ $i }}][unit]" value="{{ $s['unit'] ?? '' }}" maxlength="20" style="width:70px" aria-label="{{ __('Unit') }}"></td>
                                <td><input name="steps[{{ $i }}][min]" value="{{ isset($s['min']) ? $s['min'] + 0 : '' }}" inputmode="decimal" style="width:80px" aria-label="{{ __('Min') }}"></td>
                                <td><input name="steps[{{ $i }}][max]" value="{{ isset($s['max']) ? $s['max'] + 0 : '' }}" inputmode="decimal" style="width:80px" aria-label="{{ __('Max') }}"></td>
                                <td>
                                    <select name="steps[{{ $i }}][test_tool_id]" aria-label="{{ __('Test tool') }}">
                                        <option value="">—</option>
                                        @foreach ($tools as $tool)
                                            <option value="{{ $tool->id }}" @selected((string) ($s['test_tool_id'] ?? '') === (string) $tool->id)>{{ $tool->label() }}</option>
                                        @endforeach
                                    </select>
                                </td>
                                <td style="text-align:center"><input type="checkbox" name="steps[{{ $i }}][is_counter]" value="1" @checked(! empty($s['is_counter'])) aria-label="{{ __('Counter') }}"></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <p class="small muted">{{ __('Need more steps? Save, and 5 new empty rows appear.') }}</p>
        </div>

        <button type="submit" class="btn p">{{ __('Save') }}</button>
    </form>
@endsection
