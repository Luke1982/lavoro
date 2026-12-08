<?php

namespace App\Domain\Signals\Rme;

/** A file made on request, for someone to send in WEBREB by hand. */
class RmeBatchExported extends RmeBatchSignal
{
    public static function key(): string
    {
        return 'rme.batch_exported';
    }

    public static function label(): string
    {
        return 'Bestand voor RME gemaakt';
    }

    protected function happened(): string
    {
        return 'gemaakt om met de hand in WEBREB te versturen';
    }
}
