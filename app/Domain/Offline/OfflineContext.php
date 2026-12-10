<?php

namespace App\Domain\Offline;

use App\Support\ForgetsTenantState;
use Carbon\CarbonImmutable;
use DateTimeImmutable;

/**
 * Marks the stretch of a request that carries out a save a phone made without
 * internet, and when it was really made.
 *
 * BaseSignal reads this when it is raised: the activity trail then says the
 * mechanic did it at 10:02 without internet, not that it happened at 14:30 when
 * the phone found a connection again.
 */
class OfflineContext implements ForgetsTenantState
{
    public const VIA = 'offline';

    private ?DateTimeImmutable $performed_at = null;

    public function isActive(): bool
    {
        return $this->performed_at !== null;
    }

    public function performedAt(): ?DateTimeImmutable
    {
        return $this->performed_at;
    }

    /**
     * "Now" for whatever a save stamps with the time it happens, such as the
     * start of work: the moment the mechanic pressed the button.
     */
    public function now(): CarbonImmutable
    {
        return $this->performed_at ? CarbonImmutable::instance($this->performed_at) : CarbonImmutable::now();
    }

    /**
     * @template TReturn
     *
     * @param  callable(): TReturn  $work
     * @return TReturn
     */
    public function run(DateTimeImmutable $performed_at, callable $work): mixed
    {
        $previous = $this->performed_at;
        $this->performed_at = $performed_at;

        try {
            return $work();
        } finally {
            $this->performed_at = $previous;
        }
    }

    public function forgetTenantState(): void
    {
        $this->performed_at = null;
    }
}
