<?php

namespace App\Services\Catalog;

use App\Models\Label;
use App\Models\Release;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * The days of a label's releases: the day a release comes out and the
 * day its pre-order starts. The calendar page shows them month by month,
 * and the feed hands them to a calendar application.
 */
class ReleaseCalendar
{
    /** How far back the feed reaches: a calendar application has no use for the whole catalogue. */
    private const int FEED_MONTHS_BACK = 12;

    /**
     * The releases of a label with a day from $from on, and up to $to when given.
     *
     * @return Collection<int, Release>
     */
    public static function releases(int $labelId, CarbonImmutable $from, ?CarbonImmutable $to = null): Collection
    {
        $within = function (Builder $query, string $column) use ($from, $to): void {
            $query->whereDate($column, '>=', $from)->when($to, fn (Builder $query) => $query->whereDate($column, '<=', $to));
        };

        return Release::query()->withoutGlobalScope('label')->where('label_id', $labelId)
            ->where(fn (Builder $query) => $query->where(fn (Builder $query) => $within($query, 'released_on'))->orWhere(fn (Builder $query) => $within($query, 'preorder_on')))
            ->with(['artist' => fn ($query) => $query->withoutGlobalScope('label')])
            ->orderBy('released_on')->orderBy('id')->get();
    }

    /**
     * One entry per day of these releases within the range, earliest first.
     *
     * @param  Collection<int, Release>  $releases
     * @return list<array{date: string, kind: 'release'|'preorder', id: int, name: string, catalog_number: string|null, artist: string|null}>
     */
    public static function entries(Collection $releases, CarbonImmutable $from, ?CarbonImmutable $to = null): array
    {
        $entries = [];

        foreach ($releases as $release) {
            foreach (['release' => $release->released_on, 'preorder' => $release->preorder_on] as $kind => $day) {
                if ($day === null || $day->lt($from->startOfDay()) || ($to !== null && $day->gt($to->endOfDay()))) {
                    continue;
                }

                $entries[] = [
                    'date' => $day->toDateString(),
                    'kind' => $kind,
                    'id' => $release->id,
                    'name' => $release->name,
                    'catalog_number' => $release->catalog_number,
                    'artist' => $release->artist?->name,
                ];
            }
        }

        usort($entries, fn (array $a, array $b): int => [$a['date'], $a['id']] <=> [$b['date'], $b['id']]);

        return $entries;
    }

    /**
     * The feed of a label as an iCalendar file: every day from a year
     * ago on, each as an event that lasts the day.
     */
    public static function ics(Label $label): string
    {
        $from = CarbonImmutable::today()->subMonths(self::FEED_MONTHS_BACK);
        $host = (string) parse_url((string) config('app.url'), PHP_URL_HOST);
        $stamp = now()->utc()->format('Ymd\THis\Z');
        $lines = ['BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//Label Office//Release calendar//EN', 'CALSCALE:GREGORIAN', 'METHOD:PUBLISH', 'X-WR-CALNAME:'.self::text("{$label->name} releases")];

        foreach (self::entries(self::releases($label->id, $from), $from) as $entry) {
            $day = CarbonImmutable::parse($entry['date']);
            $title = ($entry['artist'] === null ? '' : "{$entry['artist']} – ").$entry['name'].($entry['catalog_number'] === null ? '' : " ({$entry['catalog_number']})");

            array_push(
                $lines,
                'BEGIN:VEVENT',
                "UID:{$entry['kind']}-{$entry['id']}@{$host}",
                "DTSTAMP:{$stamp}",
                'DTSTART;VALUE=DATE:'.$day->format('Ymd'),
                'DTEND;VALUE=DATE:'.$day->addDay()->format('Ymd'),
                'SUMMARY:'.self::text($entry['kind'] === 'preorder' ? "Pre-order: {$title}" : $title),
                'URL:'.route('releases.show', $entry['id']),
                'END:VEVENT',
            );
        }

        $lines[] = 'END:VCALENDAR';

        return implode("\r\n", array_map(self::fold(...), $lines))."\r\n";
    }

    /**
     * A text as the format wants it: its own signs marked as text.
     */
    private static function text(string $text): string
    {
        return strtr($text, ['\\' => '\\\\', ';' => '\;', ',' => '\,', "\r\n" => '\n', "\n" => '\n', "\r" => '\n']);
    }

    /**
     * A line of the file is at most 75 bytes long: a longer one goes on
     * in the next line after a space, and no character is cut in half.
     */
    private static function fold(string $line): string
    {
        $parts = [];

        while (strlen($line) > 75) {
            $parts[] = $part = mb_strcut($line, 0, 74, 'UTF-8');
            $line = substr($line, strlen($part));
        }

        return implode("\r\n ", [...$parts, $line]);
    }
}
