<?php

namespace Tests\Concerns;

use Illuminate\Support\Facades\View;

/**
 * What is on the paper of a PDF, for tests that read it: dompdf's own output
 * is compressed, so the data the view was handed is caught while the PDF is
 * made, and the view is drawn again from it.
 */
trait ReadsPdfHtml
{
    /** @param  callable(): mixed  $make  Makes the PDF the way the app does. */
    protected function htmlOfPdf(string $view, callable $make): string
    {
        $data = [];
        View::composer($view, function ($rendered) use (&$data) {
            $data = $rendered->getData();
        });

        $make();

        return view($view, $data)->render();
    }

    /** The words of that HTML, as a reader sees them. */
    protected function textOf(string $html): string
    {
        return trim(preg_replace('/\s+/', ' ', strip_tags($html)));
    }
}
