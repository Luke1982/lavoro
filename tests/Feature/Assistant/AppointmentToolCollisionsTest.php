<?php

namespace Tests\Feature\Assistant;

use App\Domain\Tools\ToolCall;
use App\Domain\Tools\ToolExecutor;
use App\Domain\Tools\ToolResult;
use App\Domain\Tools\Write\ChangeEventTool;
use App\Domain\Tools\Write\CreateEventTool;
use App\Models\Event;
use App\Models\EventType;
use App\Models\User;
use Illuminate\Support\Str;
use Tests\Concerns\BooksAppointments;
use Tests\Concerns\CreatesAuthenticatedUsers;
use Tests\TestCase;

/**
 * The assistant places appointments too, and asks the same place the planner
 * asks whether one lands on another. A new appointment that would book
 * somebody twice is refused, with the free time that day; moving or copying
 * one is written on the button in plain words, since a button shows no red
 * stripes. A copy is asked about at its own times, without the diverging
 * times of the original, and the original counts as an appointment in the
 * way like any other.
 */
class AppointmentToolCollisionsTest extends TestCase
{
    use BooksAppointments;
    use CreatesAuthenticatedUsers;

    private function runTool(string $tool, array $arguments, User $user, ?string $token = null): ToolResult
    {
        EventType::firstOrCreate(['name' => 'Bezoek']);

        return app(ToolExecutor::class)->run(new ToolCall($tool, $arguments, $user, confirmation_token: $token));
    }

    /** Proposed, then clicked, the way a person does it. */
    private function confirmed(string $tool, array $arguments, User $user): ToolResult
    {
        $proposal = $this->runTool($tool, $arguments, $user);

        if ($proposal->is_error) {
            return $proposal;
        }

        return $this->runTool($tool, $arguments, $user, $proposal->content['confirmation_token']);
    }

    private function newAppointment(User $mechanic, string $from, string $until): array
    {
        return [
            'starts_at' => $this->plannedDay()->toDateString() . ' ' . $from,
            'ends_at' => $this->plannedDay()->toDateString() . ' ' . $until,
            'user_ids' => [$mechanic->id],
            'event_type' => 'Bezoek',
        ];
    }

    private function preview(array $arguments, ?User $user = null): string
    {
        $result = $this->runTool(ChangeEventTool::name(), $arguments, $user ?? $this->admin());

        $this->assertFalse($result->is_error, is_string($result->content) ? $result->content : '');

        return $result->content['preview'];
    }

    private function copyTo(Event $event, int $days_later): array
    {
        return ['event_id' => $event->id, 'action' => 'kopieren', 'dates' => [$this->plannedDay($days_later)->toDateString()]];
    }

    public function test_a_new_appointment_on_top_of_another_is_refused_with_the_free_time_that_day(): void
    {
        $bas = $this->mechanic();
        $this->booked($bas, '09:00', '11:00', ['name' => 'Ketel vervangen']);

        $result = $this->confirmed(CreateEventTool::name(), $this->newAppointment($bas, '10:00', '12:00'), $this->admin());

        $this->assertTrue($result->is_error, 'the assistant booked somebody twice');
        $this->assertStringContainsString('Ketel vervangen', $result->content);
        $this->assertStringContainsString('Op die dag kan het wel', $result->content);
        $this->assertStringContainsString('11:00–13:00', $result->content);
        $this->assertSame(1, Event::count());
    }

    public function test_a_double_booking_is_refused_before_the_button_is_shown(): void
    {
        $bas = $this->mechanic();
        $this->booked($bas, '09:00', '11:00');

        $result = $this->runTool(CreateEventTool::name(), $this->newAppointment($bas, '10:00', '12:00'), $this->admin());

        $this->assertTrue($result->is_error, 'a button was offered for a double booking');
    }

    public function test_a_new_appointment_for_another_mechanic_or_right_after_goes_ahead(): void
    {
        $bas = $this->mechanic('Bas');
        $kees = $this->mechanic('Kees');
        $this->booked($bas, '09:00', '11:00');
        $admin = $this->admin();

        $this->assertFalse($this->confirmed(CreateEventTool::name(), $this->newAppointment($kees, '09:00', '11:00'), $admin)->is_error);
        $this->assertFalse($this->confirmed(CreateEventTool::name(), $this->newAppointment($bas, '11:00', '12:00'), $admin)->is_error);

        $this->assertSame(3, Event::count());
    }

