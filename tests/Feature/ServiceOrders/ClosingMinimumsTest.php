<?php

namespace Tests\Feature\ServiceOrders;

use App\Actions\Remarks\AddRemarkAction;
use App\Domain\ServiceOrders\ClosingMinimums;
use App\Models\Customer;
use App\Models\ServiceOrder;
use App\Models\ServiceOrderStage;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\AttachesPhotos;
use Tests\Concerns\CreatesAuthenticatedUsers;
use Tests\TestCase;

/**
 * A werkbon only closes with as many photos and remarks on each side as the
 * administrator asks. The sides are counted apart: a photo for the customer
 * does not make up for a missing internal one, nor the other way round. The
 * werkbon's own fase change and the bulk move hold it to the same minimums.
 * Who may close without photos is let past the photo minimums, who may close
 * without remarks past the remark minimums, who may close without a signature
 * past the signature, and each only past their own.
 * The closer is not an admin: an admin holds every right, these included.
 */
class ClosingMinimumsTest extends TestCase
{
    use AttachesPhotos;
    use CreatesAuthenticatedUsers;

    private ServiceOrderStage $open;

    private ServiceOrderStage $closed;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');

        $this->open = ServiceOrderStage::create(['name' => 'Open', 'order' => 1]);
        $this->closed = ServiceOrderStage::create(['name' => 'Gesloten', 'order' => 2, 'is_closed_state' => true]);
    }

    private function signedOrder(): ServiceOrder
    {
        return ServiceOrder::factory()->create([
            'customer_id' => Customer::factory()->create()->id,
            'service_order_stage_id' => $this->open->id,
            'closed_on' => null,
            'signed_by' => 'Jan Klant',
            'signature_base64' => 'data:image/png;base64,abc',
        ]);
    }

    private function unsignedOrder(): ServiceOrder
    {
        return tap($this->signedOrder())->update(['signed_by' => null, 'signature_base64' => null]);
    }

    private function minimums(array $minimums): void
    {
        ClosingMinimums::save(array_merge(
            ['images' => 0, 'internal_images' => 0, 'remarks' => 0, 'internal_remarks' => 0],
            $minimums,
        ));
    }

    private function photos(ServiceOrder $order, int $count, bool $internal): void
    {
        for ($i = 0; $i < $count; $i++) {
            $this->photoOn($order, null, ['internal' => $internal]);
        }
    }

    private function remarks(ServiceOrder $order, int $count, bool $internal): void
    {
        $author = $this->admin();

        for ($i = 0; $i < $count; $i++) {
            app(AddRemarkAction::class)->execute($order, 'Opmerking ' . $i, $internal, $author->id);
        }
    }

    private function closer(string ...$permissions): User
    {
        return $this->userWithPermissions('serviceorder.read', 'serviceorder.update', ...$permissions);
    }

    private function close(ServiceOrder $order, string ...$permissions)
    {
        return $this->actingAs($this->closer(...$permissions))->patch(route('serviceorders.update', $order), [
            'customer_id' => $order->customer_id,
            'service_order_stage_id' => $this->closed->id,
        ]);
    }

    private function assertStaysOpen(ServiceOrder $order): void
    {
        $this->assertSame($this->open->id, $order->fresh()->service_order_stage_id);
        $this->assertNull($order->fresh()->closed_on);
    }

    private function assertClosed(ServiceOrder $order): void
    {
        $this->assertSame($this->closed->id, $order->fresh()->service_order_stage_id);
        $this->assertNotNull($order->fresh()->closed_on);
    }

    public function test_without_minimums_a_signed_werkbon_closes_with_nothing_on_it(): void
    {
        $this->minimums([]);
        $order = $this->signedOrder();

        $this->close($order)->assertSessionHasNoErrors();

        $this->assertClosed($order);
    }

    public function test_too_few_photos_for_the_customer_keeps_it_open(): void
    {
        $this->minimums(['images' => 2]);
        $order = $this->signedOrder();
        $this->photos($order, 1, internal: false);

        $this->close($order)->assertSessionHasErrors([
            'service_order_stage_id' => "Er zijn minimaal 2 foto's voor de klant nodig om de werkbon te sluiten; er is er 1.",
        ]);

        $this->assertStaysOpen($order);
    }

    public function test_exactly_the_minimum_of_photos_for_the_customer_closes_it(): void
    {
        $this->minimums(['images' => 2]);
        $order = $this->signedOrder();
        $this->photos($order, 2, internal: false);

        $this->close($order)->assertSessionHasNoErrors();

        $this->assertClosed($order);
    }

    public function test_internal_photos_do_not_count_towards_the_photos_for_the_customer(): void
    {
        $this->minimums(['images' => 1]);
        $order = $this->signedOrder();
        $this->photos($order, 3, internal: true);

        $this->close($order)->assertSessionHasErrors('service_order_stage_id');

        $this->assertStaysOpen($order);
    }

    public function test_photos_for_the_customer_do_not_count_towards_the_internal_photos(): void
    {
        $this->minimums(['internal_images' => 1]);
        $order = $this->signedOrder();
        $this->photos($order, 3, internal: false);

        $this->close($order)->assertSessionHasErrors([
            'service_order_stage_id' => 'Er is minimaal 1 interne foto nodig om de werkbon te sluiten; er zijn er 0.',
        ]);

        $this->assertStaysOpen($order);
    }

    public function test_enough_internal_photos_closes_it(): void
    {
        $this->minimums(['internal_images' => 2]);
        $order = $this->signedOrder();
        $this->photos($order, 3, internal: true);

        $this->close($order)->assertSessionHasNoErrors();

        $this->assertClosed($order);
    }

    public function test_internal_remarks_do_not_count_towards_the_remarks_for_the_customer(): void
    {
        $this->minimums(['remarks' => 1]);
        $order = $this->signedOrder();
        $this->remarks($order, 2, internal: true);

        $this->close($order)->assertSessionHasErrors([
            'service_order_stage_id' => 'Er is minimaal 1 opmerking voor de klant nodig om de werkbon te sluiten; er zijn er 0.',
        ]);

        $this->assertStaysOpen($order);
    }

    public function test_remarks_for_the_customer_do_not_count_towards_the_internal_remarks(): void
    {
        $this->minimums(['internal_remarks' => 1]);
        $order = $this->signedOrder();
        $this->remarks($order, 2, internal: false);

        $this->close($order)->assertSessionHasErrors('service_order_stage_id');

        $this->assertStaysOpen($order);
    }

    public function test_every_minimum_met_on_both_sides_closes_it(): void
    {
        $this->minimums(['images' => 1, 'internal_images' => 1, 'remarks' => 1, 'internal_remarks' => 2]);
        $order = $this->signedOrder();
        $this->photos($order, 1, internal: false);
        $this->photos($order, 1, internal: true);
        $this->remarks($order, 1, internal: false);
        $this->remarks($order, 2, internal: true);

        $this->close($order)->assertSessionHasNoErrors();

        $this->assertClosed($order);
    }

    public function test_one_side_short_keeps_it_open_even_when_the_rest_is_met(): void
    {
        $this->minimums(['images' => 1, 'internal_images' => 1, 'remarks' => 1, 'internal_remarks' => 2]);
        $order = $this->signedOrder();
        $this->photos($order, 1, internal: false);
        $this->photos($order, 1, internal: true);
        $this->remarks($order, 1, internal: false);
        $this->remarks($order, 1, internal: true);

        $this->close($order)->assertSessionHasErrors('service_order_stage_id');

        $this->assertStaysOpen($order);
    }

    public function test_the_bulk_move_holds_each_werkbon_to_the_same_minimums(): void
    {
        $this->minimums(['internal_remarks' => 1]);
        $short = $this->signedOrder();
        $ready = $this->signedOrder();
        $this->remarks($ready, 1, internal: true);

        $this->actingAs($this->closer())
            ->post(route('serviceorders.bulk-update'), [
                'service_order_ids' => [$short->id, $ready->id],
                'service_order_stage_id' => $this->closed->id,
            ]);

        $this->assertStaysOpen($short);
        $this->assertClosed($ready);
        $this->assertStringContainsString($short->number . ' (te weinig interne opmerkingen)', session('error'));
    }

    public function test_who_may_close_without_photos_closes_with_too_few_photos_on_either_side(): void
    {
        $this->minimums(['images' => 2, 'internal_images' => 1]);
        $order = $this->signedOrder();

        $this->close($order, 'serviceorder.close_without_photos')->assertSessionHasNoErrors();

        $this->assertClosed($order);
    }

    public function test_who_may_close_without_photos_is_still_held_to_the_remarks(): void
    {
        $this->minimums(['images' => 1, 'remarks' => 1]);
        $order = $this->signedOrder();

        $this->close($order, 'serviceorder.close_without_photos')->assertSessionHasErrors([
            'service_order_stage_id' => 'Er is minimaal 1 opmerking voor de klant nodig om de werkbon te sluiten; er zijn er 0.',
        ]);

        $this->assertCount(1, session('errors')->get('service_order_stage_id'));
        $this->assertStaysOpen($order);
    }

    public function test_the_bulk_move_lets_who_may_close_without_photos_past_the_photo_minimums(): void
    {
        $this->minimums(['images' => 1]);
        $order = $this->signedOrder();

        $this->actingAs($this->closer('serviceorder.close_without_photos'))
            ->post(route('serviceorders.bulk-update'), [
                'service_order_ids' => [$order->id],
                'service_order_stage_id' => $this->closed->id,
            ]);

        $this->assertClosed($order);
    }

    public function test_who_may_close_without_remarks_closes_with_too_few_or_too_short_remarks_on_either_side(): void
    {
        $this->minimums(['remarks' => 2, 'internal_remarks' => 1, 'internal_remarks_length' => 20]);
        $order = $this->signedOrder();
        $this->remarks($order, 1, internal: true);

        $this->close($order, 'serviceorder.close_without_remarks')->assertSessionHasNoErrors();

        $this->assertClosed($order);
    }

    public function test_who_may_close_without_remarks_is_still_held_to_the_photos(): void
    {
        $this->minimums(['images' => 1, 'remarks' => 1]);
        $order = $this->signedOrder();

        $this->close($order, 'serviceorder.close_without_remarks')->assertSessionHasErrors([
            'service_order_stage_id' => 'Er is minimaal 1 foto voor de klant nodig om de werkbon te sluiten; er zijn er 0.',
        ]);

        $this->assertCount(1, session('errors')->get('service_order_stage_id'));
        $this->assertStaysOpen($order);
    }

    public function test_the_bulk_move_lets_who_may_close_without_remarks_past_the_remark_minimums(): void
    {
        $this->minimums(['internal_remarks' => 1]);
        $order = $this->signedOrder();

        $this->actingAs($this->closer('serviceorder.close_without_remarks'))
            ->post(route('serviceorders.bulk-update'), [
                'service_order_ids' => [$order->id],
                'service_order_stage_id' => $this->closed->id,
            ]);

        $this->assertClosed($order);
    }

    public function test_who_holds_both_rights_closes_without_photos_and_remarks(): void
    {
        $this->minimums(['images' => 1, 'internal_images' => 1, 'remarks' => 1, 'internal_remarks' => 1]);
        $order = $this->signedOrder();

        $this->close($order, 'serviceorder.close_without_photos', 'serviceorder.close_without_remarks')
            ->assertSessionHasNoErrors();

        $this->assertClosed($order);
    }

    public function test_an_unsigned_werkbon_stays_open(): void
    {
        $order = $this->unsignedOrder();

        $this->close($order)->assertSessionHasErrors([
            'service_order_stage_id' => 'De werkbon moet ondertekend zijn door de klant voordat deze gesloten kan worden.',
        ]);

        $this->assertStaysOpen($order);
    }

    public function test_who_may_close_without_a_signature_closes_an_unsigned_werkbon(): void
    {
        $order = $this->unsignedOrder();

        $this->close($order, 'serviceorder.close_without_signature')->assertSessionHasNoErrors();

        $this->assertClosed($order);
    }

    public function test_who_may_close_without_a_signature_is_still_held_to_the_minimums(): void
    {
        $this->minimums(['remarks' => 1]);
        $order = $this->unsignedOrder();

        $this->close($order, 'serviceorder.close_without_signature')->assertSessionHasErrors([
            'service_order_stage_id' => 'Er is minimaal 1 opmerking voor de klant nodig om de werkbon te sluiten; er zijn er 0.',
        ]);

        $this->assertCount(1, session('errors')->get('service_order_stage_id'));
        $this->assertStaysOpen($order);
    }

    public function test_the_bulk_move_lets_who_may_close_without_a_signature_close_an_unsigned_werkbon(): void
    {
        $order = $this->unsignedOrder();

        $this->actingAs($this->closer('serviceorder.close_without_signature'))
            ->post(route('serviceorders.bulk-update'), [
                'service_order_ids' => [$order->id],
                'service_order_stage_id' => $this->closed->id,
            ]);

        $this->assertClosed($order);
    }
}
