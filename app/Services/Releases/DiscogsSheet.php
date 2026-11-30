<?php

namespace App\Services\Releases;

use App\Enums\ArtistRole;
use App\Enums\ReleaseFileKind;
use App\Enums\ReleaseType;
use App\Models\PlatformLink;
use App\Models\Release;
use App\Models\ReleaseFile;
use App\Models\Track;
use App\Services\Catalog\PlatformLinks;

/**
 * A release written the way Discogs asks for it: as a sheet to copy into
 * its submission form, and as the draft a userscript creates with the
 * Discogs account the user is logged in with.
 *
 * Discogs' API only reads the database. The draft goes through the
 * internal request Discogs' own pages use, the same one the open-source
 * Discogs Submitter sends; genre, style, barcode and companies are not
 * part of it and are added in the draft. Featured artists and remixers
 * are credits on the track there, not part of the artist name.
 *
 * @see https://support.discogs.com/hc/en-us/articles/360005006334-Database-Guidelines-1-General-Rules
 * @see https://github.com/denis-g/userscript-discogs-submitter
 */
class DiscogsSheet
{
    public const string FORM = 'https://www.discogs.com/release/add';

    /** Discogs' roles for the credits of a track. */
    private const array CREDIT_ROLES = ['composers' => 'Composed By', 'lyricists' => 'Lyrics By', 'producers' => 'Producer', 'remixers' => 'Remix'];

    private const array ARTIST_ROLES = ['featuring' => 'Featuring', 'remixer' => 'Remix', 'producer' => 'Producer'];

    /** File types Discogs names in a format, by extension, in the order one is chosen. */
    private const array FILE_TYPES = ['wav' => 'WAV', 'flac' => 'FLAC', 'aif' => 'AIFF', 'aiff' => 'AIFF', 'mp3' => 'MP3'];

    /**
     * For a release loaded with its artists, label, files, tracks and
     * platform links. A field the draft does not take is marked, to be
     * added in Discogs.
     *
     * @return array{
     *     fields: list<array{name: string, value: string, hint: string|null, in_draft: bool}>,
     *     tracks: list<array{position: string, artist: string|null, title: string, credits: list<string>, duration: string|null}>
     * }
     */
    public function sheet(Release $release): array
    {
        $tracks = $this->tracks($release);
        $fileType = $this->fileType($release);

        $fields = [
            ['Artist', implode(' & ', $this->releaseArtists($release)), 'Featured artists go under Credits.', true],
            ['Title', $this->title($release), null, true],
            ['Label', $release->label->name, null, true],
            ['Catalog number', $release->catalog_number ?: 'none', null, true],
            ['Format', 'File', null, true],
            ['Quantity', (string) count($tracks), 'For files, the number of tracks.', true],
            ['Format descriptions', implode(', ', $this->descriptions($release, $fileType)), 'The file type is required.', true],
            ['Format text', $fileType === 'MP3' ? '320 kbps' : '', $fileType === 'MP3' ? 'Discogs asks for the bitrate of an MP3. Check it.' : null, true],
            ['Country', $this->country($release), null, true],
            ['Released', $release->released_on?->toDateString() ?? '', null, true],
            ['Genre', (string) $release->genre, 'Choose from Discogs\' list.', false],
            ['Style', (string) $release->subgenre, 'Choose from Discogs\' list.', false],
            ['Barcode', (string) $release->upc, 'Under Barcode and Other Identifiers.', false],
            ['Phonographic Copyright (p)', (string) $release->p_line, 'Under Companies: enter the name without the year.', false],
            ['Copyright (c)', (string) $release->c_line, 'Under Companies: enter the name without the year.', false],
            ['Submission notes', $this->submissionNotes($release), 'Discogs needs a link to where the files are sold or downloaded.', true],
        ];

        return [
            'fields' => array_values(array_map(
                fn (array $field): array => ['name' => $field[0], 'value' => $field[1], 'hint' => $field[2], 'in_draft' => $field[3]],
                array_filter($fields, fn (array $field): bool => $field[1] !== ''),
            )),
            'tracks' => array_map(fn (array $track): array => [
                'position' => $track['position'],
                'artist' => $track['artists'] === [] ? null : implode(' & ', $track['artists']),
                'title' => $track['title'],
                'credits' => array_map(fn (string $role, array $names): string => $role.' – '.implode(', ', $names), array_keys($track['credits']), $track['credits']),
                'duration' => $track['duration'],
            ], $tracks),
        ];
    }

    /**
     * The two fields of the request that creates a draft: the release as
     * JSON and the submission notes.
     *
     * @return array{full_data: string, sub_notes: string}
     */
    public function draft(Release $release): array
    {
        $notes = $this->submissionNotes($release) ?: 'Digital release, submitted by the label.';

        $payload = [
            'title' => $this->title($release),
            'artists' => $this->joined($this->releaseArtists($release)),
            'extraartists' => [],
            'country' => $this->country($release),
            'released' => $release->released_on?->toDateString() ?? '',
            'labels' => [['name' => $release->label->name, 'catno' => $release->catalog_number ?: 'none']],
            'format' => [[
                'name' => 'File',
                'qty' => (string) max(1, $release->tracks->count()),
                'desc' => $this->descriptions($release, $fileType = $this->fileType($release)),
                'text' => $fileType === 'MP3' ? '320 kbps' : '',
            ]],
            'tracks' => array_map(fn (array $track): array => [
                'pos' => $track['position'],
                'artists' => $this->joined($track['artists']),
                'extraartists' => $this->extraArtists($track['credits']),
                'title' => $track['title'],
                'duration' => $track['duration'] ?? '',
            ], $this->tracks($release)),
            'notes' => '',
        ];

        return ['full_data' => (string) json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 'sub_notes' => $notes];
    }

