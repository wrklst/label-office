<?php

namespace App\Services\Reports;

use App\Models\PlayCount;
use App\Models\Transaction;
use App\Services\Royalties\ProfitabilityReport;
use App\Support\CurrentLabel;
use App\Support\Platforms;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as BaseBuilder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * The one report every page shows for its income: how it developed
 * month by month, which platforms it came from, what they paid per
 * stream, what kind of use it was and where it was. The same figures
 * for the whole label, a release, a track, an artist, an import or a
 * period, so they can be read the same way everywhere.
 *
 * @phpstan-type Platform array{
 *     key: string, name: string, position: int, total: float, streams: float, stream_total: float,
 *     downloads: float, download_total: float, other_units: float,
 *     plays: int|null, plays_from: string|null, plays_to: string|null, reported_streams: float|null,
 *     per_play: float|null, pending_plays: float|null, pending_total: float|null,
 *     series: array{total: array<int, float>, streams: array<int, float>, stream_total: array<int, float>, plays: array<int, float>, sold: array<int, float>},
 * }
 * @phpstan-type Mover array{id: int, label: string, total: float, streams: float, stream_total: float, sold: float, recent: float, before: float, series: array<int, float>}
 *
 * @phpstan-import-type Share from ProfitabilityReport
 *
 * @phpstan-type Figures array{
 *     income: float, expense: float, net: float, transactions: int, streams: float, stream_total: float, downloads: float, download_total: float, plays: int|null,
 *     payee_share: float|null, still_owed: float|null, label_result: float|null,
 * }
 * @phpstan-type Row array{
 *     id: int|string|null, label: string, hint: string|null, plays: float|null, streams: float, stream_total: float,
 *     downloads: float, download_total: float, other_total: float, income: float, expense: float, net: float,
 *     payee_share: float|null, still_owed: float|null, label_result: float|null,
 * }
 */
class IncomeReport
{
    /** How many months the small trend lines cover. */
    private const int TREND = 12;

