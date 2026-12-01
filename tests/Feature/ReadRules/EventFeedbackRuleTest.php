<?php

namespace Tests\Feature\ReadRules;

use App\Models\Event;
use Tests\Concerns\CreatesAuthenticatedUsers;
use Tests\TestCase;

/**
 * The feedback of an appointment, its remarks and photos, is read by whoever may
 * give feedback and sees that appointment: the right to give feedback alone used
 * to open the feedback of every appointment by its id.
 */
class EventFeedbackRuleTest extends TestCase
{
    use CreatesAuthenticatedUsers;

    public function test_the_feedback_of_an_appointment_out_of_sight_is_refused(): void
    {
        $user = $this->userWithPermissions('event.provide_feedback');
        $event = Event::factory()->create();
        Event::factory()->create()->syncExecutingUsers([$user->id]);

        $this->actingAs($user)->getJson('/api/events/' . $event->id . '/feedback')->assertForbidden();
    }

    public function test_the_feedback_of_ones_own_appointment_is_read(): void
    {
        $user = $this->userWithPermissions('event.provide_feedback');
        $event = Event::factory()->create();
        $event->syncExecutingUsers([$user->id]);

        $this->actingAs($user)->getJson('/api/events/' . $event->id . '/feedback')
            ->assertOk()
            ->assertJsonStructure(['remarks', 'images']);
    }

    public function test_seeing_every_appointment_does_not_give_the_right_to_its_feedback(): void
    {
        $event = Event::factory()->create();

        $this->actingAs($this->userWithPermissions('event.see_all'))
            ->getJson('/api/events/' . $event->id . '/feedback')
            ->assertForbidden();
    }
}
