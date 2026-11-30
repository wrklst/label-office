<?php

namespace App\Services\Catalog;

use App\Enums\ArtistRole;
use App\Models\PlatformLink;
use App\Models\Release;
use App\Models\Track;
use App\Services\Releases\ArtistCredits;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

/**
 * Compares a release with what MusicBrainz and Discogs say about it,
 * through their public read APIs, so that differences can be corrected
 * on whichever side is wrong.
 *
 * Case, spacing, quotes and dashes are not differences. Discogs credits
 * featured artists on the track, so only the main artists are compared
 * there; MusicBrainz credits them in the artist name.
 *
 * @phpstan-type DatabaseRecord array{title: string, artists: list<string>, label: string|null, catalog_number: string|null, barcode: string|null, date: string|null, keeps_isrcs: bool, tracks: list<array{title: string, length: int|null, isrc: string|null}>}
 */
class DatabaseComparison
{
    public const array DATABASES = ['musicbrainz' => 'MusicBrainz', 'discogs' => 'Discogs'];

    /** What was read is kept this long, so a page view does not ask again. */
    private const int CACHE_HOURS = 6;

    /** A database that did not answer is asked again after this long, or on request. */
    private const int RETRY_MINUTES = 10;

    /** Lengths closer than this are the same. */
    private const int LENGTH_TOLERANCE = 2;

    /**
     * One row per database: its link, or none, and what differs.
     *
     * @return list<array{platform: string, name: string, url: string|null, differences: list<array{field: string, ours: string, theirs: string}>|null, error: string|null}>
     */
    public function compare(Release $release): array
    {
        $release->loadMissing(['artist', 'artists', 'label', 'platformLinks', 'tracks.artist', 'tracks.artists']);
        $rows = [];

        foreach (self::DATABASES as $platform => $name) {
            $link = $release->platformLinks->whereNull('dismissed_at')->where('platform', $platform)->sortBy('id')->first();
            $theirs = $link instanceof PlatformLink ? $this->record($platform, $link->url) : null;

            $rows[] = [
                'platform' => $platform,
                'name' => $name,
                'url' => $link?->url,
                'differences' => $theirs === null ? null : $this->differences($this->ours($release, $platform), $theirs),
                'error' => $link !== null && $theirs === null
                    ? "The page on {$name} could not be read.".($platform === 'discogs' ? ' A Discogs draft can only be read once it is submitted and accepted.' : '')
                    : null,
            ];
        }

        return $rows;
    }

    /**
     * Read the databases again on the next comparison.
     */
    public function forget(Release $release): void
    {
        foreach ($release->platformLinks()->whereIn('platform', array_keys(self::DATABASES))->pluck('url') as $url) {
            Cache::forget(self::key($url));
        }
    }

    /**
     * @return DatabaseRecord|null
     */
    private function record(string $platform, string $url): ?array
    {
        return $platform === 'musicbrainz' ? $this->musicBrainz($url) : $this->discogs($url);
    }

    /**
     * @return DatabaseRecord|null
     */
    private function musicBrainz(string $url): ?array
    {
        if (preg_match('~musicbrainz\.org/release/([0-9a-f-]{36})~i', $url, $match) !== 1) {
            return null;
        }

        $data = $this->read($url, "https://musicbrainz.org/ws/2/release/{$match[1]}?fmt=json&inc=artist-credits+labels+recordings+isrcs");

        if (! is_string($data['title'] ?? null)) {
            return null;
        }

        $label = is_array($data['label-info'][0] ?? null) ? $data['label-info'][0] : [];
        $tracks = [];

        foreach (is_array($data['media'] ?? null) ? $data['media'] : [] as $medium) {
            foreach (is_array($medium['tracks'] ?? null) ? $medium['tracks'] : [] as $track) {
                $tracks[] = [
                    'title' => (string) ($track['title'] ?? ''),
                    'length' => is_numeric($track['length'] ?? null) ? (int) round($track['length'] / 1000) : null,
                    'isrc' => is_string($track['recording']['isrcs'][0] ?? null) ? $track['recording']['isrcs'][0] : null,
                ];
            }
        }

        return [
            'title' => $data['title'],
            'artists' => $this->names(is_array($data['artist-credit'] ?? null) ? $data['artist-credit'] : []),
            'label' => is_string($label['label']['name'] ?? null) ? $label['label']['name'] : null,
            'catalog_number' => is_string($label['catalog-number'] ?? null) ? $label['catalog-number'] : null,
            'barcode' => is_string($data['barcode'] ?? null) ? $data['barcode'] : null,
            'date' => is_string($data['date'] ?? null) ? $data['date'] : null,
            'keeps_isrcs' => true,
            'tracks' => $tracks,
        ];
    }

