<?php

namespace App\Services\TaskChecks;

use App\Models\ServiceOrderTaskInstance;

/**
 * Checks picked on top of a task's template: library checks, whole checklists,
 * and titles typed for this werkbon only.
 */
final readonly class PickedExtras
{
    /**
     * @param  array<int, int>  $check_ids
     * @param  array<int, int>  $checklist_ids
     * @param  array<int, string>  $titles
     */
    public function __construct(
        public array $check_ids = [],
        public array $checklist_ids = [],
        public array $titles = [],
    ) {}

    /**
     * The extras as they stand on a task, read back the way they were picked: a check
     * from a checklist came with that whole checklist, one without a library check was
     * typed. The server side of the task form's extrasOf().
     */
    public static function on(ServiceOrderTaskInstance $task): self
    {
        $extras = $task->checks->where('is_extra', true);
        $loose = $extras->whereNull('service_order_task_checklist_id');
        $distinct = fn ($values) => $values->filter()->unique()->values()->all();

        return new self(
            $distinct($loose->pluck('service_order_task_check_id')),
            $distinct($extras->pluck('service_order_task_checklist_id')),
            $distinct($loose->whereNull('service_order_task_check_id')->pluck('title')),
        );
    }
}
