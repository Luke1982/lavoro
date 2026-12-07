<?php

namespace App\Models\Contracts;

/**
 * A record a notification can be about that UserNotification::linkPath() does not
 * know by name, such as one of a branch module: it says itself where clicking the
 * notification should land.
 */
interface LinkedFromNotifications
{
    public function notificationPath(): string;
}
