<?php

use App\Domain\ServiceOrders\Crew;
use App\Models\ServiceOrder;
use Illuminate\Database\Migrations\Migration;

/**
 * A werkbon with one monteur on it has that monteur as lead from now on
 * (LeadWithTheOnlyMonteur). The werkbonnen that already had one before that
 * rule get them here, quietly: nobody chose, so nothing goes on a timeline.
 * One that already has a lead keeps it.
 */
return new class extends Migration
{
    public function up(): void
    {
        $crew = app(Crew::class);

        ServiceOrder::query()->whereDoesntHave('leads')->select('id')->lazyById()->each(function (ServiceOrder $service_order) use ($crew) {
            $only = $crew->onlyMember($service_order);

            if ($only) {
                $service_order->leads()->attach($only->id);
            }
        });
    }

    public function down(): void {}
};
