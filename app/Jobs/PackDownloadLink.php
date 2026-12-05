<?php

namespace App\Jobs;

use App\Models\DownloadLink;
use App\Models\Release;
use App\Services\Releases\SubvertPackage;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Http\File;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Packs one release of a download link and keeps the ZIP in the link's
 * folder. The releases of a link are packed one after the other, as a
 * chain, so a whole catalog never fills the server's disk at once.
 * A release that cannot be packed is recorded with the reasons, and
 * the chain goes on with the next one.
 */
class PackDownloadLink implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    public int $timeout;

    public function __construct(public int $linkId, public int $releaseId)
    {
        // Packing copies up to 2 GB twice; it gets as long as an audio conversion, the longest job the workers allow for.
        $this->timeout = (int) config('royalties.audio.timeout') + 60;
    }

    /**
     * Queue the packing of every release of a link.
     */
    public static function all(DownloadLink $link): void
    {
        if ($link->release_ids !== []) {
            Bus::chain(array_map(fn (int $releaseId): self => new self($link->id, $releaseId), $link->release_ids))->dispatch();
        }
    }

    public function handle(SubvertPackage $package): void
    {
        $link = $this->link();
        $release = $link === null ? null : Release::query()->withoutGlobalScope('label')->where('label_id', $link->label_id)
            ->with(['artist', 'artists', 'label', 'files', 'tracks.artist', 'tracks.artists'])->find($this->releaseId);

        if ($link === null) {
            return;
        }

        if ($release === null) {
            $this->record($link, leftOut: ['The release was deleted.']);

            return;
        }

        try {
            $problems = $package->problems($release);

            if ($problems !== []) {
                $this->record($link, leftOut: $problems);

                return;
            }

            $zip = $package->build($release);

            try {
                $bytes = (int) filesize($zip);
                Storage::disk($link->disk)->putFileAs($link->directory(), new File($zip), basename($link->zipPath($release->id)));
            } finally {
                @unlink($zip);
            }
        } catch (Throwable $exception) {
            report($exception);
            $this->record($link, leftOut: ['The ZIP could not be made: '.$exception->getMessage()]);

            return;
        }

        // Stopped while this release was packed: its ZIP goes as well.
        if ($this->link() === null) {
            Storage::disk($link->disk)->delete($link->zipPath($release->id));

            return;
        }

        $this->record($link, bytes: $bytes);
    }

    /**
     * A release whose packing stopped for good, because the worker ran
     * out of time or went away, is recorded as left out, and the next
     * one is packed: a chain sends its next job only after one that went
     * through, so without this the rest of the catalog would wait for ever.
     */
    public function failed(?Throwable $exception): void
    {
        $link = $this->link();

        if ($link !== null) {
            $this->record($link, leftOut: ['The ZIP could not be made: '.($exception?->getMessage() ?? 'packing stopped unexpectedly.')]);
        }

        $this->dispatchNextJobInChain();
    }

    /**
     * @param  list<string>  $leftOut
     */
    private function record(DownloadLink $link, ?int $bytes = null, array $leftOut = []): void
    {
        $bytes === null
            ? $link->update(['left_out' => array_replace($link->left_out ?? [], [$this->releaseId => $leftOut])])
            : $link->update(['packed' => array_replace($link->packed ?? [], [$this->releaseId => $bytes])]);
    }

    /**
     * Workers have no label signed in; the link is looked up across labels.
     */
    private function link(): ?DownloadLink
    {
        return DownloadLink::query()->withoutGlobalScope('label')->find($this->linkId);
    }
}
