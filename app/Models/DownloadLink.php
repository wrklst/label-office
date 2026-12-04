<?php

namespace App\Models;

use App\Models\Concerns\BelongsToLabel;
use Carbon\CarbonImmutable;
use Database\Factories\DownloadLinkFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;
use Illuminate\Support\Facades\Storage;

/**
 * A link to the label's catalog that works without an account until it
 * expires: every release as the ZIP Subvert's uploader takes, packed
 * ahead by the queue into a folder of its own, and the metadata as CSV.
 *
 * @property int $id
 * @property int $label_id
 * @property string $token The secret part of the address.
 * @property string $disk Where the packed ZIPs are kept.
 * @property list<int> $release_ids The released releases of the label when the link was made, in catalog order.
 * @property array<int, int>|null $packed Bytes of each ZIP packed so far, by release id.
 * @property array<int, list<string>>|null $left_out Why a release is not in the link, by release id.
 * @property CarbonImmutable $expires_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['label_id', 'token', 'disk', 'release_ids', 'packed', 'left_out', 'expires_at'])]
class DownloadLink extends Model
{
    /** @use HasFactory<DownloadLinkFactory> */
    use BelongsToLabel, HasFactory, Prunable;

    /** How long a link works. */
    public const int DAYS = 30;

    protected static function booted(): void
    {
        // Stopped or expired, the packed ZIPs go with the link.
        static::deleted(fn (DownloadLink $link) => Storage::disk($link->disk)->deleteDirectory($link->directory()));
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'release_ids' => 'array',
            'packed' => 'array',
            'left_out' => 'array',
            'expires_at' => 'datetime',
        ];
    }

    /**
     * The link with this token while it works, whichever label is signed in, if any.
     */
    public static function findWorking(string $token): ?self
    {
        return self::query()->withoutGlobalScope('label')->where('token', $token)->where('expires_at', '>', now())->first();
    }

    /**
     * @return Builder<self>
     */
    public function prunable(): Builder
    {
        return self::query()->withoutGlobalScope('label')->where('expires_at', '<=', now());
    }

    public function directory(): string
    {
        return "download-links/{$this->id}";
    }

    public function zipPath(int $releaseId): string
    {
        return "{$this->directory()}/{$releaseId}.zip";
    }

    /**
     * The releases still waiting for the queue.
     *
     * @return list<int>
     */
    public function pending(): array
    {
        return array_values(array_diff($this->release_ids, array_keys($this->packed ?? []), array_keys($this->left_out ?? [])));
    }
}
