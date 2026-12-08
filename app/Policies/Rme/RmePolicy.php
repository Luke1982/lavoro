<?php

namespace App\Policies\Rme;

use App\Models\Rme\RmeAsset;
use App\Models\Rme\RmeBatch;
use App\Models\Rme\RmeCertificate;
use App\Models\Rme\RmeCustomer;
use App\Models\Rme\RmeProduct;
use App\Models\Rme\RmeReport;
use App\Models\Rme\RmeSetting;
use App\Models\Rme\RmeSubmission;
use App\Models\Rme\RmeTechnician;
use App\Models\User;

/**
 * Who may see what goes to RME, and who may decide it: which products are
 * meetmiddelen, the KI-nummers, the RDW certificate and sending. One rule for every
 * record of the module, on the RME page, in the RME blocks and in the assistant
 * alike. Only for a customer with the module; the routes check that too, before
 * anything else.
 */
class RmePolicy
{
    /** Every model of the module; AppServiceProvider gives each this policy. */
    public const MODELS = [
        RmeAsset::class,
        RmeBatch::class,
        RmeCertificate::class,
        RmeCustomer::class,
        RmeProduct::class,
        RmeReport::class,
        RmeSetting::class,
        RmeSubmission::class,
        RmeTechnician::class,
    ];

    public function viewAny(User $user): bool
    {
        return self::licensed() && ($user->hasPermission('rme.read') || $user->hasPermission('rme.manage'));
    }

    public function view(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function manage(User $user): bool
    {
        return self::licensed() && $user->hasPermission('rme.manage');
    }

    public static function licensed(): bool
    {
        return tenancy()->initialized && tenancy()->tenant->hasModule('rme');
    }
}