    /**
     * @return DatabaseRecord|null
     */
    private function discogs(string $url): ?array
    {
        if (preg_match('~discogs\.com/(?:[a-z]{2}/)?release/(?:edit/)?(\d+)~i', $url, $match) !== 1) {
            return null;
        }

        $data = $this->read($url, "https://api.discogs.com/releases/{$match[1]}");

        if (! is_string($data['title'] ?? null)) {
            return null;
        }

        $label = is_array($data['labels'][0] ?? null) ? $data['labels'][0] : [];
        $barcode = collect(is_array($data['identifiers'] ?? null) ? $data['identifiers'] : [])
            ->first(fn (mixed $identifier): bool => is_array($identifier) && ($identifier['type'] ?? null) === 'Barcode');
        $tracks = [];

        foreach (is_array($data['tracklist'] ?? null) ? $data['tracklist'] : [] as $track) {
            if (! is_array($track) || ($track['type_'] ?? 'track') !== 'track') {
                continue;
            }

            $tracks[] = ['title' => (string) ($track['title'] ?? ''), 'length' => self::seconds((string) ($track['duration'] ?? '')), 'isrc' => null];
        }

        return [
            'title' => $data['title'],
            'artists' => $this->names(is_array($data['artists'] ?? null) ? $data['artists'] : []),
            'label' => is_string($label['name'] ?? null) ? self::withoutNumber($label['name']) : null,
            'catalog_number' => is_string($label['catno'] ?? null) && strtolower($label['catno']) !== 'none' ? $label['catno'] : null,
            'barcode' => is_array($barcode) && is_string($barcode['value'] ?? null) ? $barcode['value'] : null,
            'date' => is_string($data['released'] ?? null) ? (string) preg_replace('/(-00)+$/', '', $data['released']) : null,
            'keeps_isrcs' => false,
            'tracks' => $tracks,
        ];
    }

    /**
     * The release as the database should have it.
     *
     * @return DatabaseRecord
     */
    private function ours(Release $release, string $platform): array
    {
        $artists = fn (Release|Track $record): array => $platform === 'discogs'
            ? ArtistCredits::names($record, ArtistRole::Primary)
            : [...ArtistCredits::names($record, ArtistRole::Primary), ...ArtistCredits::names($record, ArtistRole::Featuring)];

        return [
            'title' => self::title($release),
            'artists' => $artists($release),
            'label' => $release->label->name,
            'catalog_number' => $release->catalog_number,
            'barcode' => $release->upc,
            'date' => $release->released_on?->toDateString(),
            'keeps_isrcs' => true,
            'tracks' => array_values($release->tracks
                ->sortBy(fn (Track $track): array => [$track->disc_number ?? 1, $track->track_number ?? PHP_INT_MAX, $track->id])
                ->map(fn (Track $track): array => ['title' => self::title($track), 'length' => $track->duration, 'isrc' => $track->isrc])
                ->all()),
        ];
    }

