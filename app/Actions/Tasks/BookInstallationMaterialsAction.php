<?php

namespace App\Actions\Tasks;

use App\Domain\Products\InstallationMaterials;
use App\Models\ServiceOrderTaskInstance;
use App\Services\MateriableService;

/**
 * Books what it takes to install what a werkbon taak delivers on that taak, as
 * planned material. A material the taak already holds is left as it is: a taak
 * made from a quote carries the quantity the customer was offered.
 */
class BookInstallationMaterialsAction
{
    public function __construct(
        private readonly InstallationMaterials $installation,
        private readonly MateriableService $materials,
    ) {}

    public function execute(ServiceOrderTaskInstance $instance): void
    {
        $booked = $instance->materials()->pluck('materials.id')->map(fn ($id) => (int) $id)->all();

        $this->installation->for($instance)
            ->reject(fn (array $line) => in_array($line['material']->id, $booked, true))
            ->each(fn (array $line) => $this->materials->attach(
                $instance,
                $line['material'],
                ['quantity' => round($line['quantity'], 2), 'material_unit_id' => $line['unit']?->id, 'unforseen' => false],
            ));
    }
}
