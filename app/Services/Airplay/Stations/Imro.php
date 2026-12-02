<?php

namespace App\Services\Airplay\Stations;

/**
 * The Irish society IMRO publishes the radio plays it could not match to
 * a work as one PDF for all stations, a row per play:
 * "148637586 TITLE  COMPOSER  PERFORMER  D25003  RNAG RADIO GENERAL".
 * The file is replaced with every distribution.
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

    public function listsManyTracks(): bool
    {
        return true;
    }

    public function describe(string $pageTitle, string $pageText, string $excerpt = ''): array
    {
        if (preg_match('/\bD\d{5}\s+(.+?)(?:\s+RADIO)?\s+GENERAL\b/u', $excerpt, $row) !== 1) {
            return [];
        }

        return ['station' => self::STATIONS[$row[1]] ?? $row[1]];
    }
}
