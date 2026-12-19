import { Link } from '@inertiajs/react';
import { FileDown, Sheet, X } from 'lucide-react';
import { FilterBar } from '@/components/filter-bar';
import {
    Catalogue,
    IncomeReport,
    KeyFigures,
    PaidFor,
    Segments,
    columnsQuery,
    ranked,
    useReportColumns,
    useShares,
    withShares,
} from '@/components/income-report';
import type {
    CatalogueRow,
    Figures,
    Grouping,
    Report,
    Use,
} from '@/components/income-report';
import { MoneyFlow } from '@/components/money-flow';
import type { Flow } from '@/components/money-flow';
import { Page } from '@/components/page';
import { Button } from '@/components/ui/button';
import { useFilters } from '@/hooks/use-filters';
import { country } from '@/lib/format';
import { csv, index, pdf } from '@/routes/reports';
import { index as transactions } from '@/routes/transactions';

type Filters = {
    from: string | null;
    to: string | null;
    date: 'paid' | null;
    artist: number | null;
    release: number | null;
    track: number | null;
    platform: string | null;
    kind: string | null;
    region: string | null;
    import: number | null;
    use: string | null;
    by: Grouping;
};

type Props = {
    filters: Filters;
    chosen: {
        artist: { id: number; name: string } | null;
        release: { id: number; name: string } | null;
        track: { id: number; name: string } | null;
        platform: { key: string; name: string } | null;
        kind: { key: string; label: string } | null;
        region: string | null;
        import: { id: number; name: string } | null;
        use: string | null;
    };
    figures: Figures;
    report: Report;
    /** What the platform chosen paid for; empty without one. */
    uses: Use[];
    rows: CatalogueRow[];
    flow: Flow;
    platformOptions: { id: string; name: string }[];
    kindOptions: { id: string; name: string }[];
};

const GROUPINGS: { key: Grouping; label: string }[] = [
    { key: 'release', label: 'Releases' },
    { key: 'track', label: 'Tracks' },
    { key: 'artist', label: 'Artists' },
    { key: 'month', label: 'Months' },
    { key: 'year', label: 'Years' },
];

/** What the rows of a grouping can add up to, when it is more than the selection. */
const OVERLAP: Partial<Record<Grouping, string>> = {
    release:
        ' The plays of a track on several releases count for each of them.',
    artist: ' Music with several artists counts for each of them, so the rows can add up to more than the selection.',
};

/** The query of an address: what is set, as it is. */
function set(values: object): Record<string, string | number> {
    return Object.fromEntries(
        Object.entries(values).filter(
            ([, value]) => value !== null && value !== '',
        ),
    );
}

