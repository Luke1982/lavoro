<?php

namespace App\Policies\Concerns;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Nothing is done to a record this person cannot see. Every ability asked of
 * one record is refused first when the policy's own view() refuses it, so a
 * typed-in address or a selected id reaches no further than the list does,
 * and the policy's other methods only have to say who may do what.
 *
 * @method bool view(User $user, Model $record)
 */
trait RefusesWhatIsOutOfSight
{
    public function before(User $user, string $ability, mixed ...$arguments): ?bool
    {
        $record = $arguments[0] ?? null;

        if ($ability === 'view' || !$record instanceof Model) {
            return null;
        }

        return $this->view($user, $record) ? null : false;
    }
}
