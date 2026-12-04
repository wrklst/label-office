<?php

namespace App\Services\Releases;

use App\Enums\ReleaseFileKind;
use App\Models\Release;
use App\Models\ReleaseFile;
use App\Models\Track;
use App\Support\WorkingCopy;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use ZipArchive;

/**
 * One release as the ZIP file Subvert's uploader accepts: the cover and
 * one audio file per track, flat, named so they sort in track order.
 *
 * Subvert reads the track order from the file names, takes a file named
 * "cover" as the cover art and uses the name of the ZIP as the release
 * title. Bonus files, pricing, credits and rights are entered on its
 * form and are not part of the ZIP.
 *
 * Each audio file goes in as a copy that carries the tags of its track,
 * so a file still says what it is once it has left the ZIP. The
 * metadata as a file (CSV, JSON, DDEX) is a download of its own and
 * part of the full package, not of this ZIP: nobody could tell what
 * the uploader does with a file that is neither cover nor audio.
 *
 * @see https://help.subvert.fm/hc/en-us/articles/57627270385299
 */
class SubvertPackage
{
    /** "ZIPs up to 2 GB are supported"; counted in decimal units to stay on the safe side. */
    public const ?int MAX_BYTES = 2_000_000_000;

    /** "Cover art files must be under 10 MB." */
    public const ?int MAX_COVER_BYTES = 10_000_000;

    /** The store the package is for, and the formats it takes, as named to the user. */
    protected const string STORE = 'Subvert';

    protected const string ACCEPTS = 'MP3, FLAC, WAV or AIFF';

    /** Formats the store accepts, by file extension, with the lossless ones first. */
    protected const array LOSSLESS = ['wav', 'aif', 'aiff', 'flac'];

    protected const array LOSSY = ['mp3'];

    /** Whether the audio goes in with the tags of its track, or as the untouched master. */
    protected const bool TAGS = true;

    /** What a zip entry costs on top of its content: headers and its name, generously. */
    private const int ENTRY_OVERHEAD = 1024;

    /**
     * The name of the download, which becomes the release title on Subvert.
     */
    public function fileName(Release $release): string
    {
        return SafeFileName::from($release->name.($release->version ? " ({$release->version})" : '')).'.zip';
    }

    /**
     * Everything that keeps the release from being uploaded to Subvert,
     * as sentences for the user. Empty when the package can be built.
     *
     * @return list<string>
     */
    public function problems(Release $release): array
    {
        $problems = [];
        $bytes = 0;
        $cover = $this->cover($release);

        if ($cover === null) {
            $problems[] = 'The release has no cover.';
        } elseif (($size = $this->size($cover)) === null) {
            $problems[] = "The cover “{$cover->original_name}” is missing from storage.";
        } elseif (static::MAX_COVER_BYTES !== null && $size >= static::MAX_COVER_BYTES) {
            $problems[] = sprintf('The cover is %s MB; Subvert accepts covers under 10 MB.', number_format($size / 1_000_000, 1));
        } else {
            $bytes += $size + self::ENTRY_OVERHEAD;
        }

        $tracks = $this->tracks($release);

        if ($tracks->isEmpty()) {
            $problems[] = 'The release has no tracks.';
        }

        foreach ($tracks as $track) {
            $label = $this->trackLabel($track);
            $files = $this->audioFiles($release, $track);
            $audio = $this->pick($files);

            if ($files->isEmpty()) {
                $problems[] = "{$label} has no audio file.";
            } elseif ($audio === null) {
                $problems[] = sprintf('%s only has audio %s does not accept (“%s”); it takes %s.', $label, static::STORE, $files->first()->original_name, static::ACCEPTS);
            } elseif (($size = $this->size($audio)) === null) {
                $problems[] = "The audio file “{$audio->original_name}” of {$label} is missing from storage.";
            } else {
                $bytes += $size + self::ENTRY_OVERHEAD;
            }
        }

        if (static::MAX_BYTES !== null && $bytes > static::MAX_BYTES) {
            $problems[] = sprintf('The files add up to %s GB; Subvert accepts ZIP files up to 2 GB.', number_format($bytes / 1_000_000_000, 2));
        }

        return $problems;
    }

