import { Link } from '@inertiajs/react';
import { ChartColumn, Upload, X } from 'lucide-react';
import { useEffect, useRef } from 'react';
import PlayCountController from '@/actions/App/Http/Controllers/PlayCountController';
import { DeleteButton } from '@/components/delete-button';
import { MoversPanel, PlayReport } from '@/components/income-report';
import type { Movers, Report } from '@/components/income-report';
import { EmptyState, Page, Panel, Stat } from '@/components/page';
import { Amount } from '@/components/amount';
import { RecordLink } from '@/components/record-link';
import { Pagination } from '@/components/pagination';
import { PlatformIcon } from '@/components/platform-icon';
import { SortableHead } from '@/components/sortable-head';
import { Button } from '@/components/ui/button';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { useFilters } from '@/hooks/use-filters';
import { serverSorter } from '@/hooks/use-table-sort';
import type { SortDirection } from '@/hooks/use-table-sort';
import { count, date, month, percent, quantity } from '@/lib/format';
import { create as createImport } from '@/routes/data-imports';
import { index } from '@/routes/play-counts';
import { index as reports } from '@/routes/reports';
import type { Paginated } from '@/types';

type Span = { from: string; until: string; counted: number; paid: number };

type SpotifyMinimum = {
    since: string;
    plays: number;
    before: Span | null;
    after: Span;
    unpaid: number;
    income: number;
    per_play: number;
    lost: number;
    tracks_counted: number;
    tracks_under: number;
    tracks: {
        id: number;
        name: string;
        plays_last_year: number;
        unpaid: number;
        lost: number;
    }[];
};

type Props = {
    spotifyMinimum: SpotifyMinimum | null;
    report: Report;
    tracks: Movers;
    releases: Movers;
    zebralutionExport: string | null;
    filters: {
        sort: string | null;
        direction: SortDirection | null;
        platform: string | null;
    };
    files: Paginated<{
        batch: string;
        source_file: string;
        platforms: { key: string; name: string }[];
        starts: string;
        ends: string;
        counts: number;
        matched: number;
        plays: number;
        created_at: string;
        unmatched: { names: string[]; total: number };
    }>;
};

/** Where each platform lets its figures be downloaded, as far as it does. */
const SOURCES = [
    'Spotify for Artists: Music, then Songs, then the download arrow above the table.',
    'Apple Music for Artists: Music, then See All; set the date range, then download the CSV.',
    'Amazon Music for Artists: set the date range on a report page and export it.',
];

/**
 * What Spotify's minimum costs: the plays it counted against those its
 * statements paid, before the minimum and since, and the tracks under it.
 */
