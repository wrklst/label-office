<?php

namespace App\Services\Airplay\Stations;

/**
 * The Finnish neighbouring rights society Gramex publishes the plays of
 * recordings it could not identify as Excel workbooks, one for radio and
 * one for other uses, a row per recording: main artist, title, ISRC,
 * label, catalog number, country and year of recording, GramexID and
 * the number of plays.
 */
class Gramex extends StationDriver
{
    public function name(): string
    {
        return 'Gramex';
    }

    public function region(): string
    {
        return 'FI';
    }

    public function domains(): array
    {
        return ['gramex.fi'];
    }

    public function listPage(): string
    {
        return 'https://www.gramex.fi/tunnistamattomat-soittotapahtumat/';
    }

    public function isList(string $url): bool
    {
        return preg_match('#/wp-content/uploads/[^?]*\.xlsx$#i', $url) === 1;
    }

    public function note(): string
    {
        return __('On Gramex\'s list of unidentified plays: Gramex Finland could not identify this recording and did not pay for its plays. They should have earned neighbouring rights income for the label and the performers; register the recording with Gramex, or have your neighbouring rights collector claim it there, with the GramexID of its row, in the link below.');
    }
}