    /**
     * @param  Builder<Transaction>  $transactions  Any selection; only its converted income counts.
     * @param  Builder<PlayCount>|null  $plays  What the platforms themselves counted for the same selection.
     * @param  'timestamp'|'paid_timestamp'  $dateColumn
     * @return array{
     *     months: list<string>,
     *     total: float,
     *     platforms: list<Platform>,
     *     kinds: list<array{key: string, label: string, total: float, units: float}>,
     *     regions: list<array{label: string|null, total: float, units: float}>,
     * }
     */
    public static function of(Builder $transactions, ?Builder $plays = null, string $dateColumn = 'timestamp'): array
    {
        $income = self::income($transactions);
        $month = self::month($dateColumn);

        $rows = $income->clone()->whereNotNull($dateColumn)
            ->selectRaw("{$month} as month, retailer, format, SUM(converted_total) as total, SUM(quantity) as units")
            ->groupByRaw("{$month}, retailer, format")->get();

        // A count over several days is booked in the month it ends. Only a count that lies inside one month can be
        // held against that month's statement: an export without dates is one count on the day it was uploaded.
        $ends = self::month('play_counts.period_end');
        $whole = self::month('play_counts.period_start')." = {$ends} AND NOT (play_counts.period_start = play_counts.period_end AND DATE(play_counts.period_end) = DATE(play_counts.created_at))";
        $counts = $plays?->clone()->toBase()
            ->selectRaw("{$ends} as month, platform, MIN(period_start) as starts, MAX(period_end) as ends, SUM(plays) as plays, SUM(CASE WHEN {$whole} THEN plays ELSE 0 END) as held")
            ->groupByRaw("{$ends}, platform")->get() ?? collect();

        // The months of the statements and of the counts: counts run ahead of statements, and the chart shows by how far.
        $months = self::between(collect([$rows->min('month'), $counts->min('month')])->filter()->min(), collect([$rows->max('month'), $counts->max('month')])->filter()->max());
        $place = array_flip($months);
        $order = array_flip(array_keys(Platforms::names()));
        $empty = array_fill(0, count($months), 0.0);
        $platforms = [];
        $kinds = [];

        foreach ($rows as $row) {
            $platform = Platforms::of($row->retailer);
            $kind = Platforms::kind($row->format);
            $total = (float) $row->total;
            $units = (float) $row->units;
            $at = $place[$row->month];

            $entry = $platforms[$platform['key']] ?? self::platform($platform['key'], $platform['name'], $order, $empty);
            $entry['total'] = self::sum($entry['total'], $total);
            $entry['series']['total'][$at] = self::sum($entry['series']['total'][$at], $total);

            if ($kind === Platforms::STREAMS) {
                $entry['streams'] = self::sum($entry['streams'], $units);
                $entry['stream_total'] = self::sum($entry['stream_total'], $total);
                $entry['series']['streams'][$at] = self::sum($entry['series']['streams'][$at], $units);
                $entry['series']['stream_total'][$at] = self::sum($entry['series']['stream_total'][$at], $total);
            } elseif ($kind === Platforms::DOWNLOADS) {
                $entry['downloads'] = self::sum($entry['downloads'], $units);
                $entry['download_total'] = self::sum($entry['download_total'], $total);
            } else {
                $entry['other_units'] = self::sum($entry['other_units'], $units);
            }

            if (in_array($kind, Platforms::SOLD, true)) {
                $entry['series']['sold'][$at] = self::sum($entry['series']['sold'][$at], $units);
            }

            $platforms[$platform['key']] = $entry;

            $kinds[$kind] ??= ['key' => $kind, 'label' => Platforms::KINDS[$kind], 'total' => 0.0, 'units' => 0.0];
            $kinds[$kind]['total'] = self::sum($kinds[$kind]['total'], $total);
            $kinds[$kind]['units'] = self::sum($kinds[$kind]['units'], $units);
        }

        $held = [];

        foreach ($counts as $counted) {
            $key = (string) $counted->platform;
            $entry = $platforms[$key] ?? self::platform($key, Platforms::names()[$key] ?? Platforms::of(null)['name'], $order, $empty);
            $at = $place[$counted->month];
            $first = substr((string) $counted->starts, 0, 10);
            $final = substr((string) $counted->ends, 0, 10);

            $entry['plays'] = (int) $entry['plays'] + (int) $counted->plays;
            $entry['plays_from'] = $entry['plays_from'] === null ? $first : min($entry['plays_from'], $first);
            $entry['plays_to'] = $entry['plays_to'] === null ? $final : max($entry['plays_to'], $final);
            $entry['series']['plays'][$at] = self::sum($entry['series']['plays'][$at], (float) $counted->plays);
            $held[$key][$at] = (float) $counted->held;
            $platforms[$key] = $entry;
        }

        $covered = $held === [] ? [] : self::statementMonths($dateColumn);

        foreach ($held as $key => $comparable) {
            $entry = $platforms[$key];
            $from = substr((string) $entry['plays_from'], 0, 7);
            $to = substr((string) $entry['plays_to'], 0, 7);
            $last = ($covered[$key] ?? []) === [] ? null : max(array_keys($covered[$key]));
            $reported = $paid = $counted = $pending = 0.0;

            foreach ($months as $at => $name) {
                // Statements are monthly, so the months the count touches are held against it.
                $reported = self::sum($reported, $name >= $from && $name <= $to ? $entry['series']['streams'][$at] : 0.0);

                if (isset($covered[$key][$name]) && ($comparable[$at] ?? 0.0) > 0) {
                    $paid = self::sum($paid, $entry['series']['stream_total'][$at]);
                    $counted = self::sum($counted, $comparable[$at]);
                } elseif ($last !== null && $name > $last) {
                    $pending = self::sum($pending, $comparable[$at] ?? 0.0);
                }
            }

            $entry['reported_streams'] = $reported;
            // What the statements paid for the plays counted in the months they cover: a month a statement has, in which
            // the selection was paid nothing, counts too, so plays under a platform's minimum lower the figure.
            $entry['per_play'] = $counted > 0 ? $paid / $counted : null;
            // What was counted after the platform's last statement is still to come, at that rate.
            $entry['pending_plays'] = $last === null ? null : $pending;
            $entry['pending_total'] = $last === null || $entry['per_play'] === null ? null : round($pending * $entry['per_play'], 4);
            $platforms[$key] = $entry;
        }

        $platforms = array_values($platforms);
        usort($platforms, fn (array $a, array $b): int => [$b['total'], $b['plays'] ?? 0] <=> [$a['total'], $a['plays'] ?? 0]);

        return [
            'months' => $months,
            'total' => round(array_sum(array_column($platforms, 'total')), 4),
            'platforms' => $platforms,
            // In the order of Platforms::KINDS, whatever the statements came in.
            'kinds' => array_values(array_filter(array_map(fn (string $kind): ?array => $kinds[$kind] ?? null, array_keys(Platforms::KINDS)))),
            'regions' => array_values($income->clone()->selectRaw('region as label, SUM(converted_total) as total, SUM(quantity) as units')
                ->groupBy('region')->orderByDesc('total')->limit(12)->get()
                ->map(fn ($row): array => ['label' => $row->label === null ? null : (string) $row->label, 'total' => round((float) $row->total, 4), 'units' => round((float) $row->units, 4)])
                ->all()),
        ];
    }