    public function test_an_appointment_the_planner_may_not_see_is_refused_without_being_named(): void
    {
        $bas = $this->mechanic();
        $this->booked($bas, '09:00', '11:00', ['name' => 'Geheim bezoek']);
        $planner = $this->userWithPermissions('event.read', 'event.create');

        $result = $this->confirmed(CreateEventTool::name(), $this->newAppointment($bas, '10:00', '12:00'), $planner);

        $this->assertTrue($result->is_error);
        $this->assertStringNotContainsString('Geheim bezoek', $result->content);
        $this->assertStringContainsString('een andere afspraak', $result->content);
    }

    public function test_moving_onto_another_appointment_is_written_on_the_button_with_the_free_time(): void
    {
        $bas = $this->mechanic();
        $this->booked($bas, '09:00', '11:00', ['name' => 'Ketel vervangen']);
        $moving = $this->booked($bas, '14:00', '15:00');

        $preview = $this->preview([
            'event_id' => $moving->id,
            'action' => 'verplaatsen',
            'starts_at' => $this->plannedDay()->toDateString() . ' 10:00',
        ]);

        $warning = Str::after($preview, 'LET OP, niet vrij');
        $this->assertNotSame($preview, $warning, 'the button did not say the mechanic is busy then');
        $this->assertStringContainsString('Ketel vervangen', $warning);
        $this->assertStringContainsString('die dag wel vrij', $warning);
    }

    public function test_moving_over_its_own_time_is_not_flagged(): void
    {
        $bas = $this->mechanic();
        $event = $this->booked($bas, '09:00', '11:00');

        $preview = $this->preview([
            'event_id' => $event->id,
            'action' => 'verplaatsen',
            'starts_at' => $this->plannedDay()->toDateString() . ' 10:00',
        ]);

        $this->assertStringNotContainsString('LET OP', $preview);
    }

    public function test_copying_onto_a_busy_day_is_written_on_the_button(): void
    {
        $bas = $this->mechanic();
        $event = $this->booked($bas, '09:00', '11:00');
        $this->booked($bas, '10:00', '12:00', ['name' => 'Volgende week'], days_later: 7);

        $this->assertStringContainsString('Volgende week', Str::after($this->preview($this->copyTo($event, 7)), 'LET OP, niet vrij'));
        $this->assertStringNotContainsString('LET OP', $this->preview($this->copyTo($event, 1)));
    }

    public function test_a_copy_is_asked_about_at_the_appointments_own_times_not_the_diverging_ones(): void
    {
        $bas = $this->mechanic();
        $event = $this->booked($bas, '08:00', '17:00', diverging_times: [$bas->id => $this->divergingTimes('08:00', '10:00')]);
        $this->booked($bas, '13:00', '14:00', ['name' => 'Middagklus'], days_later: 7);

        $preview = $this->preview($this->copyTo($event, 7));

        $this->assertStringContainsString('Middagklus', Str::after($preview, 'LET OP, niet vrij'));
    }

    public function test_a_copy_landing_on_the_original_names_the_original(): void
    {
        $bas = $this->mechanic();
        $event = $this->booked($bas, '09:00', '12:00', ['name' => 'Tweedaagse klus', 'end' => $this->localAt('12:00', 1)]);

        $preview = $this->preview($this->copyTo($event, 1));

        $this->assertStringContainsString('Tweedaagse klus', Str::after($preview, 'LET OP, niet vrij'), 'the copy skipped the original it lands on');
    }

    public function test_a_removed_mechanic_is_not_reported_on_a_copy(): void
    {
        $bas = $this->mechanic('Bas');
        $kees = $this->mechanic('Kees');
        $event = $this->booked([$bas, $kees], '09:00', '11:00');
        $this->booked($kees, '09:00', '11:00', days_later: 7);
        $kees->delete();

        $this->assertStringNotContainsString('LET OP', $this->preview($this->copyTo($event, 7)));
    }

    public function test_a_copy_by_the_assistant_leaves_the_break_and_diverging_times_behind(): void
    {
        $bas = $this->mechanic();
        $event = $this->booked($bas, '08:00', '17:00', breaktimes: [$bas->id => 30], diverging_times: [
            $bas->id => $this->divergingTimes('08:00', '10:00'),
        ]);

        $result = $this->confirmed(ChangeEventTool::name(), $this->copyTo($event, 7), $this->admin());

        $this->assertFalse($result->is_error, is_string($result->content) ? $result->content : '');
        $copied = $this->crewRow(Event::findOrFail($result->content['copied_event_ids'][0]), $bas);
        $this->assertSame(0, (int) $copied->breaktime);
        $this->assertFalse((bool) $copied->has_diverging_times);
    }
}
