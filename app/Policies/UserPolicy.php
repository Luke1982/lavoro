<?php

namespace App\Policies;

use App\Models\Event;
use App\Models\User;

class UserPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('user.read');
    }

    /**
     * MajorLabel's accounts are invisible to the customer (global scope) and
     * untouchable as well: the scope keeps lists clean, this stops a request
     * with an id in it. A super admin does not come past here -- they are
     * already served by Gate::before.
     */
    public function view(User $user, User $model): bool
    {
        return !$model->isSuperAdmin() && ($this->viewAny($user) || $this->seeNames($user));
    }

    /**
     * The names of colleagues, and nothing else about them: whoever may open
     * the planner already gets every colleague's id and name with it. Without
     * this the assistant told a planner there was nobody called Hendriks, and
     * counted 0 afspraken per monteur. The rest of a user (e-mail, roles, the
     * user page, its history) stays behind viewAny; Fields refuses every other
     * column to somebody who only has this.
     */
    public function seeNames(User $user): bool
    {
        return $user->can('viewAny', Event::class);
    }

    /**
     * Someone's home address is theirs and the user administrator's. Whoever
     * plans routes may start one there without seeing the address.
     */
    public function seeHomeAddress(User $user, User $model): bool
    {
        return $user->is($model) || $this->update($user, $model);
    }

    public function create(User $user): bool
    {
        return $user->hasPermission('user.create');
    }

    public function update(User $user, User $model): bool
    {
        return !$model->isSuperAdmin() && $user->hasPermission('user.update');
    }

    /**
     * Which second step someone takes when logging in. The user
     * administrators decide it, not the person: otherwise everyone picks the
     * mailed code because it needs nothing linked.
     */
    public function chooseSecondFactor(User $user, User $model): bool
    {
        return $this->update($user, $model);
    }

    /**
     * Undoing a link, removing a passkey, forgetting trusted devices: the
     * person themselves, after a new phone, or the user administrators.
     */
    public function manageSecondFactor(User $user, User $model): bool
    {
        return $user->is($model) || $this->update($user, $model);
    }

    /**
     * Whoever hands out roles indirectly hands out every permission, so this is
     * separate from user.update.
     */
    public function assignRoles(User $user): bool
    {
        return $user->hasPermission('user.assign_roles');
    }

    public function delete(User $user, User $model): bool
    {
        return !$model->isSuperAdmin()
            && $user->id !== $model->id
            && $user->hasPermission('user.delete');
    }

    public function restore(User $user, User $model): bool
    {
        return !$model->isSuperAdmin() && $user->hasPermission('user.restore');
    }

    public function viewTrashed(User $user): bool
    {
        return $user->hasPermission('user.delete') || $user->hasPermission('user.restore');
    }
}
