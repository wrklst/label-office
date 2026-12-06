<?php

namespace App\Services\Releases;

use App\Enums\AudioPreviewStatus;
use App\Jobs\GenerateAudioPreview;
use App\Models\ReleaseFile;
use App\Support\WorkingCopy;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * The MP3 copies audio is played from. The uploaded master stays as it
 * is; ffmpeg makes a copy for listening, kept on the same private disk
 * in a "previews" folder next to the master. A file that already is an
 * MP3 is played as it is and gets no copy.
 *
 * A listening link plays a second copy where the visitor's browser can:
 * WebM with Opus, made on demand and kept beside the MP3. It is a
 * format to listen to, not the MP3 a music library or a DJ's player takes,
 * and it carries no title or artist.
 */
class AudioPreviews
{
    /** What the copy for listening links is encoded at, in kbit/s: Opus is past telling apart from the master well below it. */
    private const int STREAM_BITRATE = 160;

    /**
     * Mark the file as waiting for its playback copy and start the
     * conversion: on the queue by default, or right after the response
     * where no worker runs. An MP3 can be played straight away.
     */
    public function queue(ReleaseFile $file, bool $force = false): void
    {
        if (! $file->isAudio()) {
            return;
        }

        $file->update([
            'preview_status' => $this->isOwnPreview($file) ? AudioPreviewStatus::Ready : AudioPreviewStatus::Pending,
            'preview_error' => null,
        ]);

        if (config('royalties.audio.queue')) {
            GenerateAudioPreview::dispatch($file->id, $force);

            return;
        }

        // No worker needed: converted in this process once the response has been sent.
        GenerateAudioPreview::dispatchAfterResponse($file->id, $force);
    }

    /**
     * Make the playback copy now, unless a usable one exists and $force
     * is not set. Returns whether the file can be played as MP3
     * afterwards; when not, the reason is recorded on the file.
     */
    public function generate(ReleaseFile $file, bool $force = false): bool
    {
        if (! $file->isAudio()) {
            $this->discard($file);

            return false;
        }

        $disk = Storage::disk($file->disk);

        if (! $disk->exists($file->path)) {
            return $this->fail($file, 'The stored file is missing.');
        }

        $copy = WorkingCopy::of($file->disk, $file->path);
        $source = $copy->path;

        if ($this->isOwnPreview($file)) {
            $this->forget($file, except: [$this->target($file, 'webm')]);
            $file->update([
                'preview_path' => null,
                'preview_status' => AudioPreviewStatus::Ready,
                'preview_error' => null,
                'duration' => $file->duration ?? $this->probeDuration($source),
            ]);
            $this->fillTrackDuration($file);

            return true;
        }

        if (! $force && $this->path($file) !== null) {
            return true;
        }

        $target = $this->target($file, 'mp3');
        $disk->makeDirectory($this->directory($file));

        // Written under a temporary name first, so a half-written copy is never played.
        $temporary = WorkingCopy::scratch($file->disk, $target);

        try {
            $result = Process::timeout((int) config('royalties.audio.timeout'))->run($this->command($file, $source, $temporary));
        } catch (Throwable $exception) {
            @unlink($temporary);

            return $this->fail($file, 'ffmpeg could not be run: '.$exception->getMessage());
        }

        if ($result->failed() || ! is_file($temporary) || filesize($temporary) === 0 || ! WorkingCopy::publish($file->disk, $target, $temporary)) {
            @unlink($temporary);

            return $this->fail($file, $this->lastLines($result->errorOutput()) ?: 'ffmpeg wrote no file.');
        }

        // Deleted while ffmpeg ran: nothing is left to own the copy.
        if (ReleaseFile::query()->withoutGlobalScopes()->whereKey($file->id)->doesntExist()) {
            $disk->delete($target);

            return false;
        }

        $this->forget($file, except: [$target, $this->target($file, 'webm')]);
        $file->update([
            'preview_path' => $target,
            'preview_status' => AudioPreviewStatus::Ready,
            'preview_error' => null,
            'duration' => $this->parseDuration($result->errorOutput()) ?? $file->duration,
        ]);
        $this->fillTrackDuration($file);

        return true;
    }

    /**
     * The path on the file's disk of its finished playback copy, or null
     * when there is none (not made yet, failed, or the file is an MP3
     * that is played as it is).
     */
    public function path(ReleaseFile $file): ?string
    {
        if ($file->preview_status !== AudioPreviewStatus::Ready || $file->preview_path === null) {
            return null;
        }

        return Storage::disk($file->disk)->exists($file->preview_path) ? $file->preview_path : null;
    }

