<?php

namespace Tests\Feature\ServiceOrders;

use App\Domain\Signals\ServiceOrders\ServiceOrderInvoiceRecorded;
use App\Enums\ServiceOrderTypes;
use App\Models\Activity;
use App\Models\Customer;
use App\Models\ServiceOrder;
use App\Models\ServiceOrderStage;
use App\Support\BulkSelection;
use Illuminate\Support\Facades\Event;
use Tests\Concerns\CreatesAuthenticatedUsers;
use Tests\TestCase;

/**
 * Changing fields on a selection of werkbonnen writes exactly the fields sent,
 * on every werkbon picked, through the same update as the werkbon's own page:
 * a first factuurnummer moves each one to the invoiced fase, and each change
 * lands on that werkbon's own timeline. Fields a person may not change are
 * never written, and a selection past the bulk limit changes nothing.
 */
class BulkFieldUpdateTest extends TestCase
{
    use CreatesAuthenticatedUsers;

    private ServiceOrderStage $open;

    private ServiceOrderStage $closed;

    private ServiceOrderStage $invoiced;

    protected function setUp(): void
    {
        parent::setUp();

        ServiceOrderStage::query()->delete();

        $this->open = ServiceOrderStage::create(['name' => 'Open', 'order' => 1]);
        $this->closed = ServiceOrderStage::create(['name' => 'Gesloten', 'order' => 2, 'is_closed_state' => true]);
        $this->invoiced = ServiceOrderStage::create(['name' => 'Gefactureerd', 'order' => 3, 'is_invoiced_state' => true]);
    }

    private function order(array $attributes = []): ServiceOrder
    {
        return ServiceOrder::factory()->create(array_merge([
            'customer_id' => Customer::factory()->create()->id,
            'service_order_stage_id' => $this->open->id,
            'type' => ServiceOrderTypes::service,
            'external_invoice_no' => null,
            'external_purchaseorder_no' => 'PO-OUD',
            'order_date' => '2026-01-15',
            'financial_comments' => 'Oud commentaar',
            'description' => 'Onderhoud',
        ], $attributes));
    }

    private function bulkUpdate(array $orders, array $fields)
    {
        return $this->post(route('serviceorders.bulk-update'), [
            'service_order_ids' => collect($orders)->pluck('id')->all(),
            ...$fields,
        ]);
    }

    public function test_every_field_sent_changes_on_every_selected_werkbon(): void
    {
        $orders = [$this->order(), $this->order()];

        $this->actingAs($this->admin());
        $this->bulkUpdate($orders, [
            'external_invoice_no' => 'F-2026-100',
            'external_purchaseorder_no' => 'PO-NIEUW',
            'order_date' => '2026-11-01',
            'type' => ServiceOrderTypes::installation->value,
            'financial_comments' => 'Nieuw commentaar',
        ])->assertSessionHasNoErrors();

        foreach ($orders as $order) {
            $order = $order->fresh();
            $this->assertSame('F-2026-100', $order->external_invoice_no);
            $this->assertSame('PO-NIEUW', $order->external_purchaseorder_no);
            $this->assertSame('2026-11-01', $order->order_date->format('Y-m-d'));
            $this->assertSame(ServiceOrderTypes::installation, $order->type);
            $this->assertSame('Nieuw commentaar', $order->financial_comments);
        }
    }

    public function test_fields_not_sent_are_left_alone_and_unselected_werkbonnen_are_untouched(): void
    {
        $selected = $this->order();
        $other = $this->order();

        $this->actingAs($this->admin());
        $this->bulkUpdate([$selected], ['external_purchaseorder_no' => 'PO-NIEUW'])->assertSessionHasNoErrors();

        $selected = $selected->fresh();
        $this->assertSame('PO-NIEUW', $selected->external_purchaseorder_no);
        $this->assertSame('Oud commentaar', $selected->financial_comments);
        $this->assertSame('2026-01-15', $selected->order_date->format('Y-m-d'));
        $this->assertSame(ServiceOrderTypes::service, $selected->type);
        $this->assertSame('Onderhoud', $selected->description);
        $this->assertSame('PO-OUD', $other->fresh()->external_purchaseorder_no);
    }

