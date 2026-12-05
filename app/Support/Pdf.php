<?php

namespace App\Support;

use Dompdf\Dompdf;
use Dompdf\Options;

/**
 * A document made into a PDF on the server, from HTML the application
 * wrote itself: an agreement, a report.
 */
final class Pdf
{
    /**
     * @param  string  $footer  Printed at the foot of every page; {PAGE_NUM} and {PAGE_COUNT} are filled in.
     */
    public static function render(string $html, string $footer, string $font = 'DejaVu Sans'): string
    {
        $options = new Options;
        // Nothing is fetched and nothing outside the text is read; what the library caches goes where the application may write.
        $options->setIsRemoteEnabled(false);
        $options->setIsPhpEnabled(false);
        $options->setFontCache(storage_path('framework/cache'));
        $options->setTempDir(storage_path('framework/cache'));

        $pdf = new Dompdf($options);
        $pdf->setPaper('A4');
        $pdf->loadHtml($html, 'UTF-8');
        $pdf->render();
        $pdf->getCanvas()->page_text(62, 800, $footer, $pdf->getFontMetrics()->getFont($font), 7.5, [0.4, 0.4, 0.4]);

        return (string) $pdf->output();
    }
}
