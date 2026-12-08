<?php

namespace App\Domain\Signals\Rme;

use App\Models\Rme\RmeBatch;

/** A file reached RME: sent by Lavoro itself, or in WEBREB by someone who says so. */
class RmeBatchSent extends RmeBatchSignal
{
    /** @param  string  $route  how it went, as the sentence ends: 'via WEBREB', 'met de hand via WEBREB' */
    public function __construct(RmeBatch $batch, public string $route)
    {
        parent::__construct($batch);
    }

    public static function key(): string
    {
        return 'rme.batch_sent';
    }

    public static function label(): string
    {
        return 'Bestand verstuurd naar RME';
    }

    protected function happened(): string
    {
        return 'verstuurd naar RME ' . $this->route;
    }
}
