<?php

namespace App\Domain\Rme\Contracts;

use App\Domain\Rme\Data\Delivery;
use App\Domain\Rme\Data\FieldRule;
use App\Domain\Rme\Data\Report;
use App\Domain\Rme\Data\RmeRecord;
use App\Domain\Rme\RmeProcess;

/**
 * The way to RME, whichever it is.
 *
 * WEBREB: a fixed-width file per process, sent with a client certificate, answered
 * the next working day by a report to fetch. The RME-API: one JSON message per
 * keuring, answered at once. The rest of the module (what is queued, batched,
 * matched back and shown) is the same for both. Nothing outside a gateway knows
 * about files, proc-idents, endpoints or HTTP.
 *
 * Errors are Refusals with what the other side said; IntegrationUnavailable for
 * anything a later attempt may fix.
 */
interface RmeGateway
{
    public static function key(): string;

    public static function label(): string;

    /** How this way works, in a sentence or two for whoever picks it. */
    public static function description(): string;

    /**
     * What this way asks of a record of $process, in the order it writes them:
     * RecordCheck holds back a keuring that does not fit, and the writer sends the
     * same values. The only place where WEBREB and the RME-API differ in what they ask.
     *
     * @return array<int, FieldRule>
     */
    public static function rules(RmeProcess $process): array;

    /**
     * Hands one batch of records of one process to RME.
     *
     * @param  array<int, RmeRecord>  $records
     */
    public function send(RmeProcess $process, string $reference, array $records): Delivery;

    /**
     * The answers waiting at RME, already read. A way that answers at once (the
     * RME-API, in its Delivery) has none waiting.
     *
     * @return array<int, Report>
     */
    public function collect(): array;

    /** Tells RME an answer is safely stored here, so it is not offered again. */
    public function acknowledge(Report $report): void;

    /** Whether RME can be reached with the stored certificate; what it said, in a sentence. */
    public function check(): string;
}
