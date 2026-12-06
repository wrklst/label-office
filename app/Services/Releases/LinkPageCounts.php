<?php

namespace App\Services\Releases;

use App\Models\LinkPage;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * How often link pages are opened and their links followed.
 *
 * The public page does not write to the tables of the application:
 * opening it or following a link adds one to a number that waits outside
 * the database, and the scheduler writes what has gathered there into
 * `link_page_hits` once a minute. So a page that is opened a thousand
 * times in a minute costs the database a handful of writes, and the
 * numbers shown are at most a minute behind. Only an installation that
 * has nothing but its database writes each count at once, as does any
 * while the place the numbers wait in does not answer.
 *
 * Only numbers are kept, one per page, day and link: nothing about a
 * visitor, so nobody can be told apart or followed. A listening link
 * counts the same way how often each of its tracks is played and
 * downloaded.
 */
class LinkPageCounts
{
    /** What a play and a download of a track are counted under, followed by the id of the track. */
    public const string PLAY = 'play:';

    public const string DOWNLOAD = 'download:';

    /** How long a number waits at most; one that is never written goes after that. */
    private const int WAIT_SECONDS = 2 * 86400;

    /**
     * Count the page being opened once more today, or with a name one of
     * its links being followed.
     */
    public static function count(LinkPage $page, string $linkName = ''): void
    {
        $day = today()->toDateString();

        try {
            $waiting = self::waiting();

            if ($waiting !== null) {
                $key = self::key($page->id, $day, $linkName);

                // Not every store starts a number that is not there yet when it is told to add to it.
                $waiting->add($key, 0, self::WAIT_SECONDS);
                $waiting->increment($key);
                // Marked after counting, and the mark is taken before the numbers are: a count is never left behind unmarked.
                $waiting->put(self::marker($page->id), true, self::WAIT_SECONDS);

                return;
            }
        } catch (Throwable) {
            // Where the numbers wait does not answer: the count is written at once below, so it is not lost and the page still opens.
        }

        self::add($page->id, $day, $linkName, 1);
    }

    /**
     * Write the numbers that wait into the table.
     *
     * @return int How many numbers were written.
     */
    public static function write(): int
    {
        $waiting = self::waiting();
        $written = 0;

        if ($waiting === null) {
            return 0;
        }

        // ponytail: asks for the mark of every page each minute, and a count that arrives between reading a number
        // and clearing it, or for a link renamed in that minute, is lost. Keep a list of the marked pages and take
        // the numbers in one step once there are many thousands of pages or every single count matters.
        foreach (LinkPage::query()->withoutGlobalScope('label')->lazyById(500) as $page) {
            if ($waiting->pull(self::marker($page->id)) === null) {
                continue;
            }

            // A count from just before midnight is still written after it.
            foreach ([today()->toDateString(), today()->subDay()->toDateString()] as $day) {
                foreach (['', ...array_column($page->links(), 'name'), ...self::trackNames($page)] as $linkName) {
                    $hits = (int) $waiting->pull(self::key($page->id, $day, $linkName));

                    if ($hits > 0) {
                        self::add($page->id, $day, $linkName, $hits);
                        $written++;
                    }
                }
            }
        }

        return $written;
    }

    /**
     * How often the page was opened and its links followed, in all and
     * in the last 30 days, and the same for each link by its name.
     *
     * A listening link has the plays and downloads of its tracks beside
     * them, by track id.
     *
     * @return array{visits: int, visits_recent: int, clicks: int, clicks_recent: int, links: list<array{name: string, clicks: int, clicks_recent: int}>, plays: int, plays_recent: int, downloads: int, tracks: array<int, array{plays: int, downloads: int}>}
     */
    public static function of(LinkPage $page): array
    {
        $rows = DB::table('link_page_hits')->where('link_page_id', $page->id)
            ->selectRaw('link_name, SUM(hits) as hits_total, SUM(CASE WHEN counted_on >= ? THEN hits ELSE 0 END) as hits_recent', [today()->subDays(29)->toDateString()])
            ->groupBy('link_name')->orderByDesc('hits_total')->orderBy('link_name')->get();
        // ponytail: a link the label itself names "play:12" would be taken for a track; nobody names a link so.
        [$heard, $links] = $rows->where('link_name', '<>', '')->partition(fn (object $row): bool => preg_match('/^(play|download):\d+$/', (string) $row->link_name) === 1);
        $plays = $heard->filter(fn (object $row): bool => str_starts_with((string) $row->link_name, self::PLAY));
        $downloads = $heard->filter(fn (object $row): bool => str_starts_with((string) $row->link_name, self::DOWNLOAD));
        $tracks = [];

        foreach ($heard as $row) {
            [$kind, $trackId] = explode(':', (string) $row->link_name);
            $tracks[(int) $trackId] ??= ['plays' => 0, 'downloads' => 0];
            $tracks[(int) $trackId][$kind === 'play' ? 'plays' : 'downloads'] = (int) $row->hits_total;
        }

        return [
            'visits' => (int) $rows->where('link_name', '')->sum('hits_total'),
            'visits_recent' => (int) $rows->where('link_name', '')->sum('hits_recent'),
            'clicks' => (int) $links->sum('hits_total'),
            'clicks_recent' => (int) $links->sum('hits_recent'),
            'links' => array_values($links->map(fn (object $row): array => [
                'name' => (string) $row->link_name,
                'clicks' => (int) $row->hits_total,
                'clicks_recent' => (int) $row->hits_recent,
            ])->all()),
            'plays' => (int) $plays->sum('hits_total'),
            'plays_recent' => (int) $plays->sum('hits_recent'),
            'downloads' => (int) $downloads->sum('hits_total'),
            'tracks' => $tracks,
        ];
    }

    /**
     * Where the numbers wait until they are written: in Redis where the
     * installation has it, else in its cache. Not where the cache is the
     * database itself: a number waiting there would cost the database more
     * than writing it at once, so there is nowhere to wait.
     */
    private static function waiting(): ?Repository
    {
        return match (true) {
            config('queue.default') === 'redis' => Cache::store('redis'),
            config('cache.default') !== 'database' => Cache::store(),
            default => null,
        };
    }

    /**
     * Add to the number of a page, a day and a link in the table.
     */
    private static function add(int $pageId, string $day, string $linkName, int $hits): void
    {
        $number = ['link_page_id' => $pageId, 'counted_on' => $day, 'link_name' => self::name($linkName)];

        // Two statements where one could do: adding to a number that may not be there yet is worded differently by each database.
        DB::table('link_page_hits')->insertOrIgnore([...$number, 'hits' => 0]);
        DB::table('link_page_hits')->where($number)->increment('hits', $hits);
    }

    /**
     * What the plays and downloads of a listening link's tracks may wait under.
     *
     * @return list<string>
     */
    private static function trackNames(LinkPage $page): array
    {
        if (! $page->listening) {
            return [];
        }

        return array_values(DB::table('release_track')->where('release_id', $page->release_id)->pluck('track_id')
            ->flatMap(fn (int $trackId): array => [self::PLAY.$trackId, self::DOWNLOAD.$trackId])->all());
    }

    private static function key(int $pageId, string $day, string $linkName): string
    {
        return "link-page-hits:{$pageId}:{$day}:".md5(self::name($linkName));
    }

    /**
     * Says that numbers of this page wait.
     */
    private static function marker(int $pageId): string
    {
        return "link-page-hits:waiting:{$pageId}";
    }

    /**
     * The name of a link as the table has room for it.
     */
    private static function name(string $linkName): string
    {
        return mb_substr($linkName, 0, 100);
    }
}
