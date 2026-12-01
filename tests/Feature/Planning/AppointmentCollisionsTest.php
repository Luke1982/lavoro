<?php

namespace Tests\Feature\Planning;

use App\Domain\Planning\AppointmentCollisions;
use App\Domain\Planning\Clock;
use App\Domain\Planning\Collision;
use App\Domain\Planning\Placement;
use App\Models\User;
use App\Models\UserUnavailability;
use Tests\Concerns\BooksAppointments;
use Tests\Concerns\CreatesAuthenticatedUsers;
use Tests\TestCase;

/**
 * The one place that decides whether an appointment lands on another. Every
 * way of placing one asks it, so a technician booked twice without anybody
 * being told starts here: an overlap it misses is missed everywhere at once.
 * It was once reverted wholesale without anybody noticing; these tests are
 * there so that cannot happen quietly again.
 */
class AppointmentCollisionsTest extends TestCase
{
    use BooksAppointments;
    use CreatesAuthenticatedUsers;

    private function collisions(): AppointmentCollisions
    {
        return app(AppointmentCollisions::class);
    }

    private function check(array $crew_ids, string $from, string $until, ?int $ignoring_event_id = null, ?User $viewer = null): ?Collision
    {
        return $this->collisions()->check(
            $viewer ?? $this->admin(),
            Placement::at($crew_ids, $this->localAt($from), $this->localAt($until), $ignoring_event_id),
        );
    }

    public function test_landing_on_the_same_technicians_appointment_is_a_collision(): void
    {
        $bas = $this->mechanic('Bas');
        $this->booked($bas, '09:00', '11:00', ['name' => 'Ketel vervangen']);

        $collision = $this->check([$bas->id], '10:00', '12:00');

        $this->assertNotNull($collision, 'a technician was booked twice without a word');
        $this->assertCount(1, $collision->appointments);
        $this->assertStringContainsString('Bas', $collision->appointments[0]);
        $this->assertStringContainsString('"Ketel vervangen"', $collision->appointments[0]);
    }

    public function test_back_to_back_appointments_do_not_collide(): void
    {
        $bas = $this->mechanic();
        $this->booked($bas, '09:00', '11:00');

        $this->assertNull($this->check([$bas->id], '11:00', '12:00'));
        $this->assertNull($this->check([$bas->id], '08:00', '09:00'));
    }

    public function test_another_technicians_appointment_is_not_in_the_way(): void
    {
        $bas = $this->mechanic('Bas');
        $kees = $this->mechanic('Kees');
        $this->booked($kees, '09:00', '11:00');

        $this->assertNull($this->check([$bas->id], '09:00', '11:00'));
    }

    public function test_an_appointment_is_never_in_its_own_way(): void
    {
        $bas = $this->mechanic();
        $event = $this->booked($bas, '09:00', '11:00');

        $this->assertNull($this->check([$bas->id], '10:00', '12:00', $event->id));
    }

    public function test_a_cancelled_appointment_is_not_in_the_way(): void
    {
        $bas = $this->mechanic();
        $this->booked($bas, '09:00', '11:00', ['status' => 'Geannuleerd']);

        $this->assertNull($this->check([$bas->id], '09:00', '11:00'));
    }

    public function test_every_technician_on_the_appointment_is_asked_about(): void
    {
        $bas = $this->mechanic('Bas');
        $kees = $this->mechanic('Kees');
        $this->booked($kees, '09:00', '11:00', ['name' => 'Storing']);

        $collision = $this->check([$bas->id, $kees->id], '10:00', '12:00');

        $this->assertNotNull($collision);
        $this->assertStringContainsString('Kees', $collision->appointments[0]);
    }

    public function test_the_nearest_time_the_whole_crew_is_free_that_day_is_offered(): void
    {
        $bas = $this->mechanic('Bas');
        $kees = $this->mechanic('Kees');
        $this->booked($bas, '09:00', '10:00');
        $this->booked($kees, '10:00', '11:00');

        $collision = $this->check([$bas->id, $kees->id], '09:00', '10:00');

        $this->assertNotNull($collision);
        $this->assertSame($this->minuteAt('08:00'), $collision->alternative['start']);
        $this->assertSame($this->minuteAt('09:00'), $collision->alternative['end']);
        $this->assertNull(
            $this->check([$bas->id, $kees->id], '08:00', '09:00'),
            'the free time offered collides itself',
        );
    }

