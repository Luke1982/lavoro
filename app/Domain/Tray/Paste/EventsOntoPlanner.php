<?php

namespace App\Domain\Tray\Paste;

use App\Actions\Appointments\AppointmentAssignment;
use App\Actions\Appointments\AppointmentChanges;
use App\Actions\Appointments\MoveAppointmentAction;
use App\Actions\Appointments\UpdateAppointmentAction;
use App\Domain\Planning\AppointmentCollisions;
use App\Domain\Planning\Clock;
use App\Domain\Planning\Placement;
use App\Domain\Tray\Kinds\EventKind;
use App\Exceptions\Refusal;
use App\Models\Event;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Gate;

/**
 * An afspraak dropped on a technician's day: it moves there, at its own length,
 * as dragging it across the planner would. Whoever does it alone hands it to
 * the technician it was dropped on; a crew stays as it is, so it only goes in
 * the row of one of them.
 *
 * It asks nothing, unless it would land on another appointment: then it says
 * which, and moves only when told to go ahead anyway. The free time that day,
 * when there is one, is offered beside it; taking that is a paste on that time.
 */
class EventsOntoPlanner implements UndoablePasteHandler
{
    private const ANYWAY = 'move';

    public function question(Paste $paste): ?Question
    {
        $move = $this->move($paste);
        $collision = app(AppointmentCollisions::class)->check($paste->user, Placement::at(
            $move['crew_ids'],
            $move['starts_at'],
            $move['ends_at'],
            $move['event']->id,
            $move['handing_over'] ? [] : app(MoveAppointmentAction::class)
                ->divergingTimesAfter($move['event'], $move['starts_at'], $move['ends_at']),
        ));

        if ($collision === null) {
            return null;
        }

        return new Question(
            title: 'Afspraak verplaatsen',
            subtitle: $this->where($move) . '.',
            choices: [new Choice(
                value: self::ANYWAY,
                label: 'Toch verplaatsen',
                description: 'De afspraken staan dan tegelijk in de planning.',
                confirm: 'Toch verplaatsen',
            )],
            collision: $collision,
        );
    }

    public function perform(Paste $paste): PasteResult
    {
        $move = $this->move($paste);
        $event = $move['event'];
        $before = [
            'start' => Clock::toMinute($event->start),
            'end' => Clock::toMinute($event->end),
            'executing_user_ids' => $this->crewIds($event),
        ];

        $this->place($event, $move['starts_at'], $move['ends_at'], $move['handing_over'] ? $move['crew_ids'] : null);

        return new PasteResult('Afspraak ' . $this->where($move) . ' verplaatst.', undo: $before);
    }

    public function undo(User $user, array $undo): string
    {
        $event = Event::visibleTo($user)->with('executingUsers')->find($undo['record_ids'][0] ?? null)
            ?? throw new Refusal('Deze afspraak kun je niet meer openen.');
        Gate::forUser($user)->authorize('update', $event);

        $crew_ids = array_map('intval', $undo['executing_user_ids']);
        $same_crew = $crew_ids === [] || collect($crew_ids)->sort()->values()->all() === collect($this->crewIds($event))->sort()->values()->all();

        $this->place(
            $event,
            Clock::fromMinute($undo['start']),
            Clock::fromMinute($undo['end']),
            $same_crew ? null : $crew_ids,
        );

        return 'Afspraak ' . EventKind::named($event) . ' staat weer op ' . Event::window($event->start, $event->end) . '.';
    }

    /**
     * Where the afspraak goes and who will do it there. One at a time: a stack
     * dropped on one spot would all land on top of each other.
     *
     * @return array{event: Event, technician: User, starts_at: CarbonImmutable, ends_at: CarbonImmutable, crew_ids: array<int, int>, handing_over: bool}
     */
    private function move(Paste $paste): array
    {
        if ($paste->records->count() !== 1) {
            throw new Refusal('Sleep één afspraak tegelijk: ze kunnen niet allemaal op dezelfde plek. '
                . 'Open de stapel en pak er één uit.');
        }

        $event = $paste->records->first();
        Gate::forUser($paste->user)->authorize('update', $event);

        $slot = new PlannerSlot($paste);
        $technician = $slot->technician();
        $crew = $event->executingUsers;

        if ($crew->count() > 1 && !$crew->contains('id', $technician->id)) {
            throw new Refusal('Op ' . EventKind::named($event) . ' staan ' . $crew->pluck('name')->join(', ', ' en ')
                . '. Sleep hem naar de rij van een van hen, of wijzig de monteurs in de afspraak zelf.');
        }

        $handing_over = !$crew->contains('id', $technician->id);
        $starts_at = $slot->moment('start');

        return [
            'event' => $event,
            'technician' => $technician,
            'starts_at' => $starts_at,
            'ends_at' => $starts_at->addMinutes(EventKind::minutes($event)),
            'crew_ids' => $handing_over ? [$technician->id] : $this->crewIds($event),
            'handing_over' => $handing_over,
        ];
    }

    /**
     * '"Onderhoud" naar Bas, 02-12-2026 09:00–10:30'.
     *
     * @param  array{event: Event, technician: User, starts_at: CarbonImmutable, ends_at: CarbonImmutable}  $move
     */
    private function where(array $move): string
    {
        return EventKind::named($move['event']) . ' naar ' . $move['technician']->name . ', '
            . Event::window($move['starts_at'], $move['ends_at']);
    }

    /** @return array<int, int> */
    private function crewIds(Event $event): array
    {
        return $event->executingUsers->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    /**
     * Through the planner's own actions: a move when the crew stays, which
     * shifts their diverging times along, and otherwise the change dragging
     * it to another technician makes.
     *
     * @param  array<int, int>|null  $crew_ids  The new crew, or null to keep it.
     */
    private function place(Event $event, CarbonImmutable $starts_at, CarbonImmutable $ends_at, ?array $crew_ids): void
    {
        if ($crew_ids === null) {
            app(MoveAppointmentAction::class)->execute($event, $starts_at, $ends_at);

            return;
        }

        app(UpdateAppointmentAction::class)->execute($event, new AppointmentChanges(
            attributes: ['start' => Clock::toMinute($starts_at), 'end' => Clock::toMinute($ends_at)],
            assignment: new AppointmentAssignment(user_ids: $crew_ids),
        ));
    }
}
