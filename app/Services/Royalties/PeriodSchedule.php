<?php

namespace App\Services\Royalties;

use App\Models\Period;
use Carbon\CarbonImmutable;

/**
 * Which periods a label creates next. How often it settles and how it
 * names its periods is read off the periods it has: "2025Q3" is followed
 * by "2025Q4", not by "2025 Q4" and not by a half year.
 *
 * @phpstan-type Proposal array{name: string, starts_on: string, ends_on: string}
 */
class PeriodSchedule
{
    /** @var list<string> The calendar spans a period can cover, shortest first. */
    public const array RHYTHMS = ['month', 'quarter', 'half', 'year'];

    /**
     * The rhythm of the label's newest period that covers one calendar
     * span, the period following the latest one in each rhythm, and the
     * periods of the label's rhythm that have ended since the latest one.
     * A label without a period is proposed the last full span and has
     * nothing due: how often it settles is its choice with the first one.
     *
     * @return array{rhythm: string, next: array<string, Proposal>, due: list<Proposal>}
     */
    public static function plan(): array
    {
        $periods = Period::query()->orderByDesc('ends_on')->get();
        $latest = $periods->first();
        $today = CarbonImmutable::today();

        /** @var array<string, Period> $patterns The newest period of each rhythm, newest rhythm first. */
        $patterns = [];

        foreach ($periods as $period) {
            if ($rhythm = self::rhythmOf($period)) {
                $patterns[$rhythm] ??= $period;
            }
        }

        $rhythm = array_key_first($patterns) ?? 'quarter';
        $next = [];

        foreach (self::RHYTHMS as $candidate) {
            $start = $latest ? $latest->ends_on->addDay() : self::start($candidate, self::start($candidate, $today)->subDay());
            $next[$candidate] = self::proposal($candidate, $start, $patterns[$candidate] ?? null);
        }

        $due = [];
        $start = $latest?->ends_on->addDay();

        // ponytail: 24 at a time bounds the loop for a latest period long ago; the rest is due again after creating these.
        while ($start && count($due) < 24 && self::end($rhythm, $start)->lt($today)) {
            $due[] = self::proposal($rhythm, $start, $patterns[$rhythm] ?? null);
            $start = self::end($rhythm, $start)->addDay();
        }

        return ['rhythm' => $rhythm, 'next' => $next, 'due' => $due];
    }

    /**
     * The rhythm a period was made in, when it covers exactly one calendar span.
     */
    private static function rhythmOf(Period $period): ?string
    {
        return array_find(
            self::RHYTHMS,
            fn (string $rhythm): bool => $period->starts_on->isSameDay(self::start($rhythm, $period->starts_on))
                && $period->ends_on->isSameDay(self::end($rhythm, $period->starts_on)),
        );
    }

    /**
     * A period from the given day to the end of the calendar span it lies in.
     *
     * @return Proposal
     */
    private static function proposal(string $rhythm, CarbonImmutable $start, ?Period $pattern): array
    {
        return [
            'name' => self::name($rhythm, $start, $pattern),
            'starts_on' => $start->toDateString(),
            'ends_on' => self::end($rhythm, $start)->toDateString(),
        ];
    }

    /**
     * The name of the pattern with its year and its month, quarter or half
     * replaced, when it has both; otherwise "2026-07", "2026 Q3", "2026 H2" or "2026".
     */
    private static function name(string $rhythm, CarbonImmutable $start, ?Period $pattern): string
    {
        $unit = fn (CarbonImmutable $date): string => match ($rhythm) {
            'month' => $date->format('m'),
            'quarter' => 'Q'.$date->quarter,
            'half' => 'H'.($date->month <= 6 ? 1 : 2),
            default => '',
        };

        if ($pattern) {
            $year = (string) $pattern->starts_on->year;
            $replace = array_filter([$year => (string) $start->year, $unit($pattern->starts_on) => $unit($start)]);

            // The month has to stand outside the year: "2012 Dec" has no "12" of its own.
            if (str_contains($pattern->name, $year) && ($unit($start) === '' || str_contains(str_replace($year, '', $pattern->name), $unit($pattern->starts_on)))) {
                return strtr($pattern->name, $replace);
            }
        }

        return rtrim($start->year.($rhythm === 'month' ? '-' : ' ').$unit($start));
    }

    /**
     * The first day of the calendar span the date lies in.
     */
    private static function start(string $rhythm, CarbonImmutable $date): CarbonImmutable
    {
        return match ($rhythm) {
            'month' => $date->startOfMonth(),
            'quarter' => $date->startOfQuarter(),
            'half' => $date->startOfYear()->addMonths($date->month <= 6 ? 0 : 6),
            default => $date->startOfYear(),
        };
    }

    /**
     * The last day of the calendar span the date lies in.
     */
    private static function end(string $rhythm, CarbonImmutable $date): CarbonImmutable
    {
        $end = match ($rhythm) {
            'month' => $date->endOfMonth(),
            'quarter' => $date->endOfQuarter(),
            'half' => $date->month <= 6 ? $date->startOfYear()->addMonths(5)->endOfMonth() : $date->endOfYear(),
            default => $date->endOfYear(),
        };

        return $end->startOfDay();
    }
}