    /**
     * The path of the WebM copy a listening link plays, or null when
     * none has been made of the file as it is now. The file says so
     * itself, so a page asks the disk nothing to list its tracks: a copy
     * is named after the content it was made of, and one recorded for an
     * upload that was replaced since is none.
     */
    public function streamPath(ReleaseFile $file): ?string
    {
        return $file->stream_path === $this->target($file, 'webm') ? $file->stream_path : null;
    }

    /**
     * Start making the WebM copy unless there is one: on the queue, or
     * after the response where no worker runs. A file is tried once a
     * day at most, so an ffmpeg that cannot write Opus is not run again
     * for every visitor; until there is a copy the MP3 is played.
     */
    public function queueStream(ReleaseFile $file): void
    {
        if (! $file->isAudio() || $this->streamPath($file) !== null || ! Cache::add('stream-copy:'.basename($this->target($file, 'webm')), true, now()->addDay())) {
            return;
        }

        if (config('royalties.audio.queue')) {
            GenerateAudioPreview::dispatch($file->id, stream: true);

            return;
        }

        GenerateAudioPreview::dispatchAfterResponse($file->id, stream: true);
    }

    /**
     * Make the WebM copy now, from the upload itself. Returns whether
     * there is one afterwards. Nothing is recorded on the file when it
     * fails: the MP3 is played instead, and the log says why.
     */
    public function generateStream(ReleaseFile $file): bool
    {
        $disk = Storage::disk($file->disk);

        if (! $file->isAudio() || ! $disk->exists($file->path)) {
            return false;
        }

        if ($this->streamPath($file) !== null) {
            return true;
        }

        $target = $this->target($file, 'webm');
        $disk->makeDirectory($this->directory($file));
        $temporary = WorkingCopy::scratch($file->disk, $target);

        try {
            $copy = WorkingCopy::of($file->disk, $file->path);
            $result = Process::timeout((int) config('royalties.audio.timeout'))->run($this->streamCommand($copy->path, $temporary));
            $made = $result->successful() && is_file($temporary) && filesize($temporary) > 0 && WorkingCopy::publish($file->disk, $target, $temporary);
            $reason = $made ? '' : ($this->lastLines($result->errorOutput()) ?: 'ffmpeg wrote no file.');
        } catch (Throwable $exception) {
            $made = false;
            $reason = 'ffmpeg could not be run: '.$exception->getMessage();
        }

        if (! $made) {
            @unlink($temporary);
            Log::warning("No WebM copy of audio file {$file->id} for listening links, its MP3 is played instead: {$reason}");

            return false;
        }

        // Deleted while ffmpeg ran: nothing is left to own the copy.
        if (ReleaseFile::query()->withoutGlobalScopes()->whereKey($file->id)->doesntExist()) {
            $disk->delete($target);

            return false;
        }

        $file->update(['stream_path' => $target]);

        return true;
    }

    /**
     * Whether the file is an MP3 already and needs no copy. Its content
     * decides, not its name: a renamed master still has to be converted.
     */
    public function isOwnPreview(ReleaseFile $file): bool
    {
        return $file->mime_type === 'audio/mpeg';
    }

    /**
     * Remove the playback copy and what is recorded about it, for a file
     * that is no longer audio.
     */
    public function discard(ReleaseFile $file): void
    {
        $this->forget($file);
        $file->update(['preview_path' => null, 'preview_status' => null, 'preview_error' => null, 'stream_path' => null]);
    }

    /**
     * Delete the stored copies of a file from disk, but for those named.
     *
     * @param  list<string>  $except
     */
    public function forget(ReleaseFile $file, array $except = []): void
    {
        $disk = Storage::disk($file->disk);
        $directory = $this->directory($file);

        if (! $disk->exists($directory)) {
            return;
        }

        $disk->delete(array_values(array_filter(
            $disk->files($directory),
            fn (string $path): bool => ! in_array($path, $except, true) && str_starts_with(basename($path), $file->id.'-'),
        )));
    }