    /**
     * The files of the package: name inside the ZIP => stored file.
     *
     * @return array<string, ReleaseFile>
     */
    public function entries(Release $release): array
    {
        $entries = [];
        $cover = $this->cover($release);

        if ($cover !== null) {
            $entries[$this->coverName($release).$this->suffix($cover)] = $cover;
        }

        foreach ($this->audio($release) as $name => $audio) {
            $entries[$name] = $audio['file'];
        }

        return $entries;
    }

    /**
     * The audio of the package: name inside the ZIP => the file sent
     * for a track, the track and the number it is filed under.
     *
     * @return array<string, array{file: ReleaseFile, track: Track, number: int}>
     */
    private function audio(Release $release): array
    {
        $audio = [];
        $tracks = $this->tracks($release);
        $severalDiscs = $tracks->map(fn (Track $track): int => $track->disc_number ?? 1)->unique()->count() > 1;
        $numbers = $this->numbers($tracks);
        $width = max(2, strlen((string) max([0, ...$numbers])));

        foreach ($tracks as $track) {
            $file = $this->pick($this->audioFiles($release, $track));

            if ($file === null) {
                continue;
            }

            $audio[$this->audioName($release, $track, $numbers[$track->id], $width, $severalDiscs).$this->suffix($file)] = ['file' => $file, 'track' => $track, 'number' => $numbers[$track->id]];
        }

        return $audio;
    }