    public function test_a_field_sent_empty_is_emptied_on_every_selected_werkbon(): void
    {
        $orders = [$this->order(), $this->order()];

        $this->actingAs($this->admin());
        $this->bulkUpdate($orders, ['external_purchaseorder_no' => null])->assertSessionHasNoErrors();

        foreach ($orders as $order) {
            $this->assertNull($order->fresh()->external_purchaseorder_no);
        }
    }

    public function test_without_the_update_permission_nothing_changes(): void
    {
        $order = $this->order();

        $this->actingAs($this->userWithPermissions('serviceorder.read', 'serviceorder.change_type', 'serviceorder.see_financials'));
        $this->bulkUpdate([$order], [
            'external_purchaseorder_no' => 'PO-NIEUW',
            'type' => ServiceOrderTypes::installation->value,
        ])->assertSessionHas('error', 'U heeft geen toestemming om deze actie uit te voeren.');

        $this->assertSame('PO-OUD', $order->fresh()->external_purchaseorder_no);
        $this->assertSame(ServiceOrderTypes::service, $order->fresh()->type);
    }

    public function test_the_type_is_not_written_without_the_permission_to_change_it(): void
    {
        $order = $this->order();

        $this->actingAs($this->userWithPermissions('serviceorder.update', 'serviceorder.read'));
        $this->bulkUpdate([$order], [
            'external_purchaseorder_no' => 'PO-NIEUW',
            'type' => ServiceOrderTypes::installation->value,
        ])->assertSessionHasNoErrors();

        $this->assertSame('PO-NIEUW', $order->fresh()->external_purchaseorder_no);
        $this->assertSame(ServiceOrderTypes::service, $order->fresh()->type);
    }

    public function test_financial_comments_are_not_written_without_the_right_to_see_financials(): void
    {
        $order = $this->order();

        $this->actingAs($this->userWithPermissions('serviceorder.update', 'serviceorder.read'));
        $this->bulkUpdate([$order], [
            'external_purchaseorder_no' => 'PO-NIEUW',
            'financial_comments' => 'Gekaapt',
        ])->assertSessionHasNoErrors();

        $this->assertSame('PO-NIEUW', $order->fresh()->external_purchaseorder_no);
        $this->assertSame('Oud commentaar', $order->fresh()->financial_comments);
    }

    public function test_only_fields_the_person_may_not_change_is_refused_as_nothing_to_change(): void
    {
        $order = $this->order();

        $this->actingAs($this->userWithPermissions('serviceorder.update', 'serviceorder.read'));
        $this->bulkUpdate([$order], [
            'type' => ServiceOrderTypes::installation->value,
            'financial_comments' => 'Gekaapt',
        ])->assertSessionHasErrors('service_order_ids');

        $this->assertSame(ServiceOrderTypes::service, $order->fresh()->type);
        $this->assertSame('Oud commentaar', $order->fresh()->financial_comments);
    }

    public function test_a_closed_werkbon_keeps_its_type_while_its_other_fields_change(): void
    {
        $open = $this->order();
        $closed = $this->order(['service_order_stage_id' => $this->closed->id]);

        $this->actingAs($this->admin());
        $this->bulkUpdate([$open, $closed], [
            'type' => ServiceOrderTypes::installation->value,
            'external_purchaseorder_no' => 'PO-NIEUW',
        ])->assertSessionHasNoErrors();

        $this->assertSame(ServiceOrderTypes::installation, $open->fresh()->type);
        $this->assertSame(ServiceOrderTypes::service, $closed->fresh()->type);
        $this->assertSame('PO-NIEUW', $closed->fresh()->external_purchaseorder_no);
        $this->assertStringContainsString('1 gesloten werkbon hield zijn type.', session('success'));
    }

    public function test_a_first_invoice_number_moves_each_werkbon_to_the_invoiced_fase(): void
    {
        $orders = [$this->order(), $this->order(['service_order_stage_id' => $this->closed->id])];

        $this->actingAs($this->admin());
        $this->bulkUpdate($orders, ['external_invoice_no' => 'F-2026-200'])->assertSessionHasNoErrors();

        foreach ($orders as $order) {
            $this->assertSame($this->invoiced->id, $order->fresh()->service_order_stage_id);
        }
    }

