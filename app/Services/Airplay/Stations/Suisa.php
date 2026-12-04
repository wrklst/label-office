<?php

namespace App\Services\Airplay\Stations;

/**
 * The Swiss performing right society SUISA publishes its inquiry list:
 * the works that were used but are documented incompletely, so their
 * royalties are held back. An Excel workbook with a row per work and
 * writer: work number, title and "FAMILYNAME GIVENNAME (role)". The
 * list of films beside it names productions without a cue sheet.
 */
class Suisa extends StationDriver
{
    public function name(): string
    {
        return 'SUISA';
    }

    public function region(): string
    {
        return 'CH';
    }

    public function domains(): array
    {
        return ['suisa.ch'];
    }

    public function listPage(): string
    {
        return 'https://www.suisa.ch/de/Musikschaffende/Werkanmeldung/Inquiry-List.html';
    }

    public function isList(string $url): bool
    {
        return preg_match('#Inquiry[ -]List[ -]Music[^/]*\.xlsx$#i', rawurldecode($url)) === 1;
    }

    public function listsWriters(): bool
    {
        return true;
    }

    public function note(): string
    {
        return __('On SUISA\'s inquiry list of incompletely documented works: SUISA holds back the royalties of this work until it is registered completely. The writer, or the writer\'s society, can claim them from SUISA with the work number at the start of its row, in the link below.');
    }
}
