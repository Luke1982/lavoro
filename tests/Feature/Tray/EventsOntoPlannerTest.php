<?php

namespace Tests\Feature\Tray;

use App\Domain\Planning\Clock;
use App\Models\Event;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\BooksAppointments;
use Tests\Concerns\CreatesAuthenticatedUsers;
use Tests\TestCase;

/**
 * Afspraken on the bakje, pasted on a spot in the planner. A paste moves the
 * appointment, so it gets the same questions as dragging it: whoever may not
 * change it cannot move it this way either, and landing on another
 * appointment of that technician is asked first, with what is in the way,
 * instead of being written straight into the diary.
 */
class EventsOntoPlannerTest extends TestCase
{
    use BooksAppointments;
    use CreatesAuthenticatedUsers;

    private function onTray(User $user, Event ...$events): TestResponse
    {
        return $this->actingAs($user)->postJson('/api/tray', [
            'kind' => 'event',
            'ids' => array_map(fn (Event $event) => $event->id, $events),
        ]);
    }

    private function pasteOn(User $user, User $technician, string $at, ?string $answer = null, int $days_later = 1): TestResponse
    {
        return $this->actingAs($user)->postJson('/api/tray/paste', [
            'item_ids' => $user->trayItems()->pluck('id')->all(),
            'target' => [
                'type' => 'planner',
                'user_id' => $technician->id,
                'start' => $this->minuteAt($at, $days_later),
                'end' => Clock::toMinute($this->localAt($at, $days_later)->addMinutes(30)),
                'event_type_id' => $this->bookedEventType()->id,
            ],
            'answer' => $answer,
        ]);
    }

    private function assertStaysAt(Event $event, string $from, string $until, int $days_later = 0): void
    {
        $fresh = $event->fresh();

        $this->assertSame($this->minuteAt($from, $days_later), Clock::toMinute($fresh->start));
        $this->assertSame($this->minuteAt($until, $days_later), Clock::toMinute($fresh->end));
    }

    public function test_an_appointment_only_goes_on_the_bakje_of_whoever_can_see_it(): void
    {
        $event = $this->booked($this->mechanic(), '09:00', '11:00');
        $admin = $this->admin();
        $planner = $this->userWithPermissions('event.read', 'event.update');

        $this->onTray($admin, $event)->assertOk()->assertJsonPath('items.0.kind', 'event');
        $this->onTray($planner, $event)->assertStatus(422);

        $this->assertSame(0, $planner->trayItems()->count());
    }

    public function test_dropped_on_a_free_spot_it_moves_there_at_its_own_length_and_leaves_the_bakje(): void
    {
        $bas = $this->mechanic();
        $event = $this->booked($bas, '09:00', '11:00');
        $admin = $this->admin();
        $this->onTray($admin, $event);

        $this->pasteOn($admin, $bas, '13:00')->assertOk()->assertJsonPath('done', true);

        $this->assertStaysAt($event, '13:00', '15:00', 1);
        $this->assertSame(0, $admin->trayItems()->count(), 'a placed appointment stayed on the bakje');
        $this->assertTrue(DB::table('activities')->where('via', 'tray')->exists(), 'the move was not marked as done via the bakje');
    }

    public function test_dropped_on_another_appointment_it_asks_first_and_moves_nothing(): void
    {
        $bas = $this->mechanic('Bas');
        $event = $this->booked($bas, '09:00', '11:00');
        $this->booked($bas, '13:00', '14:00', ['name' => 'Al gepland'], days_later: 1);
        $admin = $this->admin();
        $this->onTray($admin, $event);

        $response = $this->pasteOn($admin, $bas, '13:00')->assertOk();

        $this->assertStringContainsString('Al gepland', $response->json('question.collision.appointments.0'));
        $this->assertSame('move', $response->json('question.choices.0.value'));
        $this->assertStaysAt($event, '09:00', '11:00');
        $this->assertSame(1, $admin->trayItems()->count());
    }

