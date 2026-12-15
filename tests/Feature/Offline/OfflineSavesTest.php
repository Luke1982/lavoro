<?php

namespace Tests\Feature\Offline;

use App\Http\Middleware\ReplaysOfflineSaves;
use App\Jobs\PruneOfflineSavesJob;
use App\Models\Event;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\CreatesAuthenticatedUsers;
use Tests\TestCase;

/**
 * Saves a phone made without internet and sends when it has a connection again.
 *
 * The phone cannot tell whether a save arrived when the connection drops while
 * the answer is on its way, so it sends the same save again under the same id.
 * That second copy must not place a second remark, a save the server refuses
 * must stay sendable, and a save is dated when the mechanic pressed the button.
 */
class OfflineSavesTest extends TestCase
{
    use CreatesAuthenticatedUsers;

    private function remark(User $user, Event $event, string $save_id, array $headers = [], string $content = 'Filter vervangen'): TestResponse
    {
        return $this->actingAs($user)->postJson('/api/remarks', [
            'content' => $content,
            'remarkable_type' => Event::class,
            'remarkable_id' => $event->id,
            'user_id' => $user->id,
        ], [ReplaysOfflineSaves::SAVE_HEADER => $save_id, ...$headers]);
    }

    private function remarkByForm(User $user, Event $event, string $save_id, string $content = 'Filter vervangen'): TestResponse
    {
        return $this->actingAs($user)->from('/events')->post('/remarks', [
            'content' => $content,
            'remarkable_type' => Event::class,
            'remarkable_id' => $event->id,
            'user_id' => $user->id,
        ], [ReplaysOfflineSaves::SAVE_HEADER => $save_id]);
    }

    private function savedAs(string $save_id): ?object
    {
        return DB::table('offline_saves')->where('save_id', $save_id)->first();
    }

    private function earlierAttempt(string $save_id, User $user, CarbonImmutable $last_seen, bool $finished = false): void
    {
        DB::table('offline_saves')->insert([
            'save_id' => $save_id,
            'user_id' => $user->id,
            'method' => 'POST',
            'path' => '/api/remarks',
            'finished_at' => $finished ? $last_seen : null,
            'created_at' => $last_seen,
            'updated_at' => $last_seen,
        ]);
    }

    public function test_the_same_save_sent_twice_places_one_remark(): void
    {
        $user = $this->admin();
        $event = Event::factory()->create();
        $save_id = (string) Str::uuid();

        $first = $this->remark($user, $event, $save_id)->assertCreated()->json();
        $this->remark($user, $event, $save_id)->assertOk()->assertExactJson($first);

        $this->assertCount(1, $event->fresh()->remarks);
        $this->assertNotNull($this->savedAs($save_id)->finished_at);
    }

    public function test_a_copy_arriving_while_the_first_is_still_running_is_asked_to_wait(): void
    {
        $user = $this->admin();
        $event = Event::factory()->create();
        $save_id = (string) Str::uuid();
        $this->earlierAttempt($save_id, $user, CarbonImmutable::now()->subMinute());

        $this->remark($user, $event, $save_id)->assertStatus(409);

        $this->assertCount(0, $event->fresh()->remarks);
    }

    public function test_an_attempt_the_server_never_finished_is_taken_over_after_ten_minutes(): void
    {
        $user = $this->admin();
        $event = Event::factory()->create();
        $save_id = (string) Str::uuid();
        $this->earlierAttempt($save_id, $user, CarbonImmutable::now()->subMinutes(ReplaysOfflineSaves::ABANDONED_AFTER_MINUTES + 1));

        $this->remark($user, $event, $save_id)->assertCreated();

        $this->assertCount(1, $event->fresh()->remarks);
        $this->assertNotNull($this->savedAs($save_id)->finished_at);
    }

    public function test_an_abandoned_attempt_of_somebody_else_is_not_taken_over(): void
    {
        $event = Event::factory()->create();
        $save_id = (string) Str::uuid();
        $this->earlierAttempt($save_id, $this->admin(), CarbonImmutable::now()->subHour());

        $this->remark($this->admin(), $event, $save_id)->assertStatus(409);

        $this->assertCount(0, $event->fresh()->remarks);
    }

