<?php

namespace App\Domain\Planning;

use App\Models\Event;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Whether an appointment would land on top of another, how to say so, and where
 * it would fit instead: the one place every way of placing an appointment asks.
 * The planner's screens (requests with WarnsAboutCollisions), the bakje
 * (PlannerSlot and EventsOntoPlanner) and the assistant's tools all come here,
 * so an overlap is found, named and solved the same everywhere.
 *
 * The arithmetic underneath is TechnicianAvailability, which knows the diary,
 * time off, the working day and diverging times. Two answers come out of it.
 * check() is what the planner warns about: only other appointments, since time
 * off has its own question and outside working hours is no appointment.
 * unavailable() is what the assistant reports: everything that keeps somebody
 * from it.
 *
 * Another appointment is named only to whoever may see it; to anybody else it
 * is "een andere afspraak", since placing one of your own is no way round the
 * diary's limits.
 */
class AppointmentCollisions
{
    public function __construct(private readonly TechnicianAvailability $availability) {}

    /** What the placement would land on and the nearest free time that day, or null when it lands on nothing. */
    public function check(User $viewer, Placement $placement): ?Collision
    {
        $found = $this->clashes($placement);
        $visible = $this->visibleIds($viewer, $found);

        $appointments = collect($found)
            ->flatMap(fn (array $hit) => array_map(
                fn (Event $other) => $hit['clash']['user']->name . ': ' . $this->named($other, $visible),
                $hit['clash']['appointments'],
            ))
            ->unique()
            ->values()
            ->all();

        if ($appointments === []) {
            return null;
        }

        return new Collision($appointments, $placement->movable ? $this->alternative($placement) : null);
    }

    /**
     * Per person per day, everything that keeps them from it:
     * 'Bas op 02-12-2026 ("Onderhoud" (Klant BV) op wo 2 dec. 09:00–10:00, papadag)'.
     *
     * @return array<int, string>
     */
    public function unavailable(User $viewer, Placement $placement): array
    {
        $found = $this->clashes($placement);
        $visible = $this->visibleIds($viewer, $found);

        return collect($found)
            ->map(function (array $hit) use ($visible) {
                $reasons = [
                    ...array_map(fn (Event $other) => $this->named($other, $visible), $hit['clash']['appointments']),
                    ...$hit['clash']['time_off'],
                ];

                return $hit['clash']['user']->name . ' op ' . Clock::toLocal($hit['starts_at'])->format('d-m-Y') . ' ('
                    . implode(', ', array_unique($reasons ?: ['buiten de werktijd'])) . ')';
            })
            ->unique()
            ->values()
            ->all();
    }

    /**
     * The time nearest the wanted one, the same day and just as long, when the
     * whole crew is free: within working hours, clear of time off and of every
     * other appointment. Only for one stretch on one day; a crew member with
     * diverging times is asked about the whole stretch, which may pass up a
     * time that would just have fitted, but never offers one that does not.
     *
     * @return ?array{start: string, end: string, label: string}
     */
    public function alternative(Placement $placement): ?array
    {
        if (count($placement->windows) !== 1) {
            return null;
        }

        $start = Clock::toLocal($placement->windows[0][0]);
        $end = Clock::toLocal($placement->windows[0][1]);
        $crew = $this->crew($placement->crew_ids);

        if (!$start->isSameDay($end) || $crew->isEmpty()) {
            return null;
        }

        $date = $start->toDateString();
        $this->availability->forget();
        $grid = $this->availability->segmentsFor(
            $crew,
            CarbonImmutable::createFromFormat('!Y-m-d', $date, 'UTC'),
            1,
            ignoring_event_id: $placement->ignoring_event_id,
        );
        $free = $crew->reduce(
            fn (?array $common, User $user) => $common === null
                ? $grid[$user->id][$date]
                : $this->overlap($common, $grid[$user->id][$date]),
        );

        $wanted = $start->hour * 60 + $start->minute;
        $length = (int) $start->diffInMinutes($end);
        $best = collect($free)
            ->filter(fn (array $stretch) => $length <= $stretch['end_min'] - $stretch['start_min'])
            ->map(fn (array $stretch) => max($stretch['start_min'], min($wanted, $stretch['end_min'] - $length)))
            ->sortBy(fn (int $minute) => abs($minute - $wanted))
            ->first();

        if ($best === null || $best === $wanted) {
            return null;
        }

        $from = $start->setTime(intdiv($best, 60), $best % 60);
        $until = $from->addMinutes($length);

        return [
            'start' => Clock::toMinute($from),
            'end' => Clock::toMinute($until),
            'label' => $this->when($from, $until),
        ];
    }

