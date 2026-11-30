<?php

namespace App\Services\Releases;

use App\Enums\ArtistRole;
use App\Enums\ReleaseType;
use App\Models\PlatformLink;
use App\Models\Release;
use App\Models\Track;
use App\Services\Catalog\PlatformLinks;

/**
 * A release as the fields MusicBrainz's release editor can be opened
 * with ("seeding"), and the ISRCs of its tracks for MagicISRC, which
 * adds them once the release is in MusicBrainz.
 *
 * The editor is opened by the user's browser, so the edit is theirs:
 * they check it, match artists and the label, and save it there.
 *
 * @see https://github.com/metabrainz/musicbrainz-server/blob/master/lib/MusicBrainz/Server/Controller/ReleaseEditor.pm
 * @see https://magicisrc.kepstin.ca/seeding.html
 */
class MusicBrainzSeed
{
    public const string EDITOR = 'https://musicbrainz.org/release/add';

    /** Release-to-URL relationship type "purchase for download", for the shops. */
    private const int PURCHASE = 74;

    /** Release-to-URL relationship type "stream for free". Other links go without a type and are typed in the editor. */
    private const int FREE_STREAMING = 85;

    private const array FREE_STREAMS = ['spotify', 'deezer', 'soundcloud', 'youtube'];

    /**
     * The form fields, as MusicBrainz names them, of a release that is
     * already loaded with its artists, label, tracks and platform links.
     *
     * @return array<string, string>
     */
    public function fields(Release $release, string $returnTo): array
    {
        $fields = [
            'name' => $this->title($release),
            ...$this->artistCredit('artist_credit', $release),
            ...match ($release->release_type) {
                ReleaseType::Compilation => ['type.0' => 'Album', 'type.1' => 'Compilation'],
                ReleaseType::Ep => ['type' => 'EP'],
                ReleaseType::Single => ['type' => 'Single'],
                ReleaseType::Album => ['type' => 'Album'],
                null => [],
            },
            'status' => 'Official',
            'packaging' => 'None',
            'barcode' => (string) $release->upc,
            'language' => (string) $release->language,
            'labels.0.name' => $release->label->name,
            'labels.0.catalog_number' => (string) $release->catalog_number,
        ];

        if ($release->released_on !== null) {
            $fields['events.0.date.year'] = (string) $release->released_on->year;
            $fields['events.0.date.month'] = (string) $release->released_on->month;
            $fields['events.0.date.day'] = (string) $release->released_on->day;

            // A digital release without blocked territories is out worldwide.
            if ($release->blocked_territories === null || $release->blocked_territories === []) {
                $fields['events.0.country'] = 'XW';
            }
        }

        $releaseArtist = ArtistCredits::display($release);

        foreach ($this->discs($release) as $medium => $tracks) {
            $fields["mediums.{$medium}.format"] = 'Digital Media';

            foreach ($tracks as $position => $track) {
                $prefix = "mediums.{$medium}.track.{$position}";
                $fields["{$prefix}.name"] = $this->title($track);

                if ($track->duration !== null && $track->duration > 0) {
                    $fields["{$prefix}.length"] = sprintf('%d:%02d', intdiv($track->duration, 60), $track->duration % 60);
                }

                if (ArtistCredits::display($track) !== null && ArtistCredits::display($track) !== $releaseArtist) {
                    $fields = [...$fields, ...$this->artistCredit("{$prefix}.artist_credit", $track)];
                }
            }
        }

        foreach ($this->links($release) as $index => [$url, $type]) {
            $fields["urls.{$index}.url"] = $url;

            if ($type !== null) {
                $fields["urls.{$index}.link_type"] = (string) $type;
            }
        }

        $fields['edit_note'] = 'Release data entered by the label, '.$release->label->name.', from its catalog (Label Office, https://labeloffice.org).';
        $fields['redirect_uri'] = $returnTo;

        return array_filter($fields, fn (string $value): bool => $value !== '');
    }

    /**
     * MagicISRC with the ISRCs of the tracks, by disc and position, for
     * the release just added to MusicBrainz; null when no track has one.
     */
    public function isrcLink(Release $release, string $releaseMbid): ?string
    {
        $query = [];

        foreach ($this->discs($release) as $medium => $tracks) {
            foreach ($tracks as $position => $track) {
                if ($track->isrc !== null && $track->isrc !== '') {
                    $query['isrc'.($medium + 1).'-'.($position + 1)] = $track->isrc;
                }
            }
        }

        if ($query === []) {
            return null;
        }

        return 'https://magicisrc.kepstin.ca/?'.http_build_query([
            'musicbrainzid' => $releaseMbid,
            ...$query,
            'edit-note' => 'ISRCs as the label, '.$release->label->name.', registered them.',
        ]);
    }

    /**
     * The tracks in order, one list per disc.
     *
     * @return list<list<Track>>
     */
    private function discs(Release $release): array
    {
        return array_values($release->tracks
            ->sortBy(fn (Track $track): array => [$track->disc_number ?? 1, $track->track_number ?? PHP_INT_MAX, $track->id])
            ->groupBy(fn (Track $track): int => $track->disc_number ?? 1)
            ->map(fn ($tracks): array => array_values($tracks->all()))
            ->all());
    }

    /**
     * "Main Artist & Second Artist feat. Guest" as MusicBrainz's artist
     * credit: one name each, with what joins it to the next.
     *
     * @return array<string, string>
     */
    private function artistCredit(string $prefix, Release|Track $record): array
    {
        $main = ArtistCredits::names($record, ArtistRole::Primary);
        $names = [...$main, ...ArtistCredits::names($record, ArtistRole::Featuring)];
        $fields = [];

        foreach ($names as $index => $name) {
            $fields["{$prefix}.names.{$index}.name"] = $name;
            $fields["{$prefix}.names.{$index}.artist.name"] = $name;
            $fields["{$prefix}.names.{$index}.join_phrase"] = match (true) {
                $index === count($names) - 1 => '',
                $index === count($main) - 1 => ' feat. ',
                default => ' & ',
            };
        }

        return $fields;
    }

    /**
     * The release's pages on shops and streaming services, and on Discogs.
     *
     * @return list<array{0: string, 1: int|null}>
     */
    private function links(Release $release): array
    {
        $links = array_values($release->platformLinks
            ->whereNull('dismissed_at')
            ->reject(fn (PlatformLink $link): bool => in_array($link->platform, ['musicbrainz', 'songlink'], true))
            ->map(fn (PlatformLink $link): array => [$link->url, match (true) {
                in_array($link->platform, PlatformLinks::SHOPS, true) => self::PURCHASE,
                in_array($link->platform, self::FREE_STREAMS, true) => self::FREE_STREAMING,
                default => null,
            }])
            ->all());

        if ($release->discogs_id !== null && ctype_digit($release->discogs_id)
            && ! $release->platformLinks->contains('platform', 'discogs')) {
            $links[] = ["https://www.discogs.com/release/{$release->discogs_id}", null];
        }

        return $links;
    }

    private function title(Release|Track $record): string
    {
        return $record->name.($record->version ? " ({$record->version})" : '');
    }
}
