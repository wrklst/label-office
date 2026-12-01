<?php

namespace App\Services\Airplay\Stations;

use Illuminate\Support\Str;

/**
 * MixID lists DJ sets and radio shows with the tracks recognised in them.
 * It is not in one country, and Google only shows its pages when asked
 * for the site itself. Its pages refuse programs, so a finding there is
 * known from the search result alone.
 */
class MixId extends StationDriver
{
    public function name(): string
    {
        return 'MixID';
    }

    public function region(): ?string
    {
        return null;
    }

    public function domains(): array
    {
        return ['mixid.fm'];
    }

    public function searchesEveryTrack(): bool
    {
        return true;
    }

    /**
     * The search service bills a search with "site:" as five.
     */
    public function queries(?string $artist, string $title): array
    {
        return [trim('site:mixid.fm '.($artist === null ? '' : "\"{$artist}\" ")."\"{$title}\"")];
    }

    /**
     * A set, or the page of this very track: the pages of other tracks,
     * artists, DJs, labels and festivals name it in their lists too.
     */
    public function coversTrack(string $path, string $title): bool
    {
        // ponytail: compares slugs as Laravel makes them; a title MixID slugs differently loses its track page, not its sets.
        return preg_match('#^/mixes/(?!(?:latest|new|popular)/?$)[^/]+/?$#', $path) === 1
            || (preg_match('#^/tracks/([^/]+)/?$#', $path, $page) === 1 && str_contains($page[1], Str::slug($title)));
    }
}
