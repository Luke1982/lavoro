<?php

namespace App\Support;

use App\Models\Tool;
use Barryvdh\DomPDF\Facade\Pdf;
use Barryvdh\DomPDF\PDF as DompdfPdf;

/**
 * The sticker for a tool: its QR code with its name and code underneath, on a
 * page the size of the sticker, 50 by 60 mm. Drawn as lines and letters, not
 * as a picture, so it stays sharp at any size a label printer scales it to.
 */
final class ToolLabel
{
    private const WIDTH_MM = 50;

    private const HEIGHT_MM = 60;

    private const QR_MM = 40;

    private const POINTS_PER_MM = 72 / 25.4;

    public static function pdf(Tool $tool): DompdfPdf
    {
        $pdf = Pdf::loadView('pdf.tool-label', [
            'tool' => $tool,
            'svg' => QrCode::svg($tool->labelUrl()),
            'width_mm' => self::WIDTH_MM,
            'qr_mm' => self::QR_MM,
        ])->setPaper([0, 0, self::WIDTH_MM * self::POINTS_PER_MM, self::HEIGHT_MM * self::POINTS_PER_MM]);

        $pdf->getDomPDF()->getOptions()->set(['defaultFont' => 'Helvetica', 'isFontSubsettingEnabled' => true]);

        return $pdf;
    }
}
