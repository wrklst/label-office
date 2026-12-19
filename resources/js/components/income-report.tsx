import { Link, useHttp, usePage } from '@inertiajs/react';
import { ArrowUpRight, ChartColumn, FileDown } from 'lucide-react';
import { useEffect, useState } from 'react';
import type { ComponentProps, ReactNode } from 'react';
import { Amount } from '@/components/amount';
import { EmptyState, Panel, Stat, StatRow } from '@/components/page';
import { PlatformIcon } from '@/components/platform-icon';
import { RecordLink, recordLinkClass } from '@/components/record-link';
import { GREY, SegmentedBar, colourAt } from '@/components/segmented-bar';
import { SortableHead } from '@/components/sortable-head';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Skeleton } from '@/components/ui/skeleton';
import {
    Table,
    TableBody,
    TableCell,
    TableFooter,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import {
    HIDDEN_MONEY,
    compact,
    count,
    country,
    date,
    decimal,
    money,
    moneyHidden,
    month,
    percent,
    quantity,
} from '@/lib/format';
import { useTableSort } from '@/hooks/use-table-sort';
import { cn } from '@/lib/utils';
import { index as playCounts } from '@/routes/play-counts';
import {
    columns as rememberColumns,
    index as reports,
    pdf as reportPdf,
    shares as reportShares,
} from '@/routes/reports';

export type Report = {
    months: string[];
    total: number;
    platforms: {
        key: string;
        name: string;
        position: number;
        total: number;
        streams: number;
        stream_total: number;
        downloads: number;
        download_total: number;
        other_units: number;
        plays: number | null;
        plays_from: string | null;
        plays_to: string | null;
        reported_streams: number | null;
        /** What the statements paid for streams, for every play counted in the months they cover. */
        per_play: number | null;
        /** Plays counted after the platform's last statement, and what they should bring at that rate. */
        pending_plays: number | null;
        pending_total: number | null;
        series: {
            total: number[];
            streams: number[];
            stream_total: number[];
            plays: number[];
            /** Downloads and records sold, by the count of the statements. */
            sold: number[];
        };
    }[];
    kinds: { key: string; label: string; total: number; units: number }[];
    regions: { label: string | null; total: number; units: number }[];
};

export type Movers = {
    months: string[];
    rows: {
        id: number;
        label: string;
        total: number;
        streams: number;
        stream_total: number;
        /** Downloads and physical items, by the count of the statements. */
        sold: number;
        recent: number;
        before: number;
        series: number[];
    }[];
};

/** The main figures of a selection, as IncomeReport::figures() has them. */
export type Figures = {
    income: number;
    expense: number;
    net: number;
    transactions: number;
    streams: number;
    stream_total: number;
    downloads: number;
    download_total: number;
    plays: number | null;
    /** What the payees get of the net under their contracts, what they are still owed, and what the label keeps of the net. Null where shares are not worked out. */
    payee_share: number | null;
    still_owed: number | null;
    label_result: number | null;
};

/** One release, track, artist, month or year of the catalogue. */
export type CatalogueRow = {
    id: number | string | null;
    label: string;
    hint: string | null;
    plays: number | null;
    streams: number;
    stream_total: number;
    downloads: number;
    download_total: number;
    other_total: number;
    income: number;
    expense: number;
    net: number;
    payee_share: number | null;
    still_owed: number | null;
    label_result: number | null;
};

type Shared = { payee_share: number; still_owed: number };

/**
 * What the shares add to the figures of a selection and to the rows of
 * its catalogue. A row the page has and this has not is one with no
 * share; a row only this has holds nothing but what is still owed.
 */
export type Shares = {
    figures: Shared;
    rows: (Pick<CatalogueRow, 'id' | 'label' | 'hint'> & Shared)[];
};

/**
 * What the payees get of a selection, what of it is still owed and what
 * the label keeps. It is the slowest part of a report, so the page is
 * shown without it and asks for it then, and again whenever the
 * selection changes. Undefined while it is on its way, null when it
 * could not be read.
 */
export function useShares(
    query: Record<string, string | number>,
): Shares | null | undefined {
    const address = reportShares.url({ query });
    const [loaded, setLoaded] = useState<{
        address: string;
        shares: Shares | null;
    }>();

    useEffect(() => {
        const request = new AbortController();

        fetch(address, {
            headers: { Accept: 'application/json' },
            signal: request.signal,
        })
            .then((response) => (response.ok ? response.json() : null))
            .then((shares: Shares | null) => setLoaded({ address, shares }))
            .catch(() => {
                if (!request.signal.aborted) {
                    setLoaded({ address, shares: null });
                }
            });

        return () => request.abort();
    }, [address]);

    // What was read for another selection is not this one's.
    return loaded?.address === address ? loaded.shares : undefined;
}

/** The figures and the rows of a selection with the shares that came after them. */
export function withShares(
    figures: Figures,
    rows: CatalogueRow[],
    shares: Shares | null | undefined,
): { figures: Figures; rows: CatalogueRow[] } {
    if (!shares) {
        return { figures, rows };
    }

    const of = new Map(shares.rows.map((row) => [String(row.id), row]));
    const known = new Set(rows.map((row) => String(row.id)));
    const counted = rows.some((row) => row.plays !== null);
    // What the label keeps is the net less the share, rounded as the report adds money up.
    const shared = (net: number, share?: Shared) => ({
        payee_share: share?.payee_share ?? 0,
        still_owed: share?.still_owed ?? 0,
        label_result: Math.round((net - (share?.payee_share ?? 0)) * 1e4) / 1e4,
    });

    return {
        figures: { ...figures, ...shared(figures.net, shares.figures) },
        rows: [
            ...rows.map((row) => ({
                ...row,
                ...shared(row.net, of.get(String(row.id))),
            })),
            // What a payee is owed beyond their earnings can be where nothing was earned.
            ...shares.rows
                .filter((row) => !known.has(String(row.id)))
                .map((row) => ({
                    id: row.id,
                    label: row.label,
                    hint: row.hint,
                    plays: counted ? 0 : null,
                    streams: 0,
                    stream_total: 0,
                    downloads: 0,
                    download_total: 0,
                    other_total: 0,
                    income: 0,
                    expense: 0,
                    net: 0,
                    ...shared(0, row),
                })),
        ],
    };
}

export type Grouping = 'release' | 'track' | 'artist' | 'month' | 'year';

type Platform = Report['platforms'][number];
type Href = ComponentProps<typeof Link>['href'];
type Metric = 'total' | 'sold' | 'streams' | 'rate';

const METRICS: { key: Metric; label: string }[] = [
    { key: 'total', label: 'Income' },
    { key: 'sold', label: 'Sold' },
    { key: 'streams', label: 'Streams' },
    { key: 'rate', label: 'Per stream' },
];

/** At most this many platforms get a colour of their own in a chart; the rest is "Other". */
const SHOWN = 8;

/** How many platforms a page that gives a glimpse lists by what they paid. */
const LISTED = 10;

const MOVING =
    'transition-[height,width,opacity] duration-500 ease-out motion-reduce:transition-none';

/** A line is uncovered from left to right when it first shows. */
const WIPING =
    'transition-[clip-path] duration-700 ease-out motion-reduce:transition-none';

/** What one stream paid, or nothing where no stream was counted. */
function rate(income: number, streams: number): number | null {
    return streams > 0 ? income / streams : null;
}

/**
 * The plays counted since each platform's last statement, and what they
 * should bring at what a counted play paid so far: an estimate.
 */
export function pending(report: Report): { plays: number; total: number } {
    return report.platforms.reduce(
        (sum, platform) => ({
            plays: sum.plays + (platform.pending_plays ?? 0),
            total: sum.total + (platform.pending_total ?? 0),
        }),
        { plays: 0, total: 0 },
    );
}

/**
 * A row of buttons to switch between views, or to switch several things
 * on and off when `pressed` is a list.
 */
export function Segments<T extends string>({
    label,
    options,
    pressed,
    onPress,
    className,
}: {
    /** What the buttons switch, for screen readers. */
    label: string;
    options: { key: T; label: string }[];
    pressed: T | T[];
    onPress: (key: T) => void;
    className?: string;
}) {
    return (
        <div
            role="group"
            aria-label={label}
            className={cn(
                'inline-flex flex-wrap rounded-md border p-0.5 text-xs',
                className,
            )}
        >
            {options.map((entry) => {
                const on = Array.isArray(pressed)
                    ? pressed.includes(entry.key)
                    : pressed === entry.key;

                return (
                    <button
                        key={entry.key}
                        type="button"
                        aria-pressed={on}
                        onClick={() => onPress(entry.key)}
                        className={cn(
                            'rounded px-2.5 py-1 transition-colors',
                            on
                                ? 'bg-foreground text-background'
                                : 'text-muted-foreground hover:text-foreground',
                        )}
                    >
                        {entry.label}
                    </button>
                );
            })}
        </div>
    );
}

/** False for the first frame, so bars and lines start empty and grow in. */
function useGrown(): boolean {
    const [grown, setGrown] = useState(false);

    useEffect(() => {
        const frame = requestAnimationFrame(() => setGrown(true));

        return () => cancelAnimationFrame(frame);
    }, []);

    return grown;
}

function Dot({ colour }: { colour: string }) {
    return (
        <span
            aria-hidden
            className="size-2.5 shrink-0 rounded-sm"
            style={{ backgroundColor: colour }}
        />
    );
}

/** The dashed line of what the platforms counted, as its legend shows it. */
function CountedMark() {
    return (
        <span
            aria-hidden
            className="w-3 shrink-0 border-t-2 border-dashed border-foreground"
        />
    );
}

/**
 * A small line of how a figure went month by month. Months without a
 * figure break the line.
 */
export function Sparkline({
    values,
    label,
    className,
}: {
    values: (number | null)[];
    label: string;
    className?: string;
}) {
    const grown = useGrown();
    const known = values.filter((value) => value !== null);
    const peak = Math.max(...known, 0);

    if (known.length < 2 || peak <= 0) {
        return null;
    }

    const step = 100 / (values.length - 1);
    const path = values
        .map((value, at) =>
            value === null
                ? null
                : `${values[at - 1] === null || at === 0 || values[at - 1] === undefined ? 'M' : 'L'}${(at * step).toFixed(2)},${(22 - (value / peak) * 20).toFixed(2)}`,
        )
        .filter((point) => point !== null)
        .join(' ');

    return (
        <svg
            role="img"
            aria-label={label}
            viewBox="0 0 100 24"
            preserveAspectRatio="none"
            className={cn('h-6 w-24 text-chart-1', WIPING, className)}
            style={{ clipPath: `inset(0 ${grown ? 0 : 100}% 0 0)` }}
        >
            <path
                d={path}
                fill="none"
                stroke="currentColor"
                strokeWidth={2}
                strokeLinejoin="round"
                strokeLinecap="round"
                vectorEffect="non-scaling-stroke"
            />
        </svg>
    );
}

/**
 * The months of a report as a chart: income, what was sold or the
 * streams stacked by platform, or what a stream paid as one line per
 * platform.
 */
function Development({
    report,
    shown,
    colours,
    pointed,
    point,
    only,
    href,
}: {
    report: Report;
    shown: Platform[];
    colours: Map<string, string>;
    pointed: string | null;
    point: (key: string | null) => void;
    /** Show this one figure and no switch. */
    only?: Metric;
    /** Where the name of a platform in the legend leads. */
    href?: (platform: Platform) => Href;
}) {
    const grown = useGrown();
    const [metric, setMetric] = useState<Metric>(only ?? 'total');
    const [month_, setMonth] = useState<number | null>(null);
    const months = report.months;
    const others = report.platforms.filter(
        (platform) => !shown.includes(platform),
    );
    const sum = (
        list: Platform[],
        series: 'total' | 'streams' | 'sold',
        at: number,
    ) =>
        list.reduce(
            (total, platform) => total + platform.series[series][at],
            0,
        );
    // Streams and what was sold are counts; the other two are money.
    const counts = metric === 'streams' || metric === 'sold';
    const series = counts ? metric : 'total';
    const parts = [
        ...shown.map((platform) => ({
            key: platform.key,
            platform,
            name: platform.name,
            colour: colours.get(platform.key) as string,
            values: platform.series[series],
            rates: platform.series.stream_total.map((income, at) =>
                rate(income, platform.series.streams[at]),
            ),
        })),
        ...(others.length > 0
            ? [
                  {
                      key: 'other',
                      platform: null,
                      name: `Other (${others.length})`,
                      colour: GREY,
                      values: months.map((_, at) => sum(others, series, at)),
                      rates: months.map((_, at) =>
                          rate(
                              others.reduce(
                                  (total, platform) =>
                                      total + platform.series.stream_total[at],
                                  0,
                              ),
                              sum(others, 'streams', at),
                          ),
                      ),
                  },
              ]
            : []),
    ];
    const totals = months.map((_, at) =>
        parts.reduce((total, part) => total + Math.max(part.values[at], 0), 0),
    );
    // What the platforms counted themselves is drawn over the streams the statements paid for.
    const counted =
        metric === 'streams' && !only
            ? months.map((_, at) =>
                  report.platforms.reduce(
                      (total, platform) => total + platform.series.plays[at],
                      0,
                  ),
              )
            : [];
    const lines =
        metric === 'rate'
            ? parts.map((part) => ({
                  key: part.key,
                  colour: part.colour,
                  values: part.rates,
              }))
            : counted.some((value) => value > 0)
              ? [
                    {
                        key: 'counted',
                        colour: 'currentColor',
                        values: counted.map((value) =>
                            value > 0 ? value : null,
                        ),
                    },
                ]
              : [];
    const highest = Math.max(
        ...(metric === 'rate' ? [] : totals),
        ...lines.flatMap((line) => line.values.map(Number)),
        0,
    );
    // A count has no half: its scale ends on an even number, so the line in the middle is a whole number too.
    const peak = counts ? Math.ceil(highest / 2) * 2 : highest;
    const every = Math.ceil(months.length / 12);
    const figure = (value: number | null) =>
        value === null
            ? '–'
            : counts
              ? quantity(Math.round(value))
              : money(value, undefined, metric === 'rate');

    return (
        <div className="grid gap-3">
            <div className="flex flex-wrap items-center justify-between gap-2">
                <Segments
                    label="What the chart shows"
                    options={METRICS}
                    pressed={metric}
                    onPress={setMetric}
                    className={only && 'invisible'}
                />
                <span className="text-xs text-muted-foreground tabular-nums">
                    {month_ === null
                        ? `${month(months[0])} – ${month(months[months.length - 1])}`
                        : month(months[month_])}
                </span>
            </div>

            <div
                data-development={metric}
                className="relative h-56"
                onMouseLeave={() => setMonth(null)}
            >
                <div className="pointer-events-none absolute inset-x-0 top-0 bottom-5 flex flex-col justify-between">
                    {[1, 0.5, 0].map((line) => (
                        <div
                            key={line}
                            className="flex items-center gap-2 text-[10px] text-muted-foreground tabular-nums"
                        >
                            <span className="w-12 shrink-0 text-right">
                                {!counts && moneyHidden()
                                    ? HIDDEN_MONEY
                                    : metric === 'rate'
                                      ? decimal(peak * line, 4)
                                      : compact(peak * line)}
                            </span>
                            <span className="h-px flex-1 bg-border" />
                        </div>
                    ))}
                </div>

                <div className="absolute inset-y-0 right-0 left-14 flex gap-0.5">
                    {months.map((name, at) => (
                        <div
                            key={name}
                            data-month={name}
                            onMouseEnter={() => setMonth(at)}
                            className={cn(
                                'flex min-w-0 flex-1 flex-col',
                                month_ === at && 'bg-muted/60',
                            )}
                        >
                            {/* The line between two parts is drawn inside the upper one: a gap between them would add to the height, and a column would end above the line its sum belongs on. */}
                            <div className="flex min-h-0 flex-1 flex-col-reverse px-[12%] pt-1.5">
                                {metric !== 'rate' &&
                                    parts.map((part) => (
                                        <div
                                            key={part.key}
                                            onMouseEnter={() => point(part.key)}
                                            onMouseLeave={() => point(null)}
                                            className={cn(
                                                'w-full shrink-0 shadow-[inset_0_-1px_0_var(--card)] first:rounded-b-none first:shadow-none last:rounded-t',
                                                MOVING,
                                                pointed !== null &&
                                                    pointed !== part.key &&
                                                    'opacity-25',
                                            )}
                                            style={{
                                                height: `${grown && peak > 0 ? (Math.max(part.values[at], 0) / peak) * 100 : 0}%`,
                                                backgroundColor: part.colour,
                                            }}
                                        />
                                    ))}
                            </div>
                            <span className="h-5 pt-1 text-[10px] text-muted-foreground">
                                {/* A label may be wider than its column: it is centred under it and not cut. */}
                                <span className="relative left-1/2 inline-block -translate-x-1/2 whitespace-nowrap">
                                    {at % every === 0 ? month(name) : ''}
                                </span>
                            </span>
                        </div>
                    ))}
                </div>

                {lines.length > 0 && (
                    <svg
                        role="img"
                        aria-label={
                            metric === 'rate'
                                ? 'What a stream paid, month by month, by platform'
                                : 'What the platforms counted, month by month'
                        }
                        data-lines={metric === 'rate' ? 'rate' : 'counted'}
                        viewBox="0 0 100 100"
                        preserveAspectRatio="none"
                        className={cn(
                            'pointer-events-none absolute top-1.5 left-14 h-[calc(100%-1.625rem)] w-[calc(100%-3.5rem)] text-foreground',
                            WIPING,
                        )}
                        style={{
                            clipPath: `inset(-4px ${grown ? -4 : 100}% -4px -4px)`,
                        }}
                    >
                        {lines.map((line) => {
                            // Each month sits over its column; a month alone between gaps is a dot.
                            const path = line.values
                                .map((value, at) =>
                                    value === null || peak <= 0
                                        ? null
                                        : `${at === 0 || line.values[at - 1] === null ? 'M' : 'L'}${(((at + 0.5) / months.length) * 100).toFixed(2)},${(100 - (value / peak) * 100).toFixed(2)} l0,0`,
                                )
                                .filter((entry) => entry !== null)
                                .join(' ');

                            return (
                                <path
                                    key={line.key}
                                    d={path}
                                    fill="none"
                                    stroke={line.colour}
                                    strokeWidth={2}
                                    strokeDasharray={
                                        line.key === 'counted'
                                            ? '5 4'
                                            : undefined
                                    }
                                    strokeLinejoin="round"
                                    strokeLinecap="round"
                                    vectorEffect="non-scaling-stroke"
                                    className={cn(
                                        'transition-opacity',
                                        pointed !== null &&
                                            pointed !== line.key &&
                                            'opacity-15',
                                    )}
                                />
                            );
                        })}
                    </svg>
                )}

                {month_ !== null && (
                    <div
                        role="status"
                        className={cn(
                            'pointer-events-none absolute top-0 z-10 w-56 rounded-lg border bg-popover p-2.5 text-xs text-popover-foreground shadow-md',
                            month_ < months.length / 2 ? 'right-0' : 'left-14',
                        )}
                    >
                        <div className="mb-1.5 flex items-baseline justify-between gap-3 font-medium">
                            <span>{month(months[month_])}</span>
                            {metric !== 'rate' && (
                                <span className="tabular-nums">
                                    {figure(totals[month_])}
                                </span>
                            )}
                        </div>
                        <ul className="grid gap-1">
                            {parts
                                .filter((part) =>
                                    metric === 'rate'
                                        ? part.rates[month_] !== null
                                        : part.values[month_] > 0,
                                )
                                .map((part) => (
                                    <li
                                        key={part.key}
                                        className="flex items-center gap-1.5"
                                    >
                                        <Dot colour={part.colour} />
                                        <span className="min-w-0 flex-1 truncate">
                                            {part.name}
                                        </span>
                                        <span className="tabular-nums">
                                            {figure(
                                                metric === 'rate'
                                                    ? part.rates[month_]
                                                    : part.values[month_],
                                            )}
                                        </span>
                                    </li>
                                ))}
                            {(counted[month_] ?? 0) > 0 && (
                                <li className="mt-0.5 flex items-center gap-1.5 border-t pt-1.5">
                                    <CountedMark />
                                    <span className="min-w-0 flex-1 truncate">
                                        Counted by the platforms
                                    </span>
                                    <span className="tabular-nums">
                                        {quantity(counted[month_])}
                                    </span>
                                </li>
                            )}
                        </ul>
                    </div>
                )}
            </div>

            <ul className="flex flex-wrap gap-x-4 gap-y-1 text-xs">
                {parts.map((part) => (
                    <li
                        key={part.key}
                        onMouseEnter={() => point(part.key)}
                        onMouseLeave={() => point(null)}
                        className={cn(
                            'flex items-center gap-1.5 transition-opacity',
                            pointed !== null &&
                                pointed !== part.key &&
                                'opacity-40',
                        )}
                    >
                        <Dot colour={part.colour} />
                        {part.platform && (
                            <PlatformIcon
                                platform={part.key}
                                name={part.name}
                            />
                        )}
                        {part.platform && href ? (
                            <Link
                                href={href(part.platform)}
                                className={recordLinkClass}
                            >
                                {part.name}
                            </Link>
                        ) : (
                            part.name
                        )}
                    </li>
                ))}
                {lines[0]?.key === 'counted' && (
                    <li className="flex items-center gap-1.5">
                        <CountedMark />
                        Counted by the platforms
                    </li>
                )}
            </ul>
        </div>
    );
}

/** Rows ranked by their figure, each with a bar of its share of the largest and a note beside the figure. */
function Ranked({
    rows,
}: {
    rows: { label: ReactNode; total: number; note: string }[];
}) {
    const grown = useGrown();
    const peak = Math.max(...rows.map((row) => row.total), 0);

    return (
        <ul data-ranked className="grid gap-2.5">
            {rows.map((row, position) => (
                <li key={position} className="grid gap-1 text-sm">
                    <div className="flex items-baseline justify-between gap-3">
                        <span className="min-w-0 truncate">{row.label}</span>
                        <span className="flex shrink-0 items-baseline gap-3">
                            <span className="text-xs text-muted-foreground tabular-nums">
                                {row.note}
                            </span>
                            <Amount value={row.total} />
                        </span>
                    </div>
                    <div className="h-1.5 overflow-hidden rounded-full bg-muted">
                        <div
                            className={cn(
                                'h-full rounded-full bg-chart-1',
                                MOVING,
                            )}
                            style={{
                                width: `${grown && peak > 0 ? Math.max((row.total / peak) * 100, 0) : 0}%`,
                            }}
                        />
                    </div>
                </li>
            ))}
        </ul>
    );
}

/**
 * What to list of what a platform paid for: releases where it sells
 * copies, as whole albums are on no track, and tracks where it pays for
 * plays, or where the report is of one release.
 */
export function ranked(
    platform: Platform | undefined,
    release: unknown,
): Grouping {
    const sold =
        platform?.series.sold.reduce((total, units) => total + units, 0) ?? 0;

    return !release && sold > (platform?.streams ?? 0) ? 'release' : 'track';
}

/** One thing a platform paid for, in the words of its statements. */
export type Use = {
    /** Null for the lines that do not name it. */
    label: string | null;
    /** What the word means, where it does not say so itself. */
    meaning: string | null;
    total: number;
    units: number;
};

/**
 * What one platform or society paid for, the most first: the broadcaster
 * or the levy Gramex names, the kind of subscription Spotify does. A use
 * leads to everything it was paid for.
 * Nothing is shown where the statements do not say.
 */
export function PaidFor({
    platform,
    of,
    uses,
    href,
}: {
    platform: string;
    /** Where a use leads. */
    href: (use: string) => Href;
    /** The track, release or artist the report is narrowed to as well. */
    of?: string;
    uses: Use[];
}) {
    if (uses.length === 0) {
        return null;
    }

    const all = uses.reduce((total, use) => total + use.total, 0);

    return (
        <Panel
            title={`What ${platform} paid for${of ? `: ${of}` : ''}`}
            description="In the words of its statements, with the share of each. Click one for the tracks or releases it was paid for."
        >
            <Ranked
                rows={uses.map((use) => ({
                    label: (
                        <>
                            {use.label === null ? (
                                'Not named on the statement'
                            ) : (
                                <Link
                                    href={href(use.label)}
                                    className={recordLinkClass}
                                >
                                    {use.label}
                                </Link>
                            )}
                            {use.meaning && (
                                <span className="ml-2 text-xs text-muted-foreground">
                                    {use.meaning}
                                </span>
                            )}
                        </>
                    ),
                    total: use.total,
                    note: [
                        use.units > 0 && quantity(use.units),
                        all > 0 && percent(use.total / all, 1),
                    ]
                        .filter(Boolean)
                        .join(' · '),
                }))}
            />
        </Panel>
    );
}

/**
 * The income of a selection, the same on every page that has one: how
 * it developed, which platforms it came from and what they paid per
 * stream, what kind of use it was and where. The name of a platform, a
 * kind or a country opens the report narrowed to it: what earned there,
 * from the most to the least.
 */
export function IncomeReport({
    report,
    of,
    empty,
    brief = false,
    actions,
    children,
}: {
    report: Report;
    /** What the report is of, as the report page's address has it, such as `{ release: 12 }`. */
    of: Record<string, string | number>;
    /** Said in place of the report when the selection has no income. Without it nothing is shown. */
    empty?: string;
    /** Only how the income developed and who paid most of it, for a page that gives a glimpse and links to the rest. */
    brief?: boolean;
    /** Shown in the heading of the chart. */
    actions?: ReactNode;
    /** What the page shows of its own, between the chart and the platforms. */
    children?: ReactNode;
}) {
    const grown = useGrown();
    const [pointed, point] = useState<string | null>(null);
    const [all, setAll] = useState(false);
    const counted = report.platforms.some(
        (platform) => platform.plays !== null,
    );

    if (report.total <= 0 && !counted) {
        return (
            <>
                {empty && (
                    <Panel title="Income">
                        <p className="text-sm text-muted-foreground">{empty}</p>
                    </Panel>
                )}
                {children}
            </>
        );
    }

    // A platform keeps its colour wherever it appears: it follows its fixed place, not its rank here.
    const shown = report.platforms
        .filter((platform) => platform.total > 0)
        .slice(0, SHOWN)
        .sort((a, b) => a.position - b.position);
    const colours = new Map(
        shown.map((platform) => [platform.key, colourAt(platform.position)]),
    );
    const sums = report.platforms.reduce(
        (total, platform) => ({
            streams: total.streams + platform.streams,
            stream_total: total.stream_total + platform.stream_total,
            downloads: total.downloads + platform.downloads,
            download_total: total.download_total + platform.download_total,
        }),
        { streams: 0, stream_total: 0, downloads: 0, download_total: 0 },
    );
    const narrowed = (to: Record<string, string>) =>
        reports({ query: { ...of, ...to } });
    // A report of one track has nothing to rank: it keeps to its months.
    const paidFor = (platform: Platform) =>
        narrowed({
            platform: platform.key,
            ...(of.track ? {} : { by: ranked(platform, of.release) }),
        });
    const paying = report.platforms.filter((platform) => platform.total > 0);
    const name = (platform: Platform) => (
        <span className="flex items-center gap-2">
            <Dot colour={colours.get(platform.key) ?? GREY} />
            <PlatformIcon platform={platform.key} name={platform.name} />
            <Link href={paidFor(platform)} className={recordLinkClass}>
                {platform.name}
            </Link>
        </span>
    );
    // A stream pays fractions of a cent, a download does not: only the former is shown to six places.
    const each = (income: number, units: number, precise = true) => {
        const paid = rate(income, units);

        return paid === null ? (
            <span className="text-muted-foreground">–</span>
        ) : (
            <Amount value={paid} precise={precise} />
        );
    };

    return (
        <div data-income-report className="grid gap-6">
            {report.months.length > 0 && (
                <Panel
                    title="How the income developed"
                    description={
                        brief
                            ? 'Month by month and by platform.'
                            : `Month by month and by platform. Point at a platform to follow it; switch to what was sold, to streams or to what a stream paid.${counted ? ' Under Streams the dashed line is what the platforms counted themselves.' : ''}`
                    }
                    actions={actions}
                >
                    <Development
                        report={report}
                        shown={shown}
                        colours={colours}
                        pointed={pointed}
                        point={point}
                        href={paidFor}
                    />
                </Panel>
            )}

            {children}

            {brief && paying.length > 0 && (
                <Panel
                    title="Where the income came from"
                    description="The platforms, shops and societies that paid most. Click one for the tracks or releases it paid for."
                    actions={
                        paying.length > LISTED && (
                            <Button
                                variant="outline"
                                size="sm"
                                aria-expanded={all}
                                onClick={() => setAll(!all)}
                            >
                                {all ? 'Show fewer' : `All ${paying.length}`}
                            </Button>
                        )
                    }
                >
                    <Ranked
                        rows={(all ? paying : paying.slice(0, LISTED)).map(
                            (platform) => ({
                                label: name(platform),
                                total: platform.total,
                                note: percent(platform.total / report.total, 1),
                            }),
                        )}
                    />
                </Panel>
            )}

            {!brief && (
                <Panel
                    title="Platforms"
                    description={
                        counted
                            ? 'What each platform paid, per stream and per download, and its own play count held against the streams on the statements for the same months. Click one for the tracks or releases it paid for.'
                            : 'What each platform paid, per stream and per download. Click one for the tracks or releases it paid for.'
                    }
                    flush
                >
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead>Platform</TableHead>
                                <TableHead className="text-right">
                                    Income
                                </TableHead>
                                <TableHead className="w-28">Share</TableHead>
                                <TableHead className="text-right">
                                    Streams
                                </TableHead>
                                <TableHead className="text-right">
                                    Per stream
                                </TableHead>
                                <TableHead>Trend</TableHead>
                                <TableHead className="text-right">
                                    Downloads
                                </TableHead>
                                <TableHead className="text-right">
                                    Per download
                                </TableHead>
                                {counted && (
                                    <>
                                        <TableHead className="text-right">
                                            Counted by the platform
                                        </TableHead>
                                        <TableHead className="text-right">
                                            On statements
                                        </TableHead>
                                    </>
                                )}
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {report.platforms.map((platform) => (
                                <TableRow
                                    key={platform.key}
                                    data-platform={platform.key}
                                    onMouseEnter={() =>
                                        point(
                                            colours.has(platform.key)
                                                ? platform.key
                                                : 'other',
                                        )
                                    }
                                    onMouseLeave={() => point(null)}
                                >
                                    <TableCell>{name(platform)}</TableCell>
                                    <TableCell className="text-right">
                                        <Amount value={platform.total} />
                                    </TableCell>
                                    <TableCell>
                                        <div className="flex items-center gap-2">
                                            <div className="h-1.5 flex-1 overflow-hidden rounded-full bg-muted">
                                                <div
                                                    className={cn(
                                                        'h-full rounded-full',
                                                        MOVING,
                                                    )}
                                                    style={{
                                                        width: `${grown && report.total > 0 ? Math.max((platform.total / report.total) * 100, 0) : 0}%`,
                                                        backgroundColor:
                                                            colours.get(
                                                                platform.key,
                                                            ) ?? GREY,
                                                    }}
                                                />
                                            </div>
                                            <span className="w-9 text-right text-xs text-muted-foreground tabular-nums">
                                                {report.total > 0
                                                    ? `${Math.round((platform.total / report.total) * 100)}%`
                                                    : '–'}
                                            </span>
                                        </div>
                                    </TableCell>
                                    <TableCell className="text-right tabular-nums">
                                        {platform.streams > 0
                                            ? quantity(platform.streams)
                                            : '–'}
                                    </TableCell>
                                    <TableCell className="text-right">
                                        {each(
                                            platform.stream_total,
                                            platform.streams,
                                        )}
                                    </TableCell>
                                    <TableCell>
                                        <Sparkline
                                            label={`What a stream on ${platform.name} paid, month by month`}
                                            values={platform.series.stream_total.map(
                                                (income, at) =>
                                                    rate(
                                                        income,
                                                        platform.series.streams[
                                                            at
                                                        ],
                                                    ),
                                            )}
                                        />
                                    </TableCell>
                                    <TableCell className="text-right tabular-nums">
                                        {platform.downloads > 0
                                            ? quantity(platform.downloads)
                                            : '–'}
                                    </TableCell>
                                    <TableCell className="text-right">
                                        {each(
                                            platform.download_total,
                                            platform.downloads,
                                            false,
                                        )}
                                    </TableCell>
                                    {counted && (
                                        <>
                                            <TableCell className="text-right tabular-nums">
                                                {platform.plays === null ? (
                                                    <span className="text-muted-foreground">
                                                        –
                                                    </span>
                                                ) : (
                                                    <span
                                                        title={`${date(platform.plays_from)} – ${date(platform.plays_to)}`}
                                                    >
                                                        {quantity(
                                                            platform.plays,
                                                        )}
                                                    </span>
                                                )}
                                            </TableCell>
                                            <TableCell className="text-right tabular-nums">
                                                {platform.plays === null ||
                                                platform.reported_streams ===
                                                    null ? (
                                                    <span className="text-muted-foreground">
                                                        –
                                                    </span>
                                                ) : (
                                                    <>
                                                        {quantity(
                                                            platform.reported_streams,
                                                        )}
                                                        {platform.plays > 0 && (
                                                            <span className="ml-1.5 text-xs text-muted-foreground">
                                                                {Math.round(
                                                                    (platform.reported_streams /
                                                                        platform.plays) *
                                                                        100,
                                                                )}
                                                                %
                                                            </span>
                                                        )}
                                                    </>
                                                )}
                                            </TableCell>
                                        </>
                                    )}
                                </TableRow>
                            ))}
                        </TableBody>
                        <TableFooter>
                            <TableRow>
                                <TableCell>All platforms</TableCell>
                                <TableCell className="text-right">
                                    <Amount value={report.total} />
                                </TableCell>
                                <TableCell />
                                <TableCell className="text-right tabular-nums">
                                    {quantity(sums.streams)}
                                </TableCell>
                                <TableCell className="text-right">
                                    {each(sums.stream_total, sums.streams)}
                                </TableCell>
                                <TableCell />
                                <TableCell className="text-right tabular-nums">
                                    {quantity(sums.downloads)}
                                </TableCell>
                                <TableCell className="text-right">
                                    {each(
                                        sums.download_total,
                                        sums.downloads,
                                        false,
                                    )}
                                </TableCell>
                                {counted && <TableCell colSpan={2} />}
                            </TableRow>
                        </TableFooter>
                    </Table>
                </Panel>
            )}

            {!brief && report.total > 0 && (
                <div className="grid gap-6 lg:grid-cols-2">
                    <Panel
                        title="What it was"
                        description="Streams, downloads, records and rights by what they brought in, with how many of each."
                    >
                        <SegmentedBar
                            format={(value) => <Amount value={value} />}
                            segments={report.kinds.map((kind) => ({
                                // A society names an amount and no number of uses: nothing is said of it then.
                                label:
                                    kind.units > 0
                                        ? `${kind.label} (${quantity(kind.units)})`
                                        : kind.label,
                                value: kind.total,
                            }))}
                            href={(position) =>
                                narrowed({ kind: report.kinds[position].key })
                            }
                        />
                    </Panel>
                    <Panel
                        title="Where it was"
                        description="The countries that brought in most."
                    >
                        <Ranked
                            rows={report.regions.map((region) => ({
                                label:
                                    region.label !== null ? (
                                        <Link
                                            href={narrowed({
                                                region: region.label,
                                            })}
                                            className={recordLinkClass}
                                        >
                                            {country(region.label)}
                                        </Link>
                                    ) : (
                                        country(region.label)
                                    ),
                                total: region.total,
                                note:
                                    region.units > 0
                                        ? quantity(region.units)
                                        : '',
                            }))}
                        />
                    </Panel>
                </div>
            )}
        </div>
    );
}

/**
 * What the platforms counted themselves, drawn as the income is: how the
 * plays developed by platform, and each platform's count next to what
 * the statements have for the same months. With `choose` a platform can
 * be picked, for the page to show what was played most on it.
 */
export function PlayReport({
    report,
    chosen = null,
    choose,
}: {
    report: Report;
    /** The key of the platform picked, if any. */
    chosen?: string | null;
    /** Picks a platform, or none when the one picked is chosen again. */
    choose?: (platform: string | null) => void;
}) {
    const grown = useGrown();
    const [pointed, point] = useState<string | null>(null);

    if (report.platforms.length === 0) {
        return null;
    }

    const shown = report.platforms
        .slice(0, SHOWN)
        .sort((a, b) => a.position - b.position);
    const colours = new Map(
        shown.map((platform) => [platform.key, colourAt(platform.position)]),
    );
    const all = report.platforms.reduce(
        (total, platform) => total + platform.streams,
        0,
    );
    const reported = report.platforms.reduce(
        (total, platform) => total + (platform.reported_streams ?? 0),
        0,
    );
    const share = (part: number, whole: number) =>
        whole > 0 ? `${Math.round((part / whole) * 100)}%` : '–';

    return (
        <div data-play-report className="grid gap-6">
            <Panel
                title="How the plays developed"
                description="What the platforms counted, month by month. Point at a platform to follow it."
            >
                <Development
                    report={report}
                    shown={shown}
                    colours={colours}
                    pointed={pointed}
                    point={point}
                    only="streams"
                />
            </Panel>

            <Panel
                title="Platforms"
                description={`What each platform counted, and the streams the statements have for the same months. Statements arrive late, so the last months are often missing there: what was counted since a platform's last statement is valued at what a counted play paid so far.${choose ? ' Choose a platform to see what was played most on it.' : ''}`}
                flush
            >
                <Table>
                    <TableHeader>
                        <TableRow>
                            <TableHead>Platform</TableHead>
                            <TableHead className="text-right">
                                Counted by the platform
                            </TableHead>
                            <TableHead className="w-28">Share</TableHead>
                            <TableHead>Trend</TableHead>
                            <TableHead className="text-right">
                                On statements
                            </TableHead>
                            <TableHead className="text-right">
                                A counted play paid
                            </TableHead>
                            <TableHead className="text-right">
                                Not on statements yet
                            </TableHead>
                            <TableHead>Counted from</TableHead>
                            <TableHead>to</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {report.platforms.map((platform) => (
                            <TableRow
                                key={platform.key}
                                data-platform={platform.key}
                                className={cn(
                                    choose && 'cursor-pointer',
                                    chosen === platform.key &&
                                        'bg-muted hover:bg-muted',
                                )}
                                onClick={
                                    choose &&
                                    (() =>
                                        choose(
                                            chosen === platform.key
                                                ? null
                                                : platform.key,
                                        ))
                                }
                                onMouseEnter={() =>
                                    point(
                                        colours.has(platform.key)
                                            ? platform.key
                                            : 'other',
                                    )
                                }
                                onMouseLeave={() => point(null)}
                            >
                                <TableCell>
                                    <span className="flex items-center gap-2">
                                        <Dot
                                            colour={
                                                colours.get(platform.key) ??
                                                GREY
                                            }
                                        />
                                        <PlatformIcon
                                            platform={platform.key}
                                            name={platform.name}
                                        />
                                        {choose ? (
                                            // The click is the row's: the button makes it reachable by keyboard.
                                            <button
                                                type="button"
                                                aria-pressed={
                                                    chosen === platform.key
                                                }
                                                className={recordLinkClass}
                                            >
                                                {platform.name}
                                            </button>
                                        ) : (
                                            platform.name
                                        )}
                                    </span>
                                </TableCell>
                                <TableCell className="text-right tabular-nums">
                                    {quantity(platform.streams)}
                                </TableCell>
                                <TableCell>
                                    <div className="flex items-center gap-2">
                                        <div className="h-1.5 flex-1 overflow-hidden rounded-full bg-muted">
                                            <div
                                                className={cn(
                                                    'h-full rounded-full',
                                                    MOVING,
                                                )}
                                                style={{
                                                    width: `${grown && all > 0 ? (platform.streams / all) * 100 : 0}%`,
                                                    backgroundColor:
                                                        colours.get(
                                                            platform.key,
                                                        ) ?? GREY,
                                                }}
                                            />
                                        </div>
                                        <span className="w-9 text-right text-xs text-muted-foreground tabular-nums">
                                            {share(platform.streams, all)}
                                        </span>
                                    </div>
                                </TableCell>
                                <TableCell>
                                    <Sparkline
                                        label={`Plays counted by ${platform.name}, month by month`}
                                        values={platform.series.streams}
                                    />
                                </TableCell>
                                <TableCell className="text-right tabular-nums">
                                    {quantity(platform.reported_streams ?? 0)}
                                    <span className="ml-1.5 text-xs text-muted-foreground">
                                        {share(
                                            platform.reported_streams ?? 0,
                                            platform.streams,
                                        )}
                                    </span>
                                </TableCell>
                                <TableCell className="text-right">
                                    {platform.per_play === null ? (
                                        <span className="text-muted-foreground">
                                            –
                                        </span>
                                    ) : (
                                        <Amount
                                            value={platform.per_play}
                                            precise
                                        />
                                    )}
                                </TableCell>
                                <TableCell className="text-right tabular-nums">
                                    {platform.pending_plays ? (
                                        <>
                                            {quantity(platform.pending_plays)}
                                            {platform.pending_total !==
                                                null && (
                                                <span className="ml-1.5 text-xs text-muted-foreground">
                                                    ≈{' '}
                                                    <Amount
                                                        value={
                                                            platform.pending_total
                                                        }
                                                    />
                                                </span>
                                            )}
                                        </>
                                    ) : (
                                        <span className="text-muted-foreground">
                                            –
                                        </span>
                                    )}
                                </TableCell>
                                <TableCell className="whitespace-nowrap text-muted-foreground">
                                    {date(platform.plays_from)}
                                </TableCell>
                                <TableCell className="whitespace-nowrap text-muted-foreground">
                                    {date(platform.plays_to)}
                                </TableCell>
                            </TableRow>
                        ))}
                    </TableBody>
                    <TableFooter>
                        <TableRow>
                            <TableCell>All platforms</TableCell>
                            <TableCell className="text-right tabular-nums">
                                {quantity(all)}
                            </TableCell>
                            <TableCell colSpan={2} />
                            <TableCell className="text-right tabular-nums">
                                {quantity(reported)}
                                <span className="ml-1.5 text-xs text-muted-foreground">
                                    {share(reported, all)}
                                </span>
                            </TableCell>
                            <TableCell />
                            <TableCell className="text-right tabular-nums">
                                {quantity(pending(report).plays)}
                                <span className="ml-1.5 text-xs text-muted-foreground">
                                    ≈ <Amount value={pending(report).total} />
                                </span>
                            </TableCell>
                            <TableCell colSpan={2} />
                        </TableRow>
                    </TableFooter>
                </Table>
            </Panel>
        </div>
    );
}

/** Which way a figure went against the span before, in per cent; nothing where there was nothing before. */
function Change({ now, before }: { now: number; before: number }) {
    if (before === 0) {
        return null;
    }

    const change = Math.round(((now - before) / Math.abs(before)) * 100);

    return (
        <span className="whitespace-nowrap tabular-nums">
            {change > 0 ? '▲ +' : change < 0 ? '▼ ' : ''}
            {change}% against the span before
        </span>
    );
}

/**
 * The main figures of a selection as tiles, the same on the dashboard
 * and on the report: what came in and went out, the streams and
 * downloads the statements paid for, what the platforms counted and
 * what of it is still to come.
 */
export function KeyFigures({
    figures,
    report,
    before,
    link,
    sharesPending = false,
}: {
    figures: Figures;
    /** The shares of the figures are still on their way (useShares). */
    sharesPending?: boolean;
    /** The report of the same selection: what was counted is held against it. */
    report: Report;
    /** The figures of the same span right before: each tile then says which way it went. */
    before?: Figures;
    /** Where a tile leads, by what it narrows the report to. Without it the tiles are no links. */
    link?: (narrowed?: Record<string, string>) => Href;
}) {
    const toCome = pending(report);
    const reported = report.platforms.reduce(
        (total, platform) => total + (platform.reported_streams ?? 0),
        0,
    );
    const perStream = rate(figures.stream_total, figures.streams);
    const perStreamBefore = before
        ? rate(before.stream_total, before.streams)
        : null;

    return (
        <div data-key-figures className="grid gap-4">
            {/* The money leads; what was sold and played follows in one smaller row. */}
            <div className="grid gap-4 sm:grid-cols-3">
                <Stat
                    label="Income"
                    value={<Amount value={figures.income} />}
                    hint={
                        before ? (
                            <Change
                                now={figures.income}
                                before={before.income}
                            />
                        ) : (
                            `${count(figures.transactions)} transactions`
                        )
                    }
                    href={link?.()}
                />
                <Stat
                    label="Expenses"
                    value={<Amount value={figures.expense} />}
                    hint={
                        before && (
                            <Change
                                now={-figures.expense}
                                before={-before.expense}
                            />
                        )
                    }
                    href={link?.({ by: 'month' })}
                />
                <Stat
                    label="Net"
                    value={<Amount value={figures.net} />}
                    hint={
                        before ? (
                            <Change now={figures.net} before={before.net} />
                        ) : sharesPending ? (
                            <Skeleton className="h-4 w-full" />
                        ) : (
                            figures.payee_share !== null &&
                            figures.still_owed !== null &&
                            figures.label_result !== null && (
                                <span data-shares>
                                    <Amount value={figures.payee_share} /> of it
                                    the payees' share,{' '}
                                    <Amount value={figures.still_owed} /> still
                                    owed to them;{' '}
                                    <Amount value={figures.label_result} /> the
                                    label keeps
                                </span>
                            )
                        )
                    }
                    href={link?.({ by: 'month' })}
                />
            </div>
            {(figures.downloads > 0 ||
                figures.streams > 0 ||
                !!figures.plays) && (
                <StatRow>
                    <Stat
                        compact
                        label="Downloads"
                        value={quantity(figures.downloads)}
                        hint={
                            <>
                                <Amount value={figures.download_total} />{' '}
                                {before ? (
                                    <Change
                                        now={figures.downloads}
                                        before={before.downloads}
                                    />
                                ) : (
                                    figures.downloads > 0 && (
                                        <>
                                            in all,{' '}
                                            <Amount
                                                value={
                                                    figures.download_total /
                                                    figures.downloads
                                                }
                                            />{' '}
                                            each
                                        </>
                                    )
                                )}
                            </>
                        }
                        href={link?.({ kind: 'downloads' })}
                    />
                    <Stat
                        compact
                        label="Streams on statements"
                        value={quantity(figures.streams)}
                        hint={
                            <>
                                <Amount value={figures.stream_total} />{' '}
                                {before ? (
                                    <Change
                                        now={figures.streams}
                                        before={before.streams}
                                    />
                                ) : (
                                    'in all'
                                )}
                            </>
                        }
                        href={link?.({ kind: 'streams' })}
                    />
                    <Stat
                        compact
                        label="Per stream"
                        value={
                            perStream === null ? (
                                '–'
                            ) : (
                                <Amount value={perStream} precise />
                            )
                        }
                        hint={
                            perStream !== null && perStreamBefore !== null ? (
                                <Change
                                    now={perStream}
                                    before={perStreamBefore}
                                />
                            ) : (
                                'What a stream on a statement paid'
                            )
                        }
                        href={link?.({ kind: 'streams', by: 'track' })}
                    />
                    {!!figures.plays && (
                        <>
                            <Stat
                                compact
                                label="Counted by the platforms"
                                value={quantity(figures.plays)}
                                hint={
                                    before ? (
                                        <Change
                                            now={figures.plays}
                                            before={before.plays ?? 0}
                                        />
                                    ) : (
                                        `${percent(reported / figures.plays, 0)} of them on statements for the same months`
                                    )
                                }
                                href={link?.({ by: 'track' })}
                            />
                            <Stat
                                compact
                                label="Not on statements yet"
                                value={
                                    <>
                                        ≈ <Amount value={toCome.total} />
                                    </>
                                }
                                hint={`${quantity(toCome.plays)} plays counted since the platforms' last statements, at what a counted play paid so far`}
                                href={playCounts()}
                            />
                        </>
                    )}
                </StatRow>
            )}
        </div>
    );
}

const HEADINGS: Record<Grouping, string> = {
    release: 'Release',
    track: 'Track',
    artist: 'Artist',
    month: 'Month',
    year: 'Year',
};

/** The groups of columns the catalogue can show or leave out. */
const COLUMNS = [
    { key: 'streams', label: 'Streams' },
    { key: 'downloads', label: 'Downloads' },
    { key: 'other', label: 'Other income' },
    { key: 'costs', label: 'Costs' },
    { key: 'shares', label: 'Shares' },
] as const;

export type ColumnGroup = (typeof COLUMNS)[number]['key'];

/** The groups of columns left when those a person switched off are taken away. */
function shownColumns(hidden: string[] | null | undefined): ColumnGroup[] {
    return COLUMNS.map((column) => column.key).filter(
        (key) => !(hidden ?? []).includes(key),
    );
}

/**
 * Which groups of columns the catalogue shows, remembered with the
 * account of the person signed in: the table, its PDF and its CSV all
 * follow it, on every device. What is kept are the groups switched off,
 * so a group added later shows by itself.
 */
export function useReportColumns(): [
    ColumnGroup[],
    (shown: ColumnGroup[]) => void,
] {
    const { auth } = usePage().props;
    const [shown, setShown] = useState(() =>
        shownColumns(auth.user?.hidden_report_columns),
    );
    const http = useHttp<{ hidden: ColumnGroup[] }>({ hidden: [] });

    return [
        shown,
        (next) => {
            setShown(next);
            http.transform(() => ({
                hidden: COLUMNS.map((column) => column.key).filter(
                    (key) => !next.includes(key),
                ),
            }));
            // Should it fail, the choice holds until the page is left.
            http.put(rememberColumns.url()).catch(() => undefined);
        },
    ];
}

/** The columns as a PDF or CSV is asked for them: nothing while all are shown. */
export function columnsQuery(shown: ColumnGroup[]): { columns?: string } {
    return shown.length === COLUMNS.length
        ? {}
        : { columns: shown.join(',') || 'none' };
}

const SORTED = {
    label: (row: CatalogueRow) => row.label,
    plays: (row: CatalogueRow) => row.plays,
    streams: (row: CatalogueRow) => row.streams,
    rate: (row: CatalogueRow) => rate(row.stream_total, row.streams),
    downloads: (row: CatalogueRow) => row.downloads,
    other_total: (row: CatalogueRow) => row.other_total,
    income: (row: CatalogueRow) => row.income,
    expense: (row: CatalogueRow) => row.expense,
    net: (row: CatalogueRow) => row.net,
    payee_share: (row: CatalogueRow) => row.payee_share,
    still_owed: (row: CatalogueRow) => row.still_owed,
    label_result: (row: CatalogueRow) => row.label_result,
};

/**
 * The catalogue of a selection side by side: for every release, track,
 * artist, month or year what the platforms counted, what the statements
 * paid for streams and downloads, what else came in, what it cost, what
 * the payees get of it and what the label keeps. A row narrows the page
 * to itself when it is clicked. Releases, tracks and artists are numbered
 * by their income, and a group of columns none of them has anything in is
 * left out.
 */
export function Catalogue({
    rows,
    figures,
    by,
    title,
    description,
    actions,
    drill,
    columns: shown,
    onColumns: setShown,
    sharesPending = false,
}: {
    rows: CatalogueRow[];
    /** The shares of the rows are still on their way (useShares): their cells hold a place for them. */
    sharesPending?: boolean;
    /** The selection as a whole, for the last line: rows can overlap. */
    figures: Figures;
    by: Grouping;
    title: string;
    description?: ReactNode;
    actions?: ReactNode;
    /** Narrows the page to a row. */
    drill?: (row: CatalogueRow) => void;
    /** The groups of columns shown, from useReportColumns(): the page hands the same to its PDF and CSV. */
    columns: ColumnGroup[];
    onColumns: (shown: ColumnGroup[]) => void;
}) {
    const currency = usePage().props.label?.currency ?? 'EUR';
    const { rows: sorted, sorter } = useTableSort(rows, SORTED);
    // What the platforms counted has a column once they counted something in the selection, as in the PDF and the CSV.
    const counted = (figures.plays ?? 0) > 0;
    // A society such as Gramex pays for neither streams nor downloads: then Income says all there is to say.
    const played = rows.some(
        (row) => row.plays || row.streams || row.stream_total,
    );
    const sold = rows.some((row) => row.downloads || row.download_total);
    const filled: Record<ColumnGroup, boolean> = {
        streams: played,
        downloads: sold,
        other: (played || sold) && rows.some((row) => row.other_total),
        costs: rows.some((row) => row.expense),
        shares: true,
    };
    const has = (group: ColumnGroup) => filled[group] && shown.includes(group);
    const number = (value: number | null) =>
        value ? (
            quantity(value)
        ) : (
            <span className="text-muted-foreground">–</span>
        );
    const each = (income: number, units: number) => {
        const paid = rate(income, units);

        return paid === null ? (
            <span className="text-muted-foreground">–</span>
        ) : (
            <Amount value={paid} precise />
        );
    };
    // What the units of a cell brought in, on a second line under them.
    const paid = (total: number) =>
        total !== 0 && (
            <span className="block text-xs font-normal text-muted-foreground">
                {money(total, currency)}
            </span>
        );
    const share = (value: number | null) =>
        sharesPending ? (
            <Skeleton className="ml-auto h-4 w-14" />
        ) : value === null ? (
            <span className="text-muted-foreground">–</span>
        ) : (
            <Amount value={value} />
        );
    const page = by === 'release' || by === 'track' || by === 'artist';
    // The rows come by income, and a row keeps its place however the table is sorted.
    const places = new Map(
        rows
            .filter((row) => page && row.id !== null && row.income > 0)
            .map((row, at) => [row.id, at + 1]),
    );
    const name = (row: CatalogueRow) =>
        by === 'month' && row.id !== null ? month(row.label) : row.label;
    // The headings are short so that every column fits side by side; a longer one says what a short one means.
    const head = (
        column: keyof typeof SORTED,
        label: string,
        meaning?: string,
    ) => (
        <SortableHead
            column={column}
            sorter={sorter}
            first="desc"
            className="text-right"
        >
            {meaning ? <span title={meaning}>{label}</span> : label}
        </SortableHead>
    );

    return (
        <Panel title={title} description={description} actions={actions} flush>
            <div className="flex flex-wrap items-center gap-2 border-b px-4 py-2 text-xs text-muted-foreground">
                Columns
                <Segments
                    label="Columns shown"
                    options={COLUMNS.filter(({ key }) => filled[key])}
                    pressed={shown}
                    onPress={(key) =>
                        setShown(
                            shown.includes(key)
                                ? shown.filter((entry) => entry !== key)
                                : [...shown, key],
                        )
                    }
                />
            </div>
            {rows.length === 0 ? (
                <EmptyState compact title="Nothing in this selection." />
            ) : (
                <Table
                    data-catalogue={by}
                    // Up to eleven columns: narrower gaps between them keep the table on a laptop screen.
                    className="[&_td]:px-2 [&_td:first-child]:pl-3 [&_td:last-child]:pr-3 [&_th]:px-2 [&_th:first-child]:pl-3 [&_th:last-child]:pr-3"
                >
                    <TableHeader>
                        <TableRow>
                            <SortableHead column="label" sorter={sorter}>
                                {HEADINGS[by]}
                            </SortableHead>
                            {has('streams') && (
                                <>
                                    {counted &&
                                        head(
                                            'plays',
                                            'Counted',
                                            'Plays the platforms counted themselves',
                                        )}
                                    {head(
                                        'streams',
                                        'Streams',
                                        'Streams the statements paid for, and what they brought in',
                                    )}
                                    {head('rate', 'Per stream')}
                                </>
                            )}
                            {has('downloads') && head('downloads', 'Downloads')}
                            {has('other') &&
                                head(
                                    'other_total',
                                    'Other',
                                    'Other income: what is neither a stream nor a download',
                                )}
                            {head('income', 'Income')}
                            {has('costs') && (
                                <>
                                    {head('expense', 'Expenses')}
                                    {head('net', 'Net')}
                                </>
                            )}
                            {has('shares') && (
                                <>
                                    {head('payee_share', 'Payee share')}
                                    {head(
                                        'still_owed',
                                        'Still owed',
                                        'What the payees still have to get, after advances, expenses and payouts. Income the label has not been paid yet is not owed',
                                    )}
                                    {head('label_result', 'Label keeps')}
                                </>
                            )}
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {sorted.map((row) => {
                            const narrows = drill && row.id !== null;

                            return (
                                <TableRow
                                    key={String(row.id)}
                                    data-row={String(row.id)}
                                    className={cn(narrows && 'cursor-pointer')}
                                    onClick={
                                        narrows ? () => drill(row) : undefined
                                    }
                                >
                                    <TableCell className="min-w-40 whitespace-normal">
                                        <span className="flex items-center gap-1.5">
                                            {places.has(row.id) && (
                                                <span
                                                    data-place
                                                    className="w-5 shrink-0 text-xs text-muted-foreground tabular-nums"
                                                >
                                                    {places.get(row.id)}
                                                </span>
                                            )}
                                            {narrows ? (
                                                // The click is the row's: the button makes it reachable by keyboard.
                                                <button
                                                    type="button"
                                                    className={cn(
                                                        recordLinkClass,
                                                        'text-left',
                                                    )}
                                                >
                                                    {name(row)}
                                                </button>
                                            ) : (
                                                <span className="text-muted-foreground">
                                                    {name(row)}
                                                </span>
                                            )}
                                            {page && row.id !== null && (
                                                <RecordLink
                                                    to={by}
                                                    id={Number(row.id)}
                                                    className="text-muted-foreground decoration-transparent hover:text-foreground"
                                                >
                                                    <ArrowUpRight
                                                        className="size-3.5"
                                                        aria-label={`Open the page of ${row.label}`}
                                                        onClick={(event) =>
                                                            event.stopPropagation()
                                                        }
                                                    />
                                                </RecordLink>
                                            )}
                                        </span>
                                        {row.hint && (
                                            <span
                                                className={cn(
                                                    'block text-xs text-muted-foreground',
                                                    places.has(row.id) &&
                                                        'pl-6.5',
                                                )}
                                            >
                                                {row.hint}
                                            </span>
                                        )}
                                    </TableCell>
                                    {has('streams') && (
                                        <>
                                            {counted && (
                                                <TableCell className="text-right tabular-nums">
                                                    {number(row.plays)}
                                                </TableCell>
                                            )}
                                            <TableCell className="text-right tabular-nums">
                                                {number(row.streams)}
                                                {paid(row.stream_total)}
                                            </TableCell>
                                            <TableCell className="text-right">
                                                {each(
                                                    row.stream_total,
                                                    row.streams,
                                                )}
                                            </TableCell>
                                        </>
                                    )}
                                    {has('downloads') && (
                                        <TableCell className="text-right tabular-nums">
                                            {number(row.downloads)}
                                            {paid(row.download_total)}
                                        </TableCell>
                                    )}
                                    {has('other') && (
                                        <TableCell className="text-right">
                                            <Amount value={row.other_total} />
                                        </TableCell>
                                    )}
                                    <TableCell className="text-right font-medium">
                                        <Amount value={row.income} />
                                        {row.income > 0 &&
                                            figures.income > 0 && (
                                                <span className="block text-xs font-normal text-muted-foreground tabular-nums">
                                                    {percent(
                                                        row.income /
                                                            figures.income,
                                                        1,
                                                    )}
                                                </span>
                                            )}
                                    </TableCell>
                                    {has('costs') && (
                                        <>
                                            <TableCell className="text-right">
                                                <Amount value={row.expense} />
                                            </TableCell>
                                            <TableCell className="text-right">
                                                <Amount value={row.net} />
                                            </TableCell>
                                        </>
                                    )}
                                    {has('shares') && (
                                        <>
                                            <TableCell className="text-right">
                                                {share(row.payee_share)}
                                            </TableCell>
                                            <TableCell className="text-right">
                                                {share(row.still_owed)}
                                            </TableCell>
                                            <TableCell className="text-right font-medium">
                                                {share(row.label_result)}
                                            </TableCell>
                                        </>
                                    )}
                                </TableRow>
                            );
                        })}
                    </TableBody>
                    <TableFooter>
                        <TableRow>
                            <TableCell>Whole selection</TableCell>
                            {has('streams') && (
                                <>
                                    {counted && (
                                        <TableCell className="text-right tabular-nums">
                                            {number(figures.plays)}
                                        </TableCell>
                                    )}
                                    <TableCell className="text-right tabular-nums">
                                        {number(figures.streams)}
                                        {paid(figures.stream_total)}
                                    </TableCell>
                                    <TableCell className="text-right">
                                        {each(
                                            figures.stream_total,
                                            figures.streams,
                                        )}
                                    </TableCell>
                                </>
                            )}
                            {has('downloads') && (
                                <TableCell className="text-right tabular-nums">
                                    {number(figures.downloads)}
                                    {paid(figures.download_total)}
                                </TableCell>
                            )}
                            {has('other') && (
                                <TableCell className="text-right">
                                    <Amount
                                        value={
                                            figures.income -
                                            figures.stream_total -
                                            figures.download_total
                                        }
                                    />
                                </TableCell>
                            )}
                            <TableCell className="text-right">
                                <Amount value={figures.income} />
                            </TableCell>
                            {has('costs') && (
                                <>
                                    <TableCell className="text-right">
                                        <Amount value={figures.expense} />
                                    </TableCell>
                                    <TableCell className="text-right">
                                        <Amount value={figures.net} />
                                    </TableCell>
                                </>
                            )}
                            {has('shares') && (
                                <>
                                    <TableCell className="text-right">
                                        {share(figures.payee_share)}
                                    </TableCell>
                                    <TableCell className="text-right">
                                        {share(figures.still_owed)}
                                    </TableCell>
                                    <TableCell className="text-right">
                                        {share(figures.label_result)}
                                    </TableCell>
                                </>
                            )}
                        </TableRow>
                    </TableFooter>
                </Table>
            )}
        </Panel>
    );
}

/**
 * From the page of a record to its report: the report page narrowed to
 * it, and the same as a PDF.
 */
export function ReportLinks({
    query,
}: {
    /** What the report is narrowed to, such as `{ release: 12 }`. */
    query: Record<string, string | number>;
}) {
    const columns = shownColumns(
        usePage().props.auth.user?.hidden_report_columns,
    );

    return (
        <>
            <Button variant="outline" asChild>
                <Link href={reports({ query })}>
                    <ChartColumn />
                    Report
                </Link>
            </Button>
            <Button variant="outline" asChild>
                <a
                    href={reportPdf.url({
                        query: { ...query, ...columnsQuery(columns) },
                    })}
                >
                    <FileDown />
                    PDF
                </a>
            </Button>
        </>
    );
}

/**
 * What earned most in a selection, with its last twelve months: what is
 * still moving and what has gone quiet.
 */
export function MoversPanel({
    movers,
    to,
    title,
    actions,
    plays = false,
}: {
    movers: Movers;
    to: 'release' | 'track';
    title: string;
    actions?: ReactNode;
    /** The figures are counted plays, not income. */
    plays?: boolean;
}) {
    const figure = (value: number) =>
        plays ? quantity(value) : <Amount value={value} />;

    if (movers.rows.length === 0) {
        return null;
    }

    const last = movers.months[movers.months.length - 1];

    return (
        <Panel
            title={title}
            description={`By ${plays ? 'counted plays' : 'income'}, each with its twelve months up to ${month(last)}. The last three months are held against the three before.`}
            actions={actions}
            flush
        >
            <Table data-movers>
                <TableHeader>
                    <TableRow>
                        <TableHead>
                            {to === 'release' ? 'Release' : 'Track'}
                        </TableHead>
                        <TableHead>Twelve months</TableHead>
                        <TableHead className="text-right">
                            Last three months
                        </TableHead>
                        {!plays && (
                            <>
                                <TableHead className="text-right">
                                    Sold
                                </TableHead>
                                <TableHead className="text-right">
                                    Streams
                                </TableHead>
                                <TableHead className="text-right">
                                    Per stream
                                </TableHead>
                            </>
                        )}
                        <TableHead className="text-right">
                            {plays ? 'Counted' : 'Income'}
                        </TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    {movers.rows.map((row) => {
                        const change =
                            row.before > 0
                                ? Math.round(
                                      ((row.recent - row.before) / row.before) *
                                          100,
                                  )
                                : null;
                        const paid = rate(row.stream_total, row.streams);

                        return (
                            <TableRow key={row.id}>
                                <TableCell>
                                    <RecordLink to={to} id={row.id}>
                                        {row.label}
                                    </RecordLink>
                                </TableCell>
                                <TableCell>
                                    <Sparkline
                                        label={`${plays ? 'Plays' : 'Income'} of ${row.label}, month by month`}
                                        values={row.series}
                                    />
                                </TableCell>
                                <TableCell className="text-right">
                                    {row.recent > 0 ? (
                                        <span className="inline-flex items-baseline gap-2">
                                            {change !== null && (
                                                <span className="text-xs text-muted-foreground tabular-nums">
                                                    {change > 0
                                                        ? '▲'
                                                        : change < 0
                                                          ? '▼'
                                                          : ''}{' '}
                                                    {change > 0 ? '+' : ''}
                                                    {change}%
                                                </span>
                                            )}
                                            <span className="tabular-nums">
                                                {figure(row.recent)}
                                            </span>
                                        </span>
                                    ) : (
                                        <Badge variant="outline">quiet</Badge>
                                    )}
                                </TableCell>
                                {!plays && (
                                    <>
                                        <TableCell
                                            data-sold
                                            className="text-right tabular-nums"
                                        >
                                            {row.sold > 0
                                                ? quantity(row.sold)
                                                : '–'}
                                        </TableCell>
                                        <TableCell className="text-right tabular-nums">
                                            {row.streams > 0
                                                ? quantity(row.streams)
                                                : '–'}
                                        </TableCell>
                                        <TableCell className="text-right">
                                            {paid === null ? (
                                                <span className="text-muted-foreground">
                                                    –
                                                </span>
                                            ) : (
                                                <Amount value={paid} precise />
                                            )}
                                        </TableCell>
                                    </>
                                )}
                                <TableCell className="text-right tabular-nums">
                                    {figure(row.total)}
                                </TableCell>
                            </TableRow>
                        );
                    })}
                </TableBody>
            </Table>
        </Panel>
    );
}
