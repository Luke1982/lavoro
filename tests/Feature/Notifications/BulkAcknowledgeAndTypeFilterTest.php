<?php

namespace Tests\Feature\Notifications;

use App\Enums\UserNotificationType;
use App\Models\Customer;
use App\Models\User;
use App\Models\UserNotification;
use App\Support\BulkSelection;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\CreatesAuthenticatedUsers;
use Tests\TestCase;

/**
 * Marking a selection of notifications as read touches only the ones picked, and
 * only one's own: somebody else's notification is still the only sign that it
 * needs their attention. Filtering on a kind shows that kind and nothing else.
 */
class BulkAcknowledgeAndTypeFilterTest extends TestCase
{
    use CreatesAuthenticatedUsers;

    private Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->customer = Customer::factory()->create();
    }

    private function notificationFor(User $user, UserNotificationType $type = UserNotificationType::ticket_created): UserNotification
    {
        return UserNotification::create([
            'user_id' => $user->id,
            'type' => $type->value,
            'priority' => 2,
            'notificationable_type' => Customer::class,
            'notificationable_id' => $this->customer->id,
            'title' => 'Melding',
            'body' => 'Er is iets gebeurd.',
        ]);
    }

    private function acknowledge(User $user, array $ids): TestResponse
    {
        return $this->actingAs($user)->postJson(route('usernotifications.acknowledgeSelected'), ['ids' => $ids]);
    }

    public function test_the_selected_notifications_are_marked_read_and_the_rest_stay_unread(): void
    {
        $user = User::factory()->create();
        $first = $this->notificationFor($user);
        $second = $this->notificationFor($user);
        $untouched = $this->notificationFor($user);

        $this->acknowledge($user, [$first->id, $second->id])
            ->assertOk()
            ->assertJson(['unread_count' => 1]);

        $this->assertNotNull($first->fresh()->read_at);
        $this->assertNotNull($second->fresh()->read_at);
        $this->assertNull($untouched->fresh()->read_at);
    }

    public function test_a_notification_already_read_keeps_the_moment_it_was_read(): void
    {
        $user = User::factory()->create();
        $read = $this->notificationFor($user);
        $read->update(['read_at' => now()->subDays(3)]);
        $read_at = $read->fresh()->read_at;

        $this->acknowledge($user, [$read->id])
            ->assertOk();

        $this->assertTrue($read_at->equalTo($read->fresh()->read_at));
    }

    public function test_someone_elses_notification_is_refused_and_stays_unread(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        $theirs = $this->notificationFor($other);

        $this->acknowledge($user, [$theirs->id])
            ->assertJsonValidationErrors('ids.0');

        $this->assertNull($theirs->fresh()->read_at);
    }

    public function test_a_selection_mixing_own_and_someone_elses_marks_nothing(): void
    {
        $user = User::factory()->create();
        $mine = $this->notificationFor($user);
        $theirs = $this->notificationFor(User::factory()->create());

        $this->acknowledge($user, [$mine->id, $theirs->id])
            ->assertJsonValidationErrors('ids.1');

        $this->assertNull($mine->fresh()->read_at);
        $this->assertNull($theirs->fresh()->read_at);
    }

    public function test_an_admin_cannot_mark_someone_elses_notifications_read(): void
    {
        $theirs = $this->notificationFor(User::factory()->create());

        $this->acknowledge($this->admin(), [$theirs->id])
            ->assertJsonValidationErrors('ids.0');

        $this->assertNull($theirs->fresh()->read_at);
    }

    public function test_an_empty_selection_is_refused(): void
    {
        $this->acknowledge(User::factory()->create(), [])
            ->assertJsonValidationErrors('ids');
    }

    public function test_a_selection_over_the_bulk_limit_is_refused_before_anything_changes(): void
    {
        $user = User::factory()->create();
        $mine = $this->notificationFor($user);
        $ids = array_merge([$mine->id], range(1, BulkSelection::LIMIT));

        $this->acknowledge($user, $ids)
            ->assertJsonValidationErrors('ids');

        $this->assertNull($mine->fresh()->read_at);
    }

    public function test_the_unread_count_counts_only_ones_own_notifications(): void
    {
        $user = User::factory()->create();
        $mine = $this->notificationFor($user);
        $this->notificationFor($user);
        $this->notificationFor(User::factory()->create());

        $this->acknowledge($user, [$mine->id])
            ->assertOk()
            ->assertJson(['unread_count' => 1]);
    }

    public function test_filtering_on_a_type_returns_only_that_type(): void
    {
        $user = User::factory()->create();
        $created = $this->notificationFor($user, UserNotificationType::ticket_created);
        $this->notificationFor($user, UserNotificationType::ticket_status_changed);
        $this->notificationFor($user, UserNotificationType::appointment_scheduled);

        $response = $this->actingAs($user)
            ->getJson(route('usernotifications.feed', ['type' => UserNotificationType::ticket_created->value]))
            ->assertOk();

        $this->assertSame([$created->id], array_column($response->json('notifications.data'), 'id'));
    }

    public function test_filtering_on_a_type_never_shows_someone_elses_notifications(): void
    {
        $user = User::factory()->create();
        $mine = $this->notificationFor($user, UserNotificationType::ticket_created);
        $this->notificationFor(User::factory()->create(), UserNotificationType::ticket_created);

        $response = $this->actingAs($user)
            ->getJson(route('usernotifications.feed', ['type' => UserNotificationType::ticket_created->value]))
            ->assertOk();

        $this->assertSame([$mine->id], array_column($response->json('notifications.data'), 'id'));
    }

    public function test_an_unknown_type_is_refused(): void
    {
        $this->actingAs(User::factory()->create())
            ->getJson(route('usernotifications.feed', ['type' => 'bestaat.niet']))
            ->assertJsonValidationErrors('type');
    }

    public function test_the_page_filters_on_type_and_offers_only_the_types_this_person_received(): void
    {
        $user = User::factory()->create();
        $created = $this->notificationFor($user, UserNotificationType::ticket_created);
        $this->notificationFor($user, UserNotificationType::ticket_status_changed);
        $this->notificationFor(User::factory()->create(), UserNotificationType::appointment_scheduled);

        $this->actingAs($user)
            ->get(route('usernotifications.index', ['type' => UserNotificationType::ticket_created->value]))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('notifications.data', fn ($data) => collect($data)->pluck('id')->all() === [$created->id])
                ->where('types', fn ($types) => collect($types)->pluck('id')->sort()->values()->all() === [
                    UserNotificationType::ticket_created->value,
                    UserNotificationType::ticket_status_changed->value,
                ])
                ->etc());
    }
}