    /**
     * What a platform or society paid for, in the words of its statements,
     * the most first: Gramex names the broadcaster or the levy, Spotify
     * the subscription. Nothing where no line names a use.
     *
     * @param  Builder<Transaction>  $transactions  The lines of one platform: a use is named differently by each.
     * @return list<array{label: string|null, meaning: string|null, total: float, units: float}>
     */
    public static function uses(Builder $transactions): array
    {
        $uses = self::income($transactions)->selectRaw('usage_type as label, SUM(converted_total) as total, SUM(quantity) as units')
            ->groupBy('usage_type')->orderByDesc('total')->get();

        return $uses->whereNotNull('label')->isEmpty() ? [] : array_values($uses->map(fn ($row): array => [
            'label' => $row->label === null ? null : (string) $row->label,
            'meaning' => Platforms::USES[mb_strtolower((string) $row->label)] ?? null,
            'total' => round((float) $row->total, 4),
            'units' => round((float) $row->units, 4),
        ])->all());
    }

    /**
     * What the platforms counted themselves, in the shape of the income
     * report so it is drawn the same way: a platform's streams are its
     * counted plays, month by month, next to what the statements have
     * for the same months.
     *
     * @param  Builder<PlayCount>  $plays
     * @param  Builder<Transaction>  $transactions  The statements the counts are held against.
     * @return array{months: list<string>, total: float, platforms: list<Platform>, kinds: array{}, regions: array{}}
     */
    public static function plays(Builder $plays, Builder $transactions): array
    {
        // A count over several months is booked in the month it ends.
        $month = self::month('period_end');
        $rows = $plays->clone()->toBase()->selectRaw("{$month} as month, platform, SUM(plays) as plays")->groupByRaw("{$month}, platform")->get();
        $months = self::between($rows->min('month'), $rows->max('month'));
        $place = array_flip($months);
        $counted = [];
        $platforms = [];

        foreach ($rows as $row) {
            $counted[(string) $row->platform][$place[$row->month]] = (float) $row->plays;
        }

        foreach (self::of($transactions, $plays)['platforms'] as $compared) {
            if ($compared['plays'] !== null) {
                $entry = self::platform($compared['key'], $compared['name'], [$compared['key'] => $compared['position']], array_fill(0, count($months), 0.0));
                $entry['streams'] = (float) $compared['plays'];
                $entry['series']['streams'] = array_replace($entry['series']['streams'], $counted[$compared['key']] ?? []);

                $entry['plays'] = $compared['plays'];
                $entry['plays_from'] = $compared['plays_from'];
                $entry['plays_to'] = $compared['plays_to'];
                $entry['reported_streams'] = $compared['reported_streams'];
                $entry['per_play'] = $compared['per_play'];
                $entry['pending_plays'] = $compared['pending_plays'];
                $entry['pending_total'] = $compared['pending_total'];

                $platforms[] = $entry;
            }
        }

        usort($platforms, fn (array $a, array $b): int => $b['plays'] <=> $a['plays']);

        return ['months' => $months, 'total' => 0.0, 'platforms' => $platforms, 'kinds' => [], 'regions' => []];
    }

