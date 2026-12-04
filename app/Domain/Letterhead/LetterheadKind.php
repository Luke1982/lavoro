<?php

namespace App\Domain\Letterhead;

use App\Domain\Letterhead\Documents\LetterheadDocument;
use App\Domain\Letterhead\Documents\QuoteSheet;
use App\Domain\Letterhead\Documents\ServiceJobSheet;
use App\Domain\Letterhead\Documents\ServiceOrderSheet;
use Illuminate\Support\Arr;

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
    case quote = 'quote';

    /** CSS pixels in a millimetre, as dompdf counts them. */
    private const PIXELS_PER_MM = 96 / 25.4;

    public function label(): string
    {
        return match ($this) {
            self::email => 'E-mails',
            self::serviceorder => 'Werkbon',
            self::servicejob => 'Keuring',
            self::quote => 'Offerte',
        };
    }

    /** The setting it is stored under. The mail's keeps the name it was first given. */
    public function setting(): string
    {
        return match ($this) {
            self::email => 'email_layout',
            self::serviceorder => 'serviceorder_pdf_layout',
            self::servicejob => 'servicejob_pdf_layout',
            self::quote => 'quote_pdf_layout',
        };
    }

    public function isPdf(): bool
    {
        return $this !== self::email;
    }

    /**
     * The parts of its letterhead, with what they are called. Only paper has a
     * closing: below a mail's text already comes its footer.
     *
     * @return array<string, string>
     */
    public function sections(): array
    {
        return $this->isPdf() ? Letterhead::SECTIONS : Arr::except(Letterhead::SECTIONS, 'closing');
    }

    /**
     * The page each PDF had before its letterhead could be designed, kept so
     * that no page breaks elsewhere: the margins in millimetres (top, right,
     * bottom, left), and how far below the content the footer starts.
     *
     * @return array{margins: array{0: int, 1: int, 2: int, 3: int}, footer: int}|null
     */
    public function page(): ?array
    {
        return match ($this) {
            self::email => null,
            self::serviceorder => ['margins' => [16, 18, 26, 18], 'footer' => 22],
            self::servicejob => ['margins' => [12, 14, 12, 14], 'footer' => 4],
            self::quote => ['margins' => [16, 18, 24, 18], 'footer' => 16],
        };
    }

    /** How wide the content is, in CSS pixels: a mail's 600, or A4 between the page's margins. */
    public function width(): int
    {
        $page = $this->page();

        return $page ? (int) round((210 - $page['margins'][1] - $page['margins'][3]) * self::PIXELS_PER_MM) : 600;
    }

    /** @return class-string<LetterheadDocument>|null the document that fills in its own placeholders */
    public function document(): ?string
    {
        return match ($this) {
            self::email => null,
            self::serviceorder => ServiceOrderSheet::class,
            self::servicejob => ServiceJobSheet::class,
            self::quote => QuoteSheet::class,
        };
    }

    public static function fromSetting(?string $key): ?self
    {
        return collect(self::cases())->first(fn (self $kind) => $kind->setting() === $key);
    }
}
