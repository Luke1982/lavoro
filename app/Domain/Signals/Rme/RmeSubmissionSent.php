<?php

namespace App\Domain\Signals\Rme;

use App\Models\Rme\RmeSubmission;

/**
 * A keuring went to RME: through the way the customer chose, or in a file someone
 * sent in WEBREB by hand.
 */
class RmeSubmissionSent extends RmeSubmissionSignal
{
    public function __construct(RmeSubmission $submission, public string $route)
    {
        parent::__construct($submission);
    }

    public static function key(): string
    {
        return 'rme.submission_sent';
    }

    public static function label(): string
    {
        return 'Verstuurd naar RME';
    }

    protected function happened(): string
    {
        return 'verstuurd naar RME ' . $this->route;
    }
}
