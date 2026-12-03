<?php

namespace App\Policies;

use App\Models\Certification;
use App\Models\User;

class CertificationPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('certification.read');
    }

    public function view(User $user, Certification $certification): bool
    {
        return $this->viewAny($user);
    }

    /** Everyone sees their own; someone else's only with the right to see certifications. */
    public function viewHeldBy(User $user, User $holder): bool
    {
        return $user->is($holder) || $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $user->hasPermission('certification.create');
    }

    public function update(User $user): bool
    {
        return $user->hasPermission('certification.update');
    }

    public function delete(User $user): bool
    {
        return $user->hasPermission('certification.delete');
    }

    /** Grant, renew or revoke a certification of someone this person may see. */
    public function assignTo(User $user, User $holder): bool
    {
        return $user->hasPermission('certification.assign') && $user->can('view', $holder);
    }
}
