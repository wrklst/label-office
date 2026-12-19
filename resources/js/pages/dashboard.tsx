import { Link } from '@inertiajs/react';
import { Upload } from 'lucide-react';
import { DateRange } from '@/components/date-range';
import {
    IncomeReport,
    KeyFigures,
    MoversPanel,
} from '@/components/income-report';
import type { Figures, Movers, Report } from '@/components/income-report';
import { EmptyState, Notice, Page } from '@/components/page';
import { RecordLink } from '@/components/record-link';
import { Button } from '@/components/ui/button';
import { dashboard } from '@/routes';
import { index as catalog } from '@/routes/catalog';
import {
    create as createImport,
    index as imports,
} from '@/routes/data-imports';
import { index as invoices } from '@/routes/invoices';
import { index as items } from '@/routes/items';
import { index as payees } from '@/routes/payees';
import { index as periods } from '@/routes/periods';
import { index as reports } from '@/routes/reports';
import { index as tracks } from '@/routes/tracks';
import { index as transactions } from '@/routes/transactions';
import { date, plural } from '@/lib/format';

type Props = {
    filters: { from: string; to: string; date: 'paid' | null };
    figures: Figures;
    /** The same figures of the same number of days right before the range. */
    before: Figures;
    report: Report;
    movers: Movers;
    attention: {
        unassigned_items: number;
        releases_without_contract: number;
        titles_differing: number;
        unconverted: number;
        imports: number;
        periods_due: number;
        uninvoiced: number;
        not_registered: number;
        payment_details_changed: number;
    };
    /** The releases still to come out that lack something, soonest first. */
    upcoming: {
        id: number;
        name: string;
        catalog_number: string | null;
        released_on: string;
        missing: string[];
    }[];
    hasData: boolean;
};

export default function Dashboard({
    filters,
    figures,
    before,
    report,
    movers,
    attention,
    upcoming,
    hasData,
}: Props) {
    // Every figure opens the report on the same dates, narrowed to what the figure is of.
    const range = {
        from: filters.from,
        to: filters.to,
        ...(filters.date ? { date: filters.date } : {}),
    };
    const report_ = (narrowed: Record<string, string> = {}) =>
        reports({ query: { ...range, ...narrowed } });
    const todo = [
        attention.unassigned_items > 0 && {
            text: `${plural(attention.unassigned_items, 'item')} not assigned to a release`,
            href: items({ query: { unassigned: 1 } }),
        },
        attention.releases_without_contract > 0 && {
            text: `${plural(attention.releases_without_contract, 'release')} without a contract`,
            href: catalog(),
        },
        attention.titles_differing > 0 && {
            text: `${plural(attention.titles_differing, 'track')} with a title a platform writes differently`,
            href: tracks({ query: { title_differs: 1 } }),
        },
        attention.unconverted > 0 && {
            text: `${plural(attention.unconverted, 'transaction')} without a conversion rate`,
            href: transactions({ query: { unconverted: 1 } }),
        },
        attention.imports > 0 && {
            text: `${plural(attention.imports, 'import')} flagged for cleanup`,
            href: imports({ query: { status: 'needs_cleanup' } }),
        },
        attention.periods_due > 0 && {
            text: `${plural(attention.periods_due, 'period')} ended and not created yet`,
            href: periods(),
        },
        attention.uninvoiced > 0 && {
            text: `${plural(attention.uninvoiced, 'statement')} not invoiced yet`,
            href: invoices(),
        },
        attention.payment_details_changed > 0 && {
            text: `${plural(attention.payment_details_changed, 'payee')} changed where they are paid: check with them before you pay`,
            href: payees({ query: { details_changed: 1 } }),
        },
        attention.not_registered > 0 && {
            text: `${plural(attention.not_registered, 'track')} out and not registered for neighbouring rights`,
            href: tracks({ query: { not_registered: 1 } }),
        },
    ].filter((entry) => entry !== false);
    const notReady = upcoming.length > 0 && (
        <Notice title="Coming out and not ready">
            <ul className="grid gap-0.5">
                {upcoming.map((release) => (
                    <li key={release.id}>
                        <RecordLink to="release" id={release.id}>
                            {[release.catalog_number, release.name]
                                .filter(Boolean)
                                .join(' ')}
                        </RecordLink>
                        , out {date(release.released_on)}:{' '}
                        {release.missing.join(', ')}
                    </li>
                ))}
            </ul>
        </Notice>
    );

    if (!hasData) {
        return (
            <Page title="Dashboard">
                {notReady}
                <EmptyState
                    title="Nothing imported yet"
                    description="Upload a statement from your distributor, Bandcamp or your neighbouring rights society. Releases, tracks and artists are created from the file."
                    action={
                        <Button asChild>
                            <Link href={createImport()}>
                                <Upload />
                                Import a file
                            </Link>
                        </Button>
                    }
                />
            </Page>
        );
    }

    return (
        <Page
            title="Dashboard"
            actions={
                <DateRange
                    url={dashboard.url()}
                    filters={filters}
                    note="Without dates: the last twelve months."
                />
            }
        >
            {todo.length > 0 && (
                <Notice title="Needs attention before the next statements">
                    <ul className="grid gap-0.5">
                        {todo.map((entry) => (
                            <li key={entry.text}>
                                <Link
                                    href={entry.href}
                                    className="underline underline-offset-4"
                                >
                                    {entry.text}
                                </Link>
                            </li>
                        ))}
                    </ul>
                </Notice>
            )}
            {notReady}

            <KeyFigures
                figures={figures}
                report={report}
                before={before}
                link={report_}
            />

            <IncomeReport
                report={report}
                of={range}
                empty="No income in this range."
                brief
                actions={
                    <Button variant="outline" size="sm" asChild>
                        <Link href={report_()}>Open the report</Link>
                    </Button>
                }
            />

            <MoversPanel
                movers={movers}
                to="release"
                title="Releases by income"
                actions={
                    <Button variant="outline" size="sm" asChild>
                        <Link href={report_({ by: 'release' })}>
                            All releases
                        </Link>
                    </Button>
                }
            />
        </Page>
    );
}

Dashboard.layout = { breadcrumbs: [{ title: 'Dashboard', href: dashboard() }] };