    /**
     * Every clash of whoever is asked about, per window, read from a fresh
     * diary: whatever was written earlier in this request has to count.
     *
     * @return array<int, array{starts_at: CarbonImmutable, clash: array{user: User, appointments: array<int, Event>, time_off: array<int, string>}}>
     */
    private function clashes(Placement $placement): array
    {
        $crew = $this->crew($placement->askedIds());

        if ($crew->isEmpty()) {
            return [];
        }

        $this->availability->forget();
        $found = [];

        foreach ($placement->windows as [$starts_at, $ends_at]) {
            $clashes = $this->availability->clashes(
                $crew,
                $starts_at,
                $ends_at,
                $placement->ignoring_event_id,
                $placement->diverging_times,
            );

            foreach ($clashes as $clash) {
                $found[] = ['starts_at' => $starts_at, 'clash' => $clash];
            }
        }

        return $found;
    }

    /**
     * @param  array<int, int>  $user_ids
     * @return Collection<int, User>
     */
    private function crew(array $user_ids): Collection
    {
        return User::with('unavailabilities')->whereIn('id', $user_ids)->orderBy('name')->get();
    }

    /**
     * Where two people are both free: the parts of one list of free stretches
     * that the other covers too.
     *
     * @param  array<int, array{start_min: int, end_min: int}>  $ours
     * @param  array<int, array{start_min: int, end_min: int}>  $theirs
     * @return array<int, array{start_min: int, end_min: int}>
     */
    private function overlap(array $ours, array $theirs): array
    {
        $common = [];

        foreach ($ours as $a) {
            foreach ($theirs as $b) {
                $start = max($a['start_min'], $b['start_min']);
                $end = min($a['end_min'], $b['end_min']);

                if ($end > $start) {
                    $common[] = ['start_min' => $start, 'end_min' => $end];
                }
            }
        }

        return $common;
    }

    /**
     * @param  array<int, array{clash: array{appointments: array<int, Event>}}>  $found
     * @return array<int, int> The ids of the appointments in the way this person may see.
     */
    private function visibleIds(User $viewer, array $found): array
    {
        $ids = collect($found)->flatMap(fn (array $hit) => array_map(fn (Event $other) => $other->id, $hit['clash']['appointments']));

        return $ids->isEmpty() ? [] : Event::query()->visibleTo($viewer)->whereKey($ids->unique())->pluck('id')->all();
    }

    /**
     * @param  array<int, int>  $visible
     */
    private function named(Event $event, array $visible): string
    {
        $when = 'op ' . $this->when(Clock::toLocal($event->start), Clock::toLocal($event->end));

        if (!in_array($event->id, $visible, true)) {
            return 'een andere afspraak ' . $when;
        }

        $name = $event->name ?: $event->eventType?->name ?: 'Afspraak #' . $event->id;
        $customer = $event->customerName();

        return '"' . $name . '"' . ($customer ? ' (' . $customer . ')' : '') . ' ' . $when;
    }

    /** "ma 16 nov. 14:45–16:15", on the wall clock. */
    private function when(CarbonImmutable $from, CarbonImmutable $until): string
    {
        return $from->locale('nl')->isoFormat('dd D MMM') . ' ' . $from->format('H:i') . '–' . $until->format('H:i');
    }
}
