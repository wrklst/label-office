<?php

namespace App\Models;

use App\Http\Controllers\ArtistImageController;
use App\Models\Concerns\BelongsToLabel;
use Carbon\CarbonImmutable;
use Database\Factories\ArtistFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\Pivot;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property int $label_id
 * @property int|null $alias_of_id
 * @property string $name
 * @property string|null $slug Its address on a website, unique within the label.
 * @property bool $on_roster
 * @property string|null $bio
 * @property list<array{label: string|null, url: string}>|null $links
 * @property string|null $booking_contact
 * @property string|null $booking_email
 * @property string|null $promo_email
 * @property string|null $image_path
 * @property string|null $spotify_id
 * @property string|null $discogs_search_name
 * @property string|null $notes
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Pivot&object{role: string, position: int} $pivot Credit on a release or track when loaded through their artists().
 */
#[Fillable(['label_id', 'alias_of_id', 'name', 'slug', 'on_roster', 'bio', 'links', 'booking_contact', 'booking_email', 'promo_email', 'image_path', 'spotify_id', 'discogs_search_name', 'notes'])]
class Artist extends Model
{
    /** @use HasFactory<ArtistFactory> */
    use BelongsToLabel, HasFactory;

    /**
     * A new artist gets its address from its name. The files of an artist
     * go with it, each through its own record so the stored file goes too.
     */
    protected static function booted(): void
    {
        static::creating(function (Artist $artist): void {
            $artist->slug ??= self::freeSlug($artist->name, (int) $artist->label_id);
        });

        static::deleting(function (Artist $artist): void {
            $artist->files()->get()->each->delete();

            // The picture is a copy of its own, which no other record names.
            if ($stored = ArtistImageController::stored($artist)) {
                Storage::disk($stored[0])->delete($stored[1]);
            }
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'on_roster' => 'boolean',
            'links' => 'array',
        ];
    }

    /**
     * The name as an address no other artist of the label has: "example-artist", then "example-artist-2".
     */
    public static function freeSlug(string $name, int $labelId): string
    {
        $base = Str::limit(Str::slug($name), 240, '') ?: 'artist';
        $taken = self::query()->withoutGlobalScopes()->where('label_id', $labelId)->where('slug', 'like', "{$base}%")->pluck('slug')->flip();
        $slug = $base;

        for ($number = 2; $taken->has($slug); $number++) {
            $slug = "{$base}-{$number}";
        }

        return $slug;
    }

    /**
     * Every track the artist is on, as main artist or in a further credit.
     *
     * @return Builder<Track>
     */
    public function tracksInAnyRole(): Builder
    {
        return Track::query()->where(fn ($query) => $query->where('tracks.artist_id', $this->id)->orWhereHas('artists', fn ($query) => $query->whereKey($this->id)));
    }

    /**
     * Every release the artist is on: as main artist, in a further credit, or with
     * one of their tracks on a release of others, such as a remix or a compilation.
     *
     * @return Builder<Release>
     */
    public function releasesInAnyRole(): Builder
    {
        return Release::query()->where(fn ($query) => $query->where('releases.artist_id', $this->id)->orWhereHas('artists', fn ($query) => $query->whereKey($this->id))
            ->orWhereIn('releases.id', DB::table('release_track')->whereIn('track_id', $this->tracksInAnyRole()->select('tracks.id'))->select('release_id')));
    }

    /**
     * @return HasMany<ArtistFile, $this>
     */
    public function files(): HasMany
    {
        return $this->hasMany(ArtistFile::class);
    }

    /**
     * @return BelongsTo<Artist, $this>
     */
    public function aliasOf(): BelongsTo
    {
        return $this->belongsTo(self::class, 'alias_of_id');
    }

    /**
     * @return HasMany<Artist, $this>
     */
    public function aliases(): HasMany
    {
        return $this->hasMany(self::class, 'alias_of_id');
    }

    /**
     * @return HasMany<Release, $this>
     */
    public function releases(): HasMany
    {
        return $this->hasMany(Release::class);
    }

    /**
     * @return HasMany<Track, $this>
     */
    public function tracks(): HasMany
    {
        return $this->hasMany(Track::class);
    }
}
