<?php

namespace App\Services\Airplay\Stations;

/**
 * The German neighbouring rights society GVL publishes the broadcasts it
 * could not assign to a registered recording, one PDF per distribution
 * year for sound recordings (SR) and one for video clips (VC), a row per
 * broadcast: "7917180 Sound Recordings  example artist  example track
 * Example Composer  DEABC2600001  13.03.2024 BR Fernsehen". A year's PDF
 * of sound recordings has some 200,000 rows and 300 MB.
 */
class Gvl extends StationDriver
{
    public function name(): string
    {
        return 'GVL';
    }

    public function region(): string
    {
        return 'DE';
    }

    public function domains(): array
    {
        return ['gvl.de'];
    }

    public function listPage(): string
    {
        return 'https://gvl.de/en/rights-holders/distribution/non-assignable-broadcast-reports';
    }

    public function isList(string $url): bool
    {
        return preg_match('#/GVL_Unallocated_Usages_[^/]*\.pdf$#i', $url) === 1;
    }

    public function note(): string
    {
        return __('On GVL\'s list of unallocated usages: GVL could not assign this broadcast to a registered recording and did not pay for it. It should have earned neighbouring rights income for the label and the performers; register the recording with GVL, or have your neighbouring rights collector claim it there, with the GVL identifier at the start of its row, in the link below.');
    }

    /**
     * The broadcaster is what follows the day of the first usage.
     */
    public function describe(string $pageTitle, string $pageText, string $excerpt = ''): array
    {
        return preg_match('/\b\d{2}\.\d{2}\.\d{4}\s+(\S.*)$/mu', $excerpt, $row) === 1 ? ['station' => trim($row[1])] : [];
    }
}
