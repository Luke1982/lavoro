<?php

namespace App\Domain\Signals;

/**
 * A signal that words its own notification. For the notification types of a branch
 * module: UserNotificationType then needs no knowledge of the module's records to
 * say what happened.
 */
interface WordsItsNotification
{
    public function notificationTitle(): string;

    public function notificationBody(): string;
}