function SpotifyMinimumPanel({ minimum }: { minimum: SpotifyMinimum }) {
    const spans = [
        minimum.before && {
            label: 'Before the minimum',
            span: minimum.before,
        },
        { label: 'Since the minimum', span: minimum.after },
    ].filter((row) => row !== null);

    return (
        <Panel
            title={`What Spotify's ${count(minimum.plays)}-play minimum costs you`}
            description={`Since ${month(minimum.since)} Spotify pays nothing for a track with fewer than ${count(minimum.plays)} plays in the past twelve months. The money for those plays is not kept for later: it goes to the tracks above the line, in proportion to their plays, so most of it to the most played artists.`}
        >
            <div className="grid gap-6">
                <div className="grid gap-4 sm:grid-cols-3">
                    <Stat
                        label="Plays Spotify did not pay"
                        value={count(minimum.unpaid)}
                        tone="negative"
                        hint={`${percent(minimum.unpaid / minimum.after.counted, 0)} of the ${count(minimum.after.counted)} it counted, ${month(minimum.after.from)} – ${month(minimum.after.until)}`}
                    />
                    <Stat
                        label="Not paid to you"
                        value={<Amount value={minimum.lost} />}
                        tone="negative"
                        hint={
                            <>
                                At <Amount value={minimum.per_play} precise />{' '}
                                per play, what Spotify paid for your other plays
                                in the same months (
                                <Amount value={minimum.income} /> in all),
                                before your artists' shares
                            </>
                        }
                    />
                    <Stat
                        label="Tracks earning nothing on Spotify now"
                        value={count(minimum.tracks_under)}
                        tone="negative"
                        hint={`of the ${count(minimum.tracks_counted)} it counted, each under ${count(minimum.plays)} plays in the past twelve months`}
                    />
                </div>
                <Table>
                    <TableHeader>
                        <TableRow>
                            <TableHead>Months on statements</TableHead>
                            <TableHead className="text-right">
                                Counted by Spotify
                            </TableHead>
                            <TableHead className="text-right">
                                Paid on statements
                            </TableHead>
                            <TableHead className="text-right">Paid</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {spans.map(({ label, span }) => (
                            <TableRow key={label}>
                                <TableCell>
                                    {label}, {month(span.from)} –{' '}
                                    {month(span.until)}
                                </TableCell>
                                <TableCell className="text-right tabular-nums">
                                    {count(span.counted)}
                                </TableCell>
                                <TableCell className="text-right tabular-nums">
                                    {count(span.paid)}
                                </TableCell>
                                <TableCell className="text-right tabular-nums">
                                    {percent(span.paid / span.counted, 0)}
                                </TableCell>
                            </TableRow>
                        ))}
                    </TableBody>
                </Table>
                {minimum.tracks.length > 0 && (
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead>Track under the line</TableHead>
                                <TableHead className="text-right">
                                    Plays, past 12 months
                                </TableHead>
                                <TableHead className="text-right">
                                    Not paid since {month(minimum.since)}
                                </TableHead>
                                <TableHead className="text-right">
                                    Not paid to you
                                </TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {minimum.tracks.map((track) => (
                                <TableRow key={track.id}>
                                    <TableCell>
                                        <RecordLink to="track" id={track.id}>
                                            {track.name}
                                        </RecordLink>
                                    </TableCell>
                                    <TableCell className="text-right tabular-nums">
                                        {count(track.plays_last_year)}
                                    </TableCell>
                                    <TableCell className="text-right tabular-nums">
                                        {count(track.unpaid)}
                                    </TableCell>
                                    <TableCell className="text-right">
                                        <Amount value={track.lost} />
                                    </TableCell>
                                </TableRow>
                            ))}
                        </TableBody>
                    </Table>
                )}
            </div>
        </Panel>
    );
}