    /**
     * The main figures of a selection: what came in and went out, the
     * streams and downloads the statements paid for, and what the
     * platforms counted. The tiles of the dashboard, of the report and of
     * its PDF are these.
     *
     * @param  Builder<Transaction>  $transactions
     * @param  Builder<PlayCount>|null  $plays
     * @param  list<Share>|null  $shares  What the payees get of the selection and what of it is still owed (ProfitabilityReport::shares()); without it the figures say nothing of shares.
     * @return Figures
     */
    public static function figures(Builder $transactions, ?Builder $plays = null, ?array $shares = null): array
    {
        $figures = ['income' => 0.0, 'expense' => 0.0, 'net' => 0.0, 'transactions' => 0, 'streams' => 0.0, 'stream_total' => 0.0, 'downloads' => 0.0, 'download_total' => 0.0, 'plays' => null, 'payee_share' => null, 'still_owed' => null, 'label_result' => null];

        foreach ($transactions->clone()->toBase()->selectRaw('type, format, SUM(converted_total) as total, SUM(quantity) as units, COUNT(*) as entries')->groupBy('type', 'format')->get() as $row) {
            $figures['transactions'] += (int) $row->entries;

            if ($row->type === 'income') {
                $kind = Platforms::kind($row->format);
                $figures['income'] = self::sum($figures['income'], (float) $row->total);

                if ($kind === Platforms::STREAMS) {
                    $figures['streams'] = self::sum($figures['streams'], (float) $row->units);
                    $figures['stream_total'] = self::sum($figures['stream_total'], (float) $row->total);
                } elseif ($kind === Platforms::DOWNLOADS) {
                    $figures['downloads'] = self::sum($figures['downloads'], (float) $row->units);
                    $figures['download_total'] = self::sum($figures['download_total'], (float) $row->total);
                }
            } elseif ($row->type === 'expense') {
                $figures['expense'] = self::sum($figures['expense'], (float) $row->total);
            }
        }

        $figures['net'] = self::sum($figures['income'], $figures['expense']);
        $figures['plays'] = $plays === null ? null : (int) $plays->clone()->sum('plays');

        if ($shares !== null) {
            $figures = [...$figures, ...self::shared($shares)];
            $figures['label_result'] = self::sum($figures['net'], -$figures['payee_share']);
        }

        return $figures;
    }

    /**
     * What the payees get of a whole selection and what of it is still owed.
     *
     * @param  list<Share>  $shares
     * @return array{payee_share: float, still_owed: float}
     */
    public static function shared(array $shares): array
    {
        return [
            'payee_share' => self::sum(0.0, array_sum(array_map(fn (array $share): float => (float) $share['payee_share'], $shares))),
            'still_owed' => self::sum(0.0, array_sum(array_map(fn (array $share): float => (float) $share['still_owed'], $shares))),
        ];
    }

