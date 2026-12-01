<?php

namespace Tests\Feature\ServiceOrders;

use App\Actions\ServiceOrders\CreateServiceOrderAction;
use App\Actions\ServiceOrders\NewServiceOrder;
use App\Actions\Tasks\CreateTaskInstanceAction;
use App\Enums\ServiceJobOutcomes;
use App\Enums\ServiceOrderTypes;
use App\Models\Activity;
use App\Models\Asset;
use App\Models\Contact;
use App\Models\Customer;
use App\Models\CustomField;
use App\Models\Location;
use App\Models\Material;
use App\Models\Product;
use App\Models\Project;
use App\Models\ServiceOrder;
use App\Models\ServiceOrderStage;
use App\Models\ServiceOrderTask;
use App\Models\ServiceOrderTaskCheck;
use App\Models\ServiceOrderTaskInstance;
use App\Models\Ticket;
use App\Models\User;
use App\Models\UserRole;
use App\Services\MateriableService;
use App\Services\TaskChecks\PickedExtras;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\CreatesAuthenticatedUsers;
use Tests\TestCase;

/**
 * Copying a werkbon makes the same work to be done again: customer, address,
 * contact, project, type, description, vrije velden, keuringen and tasks with
 * their checks come along, all of it open. What happened on the original does
 * not: materials, storingen, the signature, a closed fase. Only whoever may
 * make werkbonnen and sees the original may copy it, and cancelling the open
 * tasks on the original asks for the right to cancel each of them.
 */
class CopyServiceOrderTest extends TestCase
{
    use CreatesAuthenticatedUsers;

    private ServiceOrderStage $open;

    private ServiceOrderStage $closed;

    private Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();

