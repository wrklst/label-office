<?php

namespace App\Support;

use App\Models\Label;
use App\Services\Releases\ReleaseImageVariants;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Support\Facades\Storage;
use Throwable;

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

    /**
     * The label's logo as an image a PDF can hold, written into the page
     * itself, or null when the label has none or it cannot be read. With
     * GD it is made a PNG of at most 600 pixels, so a large logo or a
     * WebP one prints too; without GD a PNG or JPEG goes in as it is.
     */
    public static function logo(Label $label): ?string
    {
        if ($label->logo_path === null) {
            return null;
        }

        [$disk, $path] = explode(':', $label->logo_path, 2);

        try {
            $bytes = (string) Storage::disk($disk)->get($path);
        } catch (Throwable) {
            return null;
        }

        $size = @getimagesizefromstring($bytes);

        if ($size === false || $size[0] < 1 || $size[1] < 1 || $size[0] * $size[1] > ReleaseImageVariants::MAX_PIXELS) {
            return null;
        }

        $image = extension_loaded('gd') ? @imagecreatefromstring($bytes) : false;

        if ($image === false) {
            return in_array($size['mime'], ['image/png', 'image/jpeg'], true) ? "data:{$size['mime']};base64,".base64_encode($bytes) : null;
        }

        $small = $size[0] > 600 ? imagescale($image, 600) : $image;

        if ($small === false) {
            return null;
        }

        imagesavealpha($small, true);
        ob_start();
        imagepng($small);

        return 'data:image/png;base64,'.base64_encode((string) ob_get_clean());
    }
}