export default function Reports({
    filters,
    chosen,
    figures,
    report,
    uses,
    rows,
    flow,
    platformOptions,
    kindOptions,
}: Props) {
    const { apply } = useFilters(index.url(), filters);
    // The columns shown are remembered, and the PDF and the CSV hold the same.
    const [columns, setColumns] = useReportColumns();
    const exported = { ...set(filters), ...columnsQuery(columns) };
    // What the payees get comes after the page: the figures and the rows are shown without it first.
    const shares = useShares(set(filters));
    const shared = withShares(figures, rows, shares);
    const subject =
        [
            chosen.track?.name,
            chosen.release?.name,
            chosen.artist?.name,
            chosen.platform?.name,
            chosen.use,
            chosen.kind?.label,
            chosen.region && country(chosen.region),
            chosen.import?.name,
        ]
            .filter(Boolean)
            .join(' · ') || 'The whole label';
    // The transaction list knows dates, a release, a track and a platform; narrowed further, the lines behind the report are not all it would show.
    const listed =
        !filters.artist && !filters.kind && !filters.region && !filters.use;

    // A row leads one level down: an artist to their releases, a release to its tracks, a track or a year to its months.
    const drill = (row: CatalogueRow) => {
        if (row.id === null) {
            return;
        }

        if (filters.by === 'artist') {
            apply({ artist: Number(row.id), by: 'release' });
        } else if (filters.by === 'release') {
            apply({ release: Number(row.id), by: 'track' });
        } else if (filters.by === 'track') {
            apply({ track: Number(row.id), by: 'month' });
        } else if (filters.by === 'year') {
            apply({
                from: `${row.id}-01-01`,
                to: `${row.id}-12-31`,
                by: 'month',
            });
        } else {
            const [of, at] = String(row.id).split('-').map(Number);

            apply({
                from: `${row.id}-01`,
                to: `${row.id}-${new Date(of, at, 0).getDate()}`,
                by: filters.release ? 'track' : 'release',
            });
        }
    };

    // Who paid, for what or where: then the question is what earned it, so the catalogue leads.
    const source =
        [chosen.platform?.name, chosen.use].filter(Boolean).join(', ') ||
        chosen.kind?.label ||
        (chosen.region && country(chosen.region));
    const catalogue = (
        <Catalogue
            rows={shared.rows}
            figures={shared.figures}
            sharesPending={shares === undefined}
            by={filters.by}
            title={
                source && filters.by !== 'month' && filters.by !== 'year'
                    ? `${source}: what earned most`
                    : 'The catalogue'
            }
            description={`What was counted, paid and spent, side by side. Click a row to narrow the report to it.${OVERLAP[filters.by] ?? ''}`}
            actions={
                <Segments
                    label="Listed by"
                    options={GROUPINGS}
                    pressed={filters.by}
                    onPress={(by) => apply({ by })}
                />
            }
            drill={drill}
            columns={columns}
            onColumns={setColumns}
        />
    );

    const paidFor = chosen.platform && (
        <PaidFor
            platform={chosen.platform.name}
            of={(chosen.track ?? chosen.release ?? chosen.artist)?.name}
            uses={uses}
            // Of everything the use was paid for: the track it was clicked on would be all there is to list.
            href={(use) =>
                index({
                    query: set({
                        ...filters,
                        use,
                        track: null,
                        by: ranked(report.platforms[0], filters.release),
                    }),
                })
            }
        />
    );

    return (
        <Page
            title="Reports"
            description={
                <>
                    <span className="font-medium text-foreground">
                        {subject}
                    </span>
                    : what came in, the streams and downloads behind it and what
                    the platforms counted themselves. Click a row, a platform, a
                    kind or a country to narrow the report to it.
                </>
            }
            actions={
                <>
                    {listed && (
                        <Button variant="outline" asChild>
                            <Link
                                href={transactions({
                                    query: set({
                                        from: filters.from,
                                        to: filters.to,
                                        date: filters.date,
                                        release: filters.release,
                                        track: filters.track,
                                        retailer: filters.platform,
                                        import: filters.import,
                                    }),
                                })}
                            >
                                Transactions
                            </Link>
                        </Button>
                    )}
                    <Button variant="outline" asChild>
                        <a href={csv.url({ query: exported })}>
                            <Sheet />
                            CSV
                        </a>
                    </Button>
                    <Button variant="outline" asChild>
                        <a href={pdf.url({ query: exported })}>
                            <FileDown />
                            PDF
                        </a>
                    </Button>
                </>
            }
        >
            <FilterBar
                url={index.url()}
                filters={filters}
                dates
                keys={['region', 'import', 'use']}
                selects={[
                    {
                        name: 'artist',
                        label: 'Artist',
                        placeholder: 'All artists',
                        records: 'artists',
                    },
                    {
                        name: 'release',
                        label: 'Release',
                        placeholder: 'All releases',
                        records: 'releases',
                    },
                    {
                        name: 'track',
                        label: 'Track',
                        placeholder: 'All tracks',
                        records: 'tracks',
                    },
                    {
                        name: 'platform',
                        label: 'Platform',
                        placeholder: 'All platforms',
                        options: platformOptions,
                    },
                    {
                        name: 'kind',
                        label: 'Kind of use',
                        placeholder: 'Every kind of use',
                        options: kindOptions,
                    },
                ]}
            >
                {chosen.region && (
                    <Button
                        variant="secondary"
                        size="sm"
                        onClick={() => apply({ region: null })}
                    >
                        {country(chosen.region)}
                        <X aria-label="Every country" />
                    </Button>
                )}
                {chosen.import && (
                    <Button
                        variant="secondary"
                        size="sm"
                        onClick={() => apply({ import: null })}
                    >
                        {chosen.import.name}
                        <X aria-label="Every import" />
                    </Button>
                )}
                {chosen.use && (
                    <Button
                        variant="secondary"
                        size="sm"
                        onClick={() => apply({ use: null })}
                    >
                        {chosen.use}
                        <X aria-label="Every use" />
                    </Button>
                )}
            </FilterBar>

            <KeyFigures
                figures={shared.figures}
                report={report}
                sharesPending={shares === undefined}
            />

            {/* Of one track the question left is what it was paid for; of many, which of them earned it. */}
            {chosen.track && paidFor}
            {source && catalogue}
            {!chosen.track && paidFor}

            <IncomeReport
                report={report}
                of={set(filters)}
                empty="No income in this selection."
            >
                {!source && catalogue}
            </IncomeReport>

            <MoneyFlow flow={flow} />
        </Page>
    );
}

Reports.layout = { breadcrumbs: [{ title: 'Reports', href: index() }] };
