<?php

namespace Database\Seeders\Demo;

use App\Enums\ProductAttributeValueTypes;
use App\Models\Brand;
use App\Models\Image;
use App\Models\Product;
use App\Models\Productable;
use App\Models\ProductAttribute;
use App\Models\ProductAttributeValue;
use App\Models\ProductRelation;
use App\Models\ProductType;
use App\Models\ServiceCheck;
use App\Models\ServiceCheckGroup;
use App\Models\ServiceCheckValue;
use App\Support\Demo\ProductArt;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * The product type tree, the checklists a mechanic fills in per type, a
 * catalogue of real products with a picture each, the product trees they make
 * up, and their kenmerken.
 */
final class CatalogueSeeder
{
    /** @var array<string, array{art: string, checks: string}> leaf type name => details */
    private array $leaves = [];

    /** @var array<string, Product> brand and model => product */
    private array $by_name = [];

    /** @var array<string, int> relation name => id */
    private array $relation_ids = [];

    public function __construct(private DemoContext $context) {}

    public function run(): void
    {
        $catalogue = $this->context->data('catalogue');

        $brands = collect($catalogue['brands'])
            ->mapWithKeys(fn (array $brand, string $name) => [$name => Brand::create(['name' => $name])]);

        foreach ($catalogue['types'] as $name => $node) {
            $this->type($name, $node, null, $name, $node['certificate_days'] ?? null);
        }

        $this->checklists();

        foreach ($catalogue['products'] as $row) {
            [$type, $brand, $model, $description, $retail, $purchase, $warranty] = $row;

            $product = Product::forceCreate([
                'product_type_id' => $this->context->types[$type]->id,
                'brand_id' => $brands[$brand]->id,
                'model' => $model,
                'description' => $description,
                'part_no' => Str::of($model)->afterLast(' ')->upper()->toString(),
                'retail_price' => $retail,
                'purchase_price' => $purchase,
                'warranty' => $warranty,
                'registable' => $row[7] ?? true,
                'active' => true,
                'start_sell' => $this->context->now->subYears(2)->startOfYear()->toDateString(),
            ]);

            $this->picture($product, $brand, $model, $catalogue['brands'][$brand]['accent'], $this->leaves[$type]['art']);

            $this->context->products[$type][] = $product;
            $this->by_name[$brand . ' ' . $model] = $product;
        }

        $this->trees($catalogue['relations'], $catalogue['parts']);
        $this->attributes($catalogue['attributes'], $catalogue['attribute_values']);
    }

    /**
     * Parts with parts of their own, required and optional, so the product trees have
     * something to show. A part listed twice under the same product is made once.
     *
     * @param  array<int, string>  $relations
     * @param  array<string, array<int, array<int, mixed>>>  $parts  top product => its parts
     */
    private function trees(array $relations, array $parts): void
    {
        $this->relation_ids = collect($relations)
            ->mapWithKeys(fn (string $name) => [$name => ProductRelation::create(['name' => $name])->id])
            ->all();

        foreach ($parts as $top => $rows) {
            $this->parts($top, $rows);
        }
    }

    /** @param  array<int, array<int, mixed>>  $rows  [part, relation, quantity or 'vrij', required, its own parts] */
    private function parts(string $parent, array $rows): void
    {
        foreach ($rows as $row) {
            [$part, $relation, $quantity, $required] = $row;

            Productable::firstOrCreate([
                'product_id' => $this->named($parent)->id,
                'productable_type' => Product::class,
                'productable_id' => $this->named($part)->id,
            ], [
                'product_relation_id' => $this->relation_ids[$relation],
                'quantity' => $quantity === 'vrij' ? 1 : $quantity,
                'flex_quantity' => $quantity === 'vrij',
                'is_required' => $required,
            ]);

            $this->parts($part, $row[4] ?? []);
        }
    }

