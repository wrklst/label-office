<?php

namespace App\Services\Reports;

use App\Models\PlayCount;
use App\Models\Track;
use App\Models\Transaction;
use App\Support\Platforms;
use Carbon\CarbonImmutable;

/**
 * What Spotify's minimum costs the label: since April 2024 Spotify pays
 * nothing for a track with fewer than 1,000 plays in the past twelve
 * months. The plays Spotify counted, from imported play counts, are held
 * against the plays its statements paid, month by month, before and since;
 * the plays not paid are valued at what Spotify paid per play on the
 * label's statements in the same months.
 *
 * @phpstan-type Span array{from: string, until: string, counted: int, paid: int}
 * @phpstan-type Minimum array{since: string, plays: int, before: Span|null, after: Span, unpaid: int, income: float, per_play: float, lost: float, tracks_counted: int, tracks_under: int, tracks: list<array{id: int, name: string, plays_last_year: int, unpaid: int, lost: float}>}
 */
final class SpotifyMinimum
{
    /** The first month Spotify paid nothing for tracks under the minimum. */
    public const string SINCE = '2024-04';

    /** Plays a track needs in the past twelve months to be paid at all. */
    public const int PLAYS = 1000;

    /** Tracks listed, those that lost the most first. */
    private const int LISTED = 30;

    /**
     * @return Minimum|null Null until Spotify's own count and its statements share a month since the minimum.
     */
    public static function of(): ?array
    {
        $retailers = Transaction::query()->where('type', 'income')->distinct()->pluck('retailer')
            ->filter(fn (?string $retailer): bool => Platforms::of($retailer)['key'] === 'spotify')->values()->all();
        $paidMonth = IncomeReport::month('timestamp');
        // As the play report: a count over several days is booked in the month it ends.
        $countedMonth = IncomeReport::month('period_end');
        // An export without dates is stored as one count on the day it was uploaded: not a month to hold against a statement.
        $dated = fn ($query) => $query->whereRaw('NOT (period_start = period_end AND period_end = DATE(created_at))');
        $paid = Transaction::query()->toBase()->where('type', 'income')->whereIn('retailer', $retailers)
            ->selectRaw("{$paidMonth} as month, SUM(quantity) as plays, SUM(converted_total) as income")->groupByRaw($paidMonth)->get()->keyBy('month');
        $counted = PlayCount::query()->toBase()->where('platform', 'spotify')->tap($dated)
            ->selectRaw("{$countedMonth} as month, SUM(plays) as plays")->groupByRaw($countedMonth)->pluck('plays', 'month');
        // Only months both sides have: statements arrive months late, and counts start when someone imported them.
        $months = array_values(array_intersect(array_map(strval(...), $paid->keys()->all()), array_map(strval(...), $counted->keys()->all())));
        sort($months);
        $span = function (array $months) use ($paid, $counted): ?array {
            return $months === [] ? null : [
                'from' => $months[0],
                'until' => $months[count($months) - 1],
                'counted' => (int) array_sum(array_map(fn (string $month): int => (int) $counted[$month], $months)),
                'paid' => (int) array_sum(array_map(fn (string $month): int => (int) $paid[$month]->plays, $months)),
            ];
        };
        $after = $span(array_values(array_filter($months, fn (string $month): bool => $month >= self::SINCE)));

        if ($after === null || $after['paid'] === 0) {
            return null;
        }

        $income = array_sum(array_map(fn (string $month): float => (float) $paid[$month]->income, array_filter($months, fn (string $month): bool => $month >= self::SINCE)));
        $perPlay = $income / $after['paid'];
        $from = "{$after['from']}-01";
        $until = CarbonImmutable::parse("{$after['until']}-01")->endOfMonth()->toDateString();

        $countedByTrack = PlayCount::query()->toBase()->where('platform', 'spotify')->whereNotNull('track_id')->tap($dated)->whereBetween('period_end', [$from, $until])
            ->selectRaw('track_id, SUM(plays) as plays')->groupBy('track_id')->pluck('plays', 'track_id');
        $paidByTrack = Transaction::query()->toBase()->where('type', 'income')->whereIn('retailer', $retailers)->whereNotNull('track_id')->whereBetween('timestamp', [$from, "{$until} 23:59:59"])
            ->selectRaw('track_id, SUM(quantity) as plays')->groupBy('track_id')->pluck('plays', 'track_id');
        $lastDay = PlayCount::query()->where('platform', 'spotify')->tap($dated)->max('period_end');
        $lastYear = PlayCount::query()->toBase()->where('platform', 'spotify')->whereNotNull('track_id')->tap($dated)
            ->where('period_end', '>', CarbonImmutable::parse((string) $lastDay)->subYear()->toDateString())
            ->selectRaw('track_id, SUM(plays) as plays')->groupBy('track_id')->pluck('plays', 'track_id');
        $names = Track::query()->whereIn('id', $countedByTrack->keys())->pluck('name', 'id');
        $tracks = [];

        foreach ($countedByTrack as $id => $plays) {
            if ((int) ($lastYear[$id] ?? 0) >= self::PLAYS || ! isset($names[$id])) {
                continue;
            }

            $unpaid = max(0, (int) $plays - (int) ($paidByTrack[$id] ?? 0));
            $tracks[] = ['id' => (int) $id, 'name' => (string) $names[$id], 'plays_last_year' => (int) ($lastYear[$id] ?? 0), 'unpaid' => $unpaid, 'lost' => round($unpaid * $perPlay, 2)];
        }

        usort($tracks, fn (array $a, array $b): int => $b['unpaid'] <=> $a['unpaid']);
        $unpaid = max(0, $after['counted'] - $after['paid']);

        return [
            'since' => self::SINCE,
            'plays' => self::PLAYS,
            'before' => $span(array_values(array_filter($months, fn (string $month): bool => $month < self::SINCE))),
            'after' => $after,
            'unpaid' => $unpaid,
            'income' => round($income, 2),
            'per_play' => $perPlay,
            'lost' => round($unpaid * $perPlay, 2),
            'tracks_counted' => count($countedByTrack),
            'tracks_under' => count($tracks),
            'tracks' => array_slice($tracks, 0, self::LISTED),
        ];
    }
}