    public function test_a_refused_save_forgets_its_id_so_it_can_be_sent_again(): void
    {
        $user = $this->admin();
        $event = Event::factory()->create();
        $save_id = (string) Str::uuid();

        $this->remark($user, $event, $save_id, content: '')->assertStatus(422);
        $this->assertNull($this->savedAs($save_id));

        $this->remark($user, $event, $save_id)->assertCreated();
        $this->assertCount(1, $event->fresh()->remarks);
    }

    public function test_a_form_refused_with_a_redirect_back_forgets_its_id(): void
    {
        $user = $this->admin();
        $event = Event::factory()->create();
        $save_id = (string) Str::uuid();

        $this->remarkByForm($user, $event, $save_id, '')->assertRedirect('/events')->assertSessionHasErrors('content');

        $this->assertNull($this->savedAs($save_id));
    }

    public function test_errors_left_in_the_session_by_an_earlier_form_do_not_make_a_save_count_as_refused(): void
    {
        $user = $this->admin();
        $event = Event::factory()->create();
        $save_id = (string) Str::uuid();
        $this->remarkByForm($user, $event, (string) Str::uuid(), '')->assertSessionHasErrors('content');

        $this->remarkByForm($user, $event, $save_id)->assertRedirect('/events')->assertSessionHasNoErrors();

        $this->assertCount(1, $event->fresh()->remarks);
        $this->assertNotNull($this->savedAs($save_id)?->finished_at, 'a save that went through was forgotten and would be carried out again');
    }

    public function test_a_save_is_dated_when_the_button_was_pressed_and_marked_as_done_without_internet(): void
    {
        $pressed = CarbonImmutable::now()->subHours(3)->startOfSecond();

        $this->remark($this->admin(), Event::factory()->create(), (string) Str::uuid(), [
            ReplaysOfflineSaves::PERFORMED_AT_HEADER => $pressed->toIso8601String(),
        ])->assertCreated();

        $activity = DB::table('activities')->where('via', 'offline')->latest('id')->first();

        $this->assertNotNull($activity, 'the remark was not marked as placed without internet');
        $this->assertEquals($pressed, CarbonImmutable::parse($activity->occurred_at));
    }

    public function test_a_phone_with_its_clock_ahead_does_not_date_a_save_in_the_future(): void
    {
        $this->freezeSecond();
        $this->remark($this->admin(), Event::factory()->create(), (string) Str::uuid(), [
            ReplaysOfflineSaves::PERFORMED_AT_HEADER => CarbonImmutable::now()->addDay()->toIso8601String(),
        ])->assertCreated();

        $activity = DB::table('activities')->where('via', 'offline')->latest('id')->first();

        $this->assertFalse(CarbonImmutable::parse($activity->occurred_at)->isFuture());
    }

    public function test_a_save_sent_online_is_not_marked_as_done_without_internet(): void
    {
        $this->remark($this->admin(), Event::factory()->create(), (string) Str::uuid())->assertCreated();

        $this->assertFalse(DB::table('activities')->where('via', 'offline')->exists());
    }

    public function test_the_nightly_cleanup_forgets_only_old_ids(): void
    {
        $user = $this->admin();
        $now = CarbonImmutable::now();
        $ids = [
            'finished long ago' => [$now->subDays(PruneOfflineSavesJob::KEEP_DAYS + 1), true],
            'finished recently' => [$now->subDays(PruneOfflineSavesJob::KEEP_DAYS - 1), true],
            'abandoned' => [$now->subMinutes(ReplaysOfflineSaves::ABANDONED_AFTER_MINUTES + 1), false],
            'still running' => [$now->subMinute(), false],
        ];

        $save_ids = [];
        foreach ($ids as $name => [$last_seen, $finished]) {
            $save_ids[$name] = (string) Str::uuid();
            $this->earlierAttempt($save_ids[$name], $user, $last_seen, $finished);
        }

        (new PruneOfflineSavesJob)->handle();

        $this->assertNull($this->savedAs($save_ids['finished long ago']));
        $this->assertNull($this->savedAs($save_ids['abandoned']));
        $this->assertNotNull($this->savedAs($save_ids['finished recently']));
        $this->assertNotNull($this->savedAs($save_ids['still running']));
    }
}
