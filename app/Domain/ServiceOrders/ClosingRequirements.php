<?php

namespace App\Domain\ServiceOrders;

use App\Models\ServiceOrder;
use App\Models\ServiceOrderStage;
use App\Models\ServiceOrderTaskInstance;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;

/**
 * What a werkbon must have before it closes: every task finished or cancelled,
 * as many photos and remarks on each side as the administrator asks, and the
 * customer's signature. Who may close without photos, without remarks or
 * without a signature is let past that requirement; the others still hold.
 *
 * The phase stepper and the bulk move ask the same question here. Asked in two
 * places, it would only take one forgotten rule for a bulk move to close a
 * werkbon the stepper would have refused.
 */
class ClosingRequirements
{
    /**
     * The minimums each right lets its holder past, the length of the remarks included.
     *
     * @var array<string, list<string>>
     */
    private const WAIVED_BY = [
        'closeWithoutPhotos' => ['images', 'internal_images'],
        'closeWithoutRemarks' => ['remarks', 'internal_remarks'],
    ];

    /**
     * Every fase that closes the werkbon asks for them, the invoiced one too:
     * otherwise a jump straight to invoicing would close it with open tasks. A
     * werkbon that is closed already passed them when it closed. Each one comes as
     * the sentence for the werkbon itself and the few words for a list of them.
     *
     * @return list<array{field: string, message: string, short: string}>
     */
    public function unmetFor(ServiceOrder $service_order, ServiceOrderStage $stage, User $user): array
    {
        if (!$stage->closesOrder() || $service_order->is_closed) {
            return [];
        }

        $unmet = [];
        $open = $this->openTasks($service_order)->count();

        if ($open > 0) {
            $unmet[] = $open === 1
                ? ['field' => 'open_task_instances', 'short' => 'nog 1 open taak',
                    'message' => 'Er is nog 1 taak niet afgerond of geannuleerd. Rond hem af of annuleer hem '
                        . 'voordat je de werkbon sluit.']
                : ['field' => 'open_task_instances', 'short' => 'nog ' . $open . ' open taken',
                    'message' => 'Er zijn nog ' . $open . ' taken niet afgerond of geannuleerd. Rond ze '
                        . 'af of annuleer ze voordat je de werkbon sluit.'];
        }

        $minimums = ClosingMinimums::all();

        foreach (self::WAIVED_BY as $ability => $fields) {
            if ($user->can($ability, $service_order)) {
                $minimums = [...$minimums, ...array_fill_keys($fields, 0)];
            }
        }

        foreach (ClosingMinimums::COUNTED as $field => ['relation' => $relation, 'one' => $one, 'many' => $many]) {
            $minimum = $minimums[$field];

            if ($minimum === 0) {
                continue;
            }

            $length = ClosingMinimums::lengthOf($field);
            $count = $this->countOf($service_order, $relation, $length);

            if ($count < $minimum) {
                $unmet[] = ['field' => 'service_order_stage_id', 'short' => 'te weinig ' . $many,
                    'message' => $this->tooFew($minimum, $count, $one, $many, $length)];
            }
        }

        $unsigned = blank($service_order->signed_by) || blank($service_order->signature_base64);

        if ($unsigned && !$user->can('closeWithoutSignature', $service_order)) {
            $unmet[] = ['field' => 'service_order_stage_id', 'short' => 'niet ondertekend',
                'message' => 'De werkbon moet ondertekend zijn door de klant voordat deze gesloten kan worden.'];
        }

        return $unmet;
    }

    /** @return Collection<int, ServiceOrderTaskInstance> */
    public function openTasks(ServiceOrder $service_order): Collection
    {
        $service_order->loadMissing(['taskInstances.userRoles', 'taskInstances.serviceOrderTask', 'events']);

        return $service_order->taskInstances
            ->where('is_complete', false)
            ->where('is_cancelled', false)
            ->values();
    }

    /**
     * How many there are on the werkbon. With a length, only the remarks of at
     * least that many characters count: whatever stands beyond the minimum may
     * be shorter, but it does not make up for a required one.
     *
     * The relation's own order goes: it names created_at unqualified, which only
     * resolves when the whole remark is selected, not just its content.
     */
    private function countOf(ServiceOrder $service_order, string $relation, int $length): int
    {
        if ($length === 0) {
            return $service_order->{$relation}()->count();
        }

        return $service_order->{$relation}()
            ->reorder()
            ->pluck('remarks.content')
            ->filter(fn (?string $content) => mb_strlen(trim((string) $content)) >= $length)
            ->count();
    }

    /**
     * "Er is minimaal 1 interne foto nodig om de werkbon te sluiten; er zijn er 0."
     * With a length: "Er zijn minimaal 2 interne opmerkingen van minstens 20 tekens
     * nodig om de werkbon te sluiten; er is er 1 die lang genoeg is."
     */
    private function tooFew(int $minimum, int $count, string $one, string $many, int $length = 0): string
    {
        $long_enough = $length > 0 ? ' van minstens ' . $length . ' tekens' : '';

        return ($minimum === 1 ? 'Er is minimaal 1 ' . $one : 'Er zijn minimaal ' . $minimum . ' ' . $many)
            . $long_enough . ' nodig om de werkbon te sluiten; er '
            . ($count === 1 ? 'is er 1' : 'zijn er ' . $count)
            . ($length > 0 ? ($count === 1 ? ' die lang genoeg is' : ' die lang genoeg zijn') : '') . '.';
    }
}
