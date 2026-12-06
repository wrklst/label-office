import { Link, useHttp } from '@inertiajs/react';
import { CalendarPlus, ChevronLeft, ChevronRight } from 'lucide-react';
import { useEffect, useState } from 'react';
import ReleaseCalendarController from '@/actions/App/Http/Controllers/ReleaseCalendarController';
import { EmptyState, Page } from '@/components/page';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { date } from '@/lib/format';
import { cn } from '@/lib/utils';
import { index } from '@/routes/calendar';
import { show as showRelease } from '@/routes/releases';

type Entry = {
    date: string;
    kind: 'release' | 'preorder';
    id: number;
    name: string;
    catalog_number: string | null;
    artist: string | null;
    /** What the release still lacks before it can come out; empty once it is out. */
    missing: string[];
};

const WEEKDAYS = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];

/** Every day from one to the other, as Y-m-d. */
function daysBetween(from: string, to: string): string[] {
    const days: string[] = [];
    const end = new Date(`${to}T00:00:00Z`);

    for (
        const day = new Date(`${from}T00:00:00Z`);
        day <= end;
        day.setUTCDate(day.getUTCDate() + 1)
    ) {
        days.push(day.toISOString().slice(0, 10));
    }

    return days;
}

function EntryLink({ entry }: { entry: Entry }) {
    const title = `${entry.artist ? `${entry.artist} – ` : ''}${entry.name}`;

    return (
        <Link
            href={showRelease(entry.id)}
            title={[
                entry.kind === 'preorder' ? 'Pre-order starts' : 'Comes out',
                title,
                entry.catalog_number,
                entry.missing.length > 0
                    ? `Not ready: ${entry.missing.join(', ')}`
                    : null,
            ]
                .filter(Boolean)
                .join(' · ')}
            className={cn(
                'flex items-center gap-1 rounded px-1.5 py-0.5 text-xs text-foreground hover:underline',
                entry.kind === 'preorder'
                    ? 'border border-dashed'
                    : 'bg-primary/10 font-medium',
            )}
        >
            {entry.missing.length > 0 && (
                <span
                    aria-label="Not ready"
                    className="size-1.5 shrink-0 rounded-full bg-amber-500"
                />
            )}
            <span className="truncate">
                {entry.kind === 'preorder' && 'Pre-order: '}
                {title}
            </span>
        </Link>
    );
}

/**
 * The address of the feed is on no page: it is fetched when the dialog
 * opens, which is when this is mounted.
 */
