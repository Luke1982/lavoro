<?php

namespace App\Exceptions;

use App\Domain\Planning\Collision;
use Illuminate\Http\JsonResponse;
use RuntimeException;

/**
 * An appointment would land on another, and whoever placed it has not said yet
 * that it may. Answered as a 409 with the Collision, so the screen can name
 * what is in the way, offer the free time beside it, and ask.
 */
class AppointmentCollides extends RuntimeException
{
    public function __construct(public readonly Collision $collision)
    {
        parent::__construct('Dit botst met ' . implode('; ', $collision->appointments));
    }

    /** Nothing to log: it is a question put to a person, not a fault. */
    public function report(): void {}

    public function render(): JsonResponse
    {
        return response()->json(['message' => $this->getMessage(), 'collision' => $this->collision], 409);
    }
}
