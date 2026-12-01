<?php

namespace Tests\Feature\Appointments;

use App\Domain\Planning\Clock;
use App\Models\Event;
use App\Models\User;
use App\Models\UserRole;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\BooksAppointments;
use Tests\Concerns\CreatesAuthenticatedUsers;
use Tests\TestCase;

/**
 * Copying an appointment to other days (#134). A technician's break and
 * diverging times belong to the one day they were planned for, yet a copy took
 * them along, and was then checked for collisions at those diverging hours
 * instead of its own, so a copy landing on another appointment slipped through.
 * A copy keeps the crew and their plan roles, works the appointment's own
 * times without a break, and is checked at those times.
 */
class CopyAppointmentTest extends TestCase
{
    use BooksAppointments;
    use CreatesAuthenticatedUsers;

    /** @return array<int, int> */
    private function planRolesOf(Event $event, User $user): array
    {
        return DB::table('user_role_userable')
            ->where('userable_id', $this->crewRow($event, $user)->id)
            ->pluck('user_role_id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    private function copyOf(Event $event, int $days): Event
    {
        $response = $this->actingAs($this->admin())
            ->postJson('/api/events/' . $event->id . '/copy', ['offsets' => [$days]])
            ->assertCreated();

        return Event::findOrFail($response->json('0.id'));
    }

    public function test_a_copy_leaves_the_break_and_diverging_times_of_the_original_behind(): void
    {
        $bas = $this->mechanic();
        $event = $this->booked($bas, '08:00', '17:00', breaktimes: [$bas->id => 30], diverging_times: [
            $bas->id => $this->divergingTimes('08:00', '10:00'),
        ]);

        $copy = $this->copyOf($event, 7);

        $copied = $this->crewRow($copy, $bas);
        $this->assertSame(0, (int) $copied->breaktime, 'the copy took the break of the original along');
        $this->assertFalse((bool) $copied->has_diverging_times, 'the copy took the diverging times of the original along');
        $this->assertNull($copied->diverging_start);
        $this->assertNull($copied->diverging_end);

        $original = $this->crewRow($event, $bas);
        $this->assertSame(30, (int) $original->breaktime);
        $this->assertTrue((bool) $original->has_diverging_times);
    }

    public function test_a_copy_lands_at_the_appointments_own_times_on_the_new_day(): void
    {
        $bas = $this->mechanic();
        $event = $this->booked($bas, '08:00', '17:00', diverging_times: [$bas->id => $this->divergingTimes('08:00', '10:00')]);

        $copy = $this->copyOf($event, 7);

        $this->assertSame($this->minuteAt('08:00', 7), Clock::toMinute($copy->start));
        $this->assertSame($this->minuteAt('17:00', 7), Clock::toMinute($copy->end));
    }

    public function test_a_copy_keeps_the_crew_and_their_plan_roles(): void
    {
        $bas = $this->mechanic('Bas');
        $kees = $this->mechanic('Kees');
        $airco = UserRole::create(['name' => 'Airco']);
        $event = $this->booked([$bas, $kees], '09:00', '11:00', user_roles: [$bas->id => [$airco->id]]);

        $copy = $this->copyOf($event, 7);

        $this->assertEqualsCanonicalizing([$bas->id, $kees->id], $copy->executingUsers->pluck('id')->all());
        $this->assertSame([$airco->id], $this->planRolesOf($copy, $bas));
        $this->assertSame([], $this->planRolesOf($copy, $kees));
    }

    public function test_a_copy_is_still_to_be_done_whatever_the_original_got_to(): void
    {
        $bas = $this->mechanic();
        $event = $this->booked($bas, '09:00', '11:00', ['status' => 'Afgerond']);

        $this->assertSame('Gepland', $this->copyOf($event, 7)->status);
    }

    public function test_a_copy_is_checked_at_the_appointments_own_times_not_the_diverging_ones(): void
    {
        $bas = $this->mechanic();
        $event = $this->booked($bas, '08:00', '17:00', diverging_times: [$bas->id => $this->divergingTimes('08:00', '10:00')]);
        $this->booked($bas, '13:00', '14:00', ['name' => 'Middagklus'], days_later: 7);

        $response = $this->actingAs($this->admin())
            ->postJson('/api/events/' . $event->id . '/copy', ['offsets' => [7]]);

        $response->assertStatus(409);
        $this->assertStringContainsString('Middagklus', $response->json('collision.appointments.0'));
        $this->assertSame(2, Event::count());
    }

    public function test_a_removed_technician_neither_comes_along_nor_stands_in_the_way(): void
    {
        $bas = $this->mechanic('Bas');
        $kees = $this->mechanic('Kees');
        $event = $this->booked([$bas, $kees], '09:00', '11:00');
        $this->booked($kees, '09:00', '11:00', days_later: 7);
        $kees->delete();

        $copy = $this->copyOf($event, 7);

        $this->assertSame([$bas->id], $copy->executingUsers->pluck('id')->all());
    }

    public function test_a_copy_needs_the_right_to_make_appointments(): void
    {
        $bas = $this->mechanic();
        $event = $this->booked($bas, '09:00', '11:00');
        $reader = $this->userWithPermissions('event.read', 'event.see_all');

        $this->actingAs($reader)
            ->postJson('/api/events/' . $event->id . '/copy', ['offsets' => [7]])
            ->assertForbidden();

        $this->assertSame(1, Event::count());
    }

    public function test_a_copy_of_an_appointment_the_planner_cannot_see_is_refused(): void
    {
        $bas = $this->mechanic();
        $event = $this->booked($bas, '09:00', '11:00');
        $planner = $this->userWithPermissions('event.read', 'event.create');

        $this->actingAs($planner)
            ->postJson('/api/events/' . $event->id . '/copy', ['offsets' => [7]])
            ->assertForbidden();

        $this->assertSame(1, Event::count());
    }
}
