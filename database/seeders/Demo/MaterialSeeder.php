<?php

namespace Database\Seeders\Demo;

use App\Models\Material;
use App\Models\MaterialCategory;
use App\Models\MaterialUsageUnit;

/**
 * The material list a werkbon books from: categories with an icon each, the
 * units things are counted in, and the materials, with stock where it is kept
 * -- a few below their minimum, so the list has something to reorder.
 */
final class MaterialSeeder
{
    public function __construct(private DemoContext $context) {}

    public function run(): void
    {
        $list = $this->context->data('materials');

        $units = collect($list['units'])
            ->mapWithKeys(fn (string $name) => [$name => MaterialUsageUnit::create(['name' => $name])->id]);

        $categories = collect($list['categories'])
            ->mapWithKeys(fn (string $icon, string $name) => [$name => MaterialCategory::create(['name' => $name, 'icon' => $icon])->id]);

        foreach ($list['materials'] as [$category, $unit, $code, $name, $description, $price, $cost_price, $stock]) {
            [$in_stock, $minimum, $maximum] = $stock ?? [0, 0, 0];

            Material::create([
                'material_category_id' => $categories[$category],
                'material_usage_unit_id' => $units[$unit],
                'code' => $code,
                'name' => $name,
                'description' => $description,
                'price' => $price,
                'cost_price' => $cost_price,
                'divisable' => in_array($unit, $list['divisible_units'], true),
                'is_service' => $category === $list['service_category'],
                'stock' => $in_stock,
                'min_stock' => $minimum,
                'max_stock' => $maximum,
            ]);
        }
    }
}
