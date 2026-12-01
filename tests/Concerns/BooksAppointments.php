<?php

namespace Tests\Concerns;

use App\Domain\Planning\Clock;
use App\Models\Event;
use App\Models\EventType;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * A technician's diary for tests about where appointments may go: a working
 * day in the coming week, wall-clock times on it as the moments to store, and
 * appointments booked straight into the diary without going through any of the
 * ways of placing one that are under test.
 */
trait BooksAppointments
{
    private ?EventType $booked_event_type = null;

    protected function bookedEventType(): EventType
    {
        return $this->booked_event_type ??= EventType::firstOrCreate(['name' => 'Onderhoud']);
    }

    protected function mechanic(string $name = 'Bas'): User
    {
        return User::factory()->create(['plannable' => true, 'name' => $name]);
    }

    /** Next Tuesday on the company's clock: a working day, and never one the clocks change on. */
    protected function plannedDay(int $days_later = 0): CarbonImmutable
    {
        return CarbonImmutable::parse(Clock::today())->next('Tuesday')->addDays($days_later);
    }

    /** A wall-clock time on the planned day, as the moment to store. */
    protected function localAt(string $time, int $days_later = 0): CarbonImmutable
    {
        return Clock::fromLocal($this->plannedDay($days_later)->toDateString() . ' ' . $time);
    }

    /** The same moment as the planner sends it: the minute in UTC. */
    protected function minuteAt(string $time, int $days_later = 0): string
    {
        return Clock::toMinute($this->localAt($time, $days_later));
    }

    /** A technician's own hours within the appointment, as syncExecutingUsers() takes them. */
    protected function divergingTimes(string $from, string $until): array
    {
        return ['has_diverging_times' => true, 'diverging_start' => $from, 'diverging_end' => $until];
    }

    /**
     * The row that puts a technician on an appointment, which holds their break
     * and diverging times and which their plan roles hang off.
     *
     * @return object{id: int, breaktime: int, has_diverging_times: int, diverging_start: ?string, diverging_end: ?string}
     */
    protected function crewRow(Event $event, User $user): object
    {
        return DB::table('userables')
            ->where('userable_type', $event->getMorphClass())
            ->where('userable_id', $event->id)
            ->where('type', 'executing')
            ->where('user_id', $user->id)
            ->first();
    }

    /**
     * @param  array<int, User>|User  $crew
     * @param  array<string, mixed>  $attributes
     * @param  array<int, int>  $breaktimes
     * @param  array<int, array{has_diverging_times: bool, diverging_start: string, diverging_end: string}>  $diverging_times
     * @param  array<int, array<int, int>>  $user_roles
     */
    protected function booked(
        array|User $crew,
        string $from,
        string $until,
        array $attributes = [],
        int $days_later = 0,
        array $breaktimes = [],
        array $diverging_times = [],
        array $user_roles = [],
    ): Event {
        $event = Event::create([
            'name' => 'Onderhoud',
            'event_type_id' => $this->bookedEventType()->id,
            'status' => 'Gepland',
            'no_service_order' => true,
            'start' => $this->localAt($from, $days_later),
            'end' => $this->localAt($until, $days_later),
            ...$attributes,
        ]);

        $crew_ids = array_map(fn (User $user) => $user->id, is_array($crew) ? $crew : [$crew]);
        $event->syncExecutingUsers($crew_ids, $breaktimes, $user_roles, $diverging_times);

        return $event->fresh();
    }
}
