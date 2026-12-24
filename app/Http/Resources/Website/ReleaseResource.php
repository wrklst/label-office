<?php

namespace App\Http\Resources\Website;

use App\Enums\ArtistRole;
use App\Models\Artist;
use App\Models\PlatformLink;
use App\Models\Release;
use App\Models\ReleaseFile;
use App\Models\Track;
use App\Services\Catalog\PlatformLinks;
use App\Services\Releases\ArtistCredits;
use App\Services\Releases\ReleaseImageSize;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\URL;

/**
 * A release as a website shows it. Only what is public is here: no
 * notes, rates, contracts or figures.
 *
 * @mixin Release
 */
class ReleaseResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'version' => $this->version,
            'artist' => ArtistCredits::display($this->resource),
            'artists' => self::credits($this->resource),
            'catalog_number' => $this->catalog_number,
            'upc' => $this->upc,
            'type' => $this->release_type?->value,
            'released_on' => $this->released_on?->toDateString(),
            'preorder_on' => $this->preorder_on?->toDateString(),
            'original_released_on' => $this->original_released_on?->toDateString(),
            'genre' => $this->genre,
            'subgenre' => $this->subgenre,
            'language' => $this->language,
            'explicit' => $this->explicit,
            'p_line' => $this->p_line,
            'c_line' => $this->c_line,
            'description' => $this->press_release,
            'cover' => $this->cover === null ? null : collect(ReleaseImageSize::cases())->mapWithKeys(fn (ReleaseImageSize $size): array => [
                $size->value => self::coverAddress($this->resource, $this->cover, $size),
            ])->all(),
            'links' => self::links($this->platformLinks),
            'tracks' => TrackResource::collection($this->whenLoaded('tracks')),
        ];
    }

    /**
     * For good, or for an hour while the release is not announced yet:
     * whoever has such an address sees the cover without a token.
     */
    private static function coverAddress(Release $release, ReleaseFile $cover, ReleaseImageSize $size): string
    {
        $parameters = ['release' => $release->id, 'size' => $size->value, 'v' => $cover->id];

        return $release->isAnnounced()
            ? URL::signedRoute('api.website.cover', $parameters)
            : URL::temporarySignedRoute('api.website.cover', now()->addHour(), [...$parameters, 'upcoming' => 1]);
    }

    /**
     * Everyone credited, the main artist first, each with the role they have.
     *
     * @return list<array{id: int, name: string, role: string}>
     */
    public static function credits(Release|Track $record): array
    {
        $main = $record->artist === null ? [] : [['id' => $record->artist->id, 'name' => $record->artist->name, 'role' => ArtistRole::Primary->value]];

        return [...$main, ...$record->artists->map(fn (Artist $artist): array => [
            'id' => $artist->id,
            'name' => $artist->name,
            'role' => (string) $artist->pivot->role,
        ])->values()->all()];
    }

    /**
     * Where the record is heard and bought, in the order the app lists the platforms.
     *
     * @param  Collection<int, PlatformLink>  $links
     * @return list<array{platform: string, name: string, url: string}>
     */
    public static function links(Collection $links): array
    {
        $order = array_flip(array_keys(PlatformLinks::PLATFORMS));

        return array_values($links->sortBy(fn (PlatformLink $link): array => [$order[$link->platform] ?? 999, $link->id])
            ->map(fn (PlatformLink $link): array => [
                'platform' => $link->platform,
                'name' => PlatformLinks::nameOf($link->platform),
                'url' => $link->url,
            ])->all());
    }
}