    /**
     * The tracks in order with their position, "1" or "2-1" on a release
     * with several discs, their artists only where they are not the
     * release's, and their credits by Discogs role.
     *
     * @return list<array{position: string, artists: list<string>, title: string, credits: array<string, list<string>>, duration: string|null}>
     */
    private function tracks(Release $release): array
    {
        $tracks = array_values($release->tracks
            ->sortBy(fn (Track $track): array => [$track->disc_number ?? 1, $track->track_number ?? PHP_INT_MAX, $track->id])
            ->all());
        $severalDiscs = count(array_unique(array_map(fn (Track $track): int => $track->disc_number ?? 1, $tracks))) > 1;
        $releaseArtists = $this->releaseArtists($release);
        $positions = [];
        $rows = [];

        foreach ($tracks as $track) {
            $disc = $track->disc_number ?? 1;
            $positions[$disc] = ($positions[$disc] ?? 0) + 1;
            $artists = ArtistCredits::names($track, ArtistRole::Primary);

            $rows[] = [
                'position' => ($severalDiscs ? "{$disc}-" : '').$positions[$disc],
                'artists' => $artists !== [] && $artists !== $releaseArtists ? $artists : [],
                'title' => $this->title($track),
                'credits' => $this->credits($track),
                'duration' => $track->duration ? sprintf('%d:%02d', intdiv($track->duration, 60), $track->duration % 60) : null,
            ];
        }

        return $rows;
    }

    /**
     * The release's main artists, or Various for a compilation without one.
     *
     * @return list<string>
     */
    private function releaseArtists(Release $release): array
    {
        $artists = ArtistCredits::names($release, ArtistRole::Primary);

        return $artists === [] && $release->release_type === ReleaseType::Compilation ? ['Various'] : $artists;
    }

    /**
     * Names by Discogs role.
     *
     * @return array<string, list<string>>
     */
    private function credits(Track $track): array
    {
        $names = [];

        foreach (self::ARTIST_ROLES as $role => $discogsRole) {
            foreach (ArtistCredits::names($track, ArtistRole::from($role)) as $name) {
                $names[$discogsRole][] = $name;
            }
        }

        foreach (self::CREDIT_ROLES as $key => $discogsRole) {
            foreach ($track->credits[$key] ?? [] as $name) {
                $names[$discogsRole][] = $name;
            }
        }

        return array_map(fn (array $people): array => array_values(array_unique($people)), $names);
    }

    /**
     * Artists as Discogs lists them: each with what joins it to the next.
     *
     * @param  list<string>  $names
     * @return list<array{name: string, join: string}>
     */
    private function joined(array $names): array
    {
        return array_map(fn (string $name, int $index): array => ['name' => $name, 'join' => $index === count($names) - 1 ? ',' : '&'], $names, array_keys($names));
    }

    /**
     * One entry per person, with all their roles.
     *
     * @param  array<string, list<string>>  $credits
     * @return list<array{name: string, role: string}>
     */
    private function extraArtists(array $credits): array
    {
        $roles = [];

        foreach ($credits as $role => $names) {
            foreach ($names as $name) {
                $roles[$name][] = $role;
            }
        }

        return array_map(fn (string $name, array $personRoles): array => ['name' => $name, 'role' => implode(', ', $personRoles)], array_keys($roles), $roles);
    }

    /**
     * @return list<string>
     */
    private function descriptions(Release $release, ?string $fileType): array
    {
        return array_values(array_filter([$fileType, $release->release_type?->label()]));
    }

    private function country(Release $release): string
    {
        return $release->blocked_territories === null || $release->blocked_territories === [] ? 'Worldwide' : '';
    }

    /**
     * The file type of the masters: the first of WAV, FLAC, AIFF and MP3
     * that the release has audio in.
     */
    private function fileType(Release $release): ?string
    {
        $extensions = $release->files
            ->filter(fn (ReleaseFile $file): bool => $file->kind === ReleaseFileKind::Audio)
            ->map(fn (ReleaseFile $file): string => strtolower(pathinfo($file->original_name, PATHINFO_EXTENSION)))
            ->all();

        foreach (self::FILE_TYPES as $extension => $type) {
            if (in_array($extension, $extensions, true)) {
                return $type;
            }
        }

        return null;
    }

    private function submissionNotes(Release $release): string
    {
        $shops = $release->platformLinks
            ->whereNull('dismissed_at')
            ->filter(fn (PlatformLink $link): bool => in_array($link->platform, PlatformLinks::SHOPS, true))
            ->pluck('url')
            ->all();

        return $shops === [] ? '' : "Digital release, submitted by the label. Available at:\n".implode("\n", $shops);
    }

    private function title(Release|Track $record): string
    {
        return $record->name.($record->version ? " ({$record->version})" : '');
    }
}