    /**
     * The catalogue of a selection side by side: for every release,
     * track, artist, month or year what the platforms counted, what the
     * statements paid for streams and for downloads, what else came in
     * and what it cost.
     *
     * Music with several artists counts for each of them, and the plays
     * of a track on several releases for each of those, so such rows add
     * up to more than the selection: its own total is figures().
     *
     * @param  Builder<Transaction>|null  $transactions  Without them the rows are those the shares have, with nothing but the shares in them: what the page asks for once it is shown.
     * @param  Builder<PlayCount>|null  $plays
     * @param  'release'|'track'|'artist'|'month'|'year'  $by
     * @param  'timestamp'|'paid_timestamp'  $dateColumn
     * @param  list<Share>|null  $shares  What the payees get of the selection, read by the same date column; a row then says what the label keeps of its net.
     * @return list<Row>
     */
    public static function catalogue(?Builder $transactions, ?Builder $plays, string $by, string $dateColumn = 'timestamp', ?array $shares = null): array
    {
        $dated = in_array($by, ['month', 'year'], true);
        $month = self::month($dateColumn);
        $counted = self::month('play_counts.period_end');
        // ponytail: every group of the selection is read and folded here; group and page in the database once a label has tens of thousands of tracks.
        $booked = $transactions === null ? collect() : $transactions->clone()->whereIn('type', ['income', 'expense'])->whereNotNull('converted_total')->toBase()
            ->selectRaw(($dated ? "{$month} as month" : 'release_id, track_id').', type, format, SUM(converted_total) as total, SUM(quantity) as units')
            ->groupByRaw(($dated ? $month : 'release_id, track_id').', type, format')->get();
        $played = $plays === null ? collect() : $plays->clone()->toBase()
            ->selectRaw(($dated ? "{$counted} as month" : 'track_id').', SUM(plays) as plays')->groupByRaw($dated ? $counted : 'track_id')->get();

        // Looked up by id; 0 stands for "none", which no record has.
        $tracks = $dated ? [] : DB::table('tracks')->whereIn('id', $booked->pluck('track_id')->concat($played->pluck('track_id'))->concat(array_column($shares ?? [], 'track_id'))->filter()->unique())
            ->get(['id', 'name', 'isrc', 'artist_id', 'label_id'])->keyBy('id')->all();

        if ($by === 'track') {
            // The first entry of a recording is the first the label has of it, not the first in this selection: a row keeps its place whatever the report is narrowed to, and whichever request reads it.
            $tracks += DB::table('tracks')->whereIn('label_id', array_unique(array_column($tracks, 'label_id')))->whereIn('isrc', array_filter(array_column($tracks, 'isrc')))
                ->get(['id', 'name', 'isrc', 'artist_id', 'label_id'])->keyBy('id')->all();
        }

        ksort($tracks);
        // Entries of one recording that were not merged are one row, under the first of them.
        $recording = [];

        foreach ($tracks as $track) {
            $recording[$track->isrc ?? "track {$track->id}"] ??= (int) $track->id;
        }

        $of = fn (?int $track): ?int => isset($tracks[$track ?? 0]) ? $recording[$tracks[$track]->isrc ?? "track {$track}"] : null;
        $onReleases = $by === 'release' ? self::linked('release_track', 'track_id', 'release_id', array_keys($tracks)) : [];
        $releases = DB::table('releases')->whereIn('id', $dated ? [] : $booked->pluck('release_id')->concat(array_merge(...array_values($onReleases)))->concat(array_column($shares ?? [], 'release_id'))->filter()->unique())
            ->get(['id', 'name', 'catalog_number', 'artist_id'])->keyBy('id')->all();
        $onTrack = $by === 'artist' ? self::linked('artist_track', 'track_id', 'artist_id', array_keys($tracks)) : [];
        $onRelease = $by === 'artist' ? self::linked('artist_release', 'release_id', 'artist_id', array_keys($releases)) : [];
        // Everyone a release and a track are by: their main artists and their further credits.
        $artistsOf = fn (?int $release, ?int $track): array => array_values(array_unique(array_filter([
            ($releases[$release ?? 0] ?? null)?->artist_id, ...($onRelease[$release ?? 0] ?? []),
            ($tracks[$track ?? 0] ?? null)?->artist_id, ...($onTrack[$track ?? 0] ?? []),
        ])));

        $rows = [];
        $blank = [
            'label' => '', 'hint' => null, 'plays' => $plays === null ? null : 0.0, 'streams' => 0.0, 'stream_total' => 0.0,
            'downloads' => 0.0, 'download_total' => 0.0, 'other_total' => 0.0, 'income' => 0.0, 'expense' => 0.0, 'net' => 0.0,
            'payee_share' => $shares === null ? null : 0.0, 'still_owed' => $shares === null ? null : 0.0, 'label_result' => null,
        ];

        foreach ($booked as $line) {
            $keys = match ($by) {
                'release' => [$line->release_id],
                'track' => [$of($line->track_id)],
                'artist' => $artistsOf($line->release_id, $line->track_id) ?: [null],
                'year' => [$line->month === null ? null : substr((string) $line->month, 0, 4)],
                default => [$line->month],
            };
            $kind = Platforms::kind($line->format);
            $total = (float) $line->total;

            foreach ($keys as $key) {
                $at = (string) $key;
                $rows[$at] ??= ['id' => $key, ...$blank];
                $rows[$at]['net'] = self::sum($rows[$at]['net'], $total);

                if ($line->type === 'expense') {
                    $rows[$at]['expense'] = self::sum($rows[$at]['expense'], $total);

                    continue;
                }

                $rows[$at]['income'] = self::sum($rows[$at]['income'], $total);

                if ($kind === Platforms::STREAMS) {
                    $rows[$at]['streams'] = self::sum($rows[$at]['streams'], (float) $line->units);
                    $rows[$at]['stream_total'] = self::sum($rows[$at]['stream_total'], $total);
                } elseif ($kind === Platforms::DOWNLOADS) {
                    $rows[$at]['downloads'] = self::sum($rows[$at]['downloads'], (float) $line->units);
                    $rows[$at]['download_total'] = self::sum($rows[$at]['download_total'], $total);
                } else {
                    $rows[$at]['other_total'] = self::sum($rows[$at]['other_total'], $total);
                }
            }
        }

        foreach ($played as $count) {
            $keys = match ($by) {
                'release' => ($onReleases[$count->track_id ?? 0] ?? []) ?: [null],
                'track' => [$of($count->track_id)],
                'artist' => $artistsOf(null, $count->track_id) ?: [null],
                'year' => [substr((string) $count->month, 0, 4)],
                default => [$count->month],
            };

            foreach ($keys as $key) {
                $at = (string) $key;
                $rows[$at] ??= ['id' => $key, ...$blank];
                $rows[$at]['plays'] = self::sum((float) $rows[$at]['plays'], (float) $count->plays);
            }
        }

        foreach ($shares ?? [] as $share) {
            $keys = match ($by) {
                'release' => [$share['release_id']],
                'track' => [$of($share['track_id'])],
                'artist' => $artistsOf($share['release_id'], $share['track_id']) ?: [null],
                'year' => [$share['month'] === null ? null : substr($share['month'], 0, 4)],
                default => [$share['month']],
            };

            foreach ($keys as $key) {
                $at = (string) $key;
                $rows[$at] ??= ['id' => $key, ...$blank];
                $rows[$at]['payee_share'] = self::sum((float) $rows[$at]['payee_share'], (float) $share['payee_share']);
                $rows[$at]['still_owed'] = self::sum((float) $rows[$at]['still_owed'], (float) $share['still_owed']);
            }
        }

        $artists = DB::table('artists')->whereIn('id', $by === 'artist' ? array_filter(array_keys($rows)) : array_filter(array_column([...$tracks, ...$releases], 'artist_id')))->pluck('name', 'id')->all();

        foreach ($rows as $at => $entry) {
            $record = match ($by) {
                'release' => $releases[$entry['id'] ?? 0] ?? null,
                'track' => $tracks[$entry['id'] ?? 0] ?? null,
                default => null,
            };
            $rows[$at]['label'] = match (true) {
                $record !== null => (string) $record->name,
                $by === 'artist' && $entry['id'] !== null => (string) ($artists[$entry['id']] ?? ''),
                $dated && $entry['id'] !== null => (string) $entry['id'],
                default => ['release' => 'No release', 'track' => 'Not on a track', 'artist' => 'No artist'][$by] ?? 'Without a date',
            };
            $rows[$at]['hint'] = isset($record->artist_id, $artists[$record->artist_id]) ? (string) $artists[$record->artist_id] : null;
            $rows[$at]['label_result'] = $entry['payee_share'] === null ? null : self::sum($entry['net'], -$entry['payee_share']);
        }

        $rows = array_values($rows);
        usort($rows, fn (array $a, array $b): int => $dated ? [$b['id'] ?? ''] <=> [$a['id'] ?? ''] : [$b['income'], $b['plays'] ?? 0] <=> [$a['income'], $a['plays'] ?? 0]);

        return $rows;
    }

