<?php

namespace App\Http\Requests\Concerns;

use App\Models\Ticket;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * A line booked on a werkbon from the screen of one of its storingen: the
 * werkbon keeps the line, and the line names the storing it was used for.
 * Only a storing on that same werkbon, and only through the werkbon's own
 * address: a task's lines belong to the task.
 *
 * @mixin FormRequest
 */
trait BooksForATicket
{
    /** @return array<string, array<int, mixed>> */
    protected function ticketContextRules(): array
    {
        $service_order = $this->route('serviceorder');

        return [
            'ticket_id' => [
                Rule::prohibitedIf($service_order === null),
                'nullable',
                'integer',
                Rule::exists('tickets', 'id')->where('service_order_id', $service_order?->getKey()),
            ],
        ];
    }

    /** @return array<string, string> */
    protected function ticketContextMessages(): array
    {
        return [
            'ticket_id.exists' => 'Deze storing staat niet op deze werkbon.',
            'ticket_id.prohibited' => 'Materiaal voor een storing boek je op de werkbon zelf, niet op een taak.',
        ];
    }

    /** The storing the line is for, or null for a line on the werkbon alone. */
    public function ticketContext(): ?Ticket
    {
        $ticket_id = $this->validated('ticket_id');

        return $ticket_id ? Ticket::find($ticket_id) : null;
    }

    /** What the line itself stores: everything but the storing, which goes in its own columns. */
    public function lineAttributes(): array
    {
        return $this->safe()->except('ticket_id');
    }
}
