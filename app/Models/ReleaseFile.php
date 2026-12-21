<?php

namespace App\Models;

use App\Enums\AudioPreviewStatus;
use App\Enums\ReleaseFileKind;
use App\Models\Concerns\BelongsToLabel;
use App\Services\Releases\AudioPreviews;
use App\Services\Releases\ReleaseImageVariants;
use Carbon\CarbonImmutable;
use Database\Factories\ReleaseFileFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

/**
 * A file kept with a release: cover, audio master, artwork, documents.
 * Files live on a private disk and are only ever served through
 * ReleaseFileController, never by a public URL.
 *
 * @property int $id
 * @property int $label_id
 * @property int $release_id
 * @property int|null $track_id
 * @property int|null $user_id
 * @property ReleaseFileKind $kind
 * @property string $disk
 * @property string $path
 * @property string $original_name
 * @property string|null $mime_type
 * @property int $size
 * @property string|null $checksum
 * @property string|null $preview_path
 * @property AudioPreviewStatus|null $preview_status
 * @property string|null $preview_error
 * @property string|null $stream_path The WebM copy a listening link plays, once made.
 * @property int|null $duration
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Release $release
 * @property-read Track|null $track
 */
#[Fillable(['label_id', 'release_id', 'track_id', 'user_id', 'kind', 'disk', 'path', 'original_name', 'mime_type', 'size', 'checksum', 'preview_path', 'preview_status', 'preview_error', 'stream_path', 'duration'])]
class ReleaseFile extends Model
{
    /** @use HasFactory<ReleaseFileFactory> */
    use BelongsToLabel, HasFactory;

    /** Types a browser may display itself; everything else is downloaded. */
    private const array INLINE_TYPES = [
        'image/jpeg', 'image/png', 'image/webp', 'image/gif',
        'audio/mpeg', 'audio/wav', 'audio/x-wav', 'audio/wave', 'audio/vnd.wave', 'audio/flac', 'audio/x-flac', 'audio/mp4',
        'audio/x-m4a', 'audio/aac', 'audio/ogg', 'audio/aiff', 'audio/x-aiff',
    ];

    /**
     * The stored file goes when its record goes, and with it the resized
     * copies made of an image and the MP3 made of an audio master.
     */
    protected static function booted(): void
    {
        static::deleted(function (ReleaseFile $file): void {
            Storage::disk($file->disk)->delete($file->path);
            app(ReleaseImageVariants::class)->forget($file);
            app(AudioPreviews::class)->forget($file);
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => ReleaseFileKind::class,
            'size' => 'integer',
            'preview_status' => AudioPreviewStatus::class,
            'duration' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Release, $this>
     */
    public function release(): BelongsTo
    {
        return $this->belongsTo(Release::class);
    }

    /**
     * @return BelongsTo<Track, $this>
     */
    public function track(): BelongsTo
    {
        return $this->belongsTo(Track::class);
    }

    /**
     * Make this picture the cover of its release. The release shows one
     * cover; the one before is kept as artwork.
     */
    public function makeCover(): void
    {
        self::query()->withoutGlobalScope('label')->where('release_id', $this->release_id)->where('kind', ReleaseFileKind::Cover)
            ->whereKeyNot($this->id)->update(['kind' => ReleaseFileKind::Artwork]);

        $this->update(['kind' => ReleaseFileKind::Cover, 'track_id' => null]);
    }

    public function isAudio(): bool
    {
        return $this->kind === ReleaseFileKind::Audio;
    }

    public function isImage(): bool
    {
        return in_array($this->mime_type, ['image/jpeg', 'image/png', 'image/webp', 'image/gif'], true);
    }

    /**
     * Whether the browser may render the file in place. Anything that
     * could carry script (SVG, HTML) is always sent as a download.
     */
    public function canBeShownInline(): bool
    {
        return in_array($this->mime_type, self::INLINE_TYPES, true);
    }
}
