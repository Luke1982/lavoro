<?php

namespace App\Actions\Tasks;

use App\Models\ServiceOrderTaskInstance;
use App\Services\TaskChecks\PickedExtras;
use App\Services\TaskChecks\TaskCheckUnits;
use App\Services\TaskChecks\TaskInstanceChecks;
use App\Services\TaskInstanceParts;
use Illuminate\Support\Facades\DB;

/**
 * Puts a task on a werkbon together with the checks its template hands it, the
 * parts of its product it settles, and the materials it takes to install what
 * it delivers.
 *
 * The task form, the assistant, macros, a copied werkbon and a converted quote
 * all create tasks here, so a task never reaches a werkbon without the checks
 * that make it complete or the materials its mechanic needs.
 */
class CreateTaskInstanceAction
{
    public function __construct(
        private readonly TaskInstanceChecks $checks,
        private readonly TaskInstanceParts $parts,
        private readonly BookInstallationMaterialsAction $installation,
    ) {}

    /**
     * Checks per machine only where there is more than one machine to check them on.
     *
     * @param  array<string, mixed>  $attributes
     * @param  array<int, array{product_id: int, quantity: int|float}>  $part_rows  the flex aantallen and optional parts the taak settles
     * @param  bool  $book_materials  false for a caller that books materials of its own first, and then the installation materials itself
     */
    public function execute(
        array $attributes,
        ?PickedExtras $extras = null,
        array $part_rows = [],
        bool $book_materials = true,
    ): ServiceOrderTaskInstance {
        $attributes['checks_per_unit'] = !empty($attributes['checks_per_unit'])
            && TaskCheckUnits::count($attributes['product_id'] ?? null, $attributes['quantity'] ?? null) > 1;

        return DB::transaction(function () use ($attributes, $extras, $part_rows, $book_materials) {
            $instance = ServiceOrderTaskInstance::create($attributes);
            $this->parts->sync($instance, $part_rows, announce: false);
            $this->checks->seed($instance, $extras ?? new PickedExtras);

            if ($book_materials) {
                $this->installation->execute($instance);
            }

            return $instance;
        });
    }
}
