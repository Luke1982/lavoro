<?php

namespace Tests\Feature\Planning;

use App\Domain\Planning\Clock;
use App\Models\Customer;
use App\Models\Event;
use App\Models\User;
use Tests\Concerns\BooksAppointments;
use Tests\Concerns\CreatesAuthenticatedUsers;
use Tests\TestCase;

/**
 * The planner's screens: making, moving and copying an appointment on top of
 * another for the same technician is refused once with a 409 that names what
 * is in the way and the free time beside it, and nothing is written until the
 * person says it may (allow_collisions). Without this a technician is booked
 * twice and nobody finds out until two customers wait for the same van.
 */
class AppointmentCollisionWarningsTest extends TestCase
{
    use BooksAppointments;
    use CreatesAuthenticatedUsers;

    /** @param  array<int, User>  $crew */
    private function newAppointment(array $crew, string $from, string $until, array $extra = []): array
    {
        return [
            'name' => 'Nieuwe afspraak',
            'event_type_id' => $this->bookedEventType()->id,
            'status' => 'Gepland',
            'start' => $this->minuteAt($from),
            'end' => $this->minuteAt($until),
            'no_service_order' => true,
            'customer_id' => Customer::factory()->create()->id,
            'executing_user_ids' => array_map(fn (User $user) => $user->id, $crew),
            ...$extra,
        ];
    }

    public function test_a_new_appointment_on_top_of_another_is_refused_with_what_is_in_the_way(): void
    {
        $bas = $this->mechanic('Bas');
        $this->booked($bas, '09:00', '11:00', ['name' => 'Ketel vervangen']);

        $response = $this->actingAs($this->admin())
            ->postJson('/api/events', $this->newAppointment([$bas], '10:00', '12:00'));

        $response->assertStatus(409);
        $this->assertStringContainsString('Ketel vervangen', $response->json('collision.appointments.0'));
        $this->assertSame($this->minuteAt('11:00'), $response->json('collision.alternative.start'));
        $this->assertSame($this->minuteAt('13:00'), $response->json('collision.alternative.end'));
        $this->assertSame(1, Event::count(), 'the appointment was made before anybody agreed to the double booking');
    }

    public function test_a_new_appointment_goes_ahead_once_the_collision_is_allowed(): void
    {
        $bas = $this->mechanic();
        $this->booked($bas, '09:00', '11:00');

        $this->actingAs($this->admin())
            ->postJson('/api/events', $this->newAppointment([$bas], '10:00', '12:00', ['allow_collisions' => true]))
            ->assertCreated();

        $this->assertSame(2, Event::count());
    }

    public function test_a_new_appointment_for_another_technician_or_right_after_goes_ahead(): void
    {
        $bas = $this->mechanic('Bas');
        $kees = $this->mechanic('Kees');
        $this->booked($bas, '09:00', '11:00');
        $admin = $this->admin();

        $this->actingAs($admin)->postJson('/api/events', $this->newAppointment([$kees], '09:00', '11:00'))->assertCreated();
        $this->actingAs($admin)->postJson('/api/events', $this->newAppointment([$bas], '11:00', '12:00'))->assertCreated();

        $this->assertSame(3, Event::count());
    }

    public function test_the_free_time_offered_is_accepted_without_asking_again(): void
    {
        $bas = $this->mechanic();
        $this->booked($bas, '09:00', '11:00');
        $admin = $this->admin();

        $alternative = $this->actingAs($admin)
            ->postJson('/api/events', $this->newAppointment([$bas], '10:00', '12:00'))
            ->assertStatus(409)
            ->json('collision.alternative');

        $this->actingAs($admin)->postJson('/api/events', [
            ...$this->newAppointment([$bas], '10:00', '12:00'),
            'start' => $alternative['start'],
            'end' => $alternative['end'],
        ])->assertCreated();
    }

    public function test_somebody_who_may_not_plan_gets_no_collision_to_read(): void
    {
        $bas = $this->mechanic();
        $this->booked($bas, '09:00', '11:00', ['name' => 'Ketel vervangen']);

        $this->actingAs($this->userWithPermissions('event.read'))
            ->postJson('/api/events', $this->newAppointment([$bas], '10:00', '12:00'))
            ->assertForbidden()
            ->assertJsonMissingPath('collision');
    }

    public function test_an_appointment_the_planner_may_not_see_is_in_the_way_but_not_named(): void
    {
        $bas = $this->mechanic();
        $this->booked($bas, '09:00', '11:00', ['name' => 'Geheim bezoek']);

        $response = $this->actingAs($this->userWithPermissions('event.read', 'event.create'))
            ->postJson('/api/events', $this->newAppointment([$bas], '10:00', '12:00'));

        $response->assertStatus(409);
        $this->assertStringNotContainsString('Geheim bezoek', $response->getContent());
    }

