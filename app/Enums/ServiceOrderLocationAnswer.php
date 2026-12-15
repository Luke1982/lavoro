<?php

namespace App\Enums;

/**
 * What the planner answered when an appointment and its werkbon came to stand on
 * different places: when a location was picked for an appointment that has a
 * werkbon, when a werkbon was put on an appointment that has a location, and
 * when a werkbon was taken off one.
 *
 * Not answering is an answer too: the appointment keeps its own place and the
 * werkbon keeps its own, which is why there is no case for it.
 */
enum ServiceOrderLocationAnswer: string
{
    /** The werkbon the appointment is on gets the appointment's location. */
    case Apply = 'apply';

    /** The appointment keeps the location of the werkbon it was taken off. */
    case Adopt = 'adopt';

    /** The werkbon the appointment was taken off gives up the location they shared. */
    case Clear = 'clear';

    /** Whether the answer changes the werkbon, and so takes the right to change werkbonnen. */
    public function changesTheServiceOrder(): bool
    {
        return $this !== self::Adopt;
    }

    /** Whether the answer is about a werkbon being taken off the appointment. */
    public function followsUnlinking(): bool
    {
        return $this !== self::Apply;
    }
}
