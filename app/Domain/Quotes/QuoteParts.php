<?php

namespace App\Domain\Quotes;

use App\Enums\QuoteLineParts;
use App\Models\Product;
use App\Models\Productable;
use App\Models\QuoteLine;
use App\Services\TaskInstanceBundleService;
use Illuminate\Support\Collection;

/**
 * The parts of a product on a quote, by the same rules a werkbon taak follows
 * (TaskInstanceBundleService::decidedOnTask): a required part comes with every unit, in
 * the number the parts list gives it, unless it is a part of a bundle whose number is
 * left free; that one, and every optional part, is settled when the work is sold.
 *
 * A required part is in the product's price or priced apart, as the seller chose for
 * the line. An optional part is always priced: it is sold on top. An inactive product is
 * no longer offered as an option, but a required part comes along all the same, as it
 * does with a machine.
 */
final class QuoteParts
{
    /**
     * What the quote's catalogue shows of a product's parts, for the question that comes
     * up when it is offered. The quantity is the standard per unit; flex_quantity says a
     * required part's number is settled on the sale.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function options(Product $product): array
    {
        return self::offered($product)
            ->map(fn (Productable $part) => [
                'id' => $part->id,
                'product_id' => $part->childProduct->id,
                'name' => $part->childProduct->display_name,
                'price' => (float) ($part->childProduct->retail_price ?? 0),
                'quantity' => self::perUnit($product, $part),
                'flex_quantity' => self::freeNumber($product, $part),
                'is_required' => (bool) $part->is_required,
            ])
            ->values()
            ->all();
    }

    /**
     * Puts the parts under a product line just offered: every required part, and each
     * optional part chosen in the question. A part settled on the sale comes in the number
     * given there; a required part comes with its standard number for every unit when none
     * was given, or when its number is fixed and cannot be chosen.
     *
     * @param  array<int, array{part_id: int, quantity: int|string}>  $chosen
     * @return array<int, QuoteLine>
     */
    public static function addTo(QuoteLine $line, Product $product, float $units, array $chosen, bool $in_price): array
    {
        $quantities = collect($chosen)->mapWithKeys(fn (array $choice) => [(int) $choice['part_id'] => (int) $choice['quantity']]);
        $lines = [];

        foreach (self::offered($product) as $part) {
            $given = self::settledOnSale($product, $part) ? $quantities->get($part->id) : null;
            $quantity = $given ?? ($part->is_required ? self::perUnit($product, $part) * $units : null);

            if (!$quantity) {
                continue;
            }

            $lines[] = $line->addChild([
                ...QuoteLineDrafts::forProduct($line->quote, $part->childProduct, $quantity),
                'part' => $part->is_required ? QuoteLineParts::required : QuoteLineParts::optional,
                'in_product_price' => $part->is_required && $in_price,
            ]);
        }

        return $lines;
    }

    /**
     * What a werkbon taak takes from the part lines of an accepted quote: the parts
     * settled on the sale, per unit the taak delivers, as TaskInstanceParts keeps them,
     * rounded and never below one. A required part with a fixed number is not among
     * them: the taak brings it by itself. A part no longer in the product's parts list
     * is handed back, to be booked on the taak as a line of its own rather than lost; so
     * is every part line when the product itself is gone.
     *
     * @param  Collection<int, QuoteLine>  $part_lines
     * @return array{0: array<int, array{product_id: int, quantity: int}>, 1: Collection<int, QuoteLine>}
     */
    public static function forTask(?Product $product, Collection $part_lines, int $units): array
    {
        if (!$product) {
            return [[], $part_lines];
        }

        $list = self::of($product)->keyBy('productable_id');
        [$listed, $gone] = $part_lines->partition(fn (QuoteLine $line) => $list->has($line->item_id));

        $rows = $listed
            ->filter(fn (QuoteLine $line) => self::settledOnSale($product, $list->get($line->item_id)))
            ->map(fn (QuoteLine $line) => [
                'product_id' => (int) $line->item_id,
                'quantity' => max(1, (int) round($line->quantity / $units)),
            ])
            ->values()
            ->all();

        return [$rows, $gone->values()];
    }

    /**
     * The standard number of each part per unit of the product, by part product id: what
     * a part line follows when the number of units changes.
     *
     * @return Collection<int, int>
     */
    public static function perUnitByProduct(Product $product): Collection
    {
        return self::of($product)->mapWithKeys(fn (Productable $part) => [(int) $part->productable_id => self::perUnit($product, $part)]);
    }

    /** @return Collection<int, Productable> */
    private static function of(Product $product): Collection
    {
        $product->loadMissing('productables.childProduct.brand');

        return $product->productables
            ->filter(fn (Productable $part) => $part->childProduct !== null)
            ->sortBy('id')
            ->values();
    }

    /** @return Collection<int, Productable> */
    private static function offered(Product $product): Collection
    {
        return self::of($product)->filter(fn (Productable $part) => $part->is_required || $part->childProduct->active);
    }

    private static function settledOnSale(Product $product, Productable $part): bool
    {
        return TaskInstanceBundleService::decidedOnTask($product, $part);
    }

    /** Only a bundle leaves the number of a part free; anywhere else the parts list's number holds. */
    private static function freeNumber(Product $product, Productable $part): bool
    {
        return $product->bundle && $part->flex_quantity;
    }

    /** A free number starts at one per unit, and the parts list never gives fewer than one. */
    private static function perUnit(Product $product, Productable $part): int
    {
        return self::freeNumber($product, $part) ? 1 : max(1, (int) ($part->quantity ?? 1));
    }
}