    public function test_the_free_time_offered_is_as_long_as_the_appointment(): void
    {
        $bas = $this->mechanic();
        $this->booked($bas, '07:00', '12:00');

        $collision = $this->check([$bas->id], '11:00', '13:30');

        $this->assertSame($this->minuteAt('12:00'), $collision->alternative['start']);
        $this->assertSame($this->minuteAt('14:30'), $collision->alternative['end']);
    }

    public function test_a_placement_that_cannot_move_is_offered_no_other_time(): void
    {
        $bas = $this->mechanic();
        $this->booked($bas, '09:00', '10:00');

        $collision = $this->collisions()->check($this->admin(), new Placement(
            crew_ids: [$bas->id],
            windows: [[$this->localAt('09:00'), $this->localAt('10:00')]],
            movable: false,
        ));

        $this->assertNotNull($collision);
        $this->assertNull($collision->alternative);
    }

    public function test_each_window_of_a_placement_is_checked(): void
    {
        $bas = $this->mechanic();
        $this->booked($bas, '09:00', '10:00', days_later: 7);

        $collision = $this->collisions()->check($this->admin(), new Placement(
            crew_ids: [$bas->id],
            windows: [
                [$this->localAt('09:00'), $this->localAt('10:00')],
                [$this->localAt('09:00', 7), $this->localAt('10:00', 7)],
            ],
            movable: false,
        ));

        $this->assertNotNull($collision, 'a second copy landing on an appointment went unnoticed');
    }

    public function test_only_whoever_is_asked_about_is_checked(): void
    {
        $bas = $this->mechanic('Bas');
        $kees = $this->mechanic('Kees');
        $this->booked($bas, '09:00', '10:00');

        $placement = new Placement(
            crew_ids: [$bas->id, $kees->id],
            windows: [[$this->localAt('09:00'), $this->localAt('10:00')]],
            asked_ids: [$kees->id],
        );

        $this->assertNull($this->collisions()->check($this->admin(), $placement));
    }

    public function test_a_technician_with_diverging_times_is_only_busy_during_them(): void
    {
        $bas = $this->mechanic();
        $this->booked($bas, '08:00', '17:00', diverging_times: [$bas->id => $this->divergingTimes('08:00', '10:00')]);

        $this->assertNull($this->check([$bas->id], '13:00', '14:00'));
        $this->assertNotNull($this->check([$bas->id], '09:00', '10:00'));
    }

    public function test_an_appointment_the_viewer_may_not_see_is_not_named(): void
    {
        $bas = $this->mechanic('Bas');
        $this->booked($bas, '09:00', '11:00', ['name' => 'Geheim bezoek']);
        $planner = $this->userWithPermissions('event.read', 'event.create');

        $collision = $this->check([$bas->id], '10:00', '12:00', viewer: $planner);

        $this->assertNotNull($collision, 'an appointment the viewer cannot see was no longer in the way');
        $this->assertStringNotContainsString('Geheim bezoek', $collision->appointments[0]);
        $this->assertStringContainsString('een andere afspraak', $collision->appointments[0]);
    }

    public function test_time_off_is_no_appointment_to_warn_about_but_the_assistant_hears_of_it(): void
    {
        $bas = $this->mechanic('Bas');
        UserUnavailability::create([
            'user_id' => $bas->id,
            'type' => 'holiday',
            'date' => $this->plannedDay()->toDateString(),
            'end_date' => $this->plannedDay()->toDateString(),
            'label' => 'Papadag',
        ]);
        $placement = Placement::at([$bas->id], $this->localAt('09:00'), $this->localAt('10:00'));

        $this->assertNull($this->collisions()->check($this->admin(), $placement));

        $unavailable = $this->collisions()->unavailable($this->admin(), $placement);

        $this->assertCount(1, $unavailable);
        $this->assertStringContainsString('Papadag', $unavailable[0]);
        $this->assertStringContainsString($this->plannedDay()->format('d-m-Y'), $unavailable[0]);
    }

    public function test_the_collision_reaches_the_screen_with_the_free_time_in_utc(): void
    {
        $bas = $this->mechanic();
        $this->booked($bas, '07:00', '10:00');

        $json = json_decode(json_encode($this->check([$bas->id], '09:00', '10:00')), true);

        $this->assertSame(['appointments', 'alternative'], array_keys($json));
        $this->assertSame(Clock::toMinute($this->localAt('10:00')), $json['alternative']['start']);
        $this->assertNotEmpty($json['alternative']['label']);
    }
}
