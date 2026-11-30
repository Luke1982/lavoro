<?php

namespace App\Support;

use App\Domain\Letterhead\Documents\LetterheadDocument;
use App\Domain\Letterhead\LetterheadKind;
use Barryvdh\DomPDF\Facade\Pdf;
use Barryvdh\DomPDF\PDF as DompdfPdf;

/**
 * A document on A4 as every PDF to a customer is made: the view, the paper,
 * the font, and the letterhead it is printed on (the view extends
 * pdf.layouts.letterhead), told what the document fills in about itself. Only
 * the letters used are embedded, so it stays light enough to mail.
 */
final class PdfDocument
{
    /** @param  array<string, mixed>  $data */
    public static function make(string $view, array $data, LetterheadDocument $document): DompdfPdf
    {
        return self::onLetterhead($view, [...$data, 'letterhead_values' => $document->values()], $document::kind());
    }

    /**
     * The same, with the values given rather than taken from a document: the
     * preview of a letterhead, made before there is anything to print.
     *
     * @param  array<string, mixed>  $data
     */
    public static function onLetterhead(string $view, array $data, LetterheadKind $kind): DompdfPdf
    {
        $pdf = Pdf::loadView($view, ['letterhead_kind' => $kind, ...$data])->setPaper('a4');
        $pdf->getDomPDF()->getOptions()->set(['defaultFont' => 'Helvetica', 'isFontSubsettingEnabled' => true]);

        return $pdf;
    }
}