    /**
     * The ffmpeg call, as separate arguments: nothing in it passes
     * through a shell, so file names and titles cannot be read as
     * commands. Only the first audio stream is kept (no cover picture or
     * video), the tags of the master are dropped and title, artist and
     * album are written from the track and its release.
     *
     * @return list<string>
     */
    public function command(ReleaseFile $file, string $source, string $target): array
    {
        $command = [
            (string) config('royalties.audio.ffmpeg'), '-hide_banner', '-nostdin', '-y',
            // The file may be a playlist dressed up as audio: it reads nothing but local files.
            '-protocol_whitelist', 'file,crypto',
            '-i', $source,
            '-map', '0:a:0', '-vn', '-sn', '-dn', '-map_metadata', '-1', '-map_chapters', '-1',
            '-c:a', 'libmp3lame', '-b:a', ((int) config('royalties.audio.bitrate')).'k',
            '-ar', (string) (int) config('royalties.audio.sample_rate'), '-ac', '2',
            '-id3v2_version', '3',
        ];

        foreach ($this->tags($file) as $tag => $value) {
            array_push($command, '-metadata', "{$tag}={$value}");
        }

        return [...$command, '-f', 'mp3', $target];
    }

    /**
     * The ffmpeg call for the WebM copy: the first audio stream alone as
     * Opus, with nothing of what the upload says about itself and no
     * tags written, so the copy does not say which track it is.
     *
     * @return list<string>
     */
    public function streamCommand(string $source, string $target): array
    {
        return [
            (string) config('royalties.audio.ffmpeg'), '-hide_banner', '-nostdin', '-y',
            '-protocol_whitelist', 'file,crypto',
            '-i', $source,
            '-map', '0:a:0', '-vn', '-sn', '-dn', '-map_metadata', '-1', '-map_chapters', '-1',
            '-c:a', 'libopus', '-b:a', self::STREAM_BITRATE.'k', '-ac', '2',
            '-f', 'webm', $target,
        ];
    }

    /**
     * @return array<string, string>
     */
    private function tags(ReleaseFile $file): array
    {
        $track = $file->track;

        if ($track === null) {
            return [];
        }

        $release = $file->release;

        return array_filter([
            'title' => $track->name.($track->version ? " ({$track->version})" : ''),
            'artist' => ArtistCredits::display($track) ?? ArtistCredits::display($release) ?? '',
            'album' => $release->name.($release->version ? " ({$release->version})" : ''),
        ], fn (string $value): bool => $value !== '');
    }

    /**
     * Where a copy of the file is kept: named after the file and its
     * content, so a replaced upload never plays the copy of the one before.
     */
    private function target(ReleaseFile $file, string $extension): string
    {
        return $this->directory($file).'/'.$file->id.'-'.substr($file->checksum ?? hash('sha256', $file->path), 0, 16).'.'.$extension;
    }

    private function directory(ReleaseFile $file): string
    {
        return trim(dirname($file->path), './').'/previews';
    }

    /**
     * Ask ffmpeg how long a file plays, in seconds. Null when it cannot say.
     */
    private function probeDuration(string $source): ?int
    {
        try {
            // Without an output ffmpeg describes the input and stops.
            $result = Process::timeout(60)->run([(string) config('royalties.audio.ffmpeg'), '-hide_banner', '-nostdin', '-i', $source]);
        } catch (Throwable) {
            return null;
        }

        return $this->parseDuration($result->errorOutput());
    }

    /**
     * Read "Duration: 00:03:25.12" from what ffmpeg reports about its input.
     */
    private function parseDuration(string $output): ?int
    {
        if (preg_match('/Duration:\s*(\d+):(\d{2}):(\d{2}(?:\.\d+)?)/', $output, $match) !== 1) {
            return null;
        }

        $seconds = (int) round((int) $match[1] * 3600 + (int) $match[2] * 60 + (float) $match[3]);

        return $seconds > 0 ? $seconds : null;
    }

    /**
     * A track without a length gets the one of its audio.
     */
    private function fillTrackDuration(ReleaseFile $file): void
    {
        $track = $file->track;

        if ($file->duration !== null && $track !== null && ($track->duration === null || $track->duration === 0)) {
            $track->update(['duration' => $file->duration]);
        }
    }

    private function fail(ReleaseFile $file, string $reason): bool
    {
        $file->update(['preview_status' => AudioPreviewStatus::Failed, 'preview_error' => Str::limit($reason, 1000)]);

        return false;
    }

    /**
     * ffmpeg says what went wrong at the end of what it prints.
     */
    private function lastLines(string $output): string
    {
        $lines = array_values(array_filter(array_map(trim(...), explode("\n", $output)), fn (string $line): bool => $line !== ''));

        return implode("\n", array_slice($lines, -3));
    }
}
