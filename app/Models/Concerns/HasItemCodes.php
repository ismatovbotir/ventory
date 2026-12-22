<?php

namespace App\Models\Concerns;

use App\Models\User;
use Illuminate\Validation\Rule;

/**
 * Official name (for the accountant) and codes of a catalog item (equipment model, spare part, consumable),
 * all optional. Every company enters its own official name, ERP and accounting codes; the class code (MXIK / IKPU, Uzbek tax system) and its package code are
 * entered only by suppliers (company type "seller"): anyone else's input is dropped.
 */
trait HasItemCodes
{
    /** Also searched. */
    public const CODES = ['official_name', 'erp_code', 'accounting_code', 'class_code', 'package_code'];

    public static function mayClassify(User $user): bool
    {
        return (bool) $user->holding?->hasType('supplier');
    }

    public static function codeRules(User $user, ?self $item = null): array
    {
        $supplier = self::mayClassify($user);

        return [
            'official_name' => ['nullable', 'string', 'max:255'],
            'erp_code' => ['nullable', 'string', 'max:100', Rule::unique((new self)->getTable())->where('holding_id', $user->holding_id)->ignore($item?->id)],
            'accounting_code' => ['nullable', 'string', 'max:100'],
            'class_code' => $supplier ? ['nullable', 'digits:17'] : ['exclude'],
            'package_code' => $supplier ? ['nullable', 'digits_between:1,20'] : ['exclude'],
        ];
    }

    /** The codes that are filled in: label => value (the official name is shown apart). */
    public function codes(): array
    {
        return array_filter([
            __('ERP code') => $this->erp_code, __('Accounting code') => $this->accounting_code,
            __('Class code (MXIK)') => $this->class_code, __('Package code') => $this->package_code,
        ], 'filled');
    }
}
