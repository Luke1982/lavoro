<?php

namespace App\Services;

use App\Models\Product;
use App\Models\Productable;
use App\Models\ProductRelation;
use Illuminate\Support\Collection;

/**
 * Every product tree a product is in, drawn from the top: the products nothing else is a
 * part of, down to the smallest part, with the product the page is about marked. A part of
 * two products shows both trees.
 *
 * The parts lists are read one level at a time, up to the tops and then down from them,
 * so a page reads the trees it shows and not the whole catalogue.
 *
 * Nothing stops a catalogue from holding a loop (A part of B, B part of A), so each branch
 * stops at a product it already passed through, and a loop with no top is drawn from the
 * product itself.
 */
final class ProductTree
{
    /** Deep enough for any real installation; it keeps a catalogue that shares parts widely from drawing forever. */
    private const MAX_DEPTH = 12;

    private const ROW = ['id', 'product_id', 'productable_id', 'product_relation_id', 'quantity', 'flex_quantity', 'is_required'];

    /** @var Collection<int, Collection<int, Productable>> product id => the rows of its parts */
    private Collection $parts_of;

    /** @var Collection<int, Product> */
    private Collection $products;

    /** @var Collection<int, string> */
    private Collection $relation_names;

    private function __construct(private int $current_id) {}

    /**
     * @return array<int, array<string, mixed>> one root node per tree; empty when the product is in none
     */
    public static function for(Product $product): array
    {
        return (new self($product->id))->build();
    }

    /** @return array<int, array<string, mixed>> */
    private function build(): array
    {
        $roots = $this->topsAbove($this->current_id);
        $this->parts_of = $this->partsBelow($roots);

        if ($this->parts_of->isEmpty()) {
            return [];
        }

        $this->products = Product::query()
            ->with(['brand:id,name', 'productType:id,name'])
            ->whereIn('id', $this->parts_of->flatten()->pluck('productable_id')->merge($roots)->unique())
            ->get()
            ->keyBy('id');

        $this->relation_names = ProductRelation::query()->pluck('name', 'id');

        return array_map(fn (int $root_id) => $this->node($root_id, null, [], 'root-' . $root_id), $roots);
    }

    /** @return array<int, int> */
    private function topsAbove(int $product_id): array
    {
        $tops = [];
        $seen = [];
        $level = [$product_id];

        while ($level !== []) {
            $seen += array_fill_keys($level, true);
            $rows = Productable::components()->whereIn('productable_id', $level)->get(['product_id', 'productable_id']);
            $has_parent = $rows->pluck('productable_id')->flip();

            foreach ($level as $id) {
                if (!$has_parent->has($id)) {
                    $tops[] = $id;
                }
            }

            $level = $this->unseen($rows->pluck('product_id'), $seen);
        }

        return $tops === [] ? [$product_id] : $tops;
    }

    /**
     * @param  array<int, int>  $tops
     * @return Collection<int, Collection<int, Productable>>
     */
    private function partsBelow(array $tops): Collection
    {
        $rows = collect();
        $seen = [];
        $level = $tops;

        while ($level !== []) {
            $seen += array_fill_keys($level, true);
            $found = Productable::components()->whereIn('product_id', $level)->orderBy('id')->get(self::ROW);
            $rows = $rows->concat($found);
            $level = $this->unseen($found->pluck('productable_id'), $seen);
        }

        return $rows->groupBy('product_id');
    }

    /**
     * @param  Collection<int, int>  $ids
     * @param  array<int, true>  $seen
     * @return array<int, int>
     */
    private function unseen(Collection $ids, array $seen): array
    {
        return $ids->unique()->reject(fn (int $id) => isset($seen[$id]))->values()->all();
    }

    /**
     * @param  array<int, true>  $path  the products above this one on its branch
     * @return array<string, mixed>
     */
    private function node(int $product_id, ?Productable $row, array $path, string $key): array
    {
        $product = $this->products[$product_id];
        $path[$product_id] = true;

        $children = count($path) > self::MAX_DEPTH ? [] : $this->parts_of->get($product_id, collect())
            ->filter(fn (Productable $part) => $this->products->has($part->productable_id) && !isset($path[$part->productable_id]))
            ->map(fn (Productable $part) => $this->node($part->productable_id, $part, $path, $key . '-' . $part->id))
            ->values()
            ->all();

        return [
            'key' => $key,
            'product_id' => $product->id,
            'name' => $product->display_name,
            'type' => $product->productType?->name,
            'relation' => $row ? ($this->relation_names[$row->product_relation_id] ?? null) : null,
            'quantity' => $row ? (int) $row->quantity : null,
            'flex_quantity' => (bool) $row?->flex_quantity,
            'is_required' => (bool) $row?->is_required,
            'requires_serial' => $product->requiresSerial(),
            'active' => (bool) $product->active,
            'is_current' => $product->id === $this->current_id,
            'children' => $children,
        ];
    }
}
