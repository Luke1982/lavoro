<?php

namespace App\Domain\Signals\Rme;

use App\Models\Rme\RmeSubmission;

/**
 * A keuring left the queue before it went: someone decided RME need not hear about
 * it, or the keuring was opened again or no longer ends in an outcome RME records.
 * Raised before the submission is removed.
 */
class RmeSubmissionDropped extends RmeSubmissionSignal
{
    public function __construct(RmeSubmission $submission, public ?string $why = null)
    {
        parent::__construct($submission);
    }

    public static function key(): string
    {
        return 'rme.submission_dropped';
    }

    public static function label(): string
    {
        return 'Gaat niet naar RME';
    }

    protected function happened(): string
    {
        return 'gaat niet naar RME' . ($this->why ? ': ' . $this->why : '');
    }

    protected function to(): ?string
    {
        return null;
    }
}
