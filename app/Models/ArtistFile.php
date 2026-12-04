<?php

namespace App\Models;

use App\Enums\ArtistFileKind;
use App\Models\Concerns\BelongsToLabel;
use App\Services\Releases\ReleaseImageVariants;
use Carbon\CarbonImmutable;
use Database\Factories\ArtistFileFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

/**
 * A file kept with an artist: press photos, a banner, a rider, documents.
 * Files live on a private disk and are only served through
 * ArtistFileController. One marked as public may be handed to a website
 * through the API; every other file never leaves the label.
 *
 * @property int $id
 * @property int $label_id
 * @property int $artist_id
 * @property int|null $user_id
 * @property ArtistFileKind $kind
 * @property string $disk
 * @property string $path
 * @property string $original_name
 * @property string|null $mime_type
 * @property int $size
 * @property string|null $checksum
 * @property bool $is_public
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Artist $artist
 */
#[Fillable(['label_id', 'artist_id', 'user_id', 'kind', 'disk', 'path', 'original_name', 'mime_type', 'size', 'checksum', 'is_public'])]
class ArtistFile extends Model
{
    /** @use HasFactory<ArtistFileFactory> */
    use BelongsToLabel, HasFactory;

    /**
     * The stored file goes when its record goes, and with it the resized
     * copies made of an image.
     */
    protected static function booted(): void
    {
        static::deleted(function (ArtistFile $file): void {
            Storage::disk($file->disk)->delete($file->path);
            app(ReleaseImageVariants::class)->forget($file);
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => ArtistFileKind::class,
            'size' => 'integer',
            'is_public' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Artist, $this>
     */
    public function artist(): BelongsTo
    {
        return $this->belongsTo(Artist::class);
    }

    /**
     * Whether the browser may render the file in place. Anything that
     * could carry script (SVG, HTML, PDF) is always sent as a download.
     */
    public function isImage(): bool
    {
        return in_array($this->mime_type, ['image/jpeg', 'image/png', 'image/webp', 'image/gif'], true);
    }
}
