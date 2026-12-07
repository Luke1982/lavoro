<?php

namespace App\Domain\Rme\Api;

/** What the RME-API said about one keuring: taken in, or refused with its reasons. */
final class ApiAnswer
{
    public function __construct(
        public readonly bool $accepted,
        public readonly ?string $message,
        public readonly array $body,
    ) {}
}