    /**
     * The ids in one column of a link table, by the ids in the other.
     *
     * @param  array<int|string>  $ids
     * @return array<int|string, array<int>>
     */
    private static function linked(string $table, string $by, string $column, array $ids): array
    {
        return DB::table($table)->whereIn($by, $ids)->get([$by, $column])->groupBy($by)
            ->map(fn (Collection $links): array => $links->pluck($column)->map(fn (mixed $id): int => (int) $id)->all())->all();
    }

    /**
     * The tracks or releases that were played most, each with its last
     * twelve months of counted plays, as movers() has them for income.
     *
     * @param  Builder<PlayCount>  $plays
     * @param  'release_id'|'track_id'  $column
     * @return array{months: list<string>, rows: list<Mover>}
     */
    public static function playMovers(Builder $plays, string $column, int $limit = 12): array
    {
        // ponytail: a recording on several releases counts for the release of its first entry only, as the import matches it.
        $counted = $plays->clone()->toBase()->join('tracks', 'tracks.id', '=', 'play_counts.track_id');
        $id = $column === 'release_id' ? 'tracks.release_id' : 'tracks.id';
        $month = self::month('play_counts.period_end');
        $top = $counted->clone()->whereNotNull($id)->selectRaw("{$id} as id, SUM(play_counts.plays) as plays")->groupByRaw($id)->orderByDesc('plays')->limit($limit)->pluck('plays', 'id');
        $last = $counted->clone()->max('play_counts.period_end');

        if ($top->isEmpty() || $last === null) {
            return ['months' => [], 'rows' => []];
        }

        $end = CarbonImmutable::parse($last)->startOfMonth();
        $months = self::between($end->subMonths(self::TREND - 1)->format('Y-m'), $end->format('Y-m'));
        $place = array_flip($months);
        $names = DB::table($column === 'release_id' ? 'releases' : 'tracks')->whereIn('id', $top->keys())->pluck('name', 'id');
        $monthly = [];

        foreach ($counted->clone()->whereIn($id, $top->keys())->selectRaw("{$id} as id, {$month} as month, SUM(play_counts.plays) as plays")->groupByRaw("{$id}, {$month}")->get() as $row) {
            if (isset($place[$row->month])) {
                $monthly[(int) $row->id][$place[$row->month]] = (float) $row->plays;
            }
        }

        $rows = [];

        foreach ($top as $key => $total) {
            $series = array_replace(array_fill(0, self::TREND, 0.0), $monthly[(int) $key] ?? []);
            $rows[] = [
                'id' => (int) $key, 'label' => (string) ($names[$key] ?? ''), 'total' => (float) $total, 'streams' => 0.0, 'stream_total' => 0.0, 'sold' => 0.0,
                // The last three months against the three before them.
                'recent' => (float) array_sum(array_slice($series, -3)), 'before' => (float) array_sum(array_slice($series, -6, 3)), 'series' => $series,
            ];
        }

        return ['months' => $months, 'rows' => $rows];
    }

