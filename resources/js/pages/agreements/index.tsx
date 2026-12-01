import { Link } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { AgreementStatus } from '@/components/agreement-document';
import AgreementController from '@/actions/App/Http/Controllers/AgreementController';
import { FileDrop } from '@/components/file-drop';
import { FilterBar } from '@/components/filter-bar';
import { Notice } from '@/components/notice';
import { EmptyState, Page, Panel } from '@/components/page';
import { Pagination } from '@/components/pagination';
import { RecordLink } from '@/components/record-link';
import { SortableHead } from '@/components/sortable-head';
import { Badge } from '@/components/ui/badge';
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
import { date } from '@/lib/format';
import { index as templates } from '@/routes/agreement-templates';
import { create, index, show } from '@/routes/agreements';
import type { Paginated } from '@/types';

type Row = {
    id: number;
    name: string;
    status: string;
    payee: string | null;
    payee_id: number | null;
    unmatched: boolean;
    covers: {
        release: { id: number; name: string };
        tracks: { id: number; name: string }[];
    }[];
    sent_at: string | null;
    signed_at: string | null;
};

export default function Agreements({
    agreements,
    hasTemplates,
    disclaimer,
    filters,
}: {
    agreements: Paginated<Row>;
    hasTemplates: boolean;
    disclaimer: string;
    filters: {
        search: string;
        unmatched: boolean;
        out: boolean;
        sort: string | null;
        direction: SortDirection | null;
    };
}) {
    const { apply } = useFilters(index.url(), filters);
    const sorter = serverSorter(filters, apply);
    const filtered = Boolean(
        filters.search || filters.unmatched || filters.out,
    );

    return (
        <Page
            title="Agreements"
            description="The written agreements with your payees: drafted from a template, sent for signature and signed online by every party."
            actions={
                hasTemplates && (
                    <Button asChild>
                        <Link href={create()}>
                            <Plus />
                            New agreement
                        </Link>
                    </Button>
                )
            }
        >
            <Notice id="legal">{disclaimer}</Notice>
            <Panel
                title="Already signed?"
                description="Drop agreements that were signed elsewhere, such as older ones on paper: PDF, JPEG or PNG, up to 20 MB each. Each file is filed as it is, named after its file, and you match it to its payee, contract and release afterwards."
            >
                <FileDrop
                    url={AgreementController.storeFiled.url()}
                    accept={['application/pdf', 'image/jpeg', 'image/png']}
                    maxMegabytes={20}
                    label="Drop signed agreements here"
                />
            </Panel>
            {(agreements.total > 0 || filtered) && (
                <FilterBar
                    url={index.url()}
                    filters={filters}
                    search="Search agreements or payees…"
                    checks={[
                        { name: 'unmatched', label: 'To match' },
                        { name: 'out', label: 'Out for signature' },
                    ]}
                />
            )}
            {!hasTemplates && agreements.data.length === 0 && !filtered ? (
                <EmptyState
                    title="Start with a template"
                    description="An agreement is made from one of your templates."
                    action={
                        <Button asChild>
                            <Link href={templates()}>Agreement templates</Link>
                        </Button>
                    }
                />
            ) : agreements.data.length === 0 ? (
                <EmptyState
                    title={
                        filtered ? 'No agreement matches' : 'No agreements yet'
                    }
                    description={
                        filtered
                            ? undefined
                            : 'Draft one for a remix or a release before it comes out.'
                    }
                />
            ) : (
                <Panel flush>
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <SortableHead column="name" sorter={sorter}>
                                    Name
                                </SortableHead>
                                <SortableHead column="payee" sorter={sorter}>
                                    Payee
                                </SortableHead>
                                <TableHead>Releases and tracks</TableHead>
                                <SortableHead column="status" sorter={sorter}>
                                    Status
                                </SortableHead>
                                <SortableHead column="sent_at" sorter={sorter}>
                                    Sent
                                </SortableHead>
                                <SortableHead
                                    column="signed_at"
                                    sorter={sorter}
                                >
                                    Signed
                                </SortableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {agreements.data.map((agreement) => (
                                <TableRow key={agreement.id}>
                                    <TableCell className="font-medium">
                                        <Link
                                            href={show(agreement.id)}
                                            className="hover:underline"
                                        >
                                            {agreement.name}
                                        </Link>
                                    </TableCell>
                                    <TableCell>
                                        {agreement.unmatched ? (
                                            <Badge variant="secondary">
                                                To match
                                            </Badge>
                                        ) : (
                                            <RecordLink
                                                to="payee"
                                                id={agreement.payee_id}
                                            >
                                                {agreement.payee}
                                            </RecordLink>
                                        )}
                                    </TableCell>
                                    <TableCell className="text-muted-foreground">
                                        {agreement.covers.length === 0
                                            ? '–'
                                            : agreement.covers.map((cover) => (
                                                  <span
                                                      key={cover.release.id}
                                                      className="block"
                                                  >
                                                      <RecordLink
                                                          to="release"
                                                          id={cover.release.id}
                                                      >
                                                          {cover.release.name}
                                                      </RecordLink>
                                                      {cover.tracks.map(
                                                          (track, at) => (
                                                              <span
                                                                  key={track.id}
                                                              >
                                                                  {at === 0
                                                                      ? ': '
                                                                      : ', '}
                                                                  <RecordLink
                                                                      to="track"
                                                                      id={
                                                                          track.id
                                                                      }
                                                                  >
                                                                      {
                                                                          track.name
                                                                      }
                                                                  </RecordLink>
                                                              </span>
                                                          ),
                                                      )}
                                                  </span>
                                              ))}
                                    </TableCell>
                                    <TableCell>
                                        <AgreementStatus
                                            status={agreement.status}
                                        />
                                    </TableCell>
                                    <TableCell className="text-muted-foreground">
                                        {agreement.sent_at
                                            ? date(agreement.sent_at)
                                            : '–'}
                                    </TableCell>
                                    <TableCell className="text-muted-foreground">
                                        {agreement.signed_at
                                            ? date(agreement.signed_at)
                                            : '–'}
                                    </TableCell>
                                </TableRow>
                            ))}
                        </TableBody>
                    </Table>
                    <Pagination page={agreements} />
                </Panel>
            )}
        </Page>
    );
}

Agreements.layout = { breadcrumbs: [{ title: 'Agreements', href: index() }] };