function FeedAddress() {
    const http = useHttp();
    const [url, setUrl] = useState<string | null | undefined>(undefined);
    const take = (request: Promise<unknown>): void => {
        request
            .then((data) => setUrl((data as { url: string | null }).url))
            .catch(() => undefined);
    };

    useEffect(() => {
        take(http.get(ReleaseCalendarController.feedAddress.url()));
        // Once, when the dialog opens.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, []);

    if (url === undefined) {
        return <p className="text-sm text-muted-foreground">Loading…</p>;
    }

    if (url === null) {
        return (
            <div>
                <Button
                    onClick={() =>
                        take(
                            http.post(ReleaseCalendarController.makeFeed.url()),
                        )
                    }
                >
                    Make an address
                </Button>
            </div>
        );
    }

    return (
        <div className="grid gap-3">
            <Input
                readOnly
                aria-label="Address of the feed"
                value={url}
                onFocus={(event) => event.target.select()}
            />
            <p className="text-xs text-muted-foreground">
                In a calendar application, add a calendar by its address, often
                under “Subscribe” or “From URL”, and paste this one.
            </p>
            <div className="flex flex-wrap gap-2">
                <Button
                    variant="outline"
                    onClick={() => navigator.clipboard.writeText(url)}
                >
                    Copy
                </Button>
                <Button
                    variant="outline"
                    onClick={() =>
                        take(
                            http.post(ReleaseCalendarController.makeFeed.url()),
                        )
                    }
                >
                    Make a new address
                </Button>
                <Button
                    variant="outline"
                    onClick={() =>
                        take(
                            http.delete(
                                ReleaseCalendarController.closeFeed.url(),
                            ),
                        )
                    }
                >
                    Switch off
                </Button>
            </div>
            <p className="text-xs text-muted-foreground">
                A new address stops the one before. Make one when the address
                got to someone it was not meant for.
            </p>
        </div>
    );
}

export default function Calendar({
    month,
    previous,
    next,
    from,
    to,
    today,
    entries,
}: {
    month: string;
    previous: string;
    next: string;
    from: string;
    to: string;
    today: string;
    entries: Entry[];
}) {
    const byDay = new Map<string, Entry[]>();

    for (const entry of entries) {
        byDay.set(entry.date, [...(byDay.get(entry.date) ?? []), entry]);
    }

    const inMonth = entries.filter((entry) => entry.date.startsWith(month));

    return (
        <Page
            title="Calendar"
            description="The day each release comes out and the day its pre-order starts. A dashed entry is a pre-order; an amber dot says the release still lacks something before it can come out."
            actions={
                <>
                    <Button variant="outline" size="icon" asChild>
                        <Link
                            href={index({ query: { month: previous } })}
                            aria-label="The month before"
                        >
                            <ChevronLeft />
                        </Link>
                    </Button>
                    <span
                        data-calendar-month
                        className="min-w-24 text-center text-sm font-medium"
                    >
                        {new Date(`${month}-01T00:00:00Z`).toLocaleDateString(
                            'en-GB',
                            { month: 'long', year: 'numeric', timeZone: 'UTC' },
                        )}
                    </span>
                    <Button variant="outline" size="icon" asChild>
                        <Link
                            href={index({ query: { month: next } })}
                            aria-label="The month after"
                        >
                            <ChevronRight />
                        </Link>
                    </Button>
                    <Button variant="outline" asChild>
                        <Link href={index()}>This month</Link>
                    </Button>
                    <Dialog>
                        <DialogTrigger asChild>
                            <Button variant="outline">
                                <CalendarPlus />
                                Subscribe
                            </Button>
                        </DialogTrigger>
                        <DialogContent>
                            <DialogHeader>
                                <DialogTitle>
                                    Subscribe to the calendar
                                </DialogTitle>
                                <DialogDescription>
                                    A calendar application that subscribes to
                                    this address shows the release dates and
                                    pre-order dates of the last twelve months
                                    and of everything to come, and keeps them up
                                    to date. Whoever has the address reads the
                                    titles and dates of releases that are not
                                    out yet.
                                </DialogDescription>
                            </DialogHeader>
                            <FeedAddress />
                        </DialogContent>
                    </Dialog>
                </>
            }
        >
            <div className="hidden overflow-hidden rounded-xl border md:block">
                <div className="grid grid-cols-7 border-b bg-muted/40 text-xs text-muted-foreground">
                    {WEEKDAYS.map((weekday) => (
                        <div key={weekday} className="px-2 py-1.5">
                            {weekday}
                        </div>
                    ))}
                </div>
                <div className="grid grid-cols-7">
                    {daysBetween(from, to).map((day) => (
                        <div
                            key={day}
                            data-day={day}
                            className={cn(
                                'min-h-28 min-w-0 border-r border-b p-1.5 [&:nth-child(7n)]:border-r-0',
                                !day.startsWith(month) && 'bg-muted/30',
                            )}
                        >
                            <div
                                className={cn(
                                    'mb-1 text-xs tabular-nums',
                                    day === today
                                        ? 'font-semibold text-primary'
                                        : 'text-muted-foreground',
                                )}
                            >
                                {Number(day.slice(8))}
                            </div>
                            <div className="grid gap-1">
                                {byDay.get(day)?.map((entry) => (
                                    <EntryLink
                                        key={`${entry.kind}-${entry.id}`}
                                        entry={entry}
                                    />
                                ))}
                            </div>
                        </div>
                    ))}
                </div>
            </div>

            <ul className="grid gap-2 md:hidden">
                {inMonth.map((entry) => (
                    <li
                        key={`${entry.kind}-${entry.id}`}
                        className="grid grid-cols-[6rem_minmax(0,1fr)] items-center gap-2 text-sm"
                    >
                        <span className="text-muted-foreground tabular-nums">
                            {date(entry.date)}
                        </span>
                        <EntryLink entry={entry} />
                    </li>
                ))}
            </ul>

            {inMonth.length === 0 && (
                <EmptyState
                    title="Nothing in this month"
                    description="A release appears on the day it comes out, and on the day its pre-order starts, once the release has those dates."
                />
            )}
        </Page>
    );
}

Calendar.layout = { breadcrumbs: [{ title: 'Calendar', href: index() }] };
