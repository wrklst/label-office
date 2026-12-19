import { MoneyFlow } from '@/components/money-flow';
import type { Flow } from '@/components/money-flow';
import { Form, Link, setLayoutProps } from '@inertiajs/react';
import { ExternalLink } from 'lucide-react';
import DataImportController from '@/actions/App/Http/Controllers/DataImportController';
import { Amount } from '@/components/amount';
import { IncomeReport } from '@/components/income-report';
import type { Report } from '@/components/income-report';
import { DeleteButton } from '@/components/delete-button';
import { Field, SelectInput } from '@/components/field';
import { FormDialog } from '@/components/form-dialog';
import InputError from '@/components/input-error';
import { EmptyState, Notice, Page, Panel, Stat } from '@/components/page';
import { InvoiceStatusBadge, StatementInvoicing } from '@/components/invoicing';
import type { InvoiceStatus, StatementState } from '@/components/invoicing';
import { SortableHead } from '@/components/sortable-head';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
    Table,
    TableBody,
    TableCell,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { useTableSort } from '@/hooks/use-table-sort';
import { count, date, plural } from '@/lib/format';
import { index as catalog } from '@/routes/catalog';
import { create, index } from '@/routes/data-imports';
import { index as invoices } from '@/routes/invoices';
import { index as items } from '@/routes/items';
import { index as transactions } from '@/routes/transactions';
import { deleteDescription, ImportStatusBadge } from './index';

type Props = {
    import: {
        id: number;
        name: string;
        importer_name: string;
        original_filename: string | null;
        status: 'pending' | 'imported' | 'review' | 'failed' | 'deleted';
        /** Still pending long after it was started: the run died. */
        stalled: boolean;
        tags: string[] | null;
        rows_count: number;
        transactions_count: number;
        duplicates_count: number;
        errors_count: number;
        created_releases_count: number;
        created_tracks_count: number;
        needs_cleanup: boolean;
        total: string;
        errors: { line: number | null; message: string }[] | null;
        metadata: {
            duplicates?: Duplicate[];
            resolved_duplicates?: (Duplicate & { decision: string })[];
            skipped?: number;
            unassigned?: number;
            unconverted?: number;
        } | null;
        default_paid_timestamp: string | null;
        created_at: string;
        user: string | null;
    };
    unassignedItems: number;
    flow: Flow;
    invoicing: {
        state: StatementState;
        invoiced: string;
        remaining: string;
        counts_from: string | null;
        invoices: {
            id: number;
            number: string | null;
            recipient: string | null;
            status: InvoiceStatus;
            issued_on: string | null;
            paid_on: string | null;
            amount: string;
            lexware_url: string | null;
        }[];
    } | null;
    report: Report;
};

type Duplicate = {
    key: string;
    kind: 'sum' | 'line';
    release: string | null;
    existing: {
        id: number;
        paid: string;
        total: string;
        memo: string | null;
        source: string | null;
    }[];
    existing_total: string;
    imported: { count: number; total: string; tracks: string[] };
};

const DECISIONS: Record<string, string> = {
    replace:
        'Merge: keep the lines of this file, remove the existing transaction',
    skip: 'Leave these lines of the file out, keep the existing transaction',
    both: 'Not a duplicate: keep both',
};

function DuplicateSides({ duplicate }: { duplicate: Duplicate }) {
    return (
        <div className="grid gap-3 text-sm sm:grid-cols-2">
            <div>
                <p className="text-xs font-medium text-muted-foreground">
                    Already booked
                </p>
                <ul className="mt-1 grid gap-1">
                    {duplicate.existing.map((transaction) => (
                        <li key={transaction.id}>
                            <Amount value={transaction.total} /> · paid{' '}
                            {date(transaction.paid)}
                            {transaction.source && ` · ${transaction.source}`}
                            {transaction.memo && (
                                <p className="text-xs text-muted-foreground">
                                    {transaction.memo}
                                </p>
                            )}
                        </li>
                    ))}
                </ul>
            </div>
            <div>
                <p className="text-xs font-medium text-muted-foreground">
                    In this file
                </p>
                <p className="mt-1">
                    <Amount value={duplicate.imported.total} /> in{' '}
                    {plural(duplicate.imported.count, 'line')}
                </p>
                {duplicate.imported.tracks.length > 0 && (
                    <p className="text-xs text-muted-foreground">
                        {duplicate.imported.tracks.join(', ')}
                    </p>
                )}
            </div>
        </div>
    );
}

/**
 * An import that was held: nothing is booked until each possible duplicate is decided.
 */
