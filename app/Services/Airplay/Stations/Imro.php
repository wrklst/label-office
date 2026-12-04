<?php

namespace App\Services\Airplay\Stations;

/**
 * The Irish society IMRO publishes the radio plays it could not match to
 * a work as one PDF for all stations, a row per play:
 * "148637586 TITLE  COMPOSER  PERFORMER  D25003  RNAG RADIO GENERAL".
 * The file is replaced with every distribution. A play on it was not
 * paid out, and the play kept from it says so.
 */
class Imro extends StationDriver
{
    /**
     * The names IMRO uses for the stations of RTÉ.
     *
     * @var array<string, string>
     */
    private const array STATIONS = [
        'RNAG' => 'RTÉ Raidió na Gaeltachta',
        'RTE RADIO 1' => 'RTÉ Radio 1',
        '2FM' => 'RTÉ 2FM',
        'LYRIC' => 'RTÉ lyric fm',
    ];

    public function name(): string
    {
        return 'IMRO';
    }

    public function region(): string
    {
        return 'IE';
    }

    public function domains(): array
    {
        return ['imro.ie'];
    }

    public function listPage(): string
    {
        return 'https://imro.ie/music-creators/royalties/';
    }

    /**
     * The list of commercials beside it names adverts, not recordings.
     */
    public function isList(string $url): bool
    {
        return preg_match('#/Unmatched-Performances[^/]*\.pdf$#i', $url) === 1;
    }

    public function note(): ?string
    {
        return __('On IMRO\'s list of unmatched performances: IMRO could not match this play to a registered work and did not distribute its royalties. It should have earned performing-right income for the writers and publishers; the writer\'s society can claim it with the IMRO identifier of its row, in the link below.');
    }

    public function describe(string $pageTitle, string $pageText, string $excerpt = ''): array
    {
        if (preg_match('/\bD\d{5}\s+(.+?)(?:\s+RADIO)?\s+GENERAL\b/u', $excerpt, $row) !== 1) {
            return [];
        }

        return ['station' => self::STATIONS[$row[1]] ?? $row[1]];
    }
}
