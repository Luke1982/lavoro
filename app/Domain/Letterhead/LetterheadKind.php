<?php

namespace App\Domain\Letterhead;

use App\Domain\Letterhead\Documents\LetterheadDocument;
use App\Domain\Letterhead\Documents\ServiceJobSheet;
use App\Domain\Letterhead\Documents\ServiceOrderSheet;

/**
 * What a letterhead is for: every mail, or one kind of PDF. Each is designed
 * apart, because a mail and a sheet of A4 differ in width and each document
 * has its own things to say, but all are laid out, stored and drawn the same
 * way.
 */
enum LetterheadKind: string
{
    case email = 'email';
    case serviceorder = 'serviceorder';
    case servicejob = 'servicejob';

    public function label(): string
    {
        return match ($this) {
            self::email => 'E-mails',
            self::serviceorder => 'Werkbon',
            self::servicejob => 'Keuring',
        };
    }

    /** The setting it is stored under. The mail's keeps the name it was first given. */
    public function setting(): string
    {
        return match ($this) {
            self::email => 'email_layout',
            self::serviceorder => 'serviceorder_pdf_layout',
            self::servicejob => 'servicejob_pdf_layout',
        };
    }

    public function isPdf(): bool
    {
        return $this !== self::email;
    }

    /** How wide the content is, in CSS pixels: a mail's 600, or A4 between its margins. */
    public function width(): int
    {
        return $this->isPdf() ? 658 : 600;
    }

    /** @return class-string<LetterheadDocument>|null the document that fills in its own placeholders */
    public function document(): ?string
    {
        return match ($this) {
            self::email => null,
            self::serviceorder => ServiceOrderSheet::class,
            self::servicejob => ServiceJobSheet::class,
        };
    }

    public static function fromSetting(?string $key): ?self
    {
        return collect(self::cases())->first(fn (self $kind) => $kind->setting() === $key);
    }
}