function DuplicateReview({
    importId,
    duplicates,
}: {
    importId: number;
    duplicates: Duplicate[];
}) {
    return (
        <Panel
            title={`Possible duplicates (${duplicates.length})`}
            description="Lines of this file look like transactions that exist already, so nothing was imported yet. A merge keeps the detailed lines of the file and removes the earlier transaction; the lines stay unpublished if the transaction was, and take over its contract, payee and ledger."
        >
            <Form
                {...DataImportController.resolve.form(importId)}
                className="grid gap-4"
            >
                {({ errors, processing }) => (
                    <>
                        {duplicates.map((duplicate) => (
                            <fieldset
                                key={duplicate.key}
                                className="grid gap-3 rounded-lg border p-3"
                            >
                                <legend className="px-1 text-sm font-medium">
                                    {duplicate.release ?? 'Release'} ·{' '}
                                    {duplicate.kind === 'sum'
                                        ? 'same total in the month'
                                        : 'same amount on the same day'}
                                </legend>
                                <DuplicateSides duplicate={duplicate} />
                                <SelectInput
                                    name={`decisions[${duplicate.key}]`}
                                    defaultValue="replace"
                                    aria-label={`Decision for ${duplicate.release ?? 'the release'}`}
                                >
                                    {Object.entries(DECISIONS).map(
                                        ([value, label]) => (
                                            <option key={value} value={value}>
                                                {label}
                                            </option>
                                        ),
                                    )}
                                </SelectInput>
                            </fieldset>
                        ))}
                        <InputError message={errors.decisions} />
                        <div>
                            <Button disabled={processing}>
                                Import with these decisions
                            </Button>
                        </div>
                    </>
                )}
            </Form>
        </Panel>
    );
}

const ERROR_COLUMNS = {
    line: (row: { line: number | null; message: string }) => row.line,
    message: (row: { line: number | null; message: string }) => row.message,
};

const NO_ERRORS: { line: number | null; message: string }[] = [];

function EditDialog({ dataImport }: { dataImport: Props['import'] }) {
    return (
        <FormDialog
            trigger={<Button variant="outline">Edit</Button>}
            title="Edit import"
            description="Its name and tags, which the list of imports can be searched by."
            form={DataImportController.update.form(dataImport.id)}
        >
            {(errors) => (
                <>
                    <Field
                        label="Name"
                        htmlFor="name"
                        error={errors.name}
                        required
                    >
                        <Input
                            id="name"
                            name="name"
                            defaultValue={dataImport.name}
                            required
                        />
                    </Field>
                    <Field
                        label="Tags"
                        htmlFor="tags"
                        error={errors.tags}
                        hint="Separated by commas."
                    >
                        <Input
                            id="tags"
                            name="tags"
                            defaultValue={(dataImport.tags ?? []).join(', ')}
                        />
                    </Field>
                </>
            )}
        </FormDialog>
    );
}