    /**
     * Kenmerken on the product types that have them, and values on most products of
     * those types, so the filters of the product list have something to narrow.
     *
     * @param  array<string, array{0: ProductAttributeValueTypes, 1: ?string, 2: bool, 3: array<int, string>}>  $attributes
     * @param  array<string, array<string, string|int|float>>  $values
     */
    private function attributes(array $attributes, array $values): void
    {
        $created = [];

        foreach ($attributes as $name => [$kind, $unit, $searchable, $types]) {
            $created[$name] = ProductAttribute::create([
                'name' => $name,
                'value_type' => $kind->name,
                'unit' => $unit,
                'searchable' => $searchable,
            ]);

            $created[$name]->productTypes()->attach(array_map(fn (string $type) => $this->context->types[$type]->id, $types));
        }

        $value_ids = [];

        foreach ($values as $product_name => $readings) {
            foreach ($readings as $name => $reading) {
                $attribute = $created[$name];
                $fields = $attribute->isNumeric() ? $attribute->numberFields((float) $reading) : $attribute->valueFields((string) $reading);

                $value_ids[$name][$fields['value']] ??= ProductAttributeValue::create([
                    'product_attribute_id' => $attribute->id,
                    ...$fields,
                ])->id;

                $this->named($product_name)->productAttributeValueables()->create([
                    'product_attribute_id' => $attribute->id,
                    'product_attribute_value_id' => $value_ids[$name][$fields['value']],
                ]);
            }
        }
    }

    private function named(string $name): Product
    {
        return $this->by_name[$name] ?? throw new RuntimeException("The demo catalogue has no product {$name}.");
    }

    private function type(string $name, array $node, ?ProductType $parent, string $family, ?int $certificate_days): void
    {
        $type = ProductType::create([
            'name' => $name,
            'parent_id' => $parent?->id,
            'typical_certificate_days' => $node['certificate_days'] ?? $certificate_days,
        ]);

        if (isset($node['children'])) {
            foreach ($node['children'] as $child_name => $child) {
                $this->type($child_name, $child, $type, $family, $node['certificate_days'] ?? $certificate_days);
            }

            return;
        }

        $this->leaves[$name] = ['art' => $node['art'], 'checks' => $node['checks']];
        $this->context->types[$name] = $type;
        $this->context->families[$name] = $family;
    }

    /**
     * One question is one check, however many lists it is on: "Condensafvoer
     * vrij" on the airco list and on the ventilation list is the same question,
     * and the checks screen should not show it twice.
     */
    private function checklists(): void
    {
        $checklists = $this->context->data('checklists');

        $groups = collect($checklists['groups'])->values()
            ->mapWithKeys(fn (string $name, int $order) => [$name => ServiceCheckGroup::create(['name' => $name, 'order' => $order + 1])]);

        /** @var array<string, ServiceCheck> $checks */
        $checks = [];

        foreach ($checklists['lists'] as $list => $questions) {
            $types = collect($this->leaves)->filter(fn (array $leaf) => $leaf['checks'] === $list)
                ->keys()->map(fn (string $name) => $this->context->types[$name]->id);

            foreach ($questions as $position => [$group, $question, $kind]) {
                $details = $questions[$position][3] ?? [];

                $checks[$question] ??= $this->check($question, $kind, $details, $groups[$group]->id, count($checks) + 1);

                $checks[$question]->productTypes()->syncWithoutDetaching($types);
            }
        }
    }

    private function check(string $question, string $kind, array $details, int $group_id, int $order): ServiceCheck
    {
        $check = ServiceCheck::forceCreate([
            'name' => $question,
            'type' => $kind,
            'order' => $order,
            'service_check_group_id' => $group_id,
        ]);

        foreach ($details['options'] ?? [] as $position => $option) {
            ServiceCheckValue::forceCreate(['service_check_id' => $check->id, 'order' => $position, 'value' => $option]);
        }

        return $check;
    }

    /**
     * A real photo when one was put in place, the drawing otherwise.
     */
    private function picture(Product $product, string $brand, string $model, string $accent, string $art): void
    {
        $slug = Str::slug($brand . ' ' . $model);
        $photo = collect(['jpg', 'jpeg', 'png', 'webp'])
            ->map(fn (string $extension) => base_path("database/seeders/data/demo/photos/products/{$slug}.{$extension}"))
            ->first(fn (string $path) => is_file($path));

        $path = "uploaded/product/{$product->id}/" . ($photo ? basename($photo) : "{$slug}.svg");

        Storage::disk('public')->put($path, $photo ? File::get($photo) : ProductArt::render($art, $brand, $model, $accent));

        $image = Image::create(['name' => "{$brand} {$model}", 'path' => $path]);

        $product->images()->attach($image->id, ['main' => true]);
    }
}
