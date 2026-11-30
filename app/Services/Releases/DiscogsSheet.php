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
 * A release written the way Discogs' submission form asks for it, field
 * by field, to copy from.
 *
 * Discogs has no way to submit a release other than its form: its API
 * only reads the database. Featured artists and remixers are credits
 * there, not part of the artist name.
 *
 * @see https://support.discogs.com/hc/en-us/articles/360005006334-Database-Guidelines-1-General-Rules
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
     * platform links.
     *
     * @return array{
     *     fields: list<array{name: string, value: string, hint: string|null}>,
     *     tracks: list<array{position: string, artist: string|null, title: string, credits: list<string>, duration: string|null}>
     * }
     */
    public function sheet(Release $release): array
    {
        $tracks = $release->tracks
            ->sortBy(fn (Track $track): array => [$track->disc_number ?? 1, $track->track_number ?? PHP_INT_MAX, $track->id])
            ->values();
        $artist = implode(' & ', ArtistCredits::names($release, ArtistRole::Primary));
        $fileType = $this->fileType($release);

        $fields = [
            ['Artist', $artist !== '' ? $artist : ($release->release_type === ReleaseType::Compilation ? 'Various' : ''), 'Featured artists go under Credits.'],
            ['Title', $this->title($release), null],
            ['Label', $release->label->name, null],
            ['Catalog number', $release->catalog_number ?: 'none', null],
            ['Format', 'File', null],
            ['Quantity', (string) $tracks->count(), 'For files, the number of tracks.'],
            ['Format descriptions', implode(', ', array_filter([$fileType, $release->release_type?->label()])), 'The file type is required.'],
            ['Format text', $fileType === 'MP3' ? '320 kbps' : '', $fileType === 'MP3' ? 'Discogs asks for the bitrate of an MP3. Check it.' : null],
            ['Country', $release->blocked_territories === null || $release->blocked_territories === [] ? 'Worldwide' : '', null],
            ['Released', $release->released_on?->toDateString() ?? '', null],
            ['Genre', (string) $release->genre, 'Choose from Discogs\' list.'],
            ['Style', (string) $release->subgenre, 'Choose from Discogs\' list.'],
            ['Barcode', (string) $release->upc, null],
            ['Phonographic Copyright (p)', (string) $release->p_line, 'A company: enter the name without the year.'],
            ['Copyright (c)', (string) $release->c_line, 'A company: enter the name without the year.'],
            ['Submission notes', $this->submissionNotes($release), 'Discogs needs a link to where the files are sold or downloaded.'],
        ];

        return [
            'fields' => array_values(array_map(
                fn (array $field): array => ['name' => $field[0], 'value' => $field[1], 'hint' => $field[2]],
                array_filter($fields, fn (array $field): bool => $field[1] !== ''),
            )),
            'tracks' => $this->tracklist(array_values($tracks->all()), $artist),
        ];
    }

    /**
     * The tracks with their position, "1" or "2-1" on a release with several
     * discs, and an artist only where it is not the release's.
     *
     * @param  list<Track>  $tracks  in order
     * @return list<array{position: string, artist: string|null, title: string, credits: list<string>, duration: string|null}>
     */
    private function tracklist(array $tracks, string $releaseArtist): array
    {
        $severalDiscs = count(array_unique(array_map(fn (Track $track): int => $track->disc_number ?? 1, $tracks))) > 1;
        $positions = [];
        $rows = [];

        foreach ($tracks as $track) {
            $disc = $track->disc_number ?? 1;
            $positions[$disc] = ($positions[$disc] ?? 0) + 1;
            $artist = implode(' & ', ArtistCredits::names($track, ArtistRole::Primary));

            $rows[] = [
                'position' => ($severalDiscs ? "{$disc}-" : '').$positions[$disc],
                'artist' => $artist !== '' && $artist !== $releaseArtist ? $artist : null,
                'title' => $this->title($track),
                'credits' => $this->credits($track),
                'duration' => $track->duration ? sprintf('%d:%02d', intdiv($track->duration, 60), $track->duration % 60) : null,
            ];
        }

        return $rows;
    }

    /**
     * "Remix – Example Artist", one line per role.
     *
     * @return list<string>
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

        return array_map(
            fn (string $role, array $people): string => $role.' – '.implode(', ', array_unique($people)),
            array_keys($names),
            $names,
        );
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