    /**
     * The releases or tracks of a selection that earned most, each with
     * its last twelve months, to see what is still moving.
     *
     * @param  Builder<Transaction>  $transactions
     * @param  'release_id'|'track_id'  $column
     * @param  'timestamp'|'paid_timestamp'  $dateColumn
     * @return array{months: list<string>, rows: list<Mover>}
     */
    public static function movers(Builder $transactions, string $column, int $limit = 12, string $dateColumn = 'timestamp'): array
    {
        $income = self::income($transactions)->whereNotNull($column)->whereNotNull($dateColumn);
        $month = self::month($dateColumn);
        $top = $income->clone()->selectRaw("{$column} as id, SUM(converted_total) as total")->groupBy($column)->orderByDesc('total')->limit($limit)->pluck('total', 'id');
        $last = $income->clone()->max($dateColumn);

        if ($top->isEmpty() || $last === null) {
            return ['months' => [], 'rows' => []];
        }

        $end = CarbonImmutable::parse($last)->startOfMonth();
        $months = self::between($end->subMonths(self::TREND - 1)->format('Y-m'), $end->format('Y-m'));
        $place = array_flip($months);
        $names = DB::table($column === 'release_id' ? 'releases' : 'tracks')->whereIn('id', $top->keys())->pluck('name', 'id');
        $found = [];

        foreach ($top as $id => $total) {
            $found[(int) $id] = [
                'id' => (int) $id, 'label' => (string) ($names[$id] ?? ''), 'total' => round((float) $total, 4),
                'streams' => 0.0, 'stream_total' => 0.0, 'sold' => 0.0, 'recent' => 0.0, 'before' => 0.0, 'series' => array_fill(0, self::TREND, 0.0),
            ];
        }

        $rows = $income->clone()->whereIn($column, $top->keys())
            ->selectRaw("{$column} as id, {$month} as month, format, SUM(converted_total) as total, SUM(quantity) as units")
            ->groupByRaw("{$column}, {$month}, format")->get();

        foreach ($rows as $row) {
            $entry = $found[(int) $row->id] ?? null;

            if ($entry === null) {
                continue;
            }

            $kind = Platforms::kind($row->format);

            if ($kind === Platforms::STREAMS) {
                $entry['streams'] = self::sum($entry['streams'], (float) $row->units);
                $entry['stream_total'] = self::sum($entry['stream_total'], (float) $row->total);
            } elseif (in_array($kind, Platforms::SOLD, true)) {
                $entry['sold'] = self::sum($entry['sold'], (float) $row->units);
            }

            $at = $place[$row->month] ?? null;

            if ($at !== null) {
                $entry['series'][$at] = self::sum($entry['series'][$at], (float) $row->total);

                // The last three months against the three before them.
                if ($at >= self::TREND - 3) {
                    $entry['recent'] = self::sum($entry['recent'], (float) $row->total);
                } elseif ($at >= self::TREND - 6) {
                    $entry['before'] = self::sum($entry['before'], (float) $row->total);
                }
            }

            $found[(int) $row->id] = $entry;
        }

        return ['months' => $months, 'rows' => array_values($found)];
    }