    /**
     * @param  DatabaseRecord  $ours
     * @param  DatabaseRecord  $theirs
     * @return list<array{field: string, ours: string, theirs: string}>
     */
    private function differences(array $ours, array $theirs): array
    {
        $differences = [];
        $add = function (string $field, ?string $mine, ?string $other, bool $same) use (&$differences): void {
            if (! $same) {
                $differences[] = ['field' => $field, 'ours' => $mine ?? '', 'theirs' => $other ?? ''];
            }
        };

        $add('Title', $ours['title'], $theirs['title'], self::plain($ours['title']) === self::plain($theirs['title']));
        $add('Artist', implode(', ', $ours['artists']), implode(', ', $theirs['artists']), array_map(self::plain(...), $ours['artists']) === array_map(self::plain(...), $theirs['artists']));
        $add('Label', $ours['label'], $theirs['label'], self::plain($ours['label']) === self::plain($theirs['label']));
        $add('Catalog number', $ours['catalog_number'], $theirs['catalog_number'], str_replace(' ', '', self::plain($ours['catalog_number'])) === str_replace(' ', '', self::plain($theirs['catalog_number'])));
        $add('Barcode', $ours['barcode'], $theirs['barcode'], self::digits($ours['barcode']) === self::digits($theirs['barcode']));
        $add('Release date', $ours['date'], $theirs['date'], $ours['date'] === $theirs['date']);
        $add('Tracks', (string) count($ours['tracks']), (string) count($theirs['tracks']), count($ours['tracks']) === count($theirs['tracks']));

        foreach ($ours['tracks'] as $index => $track) {
            $other = $theirs['tracks'][$index] ?? null;

            if ($other === null) {
                continue;
            }

            $number = $index + 1;
            $add("Track {$number}", $track['title'], $other['title'], self::plain($track['title']) === self::plain($other['title']));
            $add("Track {$number} length", self::length($track['length']), self::length($other['length']),
                $track['length'] === null || $other['length'] === null || abs($track['length'] - $other['length']) <= self::LENGTH_TOLERANCE);

            // Discogs keeps no ISRCs; MusicBrainz gets them through MagicISRC.
            if ($theirs['keeps_isrcs'] && ($track['isrc'] !== null || $other['isrc'] !== null)) {
                $add("Track {$number} ISRC", $track['isrc'], $other['isrc'], strtoupper((string) $track['isrc']) === strtoupper((string) $other['isrc']));
            }
        }

        return $differences;
    }

    /**
     * The artist names of a MusicBrainz artist credit or a Discogs artist list.
     *
     * @param  array<mixed>  $credits
     * @return list<string>
     */
    private function names(array $credits): array
    {
        $names = [];

        foreach ($credits as $credit) {
            if (is_array($credit) && is_string($name = $credit['anv'] ?? null ?: $credit['name'] ?? null) && $name !== '') {
                $names[] = self::withoutNumber($name);
            }
        }

        return $names;
    }

    /**
     * What the database answers for a link, from the cache when it was read lately.
     *
     * @return array<mixed>
     */
    private function read(string $link, string $api): array
    {
        $cached = Cache::get(self::key($link));

        if (is_array($cached)) {
            return $cached;
        }

        $data = $this->json($api);

        Cache::put(self::key($link), $data, $data === [] ? now()->addMinutes(self::RETRY_MINUTES) : now()->addHours(self::CACHE_HOURS));

        return $data;
    }

    /**
     * @return array<string, mixed>
     */
    private function json(string $url): array
    {
        try {
            $response = Http::acceptJson()->withUserAgent(PlatformLinks::USER_AGENT)->connectTimeout(5)->timeout(15)->get($url);
        } catch (Throwable) {
            return [];
        }

        $data = $response->successful() ? $response->json() : null;

        return is_array($data) ? $data : [];
    }

    private static function key(string $url): string
    {
        return 'database-record:'.sha1($url);
    }

    private static function title(Release|Track $record): string
    {
        return $record->name.($record->version ? " ({$record->version})" : '');
    }

    /**
     * Discogs tells apart artists and labels of the same name with a number: "Example Artist (2)".
     */
    private static function withoutNumber(string $name): string
    {
        return (string) preg_replace('/\s\(\d+\)$/', '', $name);
    }

    private static function plain(?string $text): string
    {
        $text = str_replace(['’', '‘', '´', '`', '“', '”', '–', '—', '‐'], ["'", "'", "'", "'", '"', '"', '-', '-', '-'], (string) $text);

        return Str::lower(Str::squish($text));
    }

    private static function digits(?string $text): string
    {
        return ltrim((string) preg_replace('/\D/', '', (string) $text), '0');
    }

    private static function seconds(string $duration): ?int
    {
        if (preg_match('/^(?:(\d+):)?(\d+):(\d{2})$/', trim($duration), $parts) !== 1) {
            return null;
        }

        return ((int) $parts[1]) * 3600 + ((int) $parts[2]) * 60 + (int) $parts[3];
    }

    private static function length(?int $seconds): string
    {
        return $seconds === null ? '' : sprintf('%d:%02d', intdiv($seconds, 60), $seconds % 60);
    }
}