    public function test_told_to_go_ahead_anyway_it_moves_on_top(): void
    {
        $bas = $this->mechanic();
        $event = $this->booked($bas, '09:00', '11:00');
        $this->booked($bas, '13:00', '14:00', days_later: 1);
        $admin = $this->admin();
        $this->onTray($admin, $event);

        $this->pasteOn($admin, $bas, '13:00', 'move')->assertOk()->assertJsonPath('done', true);

        $this->assertStaysAt($event, '13:00', '15:00', 1);
    }

    public function test_an_answer_that_was_not_offered_moves_nothing(): void
    {
        $bas = $this->mechanic();
        $event = $this->booked($bas, '09:00', '11:00');
        $this->booked($bas, '13:00', '14:00', days_later: 1);
        $admin = $this->admin();
        $this->onTray($admin, $event);

        $this->pasteOn($admin, $bas, '13:00', 'leave')->assertStatus(422);

        $this->assertStaysAt($event, '09:00', '11:00');
    }

    public function test_dropped_in_another_technicians_row_it_goes_to_them_and_their_diary_is_asked(): void
    {
        $bas = $this->mechanic('Bas');
        $kees = $this->mechanic('Kees');
        $event = $this->booked($bas, '09:00', '11:00');
        $this->booked($kees, '13:00', '14:00', ['name' => 'Kees zijn klus'], days_later: 1);
        $admin = $this->admin();
        $this->onTray($admin, $event);

        $question = $this->pasteOn($admin, $kees, '13:00')->assertOk()->json('question');
        $this->assertStringContainsString('Kees zijn klus', $question['collision']['appointments'][0]);

        $this->pasteOn($admin, $kees, '15:00')->assertOk()->assertJsonPath('done', true);

        $this->assertSame([$kees->id], $event->fresh()->executingUsers->pluck('id')->all());
        $this->assertStaysAt($event, '15:00', '17:00', 1);
    }

    public function test_a_crew_dropped_in_the_row_of_somebody_not_on_it_is_refused(): void
    {
        $bas = $this->mechanic('Bas');
        $kees = $this->mechanic('Kees');
        $piet = $this->mechanic('Piet');
        $event = $this->booked([$bas, $kees], '09:00', '11:00');
        $admin = $this->admin();
        $this->onTray($admin, $event);

        $this->pasteOn($admin, $piet, '13:00')->assertStatus(422);

        $this->assertEqualsCanonicalizing([$bas->id, $kees->id], $event->fresh()->executingUsers->pluck('id')->all());
        $this->assertStaysAt($event, '09:00', '11:00');
    }

    public function test_somebody_who_may_see_it_but_not_change_it_cannot_move_it(): void
    {
        $bas = $this->mechanic();
        $event = $this->booked($bas, '09:00', '11:00');
        $reader = $this->userWithPermissions('event.read', 'event.see_all');
        $this->onTray($reader, $event)->assertOk();

        $this->pasteOn($reader, $bas, '13:00')->assertForbidden();

        $this->assertStaysAt($event, '09:00', '11:00');
    }

    public function test_a_stack_is_placed_one_appointment_at_a_time(): void
    {
        $bas = $this->mechanic();
        $first = $this->booked($bas, '09:00', '10:00');
        $second = $this->booked($bas, '10:00', '11:00');
        $admin = $this->admin();
        $this->onTray($admin, $first, $second);

        $this->pasteOn($admin, $bas, '13:00')->assertStatus(422);

        $this->assertStaysAt($first, '09:00', '10:00');
        $this->assertStaysAt($second, '10:00', '11:00');
    }

    public function test_undo_puts_it_back_at_its_time_with_its_crew(): void
    {
        $bas = $this->mechanic('Bas');
        $kees = $this->mechanic('Kees');
        $event = $this->booked($bas, '09:00', '11:00');
        $admin = $this->admin();
        $this->onTray($admin, $event);

        $undo = $this->pasteOn($admin, $kees, '13:00')->assertOk()->json('undo');

        $this->actingAs($admin)->postJson('/api/tray/undo', ['undo' => $undo])->assertOk();

        $this->assertStaysAt($event, '09:00', '11:00');
        $this->assertSame([$bas->id], $event->fresh()->executingUsers->pluck('id')->all());
    }
}
