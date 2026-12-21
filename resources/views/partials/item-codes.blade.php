{{-- Official name and codes of a model or consumable (HasItemCodes). Params: $form (the item being edited, or null). --}}
@include('partials.field', ['name' => 'official_name', 'label' => __('Official name'), 'value' => old('official_name', $form?->official_name), 'optional' => true, 'hint' => __('For the accountant: the name in invoices and accounting')])
<div class="row2">
    @include('partials.field', ['name' => 'erp_code', 'label' => __('ERP code'), 'value' => old('erp_code', $form?->erp_code), 'optional' => true, 'hint' => __('The code of this item in your ERP')])
    @include('partials.field', ['name' => 'accounting_code', 'label' => __('Accounting code'), 'value' => old('accounting_code', $form?->accounting_code), 'optional' => true, 'hint' => __('The code of this item in your accounting system')])
</div>
@if (\App\Models\Product::mayClassify(auth()->user()))
    <div class="row2">
        @include('partials.field', ['name' => 'class_code', 'label' => __('Class code (MXIK)'), 'value' => old('class_code', $form?->class_code), 'optional' => true, 'hint' => __('17 digits, for the tax system of Uzbekistan')])
        @include('partials.field', ['name' => 'package_code', 'label' => __('Package code'), 'value' => old('package_code', $form?->package_code), 'optional' => true])
    </div>
@endif
