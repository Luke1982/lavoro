<?php

namespace Tests\Feature\Materials;

use App\Exceptions\Refusal;
use App\Models\Customer;
use App\Models\FreeformMaterial;
use App\Models\Material;
use App\Models\ServiceOrder;
use App\Models\ServiceOrderStage;
use App\Models\ServiceOrderTaskInstance;
use App\Services\MateriableService;
use Tests\Concerns\CreatesAuthenticatedUsers;
use Tests\TestCase;

/**
 * Materials on a werkbon that is closed or went to the administration, or on a
 * cancelled task, cannot change any more. Only the screen used to hold that: a
 * request sent by hand booked the line anyway and took the stock off the shelf.
 * The backend now refuses with the reason, and an open werkbon or task still
 * takes materials as before.
 */
class LockedMaterialsTest extends TestCase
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

    private function task(ServiceOrder $order, bool $cancelled = false): ServiceOrderTaskInstance
    {
        return ServiceOrderTaskInstance::create([
            'service_order_id' => $order->id,
            'description' => 'Airco plaatsen',
            'is_cancelled' => $cancelled,
            'cancellation_reason' => $cancelled ? 'Niet meer nodig' : null,
        ]);
    }

    private function material(): Material
    {
        return Material::create(['name' => 'Filter F7', 'stock' => 10, 'price' => 5]);
    }

    public function test_attaching_a_material_to_a_closed_werkbon_is_refused_and_leaves_the_stock(): void
    {
        $order = $this->order($this->closed);
        $material = $this->material();

        $this->actingAs($this->admin())
            ->postJson('/serviceorders/' . $order->id . '/materials/' . $material->id, ['quantity' => 2])
            ->assertStatus(422)
            ->assertJson(['message' => 'Werkbon #' . $order->id . ' is gesloten. Heropen hem eerst als je het materiaal nog wilt wijzigen.']);

        $this->assertSame(0, $order->materials()->count());
        $this->assertEquals(10, $material->fresh()->stock);
    }

    public function test_attaching_a_material_to_a_werkbon_sent_to_the_administration_is_refused(): void
    {
        $order = $this->order();
        $order->forceFill(['sent_to_administration' => true])->save();
        $material = $this->material();

        $this->actingAs($this->admin())
            ->postJson('/serviceorders/' . $order->id . '/materials/' . $material->id, ['quantity' => 2])
            ->assertStatus(422)
            ->assertJsonPath('message', fn (string $message) => str_contains($message, 'naar de administratie verzonden'));

        $this->assertSame(0, $order->materials()->count());
        $this->assertEquals(10, $material->fresh()->stock);
    }

    public function test_attaching_a_material_to_an_open_werkbon_books_it_as_voorzien_and_takes_the_stock(): void
    {
        $order = $this->order();
        $material = $this->material();

        $this->actingAs($this->admin())
            ->from('/serviceorders/' . $order->id)
            ->post('/serviceorders/' . $order->id . '/materials/' . $material->id, ['quantity' => 2])
            ->assertRedirect('/serviceorders/' . $order->id)
            ->assertSessionHasNoErrors();

        $booked = $order->materials()->first();
        $this->assertNotNull($booked);
        $this->assertFalse((bool) $booked->pivot->unforseen);
        $this->assertEquals(8, $material->fresh()->stock);
    }

    public function test_a_free_line_on_a_closed_werkbon_is_refused(): void
    {
        $order = $this->order($this->closed);

        $this->actingAs($this->admin())
            ->postJson('/serviceorders/' . $order->id . '/freeform-materials', ['quantity' => 1, 'description' => 'Kitkoker wit'])
            ->assertStatus(422);

        $this->assertSame(0, $order->freeformMaterials()->count());
    }

    public function test_a_free_line_on_an_open_werkbon_is_onvoorzien_unless_said_otherwise(): void
    {
        $order = $this->order();

        $this->actingAs($this->admin())
            ->from('/serviceorders/' . $order->id)
            ->post('/serviceorders/' . $order->id . '/freeform-materials', ['quantity' => 1, 'description' => 'Kitkoker wit'])
            ->assertSessionHasNoErrors();

        $line = $order->freeformMaterials()->first();
        $this->assertNotNull($line);
        $this->assertTrue((bool) $line->unforseen);
    }

    public function test_a_cancelled_task_refuses_materials_while_its_werkbon_is_open(): void
    {
        $task = $this->task($this->order(), cancelled: true);
        $material = $this->material();
        $user = $this->admin();

        $this->actingAs($user)
            ->postJson('/serviceordertaskinstances/' . $task->id . '/materials/' . $material->id, ['quantity' => 2])
            ->assertStatus(422)
            ->assertJsonPath('message', fn (string $message) => str_contains($message, 'is geannuleerd'));

        $this->actingAs($user)
            ->postJson('/serviceordertaskinstances/' . $task->id . '/freeform-materials', ['quantity' => 1, 'description' => 'Kitkoker wit'])
            ->assertStatus(422);

        $this->assertSame(0, $task->materials()->count());
        $this->assertSame(0, $task->freeformMaterials()->count());
        $this->assertEquals(10, $material->fresh()->stock);
    }

    public function test_an_open_task_still_takes_materials(): void
    {
        $task = $this->task($this->order());
        $material = $this->material();
        $user = $this->admin();

        $this->actingAs($user)
            ->from('/serviceorders/' . $task->service_order_id)
            ->post('/serviceordertaskinstances/' . $task->id . '/materials/' . $material->id, ['quantity' => 3])
            ->assertSessionHasNoErrors();

        $this->actingAs($user)
            ->from('/serviceorders/' . $task->service_order_id)
            ->post('/serviceordertaskinstances/' . $task->id . '/freeform-materials', ['quantity' => 1, 'description' => 'Kitkoker wit'])
            ->assertSessionHasNoErrors();

        $this->assertSame(1, $task->materials()->count());
        $this->assertSame(1, $task->freeformMaterials()->count());
        $this->assertEquals(7, $material->fresh()->stock);
    }

    public function test_every_write_on_a_closed_werkbon_is_refused_by_the_service_itself(): void
    {
        $order = $this->order();
        $material = $this->material();
        $materiables = app(MateriableService::class);

        $materiables->attach($order, $material, ['quantity' => 2]);
        $freeform = $materiables->createFreeform($order, ['quantity' => 1, 'description' => 'Kitkoker wit', 'unforseen' => true]);
        $materiable_id = (string) $order->materials()->first()->pivot->id;

        $order->update(['service_order_stage_id' => $this->closed->id]);
        $order = $order->fresh();

        $writes = [
            'attach' => fn () => $materiables->attach($order, $material, ['quantity' => 1]),
            'update' => fn () => $materiables->update($order, $materiable_id, ['quantity' => 5]),
            'detach' => fn () => $materiables->detach($order, $materiable_id),
            'createFreeform' => fn () => $materiables->createFreeform($order, ['quantity' => 1, 'description' => 'Tape']),
            'updateFreeform' => fn () => $materiables->updateFreeform($order, $freeform, ['quantity' => 4, 'description' => 'Tape']),
            'deleteFreeform' => fn () => $materiables->deleteFreeform($order, $freeform),
        ];

        foreach ($writes as $name => $write) {
            try {
                $write();
                $this->fail($name . ' was not refused on a closed werkbon.');
            } catch (Refusal) {
            }
        }

        $this->assertEquals(2, $order->materials()->first()->pivot->quantity);
        $this->assertSame(1, $order->materials()->count());
        $this->assertSame('Kitkoker wit', FreeformMaterial::find($freeform->id)?->description);
        $this->assertEquals(8, $material->fresh()->stock);
    }

    public function test_releasing_the_materials_of_a_closed_werkbon_still_returns_the_stock(): void
    {
        $order = $this->order();
        $material = $this->material();
        $materiables = app(MateriableService::class);
        $materiables->attach($order, $material, ['quantity' => 4]);

        $order->update(['service_order_stage_id' => $this->closed->id]);

        $materiables->release($order->fresh(), 'Werkbon verwijderd');

        $this->assertSame(0, $order->materials()->count());
        $this->assertEquals(10, $material->fresh()->stock);
    }

    public function test_locked_because_names_the_reason_or_nothing_while_open(): void
    {
        $materiables = app(MateriableService::class);
        $open = $this->order();
        $closed = $this->order($this->closed);
        $sent = $this->order();
        $sent->forceFill(['sent_to_administration' => true])->save();

        $this->assertNull($materiables->lockedBecause($open));
        $this->assertNull($materiables->lockedBecause($this->task($open)));
        $this->assertStringContainsString('is gesloten', $materiables->lockedBecause($closed));
        $this->assertStringContainsString('naar de administratie verzonden', $materiables->lockedBecause($sent->fresh()));
        $this->assertStringContainsString('is geannuleerd', $materiables->lockedBecause($this->task($open, cancelled: true)));
        $this->assertStringContainsString('is gesloten', $materiables->lockedBecause($this->task($closed)));
    }
}
