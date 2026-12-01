<?php

namespace Tests\Feature\ReadRules;

use App\Enums\TicketStatusses;
use App\Models\Asset;
use App\Models\Customer;
use App\Models\Product;
use App\Models\Ticket;
use Tests\Concerns\CreatesAuthenticatedUsers;
use Tests\TestCase;

/**
 * A right to change storingen reaches only the storingen this person can see.
 * Whoever may set a status or remove a storing, but reads none, changes no
 * storing by typing in its address or by picking it among others for a bulk
 * change.
 */
class TicketOutOfSightRuleTest extends TestCase
{
    use CreatesAuthenticatedUsers;

    private function ticket(): Ticket
    {
        Product::factory()->create();

        return Ticket::factory()->create([
            'asset_id' => Asset::factory()->create(['customer_id' => Customer::factory()->create()->id])->id,
            'status' => TicketStatusses::open->value,
        ]);
    }

    public function test_the_status_of_a_storing_out_of_sight_stays(): void
    {
        $ticket = $this->ticket();

        $this->actingAs($this->userWith('ticket.change_status'))
            ->patchJson('/tickets/' . $ticket->id, ['status' => TicketStatusses::gesloten->value])
            ->assertForbidden();

        $this->assertSame(TicketStatusses::open->value, $ticket->fresh()->status);
    }

    public function test_a_bulk_selection_holding_a_storing_out_of_sight_changes_none(): void
    {
        $ticket = $this->ticket();

        $this->actingAs($this->userWith('ticket.change_status'))
            ->postJson(route('tickets.bulk-update'), ['ticket_ids' => [$ticket->id], 'status' => TicketStatusses::gesloten->value])
            ->assertForbidden();

        $this->assertSame(TicketStatusses::open->value, $ticket->fresh()->status);
    }

    public function test_a_storing_out_of_sight_is_not_removed(): void
    {
        $ticket = $this->ticket();

        $this->actingAs($this->userWith('ticket.delete'))
            ->deleteJson('/tickets/' . $ticket->id)
            ->assertForbidden();

        $this->assertNotNull($ticket->fresh());
    }

    public function test_with_the_storingen_in_sight_the_bulk_change_and_the_removal_go_through(): void
    {
        $changed = $this->ticket();
        $removed = $this->ticket();

        $this->actingAs($this->userWithPermissions('ticket.read', 'ticket.change_status', 'ticket.delete'));

        $this->post(route('tickets.bulk-update'), ['ticket_ids' => [$changed->id], 'status' => TicketStatusses::gesloten->value])
            ->assertSessionHasNoErrors();
        $this->delete('/tickets/' . $removed->id)->assertSessionHasNoErrors();

        $this->assertSame(TicketStatusses::gesloten->value, $changed->fresh()->status);
        $this->assertNull($removed->fresh());
    }
}
