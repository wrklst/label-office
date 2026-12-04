<?php

namespace App\Services\Airplay\Stations;

/**
 * The German performing right society GEMA publishes, as section 29 of
 * the German collecting societies act asks, the works of a distribution
 * whose rightsholders it could not determine or locate, as an Excel
 * workbook with a row per work and writer: work number, title, role,
 * family name and given name. The two lists beside it name people GEMA
 * cannot reach, not works.
 */
class Gema extends StationDriver
{
    public function name(): string
    {
        return 'GEMA';
    }

    public function region(): string
    {
        return 'DE';
    }

    public function domains(): array
    {
        return ['gema.de'];
    }

    public function listPage(): string
    {
        return 'https://www.gema.de/en/help/gema/income/questions-and-answers/cases-not-been-possible-to-determine-locate-the-rightsholder-of-a-distribution';
    }

    public function isList(string $url): bool
    {
        return preg_match('#/documents/d/guest/liste_gj[^/]*$#i', $url) === 1;
    }

    public function listsWriters(): bool
    {
        return true;
    }

    public function note(): string
    {
        return __('On GEMA\'s list of works whose rightsholders it could not determine or locate: GEMA holds royalties of a distribution for a writer or publisher of this work and did not pay them out. The writer, or the writer\'s society, can claim them from GEMA with the work number at the start of its row, in the link below.');
    }
}
