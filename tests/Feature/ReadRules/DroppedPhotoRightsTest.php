<?php

namespace Tests\Feature\ReadRules;

use App\Models\Asset;
use App\Models\Customer;
use App\Models\Material;
use App\Models\Permission;
use App\Models\Product;
use App\Models\QuoteLine;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\AttachesPhotos;
use Tests\Concerns\CreatesAuthenticatedUsers;
use Tests\Concerns\MakesQuotes;
use Tests\TestCase;

/**
 * Seeing photos and seeing the products of one's own werkbonnen lost their own
 * rights: a photo follows its record, a product follows its machines. The rights
 * are gone from the database and from the roles a new customer starts with, and
 * holding the old name opens nothing. The file of a catalogue photo is served
 * to whoever reads the offerte or customer it shows on, and to nobody else.
 */
class DroppedPhotoRightsTest extends TestCase
{
    use AttachesPhotos;
    use CreatesAuthenticatedUsers;
    use MakesQuotes;

    private const DROPPED = ['image.see', 'product.read.relevant.serviceorder'];

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
    }

    public function test_the_dropped_rights_are_gone_from_the_database_and_the_starting_roles(): void
    {
        $this->assertSame([], Permission::whereIn('name', self::DROPPED)->pluck('name')->all());

        foreach (glob(database_path('seeders/data/*_permissions.php')) as $file) {
            $this->assertSame([], array_values(array_intersect(self::DROPPED, require $file)), basename($file));
        }
    }

    public function test_holding_the_old_product_right_opens_no_product_or_its_photo(): void
    {
        $product = Product::factory()->create();
        $image = $this->photoOn($product);
        $user = $this->userWithPermissions('product.read.relevant.serviceorder', 'image.see');

        $this->assertFalse($user->can('viewAny', Product::class));
        $this->assertFalse($user->can('view', $product));
        $this->actingAs($user)->getJson(route('files.image', $image))->assertForbidden();
    }

    public function test_the_file_of_an_offerte_line_photo_is_served_to_whoever_reads_offertes(): void
    {
        $product = Product::factory()->create();
        $product_photo = $this->photoOn($product);
        $material = Material::create(['name' => 'Filter F7', 'price' => 5]);
        $material_photo = $this->photoOn($material, pivot: ['main' => false]);
        $quote = $this->makeQuote(Customer::factory()->create());

        foreach ([$product, $material] as $item) {
            QuoteLine::create(['quote_id' => $quote->id, 'kind' => 'product', 'description' => 'Regel', 'item_type' => $item::class, 'item_id' => $item->id]);
        }

        foreach ([$product_photo, $material_photo] as $image) {
            $this->actingAs($this->userWithPermissions('quote.read'))->get(route('files.image', $image))->assertOk();
            $this->actingAs($this->userWithPermissions('customer.read'))->getJson(route('files.image', $image))->assertForbidden();
        }
    }

    public function test_the_file_of_a_machines_product_photo_is_served_to_whoever_reads_customers(): void
    {
        $product = Product::factory()->create();
        $image = $this->photoOn($product);
        Asset::factory()->create(['product_id' => $product->id, 'customer_id' => Customer::factory()->create()->id]);

        $this->actingAs($this->userWithPermissions('customer.read'))->get(route('files.image', $image))->assertOk();
        $this->actingAs($this->userWithPermissions('quote.read'))->getJson(route('files.image', $image))->assertForbidden();
        $this->actingAs($this->userWithPermissions())->getJson(route('files.image', $image))->assertForbidden();
    }
}
