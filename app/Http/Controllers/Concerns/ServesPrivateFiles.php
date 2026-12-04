<?php

namespace App\Http\Controllers\Concerns;

use App\Support\WorkingCopy;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sends a file from a private disk or bucket to the signed-in user.
 */
trait ServesPrivateFiles
{
    /**
     * A stored file, sent so that it is not kept by any cache and cannot
     * act as a page. Range requests are answered, so audio can be seeked.
     * A file in a bucket is not passed through this server: the browser is
     * sent to a link to it that only works for a few minutes.
     */
    private function privateFile(string $disk, string $path, string $contentType, string $disposition): Response
    {
        if (! WorkingCopy::isLocal($disk)) {
            return $this->bucketFile($disk, $path, $contentType, $disposition);
        }

        $response = response()->file(Storage::disk($disk)->path($path), [
            'Content-Type' => $contentType,
            'Content-Disposition' => $disposition,
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
        ]);

        // Private files must not end up in shared caches.
        $response->setPrivate();
        $response->headers->addCacheControlDirective('no-store');

        return $response;
    }

    /**
     * A resized image, named after the file it was made of. Its file name
     * changes with its content, so the browser of the signed-in user may
     * keep it for a day and then ask whether it changed; shared caches
     * never may.
     */
    private function variant(Request $request, string $disk, string $originalName, string $path): Response
    {
        $disposition = $this->disposition(true, pathinfo($originalName, PATHINFO_FILENAME).'.jpg');

        if (! WorkingCopy::isLocal($disk)) {
            return $this->bucketFile($disk, $path, 'image/jpeg', $disposition);
        }

        $response = response()->file(Storage::disk($disk)->path($path), [
            'Content-Type' => 'image/jpeg',
            'Content-Disposition' => $disposition,
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
        ]);

        $response->setEtag(pathinfo($path, PATHINFO_FILENAME));
        $response->setPrivate();
        $response->setMaxAge(86400);
        $response->isNotModified($request);

        return $response;
    }

    /**
     * Send the browser to the file in its bucket. The link is signed, says
     * how the file is to be served and stops working after ten minutes:
     * long enough to start a download or a song.
     */
    private function bucketFile(string $disk, string $path, string $contentType, string $disposition): RedirectResponse
    {
        $response = redirect()->away(Storage::disk($disk)->temporaryUrl($path, now()->addMinutes(10), [
            'ResponseContentType' => $contentType,
            'ResponseContentDisposition' => $disposition,
            'ResponseCacheControl' => 'private, no-store',
        ]));

        // The link itself must not be remembered either.
        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
    }

    private function disposition(bool $inline, string $name): string
    {
        return HeaderUtils::makeDisposition(
            $inline ? HeaderUtils::DISPOSITION_INLINE : HeaderUtils::DISPOSITION_ATTACHMENT,
            $name,
            preg_replace('/[^\x20-\x7E]|[%\/\\\\]/', '_', $name) ?? 'file',
        );
    }
}
