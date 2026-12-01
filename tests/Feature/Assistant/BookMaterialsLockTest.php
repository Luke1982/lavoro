<?php

namespace Tests\Feature\Assistant;

use App\Domain\Tools\ToolCall;
use App\Domain\Tools\ToolExecutor;
use App\Domain\Tools\ToolResult;
use App\Domain\Tools\Write\BookMaterialsTool;
use App\Models\Customer;
use App\Models\Material;
use App\Models\ServiceOrder;
use App\Models\ServiceOrderStage;
use App\Models\ServiceOrderTaskInstance;
use App\Models\User;
use Tests\Concerns\CreatesAuthenticatedUsers;
use Tests\TestCase;

/**
 * The assistant books materials by the same rules as the screen: never on a
 * werkbon that is closed or went to the administration, never on a cancelled
 * task, and only for whoever the form requests themselves would let in. A
 * catalogue line is voorzien and a free line onvoorzien unless somebody says
 * otherwise, as the forms decide.
 */
class BookMaterialsLockTest extends TestCase
{
    use CreatesAuthenticatedUsers;

    private ServiceOrderStage $open;

    private ServiceOrderStage $closed;

    protected function setUp(): void
    {
        parent::setUp();

        $this->open = ServiceOrderStage::create(['name' => 'Nieuw', 'order' => 1]);
        $this->closed = ServiceOrderStage::create(['name' => 'Gesloten', 'order' => 2, 'is_closed_state' => true]);
    }

    private function order(?ServiceOrderStage $stage = null): ServiceOrder
    {
        return ServiceOrder::factory()->create([
            'customer_id' => Customer::factory()->create()->id,
            'service_order_stage_id' => ($stage ?? $this->open)->id,
        ]);
    }

    private function material(): Material
    {
        return Material::create(['name' => 'Filter F7', 'stock' => 10, 'price' => 5]);
    }

    private function book(User $user, array $arguments): ToolResult
    {
        return app(ToolExecutor::class)->run(new ToolCall(BookMaterialsTool::name(), $arguments, $user));
    }

    private function click(User $user, ToolResult $proposal): ToolResult
    {
        return app(ToolExecutor::class)->run(new ToolCall(
            BookMaterialsTool::name(),
            [],
            $user,
            confirmation_token: $proposal->content['confirmation_token'],
        ));
    }

    private function assertProposed(ToolResult $result): void
    {
        $this->assertFalse($result->is_error, json_encode($result->content));
        $this->assertSame('bevestiging_nodig', $result->content['status']);
    }

    public function test_a_closed_werkbon_is_refused_before_anything_is_proposed(): void
    {
        $order = $this->order($this->closed);
        $material = $this->material();

        $result = $this->book($this->admin(), [
            'service_order_id' => $order->id,
            'lines' => [['material_id' => $material->id, 'quantity' => 2]],
        ]);

        $this->assertTrue($result->is_error);
        $this->assertStringContainsString('is gesloten', $result->summary);
        $this->assertSame(0, $order->materials()->count());
        $this->assertEquals(10, $material->fresh()->stock);
    }

    public function test_a_werkbon_sent_to_the_administration_is_refused(): void
    {
        $order = $this->order();
        $order->forceFill(['sent_to_administration' => true])->save();

        $result = $this->book($this->admin(), [
            'service_order_id' => $order->id,
            'lines' => [['description' => 'Kitkoker wit', 'quantity' => 1]],
        ]);

        $this->assertTrue($result->is_error);
        $this->assertStringContainsString('naar de administratie verzonden', $result->summary);
    }

    public function test_a_cancelled_task_on_an_open_werkbon_is_refused(): void
    {
        $order = $this->order();
        $task = ServiceOrderTaskInstance::create([
            'service_order_id' => $order->id,
            'description' => 'Airco plaatsen',
            'is_cancelled' => true,
            'cancellation_reason' => 'Niet meer nodig',
        ]);
        $material = $this->material();

        $result = $this->book($this->admin(), [
            'service_order_id' => $order->id,
            'task_instance_id' => $task->id,
            'lines' => [['material_id' => $material->id, 'quantity' => 2]],
        ]);

        $this->assertTrue($result->is_error);
        $this->assertStringContainsString('is geannuleerd', $result->summary);
        $this->assertSame(0, $task->materials()->count());
        $this->assertEquals(10, $material->fresh()->stock);
    }

    public function test_an_open_werkbon_books_catalogue_as_voorzien_and_free_lines_as_onvoorzien(): void
    {
        $user = $this->admin();
        $order = $this->order();
        $material = $this->material();

        $proposal = $this->book($user, [
            'service_order_id' => $order->id,
            'lines' => [
                ['material_id' => $material->id, 'quantity' => 2],
                ['description' => 'Kitkoker wit', 'quantity' => 1],
            ],
        ]);
        $this->assertProposed($proposal);

        $result = $this->click($user, $proposal);

        $this->assertFalse($result->is_error, json_encode($result->content));
        $this->assertFalse((bool) $order->materials()->first()->pivot->unforseen);
        $this->assertTrue((bool) $order->freeformMaterials()->first()->unforseen);
        $this->assertEquals(8, $material->fresh()->stock);
    }

    public function test_a_werkbon_closed_between_the_proposal_and_the_click_books_nothing(): void
    {
        $user = $this->admin();
        $order = $this->order();
        $material = $this->material();

        $proposal = $this->book($user, [
            'service_order_id' => $order->id,
            'lines' => [['material_id' => $material->id, 'quantity' => 2]],
        ]);
        $this->assertProposed($proposal);

        $order->update(['service_order_stage_id' => $this->closed->id]);

        $result = $this->click($user, $proposal);

        $this->assertTrue($result->is_error);
        $this->assertSame(0, $order->materials()->count());
        $this->assertEquals(10, $material->fresh()->stock);
    }

    public function test_who_may_only_write_free_lines_cannot_book_from_the_catalogue(): void
    {
        $user = $this->userWithPermissions('serviceorder.read', 'freeformmaterial.create');
        $order = $this->order();
        $material = $this->material();

        $this->assertProposed($this->book($user, [
            'service_order_id' => $order->id,
            'lines' => [['description' => 'Kitkoker wit', 'quantity' => 1]],
        ]));

        $denied = $this->book($user, [
            'service_order_id' => $order->id,
            'lines' => [['material_id' => $material->id, 'quantity' => 1]],
        ]);

        $this->assertTrue($denied->is_error);
        $this->assertSame(ToolResult::denied()->summary, $denied->summary);
    }

    public function test_who_may_attach_from_the_catalogue_but_not_write_free_lines_cannot_write_one(): void
    {
        $user = $this->userWithPermissions('serviceorder.read', 'materiable.create.serviceorder');
        $order = $this->order();
        $material = $this->material();

        $this->assertProposed($this->book($user, [
            'service_order_id' => $order->id,
            'lines' => [['material_id' => $material->id, 'quantity' => 1]],
        ]));

        $denied = $this->book($user, [
            'service_order_id' => $order->id,
            'lines' => [
                ['material_id' => $material->id, 'quantity' => 1],
                ['description' => 'Kitkoker wit', 'quantity' => 1],
            ],
        ]);

        $this->assertTrue($denied->is_error);
        $this->assertSame(ToolResult::denied()->summary, $denied->summary);
    }
}
