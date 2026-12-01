<?php

namespace Tests\Feature\ServiceOrders;

use App\Actions\Tasks\CancelTaskInstanceAction;
use App\Exceptions\Refusal;
use App\Models\Activity;
use App\Models\Asset;
use App\Models\Customer;
use App\Models\Product;
use App\Models\ServiceOrder;
use App\Models\ServiceOrderStage;
use App\Models\ServiceOrderTaskInstance;
use App\Models\User;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\CreatesAuthenticatedUsers;
use Tests\TestCase;

/**
 * A completed task that registered machines at the customer can be reopened,
 * but only by whoever may reopen werkbonnen, and the machines picked to go are
 * deleted with the parts of a bundle, told on the werkbon. Machines are only
 * removed while reopening a completed task, and only machines of that task.
 * Cancelling a task is shared with copying a werkbon and still refuses a task
 * that is done.
 */
class ReopenTaskWithMachinesTest extends TestCase
{
    use CreatesAuthenticatedUsers;

    private Customer $customer;

    private ServiceOrder $order;

    protected function setUp(): void
    {
        parent::setUp();

        $this->customer = Customer::factory()->create();
        $this->order = ServiceOrder::factory()->create([
            'customer_id' => $this->customer->id,
            'service_order_stage_id' => ServiceOrderStage::create(['name' => 'Nieuw', 'order' => 1])->id,
        ]);
    }

    private function task(bool $complete = true): ServiceOrderTaskInstance
    {
        return ServiceOrderTaskInstance::create([
            'service_order_id' => $this->order->id,
            'description' => 'Airco plaatsen',
            'is_complete' => $complete,
            'completed_at' => $complete ? now() : null,
        ]);
    }

    private function machine(ServiceOrderTaskInstance $task, ?Asset $parent = null): Asset
    {
        return Asset::create([
            'product_id' => Product::factory()->create()->id,
            'customer_id' => $parent ? null : $this->customer->id,
            'parent_asset_id' => $parent?->id,
            'service_order_task_instance_id' => $task->id,
            'serial_number' => 'SN-' . fake()->unique()->numerify('######'),
            'status' => 'Actief',
        ]);
    }

    private function reopener(): User
    {
        return $this->userWithPermissions('serviceorder.read', 'serviceordertaskinstance.open_close', 'serviceorder.reopen');
    }

    private function toggle(ServiceOrderTaskInstance $task, User $user, array $data): TestResponse
    {
        return $this->actingAs($user)
            ->from('/serviceorders/' . $this->order->id)
            ->patch('/serviceordertaskinstances/' . $task->id . '/toggle', $data);
    }

    /** The same click, answered as data, so a refusal reads as what it is rather than a redirect. */
    private function toggleJson(ServiceOrderTaskInstance $task, User $user, array $data): TestResponse
    {
        return $this->actingAs($user)->patchJson('/serviceordertaskinstances/' . $task->id . '/toggle', $data);
    }

    public function test_reopening_a_task_with_machines_needs_the_right_to_reopen_werkbonnen(): void
    {
        $task = $this->task();
        $machine = $this->machine($task);
        $user = $this->userWithPermissions('serviceorder.read', 'serviceordertaskinstance.open_close');

        $this->toggleJson($task, $user, ['is_complete' => false, 'delete_asset_ids' => [$machine->id]])
            ->assertForbidden()
            ->assertJson(['message' => 'Deze taak heeft machines geregistreerd. Alleen wie werkbonnen mag heropenen, kan hem heropenen.']);

        $this->assertTrue($task->fresh()->is_complete);
        $this->assertNotNull(Asset::find($machine->id));
    }

    public function test_a_completed_task_without_machines_reopens_without_that_right(): void
    {
        $task = $this->task();

        $this->toggle($task, $this->userWithPermissions('serviceorder.read', 'serviceordertaskinstance.open_close'), ['is_complete' => false])
            ->assertSessionHasNoErrors();

        $this->assertFalse($task->fresh()->is_complete);
    }

    public function test_reopening_without_picking_machines_keeps_them_all(): void
    {
        $task = $this->task();
        $machine = $this->machine($task);

        $this->toggle($task, $this->reopener(), ['is_complete' => false])->assertSessionHasNoErrors();

        $this->assertFalse($task->fresh()->is_complete);
        $this->assertNotNull(Asset::find($machine->id));
        $this->assertFalse(Activity::where('event_key', 'taskinstance.assets_removed')->where('subject_id', $this->order->id)->exists());
    }