    /**
     * The months the label's statements have streams of each platform
     * for, whatever a report is narrowed to: a track that was paid
     * nothing in a month a statement covers was not paid, and is not
     * still waiting for its statement.
     *
     * Reading them goes through every line of the label, on every page
     * that shows a count, so they are remembered until a line is added or
     * removed.
     *
     * @param  'timestamp'|'paid_timestamp'  $dateColumn
     * @return array<string, array<string, true>> Month names by platform key.
     */
    private static function statementMonths(string $dateColumn): array
    {
        $state = Transaction::query()->toBase()->selectRaw('MAX(id) as newest, COUNT(*) as entries')->first();
        $label = app(CurrentLabel::class)->id();

        // ponytail: a line whose date or platform is edited keeps the key; ten minutes later the months are read anew.
        return Cache::remember("statement-months:{$label}:{$dateColumn}:{$state?->newest}:{$state?->entries}", 600, function () use ($dateColumn): array {
            $month = self::month($dateColumn);
            $covered = [];

            foreach (self::income(Transaction::query())->whereNotNull($dateColumn)->where('quantity', '>', 0)->selectRaw("{$month} as month, retailer, format")->distinct()->get() as $row) {
                if (Platforms::kind($row->format) === Platforms::STREAMS) {
                    $covered[Platforms::of($row->retailer)['key']][(string) $row->month] = true;
                }
            }

            return $covered;
        });
    }

    /**
     * @param  Builder<Transaction>  $transactions
     */
    private static function income(Builder $transactions): BaseBuilder
    {
        // Lines not converted to the label's currency yet count nowhere.
        return $transactions->clone()->where('type', 'income')->whereNotNull('converted_total')->toBase();
    }

    /**
     * @param  array<string, int>  $order
     * @param  array<int, float>  $empty
     * @return Platform
     */
    private static function platform(string $key, string $name, array $order, array $empty): array
    {
        return [
            'key' => $key, 'name' => $name,
            // Its place decides its colour: fixed for known platforms, and always the same for any other name.
            'position' => $order[$key] ?? count($order) + crc32($key) % 24,
            'total' => 0.0, 'streams' => 0.0, 'stream_total' => 0.0, 'downloads' => 0.0, 'download_total' => 0.0, 'other_units' => 0.0,
            'plays' => null, 'plays_from' => null, 'plays_to' => null, 'reported_streams' => null,
            'per_play' => null, 'pending_plays' => null, 'pending_total' => null,
            'series' => ['total' => $empty, 'streams' => $empty, 'stream_total' => $empty, 'plays' => $empty, 'sold' => $empty],
        ];
    }

    /**
     * Added up without the noise floats gather: 0.1 + 0.2 is 0.3 here.
     */
    private static function sum(float $a, float $b): float
    {
        return round($a + $b, 4);
    }

    /**
     * Every month from one to another, as "2026-03".
     *
     * @return list<string>
     */
    private static function between(?string $first, ?string $last): array
    {
        if ($first === null || $last === null) {
            return [];
        }

        $months = [];

        for ($month = CarbonImmutable::parse($first.'-01'); $month->format('Y-m') <= $last; $month = $month->addMonth()) {
            $months[] = $month->format('Y-m');
        }

        return $months;
    }

    /**
     * @param  literal-string  $column
     * @return literal-string
     */
    public static function month(string $column): string
    {
        return DB::connection()->getDriverName() === 'sqlite' ? "strftime('%Y-%m', {$column})" : "DATE_FORMAT({$column}, '%Y-%m')";
    }
}
