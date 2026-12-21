<?php

namespace Database\Seeders\Demo;

use App\Actions\Remarks\AddRemarkAction;
use App\Enums\TicketStatusses;
use App\Models\Activity;
use App\Models\Ticket;
use App\Models\User;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;

/**
 * One storing with a history: the desk writes down what the customer said on the
 * phone, the mechanic writes down what is left after the visit and closes it. Every
 * other demo ticket was created closed and only says it was created, so without
 * this one no timeline shows how a long remark reads.
 *
 * Remarks are placed and the ticket is closed the way the screen does it, by the
 * person who would have done it, so the trail is written by its own listeners. Only
 * the moments are set back to when they would have happened.
 */
final class TicketStory
{
    /**
     * @param  array{desk: string, mechanic: string}  $remarks
     */
    public function tell(Ticket $ticket, User $desk, User $mechanic, array $remarks): void
    {
        $created = CarbonImmutable::parse($ticket->created_at);
        $visit_end = $ticket->serviceOrder?->events()->where('end', '<', now())->max('end');
        $visited = $visit_end ? CarbonImmutable::parse($visit_end) : $created->addDay();

        Activity::whereIn('id', $ticket->activities()->where('event_key', 'like', '%.created')->pluck('activities.id'))
            ->update(['occurred_at' => $created, 'created_at' => $created]);

        $ticket->forceFill([
            'status' => TicketStatusses::in_behandeling->value,
            'closed_by_id' => null,
            'closed_on' => null,
        ])->saveQuietly();

        $this->as($desk, $created->addHours(2), fn () => app(AddRemarkAction::class)
            ->execute($ticket, $remarks['desk'], false, $desk->id));

        $this->as($mechanic, $visited, fn () => app(AddRemarkAction::class)
            ->execute($ticket, $remarks['mechanic'], false, $mechanic->id));

        $this->as($mechanic, $visited->addMinutes(4), fn () => $ticket->update([
            'status' => TicketStatusses::gesloten->value,
        ]));
    }

    /**
     * Does one step as this person at this moment. The clock covers the record's own
     * timestamps; the trail stamps its entries with the real time, so the entries the
     * step wrote are dated afterwards.
     */
    private function as(User $person, CarbonImmutable $at, Closure $step): void
    {
        $last_entry = Activity::max('id') ?? 0;

        Auth::setUser($person);
        Carbon::setTestNow($at);

        try {
            $step();
        } finally {
            Carbon::setTestNow();
            Auth::forgetUser();
        }

        Activity::where('id', '>', $last_entry)
            ->update(['occurred_at' => $at, 'created_at' => $at, 'updated_at' => $at]);
    }
}
