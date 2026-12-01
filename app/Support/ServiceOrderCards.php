<?php

namespace App\Support;

use App\Models\Project;
use App\Models\User;

/**
 * What a werkbon card (ServiceOrderList) reads, loaded under one relation path: the stage,
 * the customer and the address, the monteurs, the task progress, and the appointments this
 * person may see.
 */
final class ServiceOrderCards
{
    /**
     * @return array<int|string, mixed>
     */
    public static function relations(string $path, ?User $user): array
    {
        return [
            $path . '.serviceOrderStage',
            $path . '.customer:id,name,city',
            $path . '.linkedLocation',
            ...Project::relationsForAddress($path . '.project'),
            $path . '.executingUsers:id,name',
            $path . '.taskInstances:id,service_order_id,is_complete,is_cancelled',
            $path . '.events' => fn ($query) => $query->visibleTo($user),
            $path . '.events.executingUsers:id,name',
        ];
    }
}
