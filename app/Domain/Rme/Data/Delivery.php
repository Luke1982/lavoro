<?php

namespace App\Domain\Rme\Data;

use Throwable;

/**
 * What became of one batch handed to a gateway.
 *
 * $contents is what went, as it went (a WEBREB file, the API messages), with its
 * name. $delivered is false for a file only made, for someone to send by hand.
 * $sent counts the records that went, from the first: a way that sends one at a
 * time can stop halfway, and what went before it stopped is kept. $answer is RME's
 * answer when it came at once (the RME-API); WEBREB answers the next working day.
 * $interruption is why the rest did not go, thrown once what went is stored.
 */
final class Delivery
{
    public function __construct(
        public readonly string $filename,
        public readonly string $reference,
        public readonly string $contents,
        public readonly int $sent,
        public readonly bool $delivered = true,
        public readonly ?Report $answer = null,
        public readonly ?Throwable $interruption = null,
    ) {}
}
