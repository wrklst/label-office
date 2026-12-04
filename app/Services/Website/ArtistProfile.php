<?php

namespace App\Services\Website;

use App\Http\Controllers\ArtistImageController;
use App\Models\Artist;
use App\Models\ArtistFile;
use App\Models\Release;
use App\Services\Catalog\PlatformLinks;
use App\Services\Releases\ArtistCredits;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Str;

/**
 * What a website may show about an artist. This is the one place that
 * decides it: what is not returned here is not public. It carries no
 * addresses of files; whoever hands the profile out adds them.
 */
final class ArtistProfile
{
    /**
     * Places an artist links to that are neither a shop nor a streaming service, by key: their name and hosts.
     *
     * @var array<string, array{name: string, hosts: list<string>}>
     */
    private const array PLACES = [
        'instagram' => ['name' => 'Instagram', 'hosts' => ['instagram.com']],
        'facebook' => ['name' => 'Facebook', 'hosts' => ['facebook.com', 'fb.com']],
        'resident_advisor' => ['name' => 'Resident Advisor', 'hosts' => ['ra.co', 'residentadvisor.net']],
        'tiktok' => ['name' => 'TikTok', 'hosts' => ['tiktok.com']],
        'x' => ['name' => 'X', 'hosts' => ['x.com', 'twitter.com']],
        'threads' => ['name' => 'Threads', 'hosts' => ['threads.net', 'threads.com']],
        'bluesky' => ['name' => 'Bluesky', 'hosts' => ['bsky.app']],
        'mixcloud' => ['name' => 'Mixcloud', 'hosts' => ['mixcloud.com']],
        'vimeo' => ['name' => 'Vimeo', 'hosts' => ['vimeo.com']],
    ];

    /**
     * @return array{
     *     id: int, name: string, slug: string|null, on_roster: bool, bio: string|null,
     *     links: list<array{label: string, url: string, platform: string}>,
     *     booking: array{contact: string|null, email: string|null}, promo_email: string|null,
     *     spotify_id: string|null, has_picture: bool,
     *     releases: list<array{id: int, name: string, artist: string|null, catalog_number: string|null, released_on: string|null}>,
     *     files: list<array{id: int, kind: string, name: string, mime_type: string|null, size: int}>,
     * }
     */
    public static function of(Artist $artist): array
    {
        return [
            ...$artist->only(['id', 'name', 'slug', 'on_roster', 'bio']),
            'links' => self::links($artist),
            'booking' => ['contact' => $artist->booking_contact, 'email' => $artist->booking_email],
            'promo_email' => $artist->promo_email,
            'spotify_id' => $artist->spotify_id,
            'has_picture' => ArtistImageController::url($artist) !== null,
            'releases' => array_values(self::releases($artist)->map(fn (Release $release): array => [
                ...$release->only(['id', 'name', 'catalog_number']),
                'artist' => ArtistCredits::display($release),
                'released_on' => $release->released_on?->toDateString(),
            ])->all()),
            'files' => array_values(self::files($artist)->map(fn (ArtistFile $file): array => [
                'id' => $file->id,
                'kind' => $file->kind->value,
                'name' => $file->original_name,
                'mime_type' => $file->mime_type,
                'size' => $file->size,
            ])->all()),
        ];
    }

    /**
     * The artist's links in their order, each with the text to show and the place it leads to:
     * a key of PlatformLinks::PLATFORMS, one of the places above, or "other".
     *
     * @return list<array{label: string, url: string, platform: string}>
     */
    public static function links(Artist $artist): array
    {
        $links = [];

        foreach ($artist->links ?? [] as $link) {
            [$platform, $name] = self::placeOf($link['url']);
            $label = trim((string) $link['label']);
            $links[] = ['label' => $label !== '' ? $label : $name, 'url' => $link['url'], 'platform' => $platform];
        }

        return $links;
    }

    /**
     * The releases of the artist that are out or can be ordered ahead, newest first.
     * One still unannounced is never among them.
     *
     * @return Collection<int, Release>
     */
    public static function releases(Artist $artist): Collection
    {
        return $artist->releasesInAnyRole()
            ->where(fn ($query) => $query->whereDate('released_on', '<=', today())->orWhereDate('preorder_on', '<=', today()))
            ->with(['artist:id,name', 'artists:id,name'])
            ->orderByDesc('released_on')->orderBy('name')->get();
    }

    /**
     * The files of the artist a website may show: those marked for it, and no others.
     *
     * @return Collection<int, ArtistFile>
     */
    public static function files(Artist $artist): Collection
    {
        return $artist->files()->where('is_public', true)->orderBy('kind')->orderBy('id')->get();
    }

    /**
     * The key and name of the place a link leads to. One that is not known is named by its host.
     *
     * @return array{string, string}
     */
    public static function placeOf(string $url): array
    {
        $host = Str::lower((string) parse_url($url, PHP_URL_HOST));
        $host = Str::startsWith($host, 'www.') ? substr($host, 4) : $host;

        foreach (self::PLACES as $key => $place) {
            foreach ($place['hosts'] as $known) {
                if ($host === $known || Str::endsWith($host, '.'.$known)) {
                    return [$key, $place['name']];
                }
            }
        }

        $platform = PlatformLinks::platformOf($url);

        return [$platform, $platform === PlatformLinks::OTHER ? $host : PlatformLinks::nameOf($platform)];
    }
}