export default function PlayCounts({
    spotifyMinimum,
    files,
    filters,
    report,
    tracks,
    releases,
    zebralutionExport,
}: Props) {
    const { apply } = useFilters(index.url(), filters);
    const sorter = serverSorter(filters, apply);
    const chosen = report.platforms.find(
        (platform) => platform.key === filters.platform,
    );
    const on = chosen ? ` on ${chosen.name}` : '';
    const played = useRef<HTMLDivElement>(null);
    const chose = useRef(false);
    const choose = (platform: string | null) => {
        chose.current = platform !== null;
        apply({ platform });
    };
    const all = chosen && (
        <Button variant="outline" size="sm" onClick={() => choose(null)}>
            <X />
            All platforms
        </Button>
    );

    // What was played on the platform just chosen sits below its table, so the page moves there once it arrived.
    useEffect(() => {
        if (chose.current) {
            chose.current = false;
            played.current?.scrollIntoView({
                behavior: 'smooth',
                block: 'start',
            });
        }
    }, [filters.platform]);

    return (
        <Page
            title="Play counts"
            description="What the platforms themselves say was played: how it developed, on which platform, and which releases and tracks it was. Held against the streams on your statements."
            actions={
                <Button variant="outline" asChild>
                    <Link
                        href={reports({
                            query: {
                                by: 'track',
                                ...(filters.platform
                                    ? { platform: filters.platform }
                                    : {}),
                            },
                        })}
                    >
                        <ChartColumn />
                        Against the income, in Reports
                    </Link>
                </Button>
            }
        >
            <Panel
                title="Import a file"
                description="A play count export goes in like any other file, under Import a file, which recognises it by its columns. The platform and the days are read from the file; a file without dates counts as the total up to today. A newer file replaces earlier counts of the same track and platform for the days it covers."
            >
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <ul className="grid gap-0.5 text-xs text-muted-foreground">
                        {zebralutionExport && (
                            <li>
                                Zebralution:{' '}
                                <a
                                    href={zebralutionExport}
                                    target="_blank"
                                    rel="noreferrer"
                                    className="font-medium text-foreground underline underline-offset-4"
                                >
                                    download the streams since the last import
                                </a>
                                , by track, platform and day. Sign in to{' '}
                                <a
                                    href="https://zebralution.tools"
                                    target="_blank"
                                    rel="noreferrer"
                                    className="underline underline-offset-4"
                                >
                                    Zebralution Tools
                                </a>{' '}
                                first.
                            </li>
                        )}
                        {SOURCES.map((source) => (
                            <li key={source}>{source}</li>
                        ))}
                    </ul>
                    <Button asChild>
                        <Link href={createImport()}>
                            <Upload />
                            Import a file
                        </Link>
                    </Button>
                </div>
            </Panel>

            <PlayReport
                report={report}
                chosen={filters.platform}
                choose={choose}
            />
            {spotifyMinimum && <SpotifyMinimumPanel minimum={spotifyMinimum} />}
            <MoversPanel
                movers={releases}
                to="release"
                title={`Releases by plays${on}`}
                actions={all}
                plays
            />
            <div ref={played} className="scroll-mt-4">
                <MoversPanel
                    movers={tracks}
                    to="track"
                    title={`Tracks by plays${on}`}
                    actions={all}
                    plays
                />
                {chosen && tracks.rows.length === 0 && (
                    <Panel title={`Tracks by plays${on}`} actions={all} flush>
                        <EmptyState
                            compact
                            title={`None of the plays ${chosen.name} counted belong to a track of the catalog.`}
                        />
                    </Panel>
                )}
            </div>

            {files.total === 0 ? (
                <EmptyState
                    title="No play counts yet"
                    description="Statements say what was paid for. A platform's own count shows whether that is all it played. Whole months compare best, since statements are monthly."
                />
            ) : (
                <Panel title="Files" flush>
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <SortableHead column="file" sorter={sorter}>
                                    File
                                </SortableHead>
                                <SortableHead column="platform" sorter={sorter}>
                                    Platform
                                </SortableHead>
                                <SortableHead
                                    column="covers"
                                    sorter={sorter}
                                    first="desc"
                                >
                                    Covers
                                </SortableHead>
                                <SortableHead
                                    column="rows"
                                    sorter={sorter}
                                    first="desc"
                                    className="text-right"
                                >
                                    Rows
                                </SortableHead>
                                <SortableHead
                                    column="plays"
                                    sorter={sorter}
                                    first="desc"
                                    className="text-right"
                                >
                                    Plays
                                </SortableHead>
                                <SortableHead
                                    column="created_at"
                                    sorter={sorter}
                                    first="desc"
                                >
                                    Uploaded
                                </SortableHead>
                                <TableHead className="w-12" />
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {files.data.map((file) => (
                                <TableRow key={file.batch}>
                                    <TableCell>
                                        <div>{file.source_file}</div>
                                        {file.unmatched.total > 0 && (
                                            <div className="mt-1 max-w-md text-xs whitespace-normal text-muted-foreground">
                                                Not in the catalog under that
                                                name
                                                {file.unmatched.total >
                                                file.unmatched.names.length
                                                    ? ` (${count(file.unmatched.names.length)} of ${count(file.unmatched.total)})`
                                                    : ''}
                                                :{' '}
                                                {file.unmatched.names.join(
                                                    ', ',
                                                )}
                                            </div>
                                        )}
                                    </TableCell>
                                    <TableCell>
                                        <div className="grid gap-1">
                                            {file.platforms.map((platform) => (
                                                <span
                                                    key={platform.key}
                                                    className="flex items-center gap-2"
                                                >
                                                    <PlatformIcon
                                                        platform={platform.key}
                                                        name={platform.name}
                                                    />
                                                    {platform.name}
                                                </span>
                                            ))}
                                        </div>
                                    </TableCell>
                                    <TableCell className="whitespace-nowrap">
                                        {date(file.starts)} – {date(file.ends)}
                                    </TableCell>
                                    <TableCell className="text-right tabular-nums">
                                        {count(file.counts)}
                                        <span className="block text-xs text-muted-foreground">
                                            {count(file.matched)} matched
                                        </span>
                                    </TableCell>
                                    <TableCell className="text-right tabular-nums">
                                        {quantity(file.plays)}
                                    </TableCell>
                                    <TableCell className="whitespace-nowrap text-muted-foreground">
                                        {date(file.created_at)}
                                    </TableCell>
                                    <TableCell className="text-right">
                                        <DeleteButton
                                            url={PlayCountController.destroy.url(
                                                file.batch,
                                            )}
                                            title={`Delete ${file.source_file}?`}
                                            description={`The ${count(file.counts)} play counts read from it are removed. Statements and income are not touched.`}
                                        />
                                    </TableCell>
                                </TableRow>
                            ))}
                        </TableBody>
                    </Table>
                    <Pagination page={files} noun="files" />
                </Panel>
            )}
        </Page>
    );
}

PlayCounts.layout = {
    breadcrumbs: [{ title: 'Play counts', href: index() }],
};
