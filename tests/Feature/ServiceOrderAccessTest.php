<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\ServiceOrder;
use App\Models\ServiceOrderStage;
use App\Models\User;
use Tests\Concerns\CreatesAuthenticatedUsers;
use Tests\TestCase;

/**
 * One werkbon opens for the people the list shows it to, and for nobody else:
 * typing its address in is not a way around the list, and neither is changing
 * it, alone or picked among others for a bulk change.
 */
class ServiceOrderAccessTest extends TestCase
{
    use CreatesAuthenticatedUsers;

    private function order(): ServiceOrder
    {
        return ServiceOrder::factory()->create(['customer_id' => Customer::factory()->create()->id]);
    }

    private function executing(ServiceOrder $order, User $user): void
    {
        $order->executingUsers()->attach($user->id, ['type' => 'executing']);
    }

    public function test_someone_who_reads_only_their_own_cannot_open_another_werkbon(): void
    {
        $order = $this->order();

        $this->actingAs($this->userWith('serviceorder.read_own'))
            ->getJson('/serviceorders/' . $order->id)
            ->assertForbidden();
    }

    public function test_someone_who_reads_only_their_own_opens_the_werkbon_they_execute(): void
    {
        $order = $this->order();
        $user = $this->userWith('serviceorder.read_own');
        $this->executing($order, $user);

        $this->actingAs($user)->get('/serviceorders/' . $order->id)->assertOk();
    }

    public function test_someone_who_reads_werkbonnen_opens_any_of_them(): void
    {
        $this->actingAs($this->userWith('serviceorder.read'))
            ->get('/serviceorders/' . $this->order()->id)
            ->assertOk();
    }

    public function test_the_pdf_of_another_werkbon_is_refused(): void
    {
        $order = $this->order();

        $this->actingAs($this->userWithPermissions('serviceorder.read_own', 'serviceorder.export_pdf'))
            ->getJson('/serviceorders/' . $order->id . '/export/pdf')
            ->assertForbidden();
    }

    public function test_the_appointments_of_another_werkbon_are_refused(): void
    {
        $order = $this->order();

        $this->actingAs($this->userWith('serviceorder.read_own'))
            ->getJson('/api/serviceorders/' . $order->id . '/event-widget')
            ->assertForbidden();
    }

    public function test_the_appointments_of_your_own_werkbon_are_shown(): void
    {
        $order = $this->order();
        $user = $this->userWith('serviceorder.read_own');
        $this->executing($order, $user);

        $this->actingAs($user)
            ->getJson('/api/serviceorders/' . $order->id . '/event-widget')
            ->assertOk();
    }

    public function test_sending_to_the_administration_needs_its_own_permission(): void
    {
        $order = $this->order();

        $this->actingAs($this->userWith('serviceorder.read'))
            ->postJson('/serviceorders/' . $order->id . '/send-to-administration')
            ->assertForbidden();
    }

    public function test_sending_to_the_administration_is_let_through_with_the_permission(): void
    {
        $order = $this->order();

        $response = $this->actingAs($this->userWithPermissions('serviceorder.read', 'integration.send_serviceorder'))
            ->postJson('/serviceorders/' . $order->id . '/send-to-administration');

        $this->assertNotSame(403, $response->status());
    }

    public function test_someone_who_reads_only_their_own_cannot_change_another_werkbon(): void
    {
        $order = $this->order();

        $this->actingAs($this->userWithPermissions('serviceorder.read_own', 'serviceorder.update'))
            ->patchJson('/serviceorders/' . $order->id, ['customer_id' => $order->customer_id, 'external_purchaseorder_no' => 'PO-NIEUW'])
            ->assertForbidden();

        $this->assertNotSame('PO-NIEUW', $order->fresh()->external_purchaseorder_no);
    }

    public function test_someone_who_reads_only_their_own_changes_the_werkbon_they_execute(): void
    {
        $order = $this->order();
        $user = $this->userWithPermissions('serviceorder.read_own', 'serviceorder.update');
        $this->executing($order, $user);

        $this->actingAs($user)
            ->patch('/serviceorders/' . $order->id, ['customer_id' => $order->customer_id, 'external_purchaseorder_no' => 'PO-NIEUW'])
            ->assertSessionHasNoErrors();

        $this->assertSame('PO-NIEUW', $order->fresh()->external_purchaseorder_no);
    }

    public function test_a_bulk_selection_holding_another_werkbon_changes_none_of_them(): void
    {
        $own = $this->order();
        $other = $this->order();
        $user = $this->userWithPermissions('serviceorder.read_own', 'serviceorder.update');
        $this->executing($own, $user);

        $this->actingAs($user)
            ->postJson(route('serviceorders.bulk-update'), ['service_order_ids' => [$own->id, $other->id], 'external_purchaseorder_no' => 'PO-NIEUW'])
            ->assertForbidden();

        $this->assertNotSame('PO-NIEUW', $own->fresh()->external_purchaseorder_no);
        $this->assertNotSame('PO-NIEUW', $other->fresh()->external_purchaseorder_no);
    }

    public function test_a_bulk_fase_move_of_another_werkbon_is_refused(): void
    {
        $order = $this->order();
        $stage = ServiceOrderStage::create(['name' => 'Elders', 'order' => 99]);

        $this->actingAs($this->userWithPermissions('serviceorder.read_own', 'serviceorder.update'))
            ->postJson(route('serviceorders.bulk-update'), ['service_order_ids' => [$order->id], 'service_order_stage_id' => $stage->id])
            ->assertForbidden();

        $this->assertNotSame($stage->id, $order->fresh()->service_order_stage_id);
    }

    public function test_a_bulk_selection_of_their_own_werkbonnen_is_changed(): void
    {
        $order = $this->order();
        $user = $this->userWithPermissions('serviceorder.read_own', 'serviceorder.update');
        $this->executing($order, $user);

        $this->actingAs($user)
            ->post(route('serviceorders.bulk-update'), ['service_order_ids' => [$order->id], 'external_purchaseorder_no' => 'PO-NIEUW'])
            ->assertSessionHasNoErrors();

        $this->assertSame('PO-NIEUW', $order->fresh()->external_purchaseorder_no);
    }

    /** The policy asks for the permission the roles are given, not a name no role has. */
    public function test_mailing_the_pdf_with_its_keuringen_takes_the_permission_the_roles_have(): void
    {
        $order = $this->order();

        $this->assertTrue($this->userWithPermissions('serviceorder.read', 'serviceorder.email_pdf_with_jobs')->can('emailPdfWithChecks', $order));
        $this->assertFalse($this->userWithPermissions('serviceorder.read', 'serviceorder.email_pdf')->can('emailPdfWithChecks', $order));
    }
}
