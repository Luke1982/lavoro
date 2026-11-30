<?php

namespace App\Domain\Letterhead\Documents;

use App\Domain\Letterhead\LetterheadKind;

/**
 * A document printed on a letterhead of its own, and what it tells the
 * letterhead: the placeholders a beheerder can put in its header and footer,
 * and their values for this one document.
 */
interface LetterheadDocument
{
    public static function kind(): LetterheadKind;

    /** @return array<string, string> every placeholder by name, with the label a person picks it by */
    public static function placeholders(): array;

    /** The most recent one there is, to design and preview the letterhead with. */
    public static function sample(): ?self;

    /** @return array<string, ?string> */
    public function values(): array;
}