    public function test_dragging_an_appointment_onto_another_is_refused_and_leaves_it_where_it_was(): void
    {
        $bas = $this->mechanic();
        $this->booked($bas, '09:00', '11:00');
        $moving = $this->booked($bas, '13:00', '14:00');

        $this->actingAs($this->admin())
            ->putJson('/api/events/' . $moving->id, ['start' => $this->minuteAt('10:00'), 'end' => $this->minuteAt('11:00')])
            ->assertStatus(409)
            ->assertJsonPath('collision.alternative.start', $this->minuteAt('11:00'));

        $this->assertSame($this->minuteAt('13:00'), Clock::toMinute($moving->fresh()->start));
    }

    public function test_dragging_onto_another_goes_ahead_once_allowed(): void
    {
        $bas = $this->mechanic();
        $this->booked($bas, '09:00', '11:00');
        $moving = $this->booked($bas, '13:00', '14:00');

        $this->actingAs($this->admin())->putJson('/api/events/' . $moving->id, [
            'start' => $this->minuteAt('10:00'),
            'end' => $this->minuteAt('11:00'),
            'allow_collisions' => true,
        ])->assertOk();

        $this->assertSame($this->minuteAt('10:00'), Clock::toMinute($moving->fresh()->start));
    }

    public function test_stretching_an_appointment_over_its_own_time_is_no_collision(): void
    {
        $bas = $this->mechanic();
        $event = $this->booked($bas, '09:00', '11:00');

        $this->actingAs($this->admin())
            ->putJson('/api/events/' . $event->id, ['start' => $this->minuteAt('09:30'), 'end' => $this->minuteAt('12:00')])
            ->assertOk();
    }

    public function test_adding_a_technician_who_is_busy_then_is_refused(): void
    {
        $bas = $this->mechanic('Bas');
        $kees = $this->mechanic('Kees');
        $this->booked($kees, '09:00', '11:00', ['name' => 'Storing']);
        $event = $this->booked($bas, '09:00', '11:00');

        $response = $this->actingAs($this->admin())
            ->putJson('/api/events/' . $event->id, ['executing_user_ids' => [$bas->id, $kees->id]]);

        $response->assertStatus(409);
        $this->assertStringContainsString('Kees', $response->json('collision.appointments.0'));
        $this->assertSame([$bas->id], $event->fresh()->executingUsers->pluck('id')->all());
    }

    public function test_saving_an_appointment_that_already_overlaps_unchanged_is_not_asked_again(): void
    {
        $bas = $this->mechanic();
        $this->booked($bas, '09:00', '11:00');
        $event = $this->booked($bas, '10:00', '12:00');

        $this->actingAs($this->admin())
            ->putJson('/api/events/' . $event->id, ['name' => 'Andere naam', 'executing_user_ids' => [$bas->id]])
            ->assertOk();

        $this->assertSame('Andere naam', $event->fresh()->name);
    }

    public function test_copying_onto_a_day_the_technician_is_busy_is_refused_and_makes_nothing(): void
    {
        $bas = $this->mechanic();
        $event = $this->booked($bas, '09:00', '11:00');
        $this->booked($bas, '10:00', '12:00', ['name' => 'Volgende week'], days_later: 7);

        $response = $this->actingAs($this->admin())
            ->postJson('/api/events/' . $event->id . '/copy', ['offsets' => [1, 7]]);

        $response->assertStatus(409);
        $this->assertStringContainsString('Volgende week', $response->json('collision.appointments.0'));
        $this->assertNull($response->json('collision.alternative'), 'a copy keeps its times, so no other is offered');
        $this->assertSame(2, Event::count(), 'some copies were made before the collision was answered');
    }

    public function test_copying_goes_ahead_when_free_or_once_allowed(): void
    {
        $bas = $this->mechanic();
        $event = $this->booked($bas, '09:00', '11:00');
        $this->booked($bas, '10:00', '12:00', days_later: 7);
        $admin = $this->admin();

        $this->actingAs($admin)->postJson('/api/events/' . $event->id . '/copy', ['offsets' => [1]])->assertCreated();
        $this->actingAs($admin)
            ->postJson('/api/events/' . $event->id . '/copy', ['offsets' => [7], 'allow_collisions' => true])
            ->assertCreated();

        $this->assertSame(4, Event::count());
    }

    public function test_copying_to_a_date_is_checked_too(): void
    {
        $bas = $this->mechanic();
        $event = $this->booked($bas, '09:00', '11:00');
        $this->booked($bas, '10:00', '12:00', days_later: 7);

        $this->actingAs($this->admin())
            ->postJson('/api/events/' . $event->id . '/copy', ['date' => $this->plannedDay(7)->toDateString()])
            ->assertStatus(409);
    }
}
