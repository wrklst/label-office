<?php

namespace App\Services\Catalog;

use App\Models\PlayCount;
use App\Models\Track;
use App\Services\Imports\PlayCountImport;
use App\Support\Platforms;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Where a platform writes the title of a track differently from the
 * catalog: a typo that went out with a delivery is on every platform it
 * went to, and stays there until the distributor corrects it. What a
 * platform writes is known from its play counts.
 */
class PlatformTitles
{
    /**
     * The titles platforms use that are not the track's own, by track,
     * for the current label. Only the newest title of each platform
     * counts: an older one may have been corrected since.
     *
     * ponytail: reads every play count of the label, grouped by the database; keep the result per label when a catalog has millions of them. A spelling that is meant to differ cannot be accepted yet; add that when one shows up.
     *
     * @param  array<int|string>|null  $trackIds  Null for every track.
     * @return Collection<array-key, list<array{title: string, platforms: list<string>, seen: string}>> By track id, without the tracks every platform writes as the catalog does.
     */
    public static function differing(?array $trackIds = null): Collection
    {
        $newest = PlayCount::query()->whereNotNull('track_id')
            ->when($trackIds !== null, fn (Builder $query) => $query->whereIn('track_id', $trackIds))
            ->groupBy('track_id', 'platform', 'track_name')
            ->selectRaw('track_id, platform, track_name, max(period_end) as seen')
            ->toBase()->get()
            ->sortByDesc('seen')->unique(fn (object $row): string => "{$row->track_id}|{$row->platform}");

        $tracks = Track::query()->whereIn('id', $newest->pluck('track_id')->unique())->get(['id', 'name', 'version'])->keyBy('id');

        return $newest
            ->filter(fn (object $row): bool => $tracks->has($row->track_id) && ! self::isTitleOf($tracks[$row->track_id], $row->track_name))
            ->groupBy('track_id')
            ->map(fn (Collection $rows): array => array_values($rows->groupBy(fn (object $row): string => self::readable($row->track_name))
                ->map(fn (Collection $rows, string $title): array => [
                    'title' => $title,
                    'platforms' => array_values($rows->map(fn (object $row): string => Platforms::names()[$row->platform] ?? $row->platform)->unique()->sort()->all()),
                    'seen' => substr((string) $rows->max('seen'), 0, 10),
                ])->all()));
    }

    /**
     * Whether a platform's title is the track's: whatever the case and
     * punctuation, and with the version left out or added, which
     * platforms keep in a field of its own.
     */
    private static function isTitleOf(Track $track, string $title): bool
    {
        $theirs = PlayCountImport::plain(self::readable($title));
        $ours = PlayCountImport::plain($track->name);

        return str_starts_with(PlayCountImport::plain("{$track->name} {$track->version}").' ', "{$theirs} ") || str_starts_with("{$theirs} ", "{$ours} ");
    }

    /**
     * Exports write special characters as HTML entities.
     */
    private static function readable(string $title): string
    {
        return html_entity_decode($title, ENT_QUOTES | ENT_HTML5);
    }
}
