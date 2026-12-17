<?php

namespace Database\Seeders\Demo;

use App\Models\Material;
use App\Models\Product;
use App\Models\Supplier;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Illuminate\Support\Collection;

/**
 * The wholesalers the demo company buys from, each linked to the products and
 * materials it delivers with an article number of its own. Where two deliver
 * the same thing, the first is preferred, so both a single supplier and a
 * choice between two are there to show.
 */
final class SupplierSeeder
{
    /** @var array<string, true> the records that already have their preferred supplier */
    private array $supplied = [];

    public function __construct(private DemoContext $context) {}

    public function run(): void
    {
        $products = Product::with('brand:id,name')->get();
        $materials = Material::with('category:id,name')->get();

        foreach ($this->context->data('suppliers') as $entry) {
            $supplier = Supplier::create(collect($entry)->only([
                'name', 'address', 'postal_code', 'city', 'phone', 'email', 'website', 'contact_person',
            ])->all());

            $this->link(
                $supplier->products(),
                $products->filter(fn (Product $product) => in_array($product->brand?->name, $entry['brands'], true)),
                fn (Product $product) => $entry['prefix'] . '-' . ($product->part_no ?: $product->id),
            );

            $this->link(
                $supplier->materials(),
                $materials->filter(fn (Material $material) => in_array($material->category?->name, $entry['categories'], true)),
                fn (Material $material) => $entry['prefix'] . '-' . $material->code,
            );
        }
    }

    /**
     * @param  Collection<int, Model>  $records
     * @param  Closure(Model): string  $article_number
     */
    private function link(MorphToMany $supplies, Collection $records, Closure $article_number): void
    {
        foreach ($records as $record) {
            $key = $record::class . ':' . $record->getKey();

            $supplies->attach($record->getKey(), [
                'article_number' => $article_number($record),
                'is_preferred' => !isset($this->supplied[$key]),
            ]);

            $this->supplied[$key] = true;
        }
    }
}
