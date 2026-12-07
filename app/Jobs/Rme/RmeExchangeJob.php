<?php

namespace App\Jobs\Rme;

use App\Domain\Integrations\IntegrationUnavailable;
use App\Domain\Rme\Exchange;
use App\Exceptions\Refusal;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * One customer's daily round with RME (see Exchange). Tried again later in the
 * day when RME could not be reached; a refusal is kept on the RME page by the
 * round itself and needs a person, so it is not retried.
 */
class RmeExchangeJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 4;

    /** An hour apart: still within the RDW's office hours, a day's file still goes the same day. */
    public array $backoff = [3600, 3600, 3600];

    public function handle(Exchange $exchange): void
    {
        try {
            $exchange->run();
        } catch (IntegrationUnavailable $e) {
            throw $e;
        } catch (Refusal $e) {
            $this->fail($e);
        }
    }
}