    public function test_reopening_removes_only_the_picked_machines_and_tells_the_werkbon(): void
    {
        $task = $this->task();
        $picked = $this->machine($task);
        $kept = $this->machine($task);

        $this->toggle($task, $this->reopener(), ['is_complete' => false, 'delete_asset_ids' => [$picked->id]])
            ->assertSessionHasNoErrors();

        $this->assertFalse($task->fresh()->is_complete);
        $this->assertNull(Asset::find($picked->id));
        $this->assertNotNull(Asset::find($kept->id));

        $entry = Activity::where('event_key', 'taskinstance.assets_removed')->latest('id')->first();
        $this->assertNotNull($entry);
        $this->assertSame(ServiceOrder::class, $entry->subject_type);
        $this->assertSame($this->order->id, (int) $entry->subject_id);
        $this->assertStringContainsString('Apparatuur verwijderd bij heropenen van taak', $entry->description);
        $this->assertStringContainsString($picked->serial_number, $entry->description);
        $this->assertStringNotContainsString($kept->serial_number, $entry->description);
        $this->assertTrue($this->order->activities()->whereKey($entry->id)->exists());
        $this->assertTrue($this->customer->activities()->whereKey($entry->id)->exists());
    }

    public function test_a_bundle_machine_goes_with_its_parts(): void
    {
        $task = $this->task();
        $bundle = $this->machine($task);
        $part = $this->machine($task, $bundle);

        $this->toggle($task, $this->reopener(), ['is_complete' => false, 'delete_asset_ids' => [$bundle->id]])
            ->assertSessionHasNoErrors();

        $this->assertNull(Asset::find($bundle->id));
        $this->assertNull(Asset::find($part->id));
    }

    public function test_machines_cannot_be_removed_without_reopening_a_completed_task(): void
    {
        $task = $this->task(complete: false);
        $machine = $this->machine($task);

        $this->toggleJson($task, $this->reopener(), ['is_complete' => true, 'delete_asset_ids' => [$machine->id]])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('delete_asset_ids');

        $this->assertNotNull(Asset::find($machine->id));
        $this->assertFalse($task->fresh()->is_complete);
    }

    public function test_a_machine_of_another_task_cannot_be_removed_through_this_one(): void
    {
        $task = $this->task();
        $this->machine($task);
        $other = $this->machine($this->task());

        $this->toggleJson($task, $this->reopener(), ['is_complete' => false, 'delete_asset_ids' => [$other->id]])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('delete_asset_ids.0');

        $this->assertNotNull(Asset::find($other->id));
        $this->assertTrue($task->fresh()->is_complete);
    }

    public function test_a_task_with_machines_on_a_closed_werkbon_is_still_refused(): void
    {
        $task = $this->task();
        $machine = $this->machine($task);
        $this->order->update([
            'service_order_stage_id' => ServiceOrderStage::create(['name' => 'Gesloten', 'order' => 2, 'is_closed_state' => true])->id,
        ]);

        $this->toggleJson($task, $this->reopener(), ['is_complete' => false, 'delete_asset_ids' => [$machine->id]])
            ->assertForbidden();

        $this->assertTrue($task->fresh()->is_complete);
        $this->assertNotNull(Asset::find($machine->id));
    }

    public function test_cancelling_a_task_records_the_reason_and_tells_the_werkbon(): void
    {
        $task = $this->task(complete: false);

        app(CancelTaskInstanceAction::class)->execute($task, 'Klant wil het niet meer');

        $task = $task->fresh();
        $this->assertTrue($task->is_cancelled);
        $this->assertSame('Klant wil het niet meer', $task->cancellation_reason);
        $this->assertTrue($this->order->activities()->where('description', 'like', '%Klant wil het niet meer%')->exists());
    }

    public function test_a_completed_task_cannot_be_cancelled(): void
    {
        $task = $this->task();

        try {
            app(CancelTaskInstanceAction::class)->execute($task, 'Toch niet');
            $this->fail('A completed task was cancelled.');
        } catch (Refusal $refusal) {
            $this->assertSame('Voltooide taken kunnen niet worden geannuleerd.', $refusal->getMessage());
        }

        $this->actingAs($this->userWithPermissions('serviceorder.read', 'serviceordertaskinstance.cancel'))
            ->postJson('/serviceordertaskinstances/' . $task->id . '/cancel', ['cancellation_reason' => 'Toch niet'])
            ->assertStatus(422);

        $this->assertFalse((bool) $task->fresh()->is_cancelled);
    }
}