    public function test_the_invoice_is_announced_once_per_werkbon_and_not_for_one_that_already_had_a_number(): void
    {
        Event::fake([ServiceOrderInvoiceRecorded::class]);

        $first = $this->order();
        $second = $this->order();
        $already_invoiced = $this->order(['external_invoice_no' => 'F-OUD']);

        $this->actingAs($this->admin());
        $this->bulkUpdate([$first, $second, $already_invoiced], ['external_invoice_no' => 'F-2026-300'])
            ->assertSessionHasNoErrors();

        Event::assertDispatchedTimes(ServiceOrderInvoiceRecorded::class, 2);
        Event::assertDispatched(ServiceOrderInvoiceRecorded::class, fn ($signal) => $signal->serviceOrder()->is($first));
        Event::assertDispatched(ServiceOrderInvoiceRecorded::class, fn ($signal) => $signal->serviceOrder()->is($second));
        Event::assertNotDispatched(ServiceOrderInvoiceRecorded::class, fn ($signal) => $signal->serviceOrder()->is($already_invoiced));
        $this->assertSame('F-2026-300', $already_invoiced->fresh()->external_invoice_no);
    }

    public function test_each_werkbon_gets_its_own_timeline_entry_with_the_value_before_and_after(): void
    {
        $orders = [$this->order(), $this->order()];
        $user = $this->admin();

        $this->actingAs($user);
        $this->bulkUpdate($orders, ['external_purchaseorder_no' => 'PO-NIEUW'])->assertSessionHasNoErrors();

        foreach ($orders as $order) {
            $activity = Activity::with('fieldChanges')
                ->where('event_key', 'serviceorder.updated')
                ->where('subject_type', ServiceOrder::class)
                ->where('subject_id', $order->id)
                ->sole();
            $change = $activity->fieldChanges->firstWhere('field', 'external_purchaseorder_no');

            $this->assertSame($user->id, $activity->user_id);
            $this->assertSame('PO-OUD', $change->old_value);
            $this->assertSame('PO-NIEUW', $change->new_value);
        }
    }

    public function test_a_selection_over_the_bulk_limit_is_refused_before_anything_changes(): void
    {
        $order = $this->order();
        $ids = array_fill(0, BulkSelection::LIMIT + 1, $order->id);

        $this->actingAs($this->admin())
            ->post(route('serviceorders.bulk-update'), [
                'service_order_ids' => $ids,
                'external_purchaseorder_no' => 'PO-NIEUW',
            ])
            ->assertSessionHasErrors('service_order_ids');

        $this->assertSame('PO-OUD', $order->fresh()->external_purchaseorder_no);
    }

    public function test_an_invalid_value_refuses_the_whole_selection(): void
    {
        $orders = [$this->order(), $this->order()];

        $this->actingAs($this->admin());
        $this->bulkUpdate($orders, [
            'external_purchaseorder_no' => 'PO-NIEUW',
            'order_date' => 'geen datum',
            'type' => 'onbekend',
        ])->assertSessionHasErrors(['order_date', 'type']);

        foreach ($orders as $order) {
            $this->assertSame('PO-OUD', $order->fresh()->external_purchaseorder_no);
        }
    }

    public function test_a_werkbon_that_does_not_exist_refuses_the_selection(): void
    {
        $order = $this->order();

        $this->actingAs($this->admin())
            ->post(route('serviceorders.bulk-update'), [
                'service_order_ids' => [$order->id, $order->id + 100000],
                'external_purchaseorder_no' => 'PO-NIEUW',
            ])
            ->assertSessionHasErrors('service_order_ids.1');

        $this->assertSame('PO-OUD', $order->fresh()->external_purchaseorder_no);
    }

    public function test_nothing_to_change_is_refused(): void
    {
        $order = $this->order();

        $this->actingAs($this->admin());
        $this->bulkUpdate([$order], [])->assertSessionHasErrors('service_order_ids');
    }

    public function test_fields_and_a_fase_change_together_in_one_request(): void
    {
        $order = $this->order(['signed_by' => 'Jan Klant', 'signature_base64' => 'data:image/png;base64,abc']);

        $this->actingAs($this->admin());
        $this->bulkUpdate([$order], [
            'external_purchaseorder_no' => 'PO-NIEUW',
            'service_order_stage_id' => $this->closed->id,
        ])->assertSessionHasNoErrors();

        $this->assertSame('PO-NIEUW', $order->fresh()->external_purchaseorder_no);
        $this->assertSame($this->closed->id, $order->fresh()->service_order_stage_id);
    }
}