export default function ShowDataImport({
    import: dataImport,
    unassignedItems,
    flow,
    invoicing,
    report,
}: Props) {
    // At most 200 lines are kept, so all of them are here and sort in the browser.
    const { rows: errorRows, sorter: errorSorter } = useTableSort(
        dataImport.errors ?? NO_ERRORS,
        ERROR_COLUMNS,
    );
    const failed = dataImport.status === 'failed';
    const stalled = dataImport.stalled;
    const deleted = dataImport.status === 'deleted';
    const review = dataImport.status === 'review';
    const resolved = dataImport.metadata?.resolved_duplicates ?? [];
    const skipped = dataImport.metadata?.skipped ?? 0;
    const unconverted = dataImport.metadata?.unconverted ?? 0;
    const unassigned = dataImport.metadata?.unassigned ?? 0;

    setLayoutProps({
        breadcrumbs: [
            { title: 'Data imports', href: index() },
            { title: dataImport.name, href: '#' },
        ],
    });

    return (
        <Page
            title={dataImport.name}
            description={
                <span className="flex flex-wrap items-center gap-2">
                    <ImportStatusBadge
                        status={dataImport.status}
                        needsCleanup={dataImport.needs_cleanup}
                    />
                    {[
                        dataImport.importer_name,
                        dataImport.original_filename,
                        `uploaded ${date(dataImport.created_at)}${dataImport.user ? ` by ${dataImport.user}` : ''}`,
                        dataImport.default_paid_timestamp &&
                            `statement date ${date(dataImport.default_paid_timestamp)}`,
                    ]
                        .filter(Boolean)
                        .join(' · ')}
                    {(dataImport.tags ?? []).map((tag) => (
                        <Badge key={tag} variant="outline">
                            {tag}
                        </Badge>
                    ))}
                </span>
            }
            actions={
                <>
                    {!deleted && <EditDialog dataImport={dataImport} />}
                    {dataImport.status === 'imported' && (
                        <Button variant="outline" asChild>
                            <Link
                                href={transactions({
                                    query: { import: dataImport.id },
                                })}
                            >
                                View transactions
                            </Link>
                        </Button>
                    )}
                    {!deleted && (
                        <DeleteButton
                            url={DataImportController.destroy.url(
                                dataImport.id,
                            )}
                            label="Delete import"
                            confirmLabel="Delete import and transactions"
                            title={`Delete ${dataImport.name}?`}
                            description={deleteDescription(
                                dataImport.transactions_count,
                            )}
                        />
                    )}
                </>
            }
        >
            {(failed || stalled) && (
                <div className="rounded-xl border border-red-300 bg-red-50 px-4 py-3 text-sm text-red-900 dark:border-red-900 dark:bg-red-950/40 dark:text-red-200">
                    <p className="font-medium">
                        {stalled
                            ? 'The import did not finish. Nothing was saved.'
                            : 'Nothing was imported.'}
                    </p>
                    {failed && (
                        <p className="mt-1">
                            {dataImport.errors?.[0]?.message}
                        </p>
                    )}
                    <Button
                        variant="outline"
                        size="sm"
                        className="mt-3"
                        asChild
                    >
                        <Link href={create()}>Try again</Link>
                    </Button>
                </div>
            )}

            {review && (
                <DuplicateReview
                    importId={dataImport.id}
                    duplicates={dataImport.metadata?.duplicates ?? []}
                />
            )}

            {resolved.length > 0 && (
                <Panel
                    title="Duplicates decided at import"
                    description="What was done about lines that looked like existing transactions."
                >
                    <div className="grid gap-4">
                        {resolved.map((duplicate) => (
                            <div key={duplicate.key} className="grid gap-2">
                                <p className="text-sm font-medium">
                                    {duplicate.release ?? 'Release'} ·{' '}
                                    {DECISIONS[duplicate.decision] ??
                                        duplicate.decision}
                                </p>
                                <DuplicateSides duplicate={duplicate} />
                            </div>
                        ))}
                    </div>
                </Panel>
            )}

            {deleted && (
                <p className="text-sm text-muted-foreground">
                    This import was deleted. Its transactions are gone and no
                    invoice bills it.
                </p>
            )}

            {!failed && !stalled && !review && !deleted && (
                <>
                    <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                        <Stat
                            label="Total imported"
                            value={<Amount value={dataImport.total} />}
                            hint={
                                <Amount
                                    value={dataImport.total}
                                    precise
                                    muted
                                />
                            }
                        />
                        <Stat
                            label="Transactions"
                            value={count(dataImport.transactions_count)}
                            hint={`of ${count(dataImport.rows_count)} lines in the file`}
                        />
                        <Stat
                            label="Skipped"
                            value={count(dataImport.duplicates_count + skipped)}
                            hint={`${count(dataImport.duplicates_count)} already imported, ${count(skipped)} left out (payouts, lines without an amount, or kinds of sale switched off)`}
                        />
                        <Stat
                            label="Added to catalog"
                            value={`${dataImport.created_releases_count} / ${dataImport.created_tracks_count}`}
                            hint="new releases / tracks"
                        />
                    </div>

                    {invoicing && (
                        <Panel
                            title="Invoice"
                            description={`The distributor pays this statement only once you have invoiced it. ${
                                invoicing.counts_from
                                    ? `Its income counts from ${date(invoicing.counts_from)}.`
                                    : 'Its income counts once its invoices are paid: until then it is in no period, and none of it is payable.'
                            }`}
                            actions={
                                <div className="flex items-center gap-2">
                                    <StatementInvoicing
                                        state={invoicing.state}
                                    />
                                    <Button variant="outline" size="sm" asChild>
                                        <Link href={invoices()}>
                                            {invoicing.state ===
                                                'not_invoiced' ||
                                            invoicing.state === 'partly'
                                                ? 'Invoice it'
                                                : 'All invoices'}
                                        </Link>
                                    </Button>
                                </div>
                            }
                            flush
                        >
                            {invoicing.invoices.length === 0 ? (
                                <EmptyState
                                    compact
                                    title="No invoice bills this statement yet."
                                />
                            ) : (
                                <ul className="divide-y text-sm">
                                    {invoicing.invoices.map((invoice) => (
                                        <li
                                            key={invoice.id}
                                            className="flex flex-wrap items-center gap-x-3 gap-y-1 px-4 py-2"
                                        >
                                            <span className="font-medium">
                                                {invoice.number ?? 'Draft'}
                                            </span>
                                            {invoice.recipient && (
                                                <span className="text-muted-foreground">
                                                    {invoice.recipient}
                                                </span>
                                            )}
                                            <span className="text-muted-foreground">
                                                {date(invoice.issued_on)}
                                            </span>
                                            <InvoiceStatusBadge
                                                status={invoice.status}
                                            />
                                            {invoice.paid_on && (
                                                <span className="text-muted-foreground">
                                                    paid {date(invoice.paid_on)}
                                                </span>
                                            )}
                                            <span className="ml-auto tabular-nums">
                                                <Amount
                                                    value={invoice.amount}
                                                />
                                            </span>
                                            {invoice.lexware_url && (
                                                <a
                                                    href={invoice.lexware_url}
                                                    target="_blank"
                                                    rel="noreferrer"
                                                    className="inline-flex items-center gap-1 text-muted-foreground underline underline-offset-4"
                                                >
                                                    Lexware{' '}
                                                    <ExternalLink className="size-3" />
                                                </a>
                                            )}
                                        </li>
                                    ))}
                                    {invoicing.state === 'partly' && (
                                        <li className="px-4 py-2 text-muted-foreground">
                                            <Amount
                                                value={invoicing.remaining}
                                            />{' '}
                                            still to invoice.
                                        </li>
                                    )}
                                </ul>
                            )}
                        </Panel>
                    )}

                    <MoneyFlow flow={flow} />

                    {(unassigned > 0 ||
                        unconverted > 0 ||
                        dataImport.errors_count > 0) && (
                        <Notice title="To clean up">
                            <ul className="grid gap-1">
                                {unassigned > 0 && (
                                    <li>
                                        {plural(unassigned, 'transaction')}{' '}
                                        could not be matched to a release
                                        {unassignedItems > 0
                                            ? ` (${plural(unassignedItems, 'item')})`
                                            : ''}
                                        .{' '}
                                        <Link
                                            href={items({
                                                query: { unassigned: 1 },
                                            })}
                                            className="underline underline-offset-4"
                                        >
                                            Assign items
                                        </Link>
                                    </li>
                                )}
                                {unconverted > 0 && (
                                    <li>
                                        {plural(unconverted, 'transaction')}{' '}
                                        {unconverted === 1 ? 'is' : 'are'} in
                                        another currency and{' '}
                                        {unconverted === 1 ? 'has' : 'have'} no
                                        conversion rate, so{' '}
                                        {unconverted === 1
                                            ? 'it is'
                                            : 'they are'}{' '}
                                        not counted.{' '}
                                        <Link
                                            href={transactions({
                                                query: {
                                                    import: dataImport.id,
                                                    unconverted: 1,
                                                },
                                            })}
                                            className="underline underline-offset-4"
                                        >
                                            Show them
                                        </Link>
                                    </li>
                                )}
                                {dataImport.errors_count > 0 && (
                                    <li>
                                        {plural(
                                            dataImport.errors_count,
                                            'line',
                                        )}{' '}
                                        could not be read and{' '}
                                        {dataImport.errors_count === 1
                                            ? 'was'
                                            : 'were'}{' '}
                                        left out. See below.
                                    </li>
                                )}
                            </ul>
                        </Notice>
                    )}

                    {dataImport.created_releases_count > 0 && (
                        <p className="text-sm text-muted-foreground">
                            New releases have no contract yet, so their income
                            stays with the label.{' '}
                            <Link
                                href={catalog()}
                                className="underline underline-offset-4"
                            >
                                Assign contracts in the catalog manager
                            </Link>
                            .
                        </p>
                    )}

                    <IncomeReport
                        report={report}
                        of={{ import: dataImport.id }}
                    />

                    {(dataImport.errors?.length ?? 0) > 0 && (
                        <Panel
                            title="Lines left out"
                            description={
                                dataImport.errors_count >
                                (dataImport.errors?.length ?? 0)
                                    ? `Showing the first ${dataImport.errors?.length} of ${dataImport.errors_count}.`
                                    : undefined
                            }
                            flush
                        >
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        <SortableHead
                                            column="line"
                                            sorter={errorSorter}
                                            className="w-24"
                                        >
                                            Line
                                        </SortableHead>
                                        <SortableHead
                                            column="message"
                                            sorter={errorSorter}
                                        >
                                            Problem
                                        </SortableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {errorRows.map((error, position) => (
                                        <TableRow key={position}>
                                            <TableCell className="tabular-nums">
                                                {error.line ?? '–'}
                                            </TableCell>
                                            <TableCell>
                                                {error.message}
                                            </TableCell>
                                        </TableRow>
                                    ))}
                                </TableBody>
                            </Table>
                        </Panel>
                    )}
                </>
            )}
        </Page>
    );
}
