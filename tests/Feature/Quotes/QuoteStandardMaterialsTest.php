<?php

namespace Tests\Feature\Quotes;

use App\Models\Materiable;
use App\Models\Material;
use App\Models\Product;
use App\Models\Productable;
use App\Models\Quote;
use App\Models\QuoteLine;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\CreatesAuthenticatedUsers;
use Tests\Concerns\MakesQuotes;
use Tests\TestCase;

/**
 * A product's standard materials are materials linked to the product, rows of
 * materiables, apart from the parts of a bundle in productables. They come onto
 * a quote with the product, at their own price, for every unit offered, and
 * follow the product's quantity until someone sets one by hand. The endpoints
 * for standard materials reach neither the parts of a bundle nor the
 * materials it takes to install the product.
 */
class QuoteStandardMaterialsTest extends TestCase
{
    use CreatesAuthenticatedUsers;
    use MakesQuotes;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        $this->signIn($this->admin());
        $this->product = Product::factory()->create(['retail_price' => 1000, 'purchase_price' => 600]);
    }

    public function test_a_standard_material_is_stored_as_a_material_linked_to_the_product(): void
    {
        $bracket = $this->material('Muurbeugel', 12.5);

        $this->post("/products/{$this->product->id}/material-defaults", [
            'material_id' => $bracket->id,
            'quantity' => 2.5,
            'prompt' => 'always',
        ])->assertSessionHasNoErrors();

        $default = $this->product->materialDefaults()->sole();
        $this->assertSame(Product::class, $default->materiable_type);
        $this->assertSame($this->product->id, $default->materiable_id);
        $this->assertSame($bracket->id, $default->material_id);
        $this->assertSame('quote', $default->type->value);
        $this->assertSame(2.5, $default->quantity);
        $this->assertSame('always', $default->prompt->value);
    }

    public function test_a_material_is_set_once_per_product(): void
    {
        $bracket = $this->material('Muurbeugel', 12.5);
        $this->setDefault($bracket, 1, 'always');

        $this->post("/products/{$this->product->id}/material-defaults", [
            'material_id' => $bracket->id,
            'quantity' => 3,
            'prompt' => 'ask',
        ])->assertSessionHasErrors('material_id');

        $this->assertSame(1, $this->product->materialDefaults()->count());
    }

    public function test_managing_standard_materials_takes_its_own_right(): void
    {
        $bracket = $this->material('Muurbeugel', 12.5);
        $fields = ['material_id' => $bracket->id, 'quantity' => 1, 'prompt' => 'always'];

        $this->actingAs($this->userWithPermissions('quote.read', 'quote.update', 'product.read', 'product.update'))
            ->postJson("/products/{$this->product->id}/material-defaults", $fields)
            ->assertForbidden();
        $this->assertSame(0, $this->product->materialDefaults()->count());

        $this->actingAs($this->userWithPermissions('quote.read', 'quote.manage_defaults'))
            ->post("/products/{$this->product->id}/material-defaults", $fields)
            ->assertSessionHasNoErrors();
        $this->assertSame(1, $this->product->materialDefaults()->count());
    }

    public function test_offering_a_product_brings_its_materials_for_every_unit_at_their_own_price(): void
    {
        $quote = $this->makeQuote();
        $line = $this->offerWithMaterials($quote);

        $children = $line->children()->get()->keyBy('description');
        $this->assertEqualsCanonicalizing(['Muurbeugel', 'Koelleiding'], $children->keys()->all());
        $this->assertSame(3.0, (float) $children['Muurbeugel']->quantity);
        $this->assertSame(12.5, (float) $children['Muurbeugel']->unit_price);
        $this->assertSame(7.0, (float) $children['Koelleiding']->quantity);
        $this->assertSame(1000.0, (float) $line->unit_price);
        $this->assertSame(2.0, (float) $line->quantity);
        $this->assertSame(2000 + 37.5 + 7 * 20, $quote->fresh()->totals()->toArray(with_margin: false)['net']);
    }

    public function test_materials_follow_the_product_quantity_unless_set_by_hand(): void
    {
        $quote = $this->makeQuote();
        $line = $this->offerWithMaterials($quote);

        $this->patch("/quotes/{$quote->id}/lines/{$line->id}", ['quantity' => 4])->assertSessionHasNoErrors();

        $children = $line->children()->get()->keyBy('description');
        $this->assertSame(6.0, (float) $children['Muurbeugel']->quantity);
        $this->assertSame(7.0, (float) $children['Koelleiding']->quantity, 'Seven metres was chosen, not the standard six.');
    }

    public function test_a_part_of_a_bundle_cannot_be_chosen_as_a_material(): void
    {
        $part = $this->bundlePart();
        $quote = $this->makeQuote();

        $this->post("/quotes/{$quote->id}/products", [
            'product_id' => $this->product->id,
            'quantity' => 1,
            'materials' => [['default_id' => $part->id, 'quantity' => 1]],
        ])->assertSessionHasErrors('materials.0.default_id');

        $this->assertSame(0, $quote->lines()->count());
    }

    public function test_a_part_of_a_bundle_never_comes_along_as_a_material(): void
    {
        $this->bundlePart();
        $quote = $this->makeQuote();

        $this->post("/quotes/{$quote->id}/products", ['product_id' => $this->product->id, 'quantity' => 1])
            ->assertSessionHasNoErrors();

        $this->assertSame(1, $quote->lines()->count());
        $this->assertSame(0, $this->product->materialDefaults()->count());
    }

    public function test_the_standard_material_endpoints_leave_the_parts_of_a_bundle_alone(): void
    {
        $part = $this->bundlePart();

        $this->patchJson("/products/{$this->product->id}/material-defaults/{$part->id}", ['quantity' => 5])->assertNotFound();
        $this->deleteJson("/products/{$this->product->id}/material-defaults/{$part->id}")->assertNotFound();

        $this->assertSame(1.0, (float) Productable::findOrFail($part->id)->quantity);
    }

    public function test_the_standard_material_endpoints_cannot_reach_installation_materials(): void
    {
        $this->post("/products/{$this->product->id}/installation-materials", [
            'material_id' => $this->material('Muurbeugel', 12.5)->id,
            'quantity' => 1,
        ])->assertSessionHasNoErrors();
        $installation = $this->product->installationMaterials()->sole();

        $this->patchJson("/products/{$this->product->id}/material-defaults/{$installation->id}", ['quantity' => 5])->assertNotFound();
        $this->deleteJson("/products/{$this->product->id}/material-defaults/{$installation->id}")->assertNotFound();

        $this->assertSame(1.0, Materiable::findOrFail($installation->id)->quantity);
    }

    public function test_a_removed_standard_material_no_longer_comes_along(): void
    {
        $default = $this->setDefault($this->material('Muurbeugel', 12.5), 1, 'always');

        $this->delete("/products/{$this->product->id}/material-defaults/{$default->id}")->assertSessionHasNoErrors();
        $quote = $this->makeQuote();
        $this->post("/quotes/{$quote->id}/products", ['product_id' => $this->product->id, 'quantity' => 1]);

        $this->assertNull(Materiable::find($default->id));
        $this->assertSame(['product'], $quote->lines()->pluck('kind')->all());
    }

    private function offerWithMaterials(Quote $quote): QuoteLine
    {
        $this->setDefault($this->material('Muurbeugel', 12.5), 1.5, 'always');
        $piping = $this->setDefault($this->material('Koelleiding', 20), 3, 'ask');
        $this->setDefault($this->material('Condenspomp', 90), 1, 'suggest');

        $this->post("/quotes/{$quote->id}/products", [
            'product_id' => $this->product->id,
            'quantity' => 2,
            'materials' => [['default_id' => $piping->id, 'quantity' => 7]],
        ])->assertSessionHasNoErrors();

        return $quote->lines()->whereNull('parent_id')->sole();
    }

    private function setDefault(Material $material, float $quantity, string $prompt): Materiable
    {
        $this->post("/products/{$this->product->id}/material-defaults", [
            'material_id' => $material->id,
            'quantity' => $quantity,
            'prompt' => $prompt,
        ])->assertSessionHasNoErrors();

        return $this->product->materialDefaults()->where('material_id', $material->id)->sole();
    }

    private function material(string $name, float $price): Material
    {
        return Material::create(['name' => $name, 'price' => $price]);
    }

    private function bundlePart(): Productable
    {
        return Productable::create([
            'product_id' => $this->product->id,
            'productable_type' => Product::class,
            'productable_id' => Product::factory()->create()->id,
            'quantity' => 1,
        ]);
    }
}
