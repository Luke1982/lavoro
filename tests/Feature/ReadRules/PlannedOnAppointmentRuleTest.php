<?php

namespace Tests\Feature\ReadRules;

use App\Enums\ServiceJobOutcomes;
use App\Models\Asset;
use App\Models\Customer;
use App\Models\Event;
use App\Models\Product;
use App\Models\ServiceJob;
use App\Models\ServiceOrder;
use App\Models\ServiceOrderStage;
use App\Models\Ticket;
use App\Models\User;
use Tests\Concerns\CreatesAuthenticatedUsers;
use Tests\TestCase;

/**
 * Whoever is planned on an appointment of a werkbon, and holds no right at all,
 * works it: opens the werkbon and its keuring, and while it is open the machine
 * and the storing on it, which they may also edit. A cancelled appointment plans
 * nobody, and a closed werkbon keeps only the werkbon and keuring in sight.
 */
class PlannedOnAppointmentRuleTest extends TestCase
{
    use CreatesAuthenticatedUsers;

    private ServiceOrder $order;

    private Asset $machine;

    private ServiceJob $keuring;

    private Ticket $ticket;

    private Event $appointment;

    private User $planned;

    protected function setUp(): void
    {
        parent::setUp();

        $customer = Customer::factory()->create();
        $this->order = ServiceOrder::factory()->create(['customer_id' => $customer->id]);
        $this->machine = Asset::factory()->create(['customer_id' => $customer->id, 'product_id' => Product::factory()->create()->id]);
        $this->keuring = ServiceJob::factory()->create([
            'service_order_id' => $this->order->id,
            'asset_id' => $this->machine->id,
            'outcome' => ServiceJobOutcomes::goedkeur->value,
        ]);
        $this->ticket = Ticket::factory()->create([
            'asset_id' => $this->machine->id,
            'service_order_id' => $this->order->id,
            'subject' => 'Lekt',
        ]);
        $this->planned = $this->userWithPermissions();
        $this->appointment = Event::factory()->create();
        $this->order->events()->attach($this->appointment->id);
        $this->appointment->syncExecutingUsers([$this->planned->id]);
    }

    private function editTicket(User $user)
    {
        return $this->actingAs($user)->patchJson('/tickets/' . $this->ticket->id, ['subject' => 'Lekt niet meer']);
    }

    private function close(): void
    {
        $closed = ServiceOrderStage::create(['name' => 'Gesloten', 'order' => 99, 'is_closed_state' => true]);
        $this->order->update(['service_order_stage_id' => $closed->id]);
    }

    public function test_planned_on_an_appointment_without_any_right_works_the_werkbon(): void
    {
        $this->actingAs($this->planned);
        $this->get('/serviceorders/' . $this->order->id)->assertOk();
        $this->get('/servicejobs/' . $this->keuring->id)->assertOk();
        $this->get('/assets/' . $this->machine->id)->assertOk();
        $this->get('/tickets/' . $this->ticket->id)->assertOk();
        $this->from('/tickets/' . $this->ticket->id)
            ->patch('/tickets/' . $this->ticket->id, ['subject' => 'Lekt niet meer'])
            ->assertSessionHasNoErrors()
            ->assertSessionMissing('error');

        $this->assertSame('Lekt niet meer', $this->ticket->fresh()->subject);
    }

    public function test_a_cancelled_appointment_opens_nothing(): void
    {
        $this->appointment->update(['status' => 'Geannuleerd']);

        $this->actingAs($this->planned);
        $this->getJson('/serviceorders/' . $this->order->id)->assertForbidden();
        $this->getJson('/servicejobs/' . $this->keuring->id)->assertForbidden();
        $this->getJson('/assets/' . $this->machine->id)->assertForbidden();
        $this->getJson('/tickets/' . $this->ticket->id)->assertForbidden();
        $this->editTicket($this->planned)->assertForbidden();

        $this->assertSame('Lekt', $this->ticket->fresh()->subject);
    }

    public function test_someone_on_no_appointment_of_it_opens_nothing(): void
    {
        $other = $this->userWithPermissions();
        Event::factory()->create()->syncExecutingUsers([$other->id]);

        $this->actingAs($other);
        $this->getJson('/serviceorders/' . $this->order->id)->assertForbidden();
        $this->getJson('/servicejobs/' . $this->keuring->id)->assertForbidden();
        $this->getJson('/assets/' . $this->machine->id)->assertForbidden();
        $this->editTicket($other)->assertForbidden();

        $this->assertSame('Lekt', $this->ticket->fresh()->subject);
    }

    public function test_on_a_closed_werkbon_the_machine_and_storing_close_with_it(): void
    {
        $this->close();

        $this->actingAs($this->planned);
        $this->get('/serviceorders/' . $this->order->id)->assertOk();
        $this->get('/servicejobs/' . $this->keuring->id)->assertOk();
        $this->getJson('/assets/' . $this->machine->id)->assertForbidden();
        $this->getJson('/tickets/' . $this->ticket->id)->assertForbidden();
        $this->editTicket($this->planned)->assertForbidden();

        $this->assertSame('Lekt', $this->ticket->fresh()->subject);
    }

    public function test_being_planned_does_not_give_the_right_to_change_the_keuring(): void
    {
        $this->actingAs($this->planned)
            ->patchJson('/servicejobs/' . $this->keuring->id, ['outcome' => ServiceJobOutcomes::afkeur->value, 'completed_on' => '2026-11-02'])
            ->assertForbidden();
        $this->actingAs($this->planned)->deleteJson('/servicejobs/' . $this->keuring->id)->assertForbidden();

        $this->assertModelExists($this->keuring);
        $this->assertSame(ServiceJobOutcomes::goedkeur->value, $this->keuring->fresh()->outcome);
    }
}