    /**
     * Build the archive and return the path of the temporary zip file,
     * which the caller removes. Files are added by path and stored
     * without compression, so nothing is read into memory.
     */
    public function build(Release $release): string
    {
        $path = tempnam(sys_get_temp_dir(), 'subvert-package');
        $zip = new ZipArchive;

        if ($path === false || $zip->open($path, ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('The package could not be created.');
        }

        // Files from a bucket are downloaded first and have to stay until the archive is closed, as do the tagged copies.
        $copies = [];
        $tagged = [];
        $audio = static::TAGS ? $this->audio($release) : [];

        foreach ($this->entries($release) as $name => $file) {
            $copies[] = $copy = WorkingCopy::of($file->disk, $file->path);
            $track = $audio[$name] ?? null;
            $tagged[] = $withTags = $track === null ? null : AudioTags::copy($copy->path, $this->extension($file), AudioTags::of($release, $track['track'], $track['number']));
            $zip->addFile($withTags ?? $copy->path, $name);
            $zip->setCompressionName($name, ZipArchive::CM_STORE);
        }

        foreach ($this->sheets($release) as $name => $text) {
            $zip->addFromString($name, $text);
        }

        $written = $zip->close();
        array_map(unlink(...), array_filter($tagged));

        if (! $written) {
            @unlink($path);

            throw new RuntimeException('The package could not be written.');
        }

        return $path;
    }

    /**
     * Text files that go into the ZIP next to the cover and the audio: name => content.
     *
     * @return array<string, string>
     */
    protected function sheets(Release $release): array
    {
        return [];
    }

    /**
     * What the cover is called in the ZIP, without its extension.
     */
    protected function coverName(Release $release): string
    {
        return 'cover';
    }

    /**
     * What the audio file of a track is called in the ZIP, without its
     * extension: "01 Title (Version)", with the disc in front when the
     * release has several.
     */
    protected function audioName(Release $release, Track $track, int $number, int $width, bool $severalDiscs): string
    {
        return SafeFileName::from(sprintf(
            '%s%s %s%s',
            $severalDiscs ? ($track->disc_number ?? 1).'-' : '',
            str_pad((string) $number, $width, '0', STR_PAD_LEFT),
            $track->name,
            $track->version ? " ({$track->version})" : '',
        ));
    }

    /**
     * The cover as it is sent: the upload itself, or, when that is too
     * large for the store, a JPEG of at most 3000 pixels made from it.
     */
    protected function cover(Release $release): ?ReleaseFile
    {
        $cover = $release->files->where('kind', ReleaseFileKind::Cover)->sortByDesc('id')->first();

        if ($cover === null || static::MAX_COVER_BYTES === null || ($this->size($cover) ?? 0) < static::MAX_COVER_BYTES) {
            return $cover;
        }

        try {
            $variant = app(ReleaseImageVariants::class)->path($cover, ReleaseImageSize::Large);
        } catch (ImageTooLarge) {
            $variant = null;
        }

        // ponytail: an unsaved copy of the cover that points at the JPEG; nothing ever saves it.
        return $variant === null ? $cover : $cover->replicate()->forceFill([
            'disk' => ReleaseImageVariants::DISK,
            'path' => $variant,
            'original_name' => pathinfo($cover->original_name, PATHINFO_FILENAME).'.jpg',
        ]);
    }

    /**
     * @return Collection<int, Track>
     */
    protected function tracks(Release $release): Collection
    {
        return $release->tracks
            ->sortBy(fn (Track $track): array => [$track->disc_number ?? 1, $track->track_number ?? PHP_INT_MAX, $track->id])
            ->values();
    }

    /**
     * The number each track is filed under, by track id: its own track
     * number when every track has one and none repeats on a disc,
     * otherwise its position on the disc.
     *
     * @param  Collection<int, Track>  $tracks
     * @return array<int, int>
     */
    protected function numbers(Collection $tracks): array
    {
        $own = $tracks->map(fn (Track $track): string => ($track->disc_number ?? 1).'-'.($track->track_number ?? ''));
        $usable = $tracks->every(fn (Track $track): bool => $track->track_number !== null && $track->track_number > 0)
            && $own->unique()->count() === $tracks->count();

        $numbers = [];
        $positions = [];

        foreach ($tracks as $track) {
            $disc = $track->disc_number ?? 1;
            $positions[$disc] = ($positions[$disc] ?? 0) + 1;
            $numbers[$track->id] = $usable ? (int) $track->track_number : $positions[$disc];
        }

        return $numbers;
    }

    /**
     * @return Collection<int, ReleaseFile>
     */
    private function audioFiles(Release $release, Track $track): Collection
    {
        $own = $release->files->filter(fn (ReleaseFile $file): bool => $file->kind === ReleaseFileKind::Audio && $file->track_id === $track->id);

        // Audio belongs to the recording: without any on this release, its master from another release is used,
        // whether that is the same track there or another entry of the same recording (label and ISRC), as the player does.
        $files = $own->isNotEmpty() ? $own : ReleaseFile::query()->where('kind', ReleaseFileKind::Audio)
            ->where(fn ($query) => $query->where('track_id', $track->id)->when($track->isrc !== null, fn ($query) => $query
                ->orWhereIn('track_id', Track::query()->where('label_id', $track->label_id)->where('isrc', $track->isrc)->select('id'))))
            ->get();

        return $files->sortByDesc(fn (ReleaseFile $file): array => [$file->created_at?->getTimestamp() ?? 0, $file->id])
            ->values();
    }

    /**
     * The one file sent for a track: lossless before MP3, and the most
     * recently uploaded among equals.
     *
     * @param  Collection<int, ReleaseFile>  $files  newest first
     */
    private function pick(Collection $files): ?ReleaseFile
    {
        return $files->first(fn (ReleaseFile $file): bool => in_array($this->extension($file), static::LOSSLESS, true))
            ?? $files->first(fn (ReleaseFile $file): bool => in_array($this->extension($file), static::LOSSY, true));
    }

    protected function extension(ReleaseFile $file): string
    {
        return strtolower(pathinfo($file->original_name, PATHINFO_EXTENSION));
    }

    private function suffix(ReleaseFile $file): string
    {
        return $this->extension($file) === '' ? '' : '.'.$this->extension($file);
    }

    /**
     * The size of the stored file in bytes, or null when it is gone.
     */
    private function size(ReleaseFile $file): ?int
    {
        $disk = Storage::disk($file->disk);

        return $disk->exists($file->path) ? $disk->size($file->path) : null;
    }

    private function trackLabel(Track $track): string
    {
        return ($track->track_number !== null ? "Track {$track->track_number}" : 'The track')." “{$track->name}”";
    }
}
