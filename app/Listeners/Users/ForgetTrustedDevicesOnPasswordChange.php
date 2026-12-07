<?php

namespace App\Listeners\Users;

use App\Domain\Signals\Users\UserPasswordChanged;
use App\Domain\TwoFactor\TrustedDevices;

/**
 * A new password means the old one may have been known to someone else, so no
 * device skips the second step any more. Inside the transaction: if the
 * password change rolls back, the devices stay trusted.
 */
class ForgetTrustedDevicesOnPasswordChange
{
    public function __construct(private TrustedDevices $devices) {}

    public function handle(UserPasswordChanged $signal): void
    {
        $this->devices->forgetAll($signal->user);
    }
}
