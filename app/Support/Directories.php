<?php

namespace App\Support;

use App\Models\Brand;
use App\Models\Category;
use App\Models\City;
use App\Models\Country;
use App\Models\LabelTemplate;
use App\Models\Region;
use App\Models\TestTool;
use App\Models\Unit;

/**
 * System-wide directories (reference lists) managed only by the super admin
 * and used by every tenant.
 *
 * - model:  Eloquent model
 * - title:  page title (English UI text, translated in lang/*.json)
 * - names:  name columns: ['uz', 'ru', 'en'], or ['name'] when not translated
 * - parent: when rows belong to a row of another (or the same) directory:
 *           column, model, relation (name on the row's model), label, required (bool), topLevel (only rows without
 *           a parent can be parents: keeps a two-level tree)
 * - extra:  additional integer columns => label
 * - rules:  validation of extra columns, when not the default (optional, 0-100)
 * - options: choice columns => label, values (value => text key), required (a select in the form)
 * - flags:  yes/no columns => label (a checkbox in the form, ✓ in the list)
 * - image:  rows can have an uploaded picture
 * - icon:   rows can pick an icon from the inventory icon set (App\Support\Icons)
 * - usedBy: [table => column] rows that block deleting an entry still in use
 */
class Directories
{
    public static function all(): array
    {
        return [
            'categories' => [
                'model' => Category::class,
                'title' => 'Categories',
                'names' => ['uz', 'ru', 'en'],
                'parent' => ['column' => 'parent_id', 'model' => Category::class, 'relation' => 'parent', 'label' => 'Parent category', 'required' => false, 'topLevel' => true],
                'extra' => ['rate' => 'Depreciation, % per year'],
                'flags' => ['uses_consumables' => 'Uses consumables'],
                // Set = a consumable category; its subcategories follow it (Category::booted).
                'options' => ['consumable_type' => ['label' => 'Consumable type', 'values' => ['label' => 'ctype.label', 'price_tag' => 'ctype.price_tag', 'receipt' => 'ctype.receipt', 'ribbon' => 'ctype.ribbon'], 'required' => false]],
                'image' => true,
                'icon' => true,
                'usedBy' => ['categories' => 'parent_id', 'products' => 'category_id', 'consumables' => 'consumable_category_id'],
            ],
            'brands' => [
                'model' => Brand::class,
                'title' => 'Brands',
                'names' => ['name'],
                'parent' => null,
                'extra' => [],
                'image' => true,
                'categories' => true, // ticks the equipment categories it makes (brand_category)
                'usedBy' => ['products' => 'brand_id'],
            ],
            'labels' => [
                'model' => LabelTemplate::class,
                'title' => 'Consumable sizes',
                'names' => ['name'],
                'parent' => null,
                'extra' => ['width_mm' => 'Width, mm', 'height_mm' => 'Height, mm', 'length_m' => 'Length, m', 'columns' => 'Columns', 'mark_mm' => 'Notch width, mm'],
                'rules' => [
                    'width_mm' => ['required', 'integer', 'between:1,1000'],
                    'height_mm' => ['nullable', 'required_unless:type,receipt,ribbon', 'integer', 'between:1,1000'],
                    'length_m' => ['nullable', 'required_if:type,receipt,ribbon', 'integer', 'between:1,1000'],
                ],
                'options' => [
                    'type' => ['label' => 'Type', 'values' => ['label' => 'ctype.label', 'price_tag' => 'ctype.price_tag', 'receipt' => 'ctype.receipt', 'ribbon' => 'ctype.ribbon'], 'required' => true],
                    'mark' => ['label' => 'Mark between tags', 'values' => ['notch_sides' => 'mark.notch_sides', 'notch_center' => 'mark.notch_center', 'black_mark' => 'mark.black_mark'], 'required' => false],
                ],
                'image' => false,
                'usedBy' => [],
            ],
            'tools' => [
                'model' => TestTool::class,
                'title' => 'Test tools',
                'names' => ['uz', 'ru', 'en'],
                'parent' => null,
                'extra' => [],
                'image' => false,
                'usedBy' => ['maintenance_steps' => 'test_tool_id'],
            ],
            'units' => [
                'model' => Unit::class,
                'title' => 'Units of measure',
                'names' => ['uz', 'ru', 'en'],
                'parent' => null,
                'extra' => [],
                'image' => false,
                'usedBy' => ['consumables' => 'unit_id'],
            ],
            'countries' => [
                'model' => Country::class,
                'title' => 'Countries',
                'names' => ['uz', 'ru', 'en'],
                'parent' => null,
                'extra' => [],
                'image' => false,
                'usedBy' => ['regions' => 'country_id'],
            ],
            'regions' => [
                'model' => Region::class,
                'title' => 'Regions',
                'names' => ['uz', 'ru', 'en'],
                'parent' => ['column' => 'country_id', 'model' => Country::class, 'relation' => 'country', 'label' => 'Country', 'required' => true, 'topLevel' => false],
                'extra' => [],
                'image' => false,
                'usedBy' => ['cities' => 'region_id', 'locations' => 'region_id', 'companies' => 'region_id'],
            ],
            'cities' => [
                'model' => City::class,
                'title' => 'Cities',
                'names' => ['uz', 'ru', 'en'],
                'parent' => ['column' => 'region_id', 'model' => Region::class, 'relation' => 'region', 'label' => 'Region', 'required' => true, 'topLevel' => false],
                'extra' => [],
                'image' => false,
                'usedBy' => ['locations' => 'city_id', 'companies' => 'city_id'],
            ],
        ];
    }

    /** One directory by its key, or 404. */
    public static function get(string $key): array
    {
        abort_unless(array_key_exists($key, self::all()), 404);

        return ['key' => $key] + self::all()[$key];
    }

    /** Rows that can be chosen as a parent in this directory. */
    public static function parentOptions(array $dir)
    {
        $parent = $dir['parent'];
        $model = $parent['model'];
        $sort = in_array('ru', (new $model)->getFillable(), true) ? 'ru' : 'name';

        return $model::query()
            ->when($parent['topLevel'], fn ($q) => $q->whereNull($parent['column']))
            ->orderBy($sort)
            ->get();
    }
}
