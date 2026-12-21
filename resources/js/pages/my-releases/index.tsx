import { Link } from '@inertiajs/react';
import { EmptyState, Page, Panel } from '@/components/page';
import { Badge } from '@/components/ui/badge';
import { date } from '@/lib/format';
import { index, show } from '@/routes/my-releases';

type Row = {
    id: number;
    release: string;
    label: string | null;
    status: string;
    opened_at: string | null;
    waiting: number;
};

export default function MyReleases({ intakes }: { intakes: Row[] }) {
    return (
        <Page
            title="My releases"
            description="What labels ask you for a release before the agreement is drafted: the tracklist, the details, the masters, the cover."
        >
            {intakes.length === 0 ? (
                <EmptyState
                    title="Nothing asked for"
                    description="When a label asks you for what a release needs, it appears here."
                />
            ) : (
                <Panel flush>
                    <ul className="divide-y text-sm">
                        {intakes.map((intake) => (
                            <li key={intake.id}>
                                <Link
                                    href={show(intake.id)}
                                    className="flex flex-wrap items-center justify-between gap-3 px-4 py-3 hover:bg-muted/50"
                                >
                                    <span>
                                        <span className="font-medium">
                                            {intake.release}
                                        </span>
                                        <span className="block text-xs text-muted-foreground">
                                            {intake.label}
                                            {intake.opened_at &&
                                                ` · asked ${date(intake.opened_at)}`}
                                        </span>
                                    </span>
                                    {intake.status === 'complete' ? (
                                        <Badge>Everything accepted</Badge>
                                    ) : intake.waiting > 0 ? (
                                        <Badge>
                                            {intake.waiting === 1
                                                ? '1 thing waiting for you'
                                                : `${intake.waiting} things waiting for you`}
                                        </Badge>
                                    ) : (
                                        <Badge variant="secondary">
                                            With the label
                                        </Badge>
                                    )}
                                </Link>
                            </li>
                        ))}
                    </ul>
                </Panel>
            )}
        </Page>
    );
}

MyReleases.layout = {
    breadcrumbs: [{ title: 'My releases', href: index() }],
};