        ServiceOrderStage::query()->increment('order', 1000);
        $this->open = ServiceOrderStage::create(['name' => 'Nieuw', 'order' => 0, 'is_plannable_state' => true]);
        $this->closed = ServiceOrderStage::create(['name' => 'Gesloten', 'order' => 1, 'is_closed_state' => true]);
        $this->customer = Customer::factory()->create();
    }

    private function original(array $attributes = []): ServiceOrder
    {
        return ServiceOrder::factory()->create($attributes + [
            'customer_id' => $this->customer->id,
            'service_order_stage_id' => $this->open->id,
            'description' => 'Airco onderhoud kantoor',
            'signed_by' => null,
        ]);
    }

    private function task(ServiceOrder $order, array $attributes = []): ServiceOrderTaskInstance
    {
        $template = ServiceOrderTask::create(['title' => 'Airco installatie']);
        $template->checks()->attach(ServiceOrderTaskCheck::create(['title' => 'Rooster schoongemaakt'])->id, [
            'is_required' => true,
            'sort_order' => 1,
        ]);

        $task = app(CreateTaskInstanceAction::class)->execute([
            'service_order_id' => $order->id,
            'service_order_task_id' => $template->id,
            'description' => 'Binnendeel plaatsen',
        ], new PickedExtras(titles: ['Condensafvoer getest']));

        if ($attributes !== []) {
            $task->update($attributes);
        }

        return $task->fresh();
    }

    private function copy(ServiceOrder $original, User $user, array $data = []): TestResponse
    {
        return $this->actingAs($user)->post('/serviceorders/' . $original->id . '/copy', $data);
    }

    private function refusedCopy(ServiceOrder $original, User $user, array $data = []): TestResponse
    {
        return $this->actingAs($user)->postJson('/serviceorders/' . $original->id . '/copy', $data)->assertForbidden();
    }

    private function newestOrder(): ServiceOrder
    {
        return ServiceOrder::latest('id')->first();
    }

    public function test_the_copy_carries_what_the_werkbon_is_for(): void
    {
        $contact = Contact::create(['first_name' => 'Anna', 'last_name' => 'de Vries']);
        $location = Location::create(['customer_id' => $this->customer->id, 'title' => 'Kantoor', 'address' => 'Dorpsstraat 1', 'city' => 'Utrecht']);
        $project = Project::create([
            'title' => 'Nieuwbouw',
            'customer_id' => $this->customer->id,
            'project_manager_id' => User::factory()->create()->id,
            'status' => 'Gestart',
        ]);
        $field = CustomField::create(['name' => 'Referentie', 'model_type' => ServiceOrder::class, 'field_type' => 'text']);
        $original = $this->original([
            'contact_id' => $contact->id,
            'location_id' => $location->id,
            'project_id' => $project->id,
            'type' => ServiceOrderTypes::installation->value,
            'execution_location' => 'Tweede verdieping',
        ]);
        $original->customFields()->attach($field->id, ['value' => 'PO-1234']);

        $this->copy($original, $this->admin())->assertSessionHasNoErrors();

        $copy = $this->newestOrder();
        $this->assertNotSame($original->id, $copy->id);
        $this->assertSame($this->customer->id, $copy->customer_id);
        $this->assertSame($contact->id, $copy->contact_id);
        $this->assertSame($location->id, $copy->location_id);
        $this->assertSame($project->id, $copy->project_id);
        $this->assertSame(ServiceOrderTypes::installation, $copy->type);
        $this->assertSame('Airco onderhoud kantoor', $copy->description);
        $this->assertSame('Tweede verdieping', $copy->execution_location);
        $this->assertSame('PO-1234', $copy->customFields()->first()?->pivot->value);
    }

    public function test_the_copy_opens_on_the_new_werkbon(): void
    {
        $original = $this->original();

        $response = $this->copy($original, $this->admin());

        $response->assertRedirect(route('serviceorders.show', $this->newestOrder()));
    }

    public function test_what_happened_on_the_original_does_not_come_along(): void
    {
        $original = $this->original(['signed_by' => 'J. Jansen']);
        $material = Material::create(['name' => 'Filter F7', 'stock' => 10, 'price' => 5]);
        app(MateriableService::class)->attach($original, $material, ['quantity' => 2]);
        app(MateriableService::class)->createFreeform($original, ['quantity' => 1, 'description' => 'Kitkoker wit', 'unforseen' => true]);
        $asset = Asset::factory()->create(['customer_id' => $this->customer->id, 'product_id' => Product::factory()->create()->id]);
        Ticket::factory()->create(['asset_id' => $asset->id, 'service_order_id' => $original->id]);
        $original->update(['service_order_stage_id' => $this->closed->id]);

        $this->copy($original->fresh(), $this->admin())->assertSessionHasNoErrors();

        $copy = $this->newestOrder();
        $this->assertSame(0, $copy->materials()->count());
        $this->assertSame(0, $copy->freeformMaterials()->count());
        $this->assertSame(0, $copy->tickets()->count());
        $this->assertNull($copy->signed_by);
        $this->assertFalse($copy->is_closed);
        $this->assertSame(1, $original->tickets()->count());
        $this->assertEquals(8, $material->fresh()->stock);
    }

    public function test_tasks_come_along_open_with_their_checks_roles_and_bundle_quantities(): void
    {
        $original = $this->original();
        $task = $this->task($original, ['is_complete' => true, 'completed_at' => now()]);
        $task->checks()->update(['is_done' => true, 'checked_at' => now()]);
        $role = UserRole::create(['name' => 'Elektricien', 'color' => '#000000']);
        $task->userRoles()->attach($role->id);
        $part = Product::factory()->create();
        $task->productables()->create(['product_id' => $part->id, 'quantity' => 3]);

        $this->copy($original, $this->admin())->assertSessionHasNoErrors();

        $copied = $this->newestOrder()->taskInstances()->with(['checks', 'userRoles', 'productables'])->sole();
        $this->assertFalse($copied->is_complete);
        $this->assertNull($copied->completed_at);
        $this->assertSame('Binnendeel plaatsen', $copied->description);
        $this->assertEqualsCanonicalizing(['Rooster schoongemaakt', 'Condensafvoer getest'], $copied->checks->pluck('title')->all());
        $this->assertFalse($copied->checks->contains('is_done', true));
        $this->assertSame([$role->id], $copied->userRoles->modelKeys());
        $this->assertSame([[$part->id, 3]], $copied->productables->map(fn ($line) => [$line->product_id, (int) $line->quantity])->all());
        $this->assertTrue($task->fresh()->is_complete);
    }

    public function test_cancelled_tasks_are_not_copied(): void
    {
        $original = $this->original();
        $this->task($original, ['is_cancelled' => true, 'cancellation_reason' => 'Niet nodig']);
        $this->task($original);

        $this->copy($original, $this->admin())->assertSessionHasNoErrors();

        $this->assertSame(1, $this->newestOrder()->taskInstances()->count());
    }

    public function test_keuringen_come_along_without_their_outcome(): void
    {
        $asset = Asset::factory()->create([
            'customer_id' => $this->customer->id,
            'product_id' => Product::factory()->create()->id,
            'status' => 'Actief',
        ]);
        $original = app(CreateServiceOrderAction::class)->execute(new NewServiceOrder(
            customer_id: $this->customer->id,
            asset_ids: [$asset->id],
        ));
        $original->serviceJobs()->update(['outcome' => ServiceJobOutcomes::goedkeur->value]);

        $this->copy($original, $this->admin())->assertSessionHasNoErrors();

        $jobs = $this->newestOrder()->serviceJobs()->get();
        $this->assertSame([$asset->id], $jobs->pluck('asset_id')->all());
        $this->assertSame(ServiceJobOutcomes::nog_geen_uitkomst->value, $jobs->first()->getRawOriginal('outcome'));
    }

    public function test_without_the_right_to_add_tasks_or_keuringen_only_the_werkbon_is_copied(): void
    {
        $asset = Asset::factory()->create([
            'customer_id' => $this->customer->id,
            'product_id' => Product::factory()->create()->id,
            'status' => 'Actief',
        ]);
        $original = app(CreateServiceOrderAction::class)->execute(new NewServiceOrder(
            customer_id: $this->customer->id,
            asset_ids: [$asset->id],
        ));
        $this->task($original);

        $this->copy($original, $this->userWithPermissions('serviceorder.create', 'serviceorder.read'))
            ->assertSessionHasNoErrors();

        $copy = $this->newestOrder();
        $this->assertNotSame($original->id, $copy->id);
        $this->assertSame(0, $copy->taskInstances()->count());
        $this->assertSame(0, $copy->serviceJobs()->count());
    }

    public function test_copying_needs_the_right_to_make_werkbonnen(): void
    {
        $original = $this->original();
        $count = ServiceOrder::count();

        $this->refusedCopy($original, $this->userWithPermissions('serviceorder.read'));

        $this->assertSame($count, ServiceOrder::count());
    }

    public function test_a_werkbon_you_cannot_see_cannot_be_copied(): void
    {
        $original = $this->original();
        $count = ServiceOrder::count();

        $this->refusedCopy($original, $this->userWithPermissions('serviceorder.create', 'serviceorder.read_own'));

        $this->assertSame($count, ServiceOrder::count());
    }

    public function test_cancelling_the_open_tasks_names_the_new_werkbon_and_leaves_done_tasks_alone(): void
    {
        $original = $this->original();
        $open = $this->task($original);
        $done = $this->task($original, ['is_complete' => true, 'completed_at' => now()]);

        $this->copy($original, $this->admin(), ['cancel_open_tasks' => true])->assertSessionHasNoErrors();

        $copy = $this->newestOrder();
        $open = $open->fresh();
        $this->assertTrue($open->is_cancelled);
        $this->assertSame('Overgezet naar werkbon ' . $copy->number, $open->cancellation_reason);
        $this->assertFalse($done->fresh()->is_cancelled);
        $this->assertTrue($done->fresh()->is_complete);
        $this->assertSame(2, $copy->taskInstances()->where('is_cancelled', false)->where('is_complete', false)->count());
    }

    public function test_cancelling_the_open_tasks_needs_the_right_to_cancel_them(): void
    {
        $original = $this->original();
        $open = $this->task($original);
        $user = $this->userWithPermissions('serviceorder.create', 'serviceorder.read', 'serviceordertaskinstance.create');
        $count = ServiceOrder::count();

        $this->refusedCopy($original, $user, ['cancel_open_tasks' => true]);

        $this->assertSame($count, ServiceOrder::count());
        $this->assertFalse($open->fresh()->is_cancelled);

        $this->copy($original, $user)->assertSessionHasNoErrors();

        $this->assertSame($count + 1, ServiceOrder::count());
        $this->assertFalse($open->fresh()->is_cancelled);
    }

    public function test_the_copy_is_told_on_both_werkbonnen_and_the_customer(): void
    {
        $original = $this->original();

        $this->copy($original, $this->admin())->assertSessionHasNoErrors();

        $copy = $this->newestOrder();
        $entry = Activity::where('event_key', 'serviceorder.copied')->latest('id')->first();

        $this->assertNotNull($entry);
        $this->assertSame('Werkbon ' . $copy->number . ' gemaakt als kopie van werkbon ' . $original->number, $entry->description);
        $this->assertSame(ServiceOrder::class, $entry->subject_type);
        $this->assertSame($copy->id, (int) $entry->subject_id);
        $this->assertTrue($copy->activities()->whereKey($entry->id)->exists());
        $this->assertTrue($original->activities()->whereKey($entry->id)->exists());
        $this->assertTrue($this->customer->activities()->whereKey($entry->id)->exists());
    }

    public function test_asking_to_plan_opens_the_planner_only_for_whoever_may_plan(): void
    {
        $original = $this->original();

        $this->copy($original, $this->admin(), ['plan' => true])
            ->assertRedirect(route('planner.index', ['highlightserviceorder' => $this->newestOrder()->id]));

        $this->copy($original, $this->userWithPermissions('serviceorder.create', 'serviceorder.read'), ['plan' => true])
            ->assertRedirect(route('serviceorders.show', $this->newestOrder()));
    }
}
