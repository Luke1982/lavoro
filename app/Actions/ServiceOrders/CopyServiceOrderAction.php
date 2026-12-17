<?php

namespace App\Actions\ServiceOrders;

use App\Actions\Tasks\CancelTaskInstanceAction;
use App\Actions\Tasks\CreateTaskInstanceAction;
use App\Domain\Signals\CustomFields\CustomFieldValuesChanged;
use App\Domain\Signals\ServiceOrders\ServiceOrderCopied;
use App\Domain\Signals\Signals;
use App\Models\CustomField;
use App\Models\FreeformMaterial;
use App\Models\Material;
use App\Models\Productable;
use App\Models\ServiceOrder;
use App\Models\ServiceOrderTaskInstance;
use App\Models\User;
use App\Services\MateriableService;
use App\Services\TaskChecks\PickedExtras;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Makes a new werkbon from an existing one: the same work, to be done again.
 *
 * What it is for carries over: the customer, address, contact, project, title,
 * type and description, the vrije velden, the machines to keur and the tasks with
 * their checks. What happened on the original does not: no appointments, storingen,
 * materials, photos, remarks or signatures, and every task and keuring starts open.
 * A storing belongs on one werkbon, and the materials on the werkbon itself or
 * booked as unforeseen are what was actually used. A task's planned materials are
 * what the work needs, so they come along with the task and are taken from stock
 * again; a cancelled original task hands its planned materials back first, so they
 * move to the copy instead of being held twice.
 *
 * Tasks and keuringen come along only for whoever may add them, and only the tasks
 * this person can see on the original.
 *
 * The open tasks then stand on both werkbonnen. Asked to, they are cancelled on the
 * original with the new werkbon as the reason, so the work is not done twice and the
 * original can still close.
 */
class CopyServiceOrderAction
{
    public function __construct(
        private readonly CreateServiceOrderAction $create_order,
        private readonly CreateTaskInstanceAction $create_task,
        private readonly CancelTaskInstanceAction $cancel_task,
        private readonly MateriableService $materials,
    ) {}

    public function execute(ServiceOrder $original, User $user, bool $cancel_open_tasks = false): ServiceOrder
    {
        return DB::transaction(function () use ($original, $user, $cancel_open_tasks) {
            $copy = $this->create_order->execute(new NewServiceOrder(
                customer_id: (int) $original->customer_id,
                project_id: $original->project_id,
                location_id: $original->location_id,
                description: $original->description,
                asset_ids: $user->can('addServiceJobs', $original) ? $this->machinesToKeur($original) : [],
                type: $original->type,
                contact_id: $original->contact_id,
                execution_location: $original->execution_location,
                title: $original->title,
            ));

            $this->copyCustomFields($original, $copy);

            $tasks = $this->tasksToCopy($original, $user);
            $tasks->each(fn (ServiceOrderTaskInstance $task) => $this->copyTask($task, $copy));

            Signals::dispatch(new ServiceOrderCopied($copy, $original));

            if ($cancel_open_tasks) {
                $this->stillOpen($tasks)->each(function (ServiceOrderTaskInstance $task) use ($copy) {
                    $this->handBackPlannedMaterials($task);
                    $this->cancel_task->execute($task, 'Overgezet naar werkbon ' . $copy->number);
                });
            }

            return $copy;
        });
    }

    /**
     * The machines with a keuring of their own; the parts of a bundle get theirs again
     * through the bundle, as they did on the original.
     *
     * @return array<int, int>
     */
    private function machinesToKeur(ServiceOrder $original): array
    {
        return $original->serviceJobs()
            ->whereNull('parent_service_job_id')
            ->pluck('asset_id')
            ->filter()
            ->unique()
            ->values()
            ->all();
    }

    private function copyCustomFields(ServiceOrder $original, ServiceOrder $copy): void
    {
        $fields = $original->customFields;

        if ($fields->isEmpty()) {
            return;
        }

        $copy->customFields()->attach($fields
            ->mapWithKeys(fn (CustomField $field) => [$field->id => ['value' => $field->pivot->value]])
            ->all());

        Signals::dispatch(new CustomFieldValuesChanged(
            $copy,
            $fields->mapWithKeys(fn (CustomField $field) => [
                $field->id => ['name' => $field->name, 'field_type' => $field->field_type],
            ])->all(),
            $fields->mapWithKeys(fn (CustomField $field) => [$field->id => null])->all(),
            $fields->mapWithKeys(fn (CustomField $field) => [$field->id => $field->pivot->value])->all(),
        ));
    }

    /**
     * The tasks that go onto the copy: the ones this person sees on the original, not
     * cancelled, and none at all for whoever may not add tasks.
     *
     * @return Collection<int, ServiceOrderTaskInstance>
     */
    public function tasksToCopy(ServiceOrder $original, User $user): Collection
    {
        if (!$user->can('addTask', ServiceOrder::class)) {
            return new Collection;
        }

        return ServiceOrderTaskInstance::visibleTo($user)
            ->where('service_order_id', $original->id)
            ->where('is_cancelled', false)
            ->with([
                'userRoles',
                'productables',
                'checks',
                'materials' => fn ($query) => $query->wherePivot('unforseen', false),
                'freeformMaterials' => fn ($query) => $query->where('unforseen', false),
            ])
            ->orderBy('id')
            ->get();
    }

    /**
     * Of the tasks that are copied, the ones not done yet: they now stand on both werkbonnen.
     *
     * @param  Collection<int, ServiceOrderTaskInstance>  $tasks
     * @return Collection<int, ServiceOrderTaskInstance>
     */
    public function stillOpen(Collection $tasks): Collection
    {
        return $tasks->reject(fn (ServiceOrderTaskInstance $task) => $task->is_complete)->values();
    }

    private function copyTask(ServiceOrderTaskInstance $task, ServiceOrder $copy): void
    {
        $part_rows = $task->productables
            ->map(fn (Productable $row) => ['product_id' => $row->product_id, 'quantity' => $row->quantity])
            ->all();

        $new_task = $this->create_task->execute([
            'service_order_id' => $copy->id,
            'service_order_task_id' => $task->service_order_task_id,
            'product_id' => $task->product_id,
            'quantity' => $task->quantity,
            'checks_per_unit' => $task->checks_per_unit,
            'title' => $task->title,
            'description' => $task->description,
        ], PickedExtras::on($task), $part_rows, book_materials: false);

        $new_task->userRoles()->sync($task->userRoles->modelKeys());

        $this->copyPlannedMaterials($task, $new_task);
    }

    private function copyPlannedMaterials(ServiceOrderTaskInstance $task, ServiceOrderTaskInstance $new_task): void
    {
        $task->materials->each(fn (Material $material) => $this->materials->attach(
            $new_task,
            $material,
            ['quantity' => (float) $material->pivot->quantity, 'material_unit_id' => $material->pivot->material_unit_id, 'unforseen' => false],
        ));

        $task->freeformMaterials->each(fn (FreeformMaterial $freeform) => $this->materials->createFreeform(
            $new_task,
            ['description' => $freeform->description, 'quantity' => $freeform->quantity, 'unforseen' => false],
        ));
    }

    private function handBackPlannedMaterials(ServiceOrderTaskInstance $task): void
    {
        $task->materials->each(fn (Material $material) => $this->materials->detach($task, (string) $material->pivot->id));
        $task->freeformMaterials->each(fn (FreeformMaterial $freeform) => $this->materials->deleteFreeform($task, $freeform));
    }
}
