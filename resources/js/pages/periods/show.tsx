import { MoneyFlow } from '@/components/money-flow';
import type { Flow } from '@/components/money-flow';
import { Link, router, setLayoutProps } from '@inertiajs/react';
import { Banknote, FileText, Pencil, Send, Undo2 } from 'lucide-react';
import PeriodController from '@/actions/App/Http/Controllers/PeriodController';
import { Amount } from '@/components/amount';
import { IncomeReport } from '@/components/income-report';
import type { Report } from '@/components/income-report';
import { DeleteButton } from '@/components/delete-button';
import { Field } from '@/components/field';
import { FormDialog } from '@/components/form-dialog';
import { EmptyState, Page, Panel, Stat } from '@/components/page';
import { SortableHead } from '@/components/sortable-head';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
    Table,
    TableBody,
    TableCell,
    TableFooter,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { useTableSort } from '@/hooks/use-table-sort';
import { count, date, money, plural, today } from '@/lib/format';
import { index as catalog } from '@/routes/catalog';
import { create as createImport } from '@/routes/data-imports';
import { index as items } from '@/routes/items';
import { index as invoices } from '@/routes/invoices';
import { show as showPayee } from '@/routes/payees';
import { index as payouts } from '@/routes/payouts';
import {
    index,
    payee as payeeBreakdown,
    show as showPeriod,
} from '@/routes/periods';
import { show as showRelease } from '@/routes/releases';
import { show as showStatement } from '@/routes/statements';
import { index as transactions } from '@/routes/transactions';
import type { PayeeTotals } from '@/types';
import { PeriodFields } from './index';
import { recordLinkClass } from '@/components/record-link';

type PayeeRow = {
    payee_id: number;
    payee_name: string;
    totals: PayeeTotals;
    unrecouped: boolean;
    payment_details_changed: boolean;
    settled_on: { id: number; name: string } | null;
    statement: { id: number; published: boolean; created_at: string } | null;
};

type Props = {
    period: {
        id: number;
        name: string;
        starts_on: string;
        ends_on: string;
        delete_block: string | null;
    };
    currency: string;
    totals: Record<
        | 'income'
        | 'expense'
        | 'net'
        | 'payee_share'
        | 'label_share'
        | 'label_costs'
        | 'previous_payable'
        | 'transfers'
        | 'total_payable'
        | 'total_paid'
        | 'outstanding',
        string
    >;
    flow: Flow;
    report: Report;
    audit: {
        transactions: number;
        unassigned: number;
        missing_contract: number;
        unconverted: number;
        releases_without_contract: {
            release_id: number;
            release_name: string;
            transactions: number;
            total: string;
        }[];
    };
    waiting: { lines: number; total: string };
    payees: PayeeRow[];
};

/** An amount cut down to whole cents, never rounded up: what is payable at most. */
const floorToCents = (value: string) =>
    (Math.floor(Number(value) * 100 + 1e-6) / 100).toFixed(2);

const PAYEE_COLUMNS = {
    payee: (row: PayeeRow) => row.payee_name,
    previous_payable: (row: PayeeRow) => row.totals.previous_payable,
    payee_share: (row: PayeeRow) => row.totals.payee_share,
    transfers: (row: PayeeRow) => row.totals.transfers,
    total_payable: (row: PayeeRow) => row.totals.total_payable,
    total_paid: (row: PayeeRow) => row.totals.total_paid,
    outstanding: (row: PayeeRow) => row.totals.outstanding,
    statement: (row: PayeeRow) => row.statement?.created_at,
};

export default function ShowPeriod({
    period,
    currency,
    totals,
    flow,
    report,
    audit,
    waiting,
    payees,
}: Props) {
    const { rows: payeeRows, sorter } = useTableSort(payees, PAYEE_COLUMNS);
    const range = { from: period.starts_on, to: period.ends_on, date: 'paid' };
    const issues =
        audit.unassigned + audit.missing_contract + audit.unconverted;
    const withStatement = payees.filter((row) => row.statement).length;
    const drafts = payees.filter(
        (row) => row.statement && !row.statement.published,
    ).length;
    const published = payees.filter((row) => row.statement?.published).length;
    const owed = (row: PayeeRow) =>
        !row.settled_on && Number(floorToCents(row.totals.outstanding)) > 0;
    const toPay = payees.filter(owed);

    setLayoutProps({
        breadcrumbs: [
            { title: 'Periods', href: index() },
            { title: period.name, href: '#' },
        ],
    });

    return (
        <Page
            title={period.name}
            description={`${date(period.starts_on)} – ${date(period.ends_on)} · ${plural(audit.transactions, 'transaction')} paid in this period.`}
            actions={
                <>
                    <FormDialog
                        title="Edit period"
                        form={PeriodController.update.form(period.id)}
                        trigger={
                            <Button variant="outline">
                                <Pencil />
                                Edit
                            </Button>
                        }
                    >
                        {(errors) => (
                            <PeriodFields period={period} errors={errors} />
                        )}
                    </FormDialog>
                    <DeleteButton
                        url={PeriodController.destroy.url(period.id)}
                        label="Delete"
                        title={`Delete ${period.name}?`}
                        blocked={period.delete_block}
                        description="Its statements, none of them published, are deleted with it. Transactions are not touched."
                    />
                </>
            }
        >
            <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <Stat
                    label="Income"
                    value={<Amount value={totals.income} currency={currency} />}
                    hint={
                        <>
                            Expenses{' '}
                            <Amount
                                value={totals.expense}
                                currency={currency}
                            />
                        </>
                    }
                />
                <Stat
                    label="Payee share"
                    value={
                        <Amount
                            value={totals.payee_share}
                            currency={currency}
                        />
                    }
                    hint={
                        <>
                            Label keeps{' '}
                            <Amount
                                value={totals.label_share}
                                currency={currency}
                            />
                            {Number(totals.label_costs) !== 0 && (
                                <>
                                    {' '}
                                    after{' '}
                                    <Amount
                                        value={Math.abs(
                                            Number(totals.label_costs),
                                        )}
                                        currency={currency}
                                    />{' '}
                                    own costs
                                </>
                            )}
                        </>
                    }
                />
                <Stat
                    label="Payable"
                    value={
                        <Amount
                            value={totals.total_payable}
                            currency={currency}
                        />
                    }
                    hint={
                        <>
                            incl.{' '}
                            <Amount
                                value={totals.previous_payable}
                                currency={currency}
                            />{' '}
                            carried over
                        </>
                    }
                />
                <Stat
                    label="Still to pay"
                    value={
                        <Amount
                            value={totals.outstanding}
                            currency={currency}
                        />
                    }
                    hint={
                        <>
                            <Link
                                href={payouts({ query: { period: period.id } })}
                                className={recordLinkClass}
                            >
                                Paid
                            </Link>{' '}
                            <Amount
                                value={totals.total_paid}
                                currency={currency}
                            />
                        </>
                    }
                />
            </div>

            <MoneyFlow
                flow={flow}
                currency={currency}
                shares={{
                    expense: String(
                        Number(totals.expense) + Number(totals.label_costs),
                    ),
                    payee_share: totals.payee_share,
                    label_share: totals.label_share,
                }}
            />

            <IncomeReport report={report} of={range} />

            <Panel
                title="1. Check the data"
                description="Anything listed here earns nothing for payees until it is fixed."
            >
                {waiting.lines > 0 && (
                    <p className="mb-3 text-sm">
                        {plural(waiting.lines, 'income line')} worth{' '}
                        <Amount value={waiting.total} currency={currency} /> in
                        no period yet: the invoice of their statement is not
                        paid. They count once it is.{' '}
                        <Link
                            href={invoices()}
                            className="underline underline-offset-4"
                        >
                            Open Invoices
                        </Link>
                    </p>
                )}
                {audit.transactions === 0 ? (
                    <p className="text-sm">
                        No transactions were paid in this period.{' '}
                        <Link
                            href={createImport()}
                            className="underline underline-offset-4"
                        >
                            Import a file
                        </Link>{' '}
                        and set its paid date inside the period.
                    </p>
                ) : issues === 0 ? (
                    <p className="text-sm text-emerald-700 dark:text-emerald-400">
                        Everything is assigned to a release, covered by a
                        contract and converted.
                    </p>
                ) : (
                    <ul className="grid gap-2 text-sm">
                        {audit.unassigned > 0 && (
                            <li>
                                <Badge
                                    variant="destructive"
                                    className="mr-2 tabular-nums"
                                >
                                    {count(audit.unassigned)}
                                </Badge>
                                transactions are not assigned to a release.{' '}
                                <Link
                                    href={items({ query: { unassigned: 1 } })}
                                    className="underline underline-offset-4"
                                >
                                    Assign items
                                </Link>
                                {' · '}
                                <Link
                                    href={transactions({
                                        query: { ...range, unassigned: 1 },
                                    })}
                                    className="underline underline-offset-4"
                                >
                                    show transactions
                                </Link>
                            </li>
                        )}
                        {audit.unconverted > 0 && (
                            <li>
                                <Badge
                                    variant="destructive"
                                    className="mr-2 tabular-nums"
                                >
                                    {count(audit.unconverted)}
                                </Badge>
                                transactions have no conversion rate to{' '}
                                {currency} and are left out.{' '}
                                <Link
                                    href={transactions({
                                        query: { ...range, unconverted: 1 },
                                    })}
                                    className="underline underline-offset-4"
                                >
                                    Show them
                                </Link>
                            </li>
                        )}
                        {audit.missing_contract > 0 && (
                            <li>
                                <Badge
                                    variant="warning"
                                    className="mr-2 tabular-nums"
                                >
                                    {count(audit.missing_contract)}
                                </Badge>
                                transactions are on releases without a contract,
                                so the label keeps them in full.{' '}
                                <Link
                                    href={catalog()}
                                    className="underline underline-offset-4"
                                >
                                    Assign contracts
                                </Link>
                                <span className="mt-2 flex flex-wrap gap-x-4 gap-y-1 text-muted-foreground">
                                    {audit.releases_without_contract
                                        .slice(0, 12)
                                        .map((release) => (
                                            <span key={release.release_id}>
                                                <Link
                                                    href={showRelease(
                                                        release.release_id,
                                                    )}
                                                    className={recordLinkClass}
                                                >
                                                    {release.release_name}
                                                </Link>{' '}
                                                <Amount
                                                    value={release.total}
                                                    currency={currency}
                                                    muted
                                                />
                                            </span>
                                        ))}
                                    {audit.releases_without_contract.length >
                                        12 && (
                                        <span>
                                            and{' '}
                                            {audit.releases_without_contract
                                                .length - 12}{' '}
                                            more
                                        </span>
                                    )}
                                </span>
                            </li>
                        )}
                    </ul>
                )}
            </Panel>

            <Panel
                title="2. Statements and payouts"
                description={
                    payees.length === 0
                        ? undefined
                        : `${withStatement} of ${payees.length} payees have a statement${drafts > 0 ? `, ${plural(drafts, 'draft')} not published yet` : ''}. Figures below are live; a statement freezes them.`
                }
                flush
                actions={
                    payees.length > 0 && (
                        <div className="flex flex-wrap gap-2">
                            <Button
                                size="sm"
                                variant={drafts > 0 ? 'outline' : 'default'}
                                onClick={() =>
                                    router.post(
                                        PeriodController.statements.url(
                                            period.id,
                                        ),
                                        {},
                                        { preserveScroll: true },
                                    )
                                }
                            >
                                <FileText />
                                {withStatement > 0
                                    ? 'Regenerate all statements'
                                    : 'Generate all statements'}
                            </Button>
                            {drafts > 0 && (
                                <Button
                                    size="sm"
                                    onClick={() =>
                                        router.post(
                                            PeriodController.publish.url(
                                                period.id,
                                            ),
                                            {},
                                            { preserveScroll: true },
                                        )
                                    }
                                >
                                    <Send />
                                    Publish {plural(drafts, 'draft')}
                                </Button>
                            )}
                            {published > 0 && (
                                <FormDialog
                                    title={`Unpublish ${plural(published, 'statement')}?`}
                                    description={`${period.name} disappears from My statements of every payee. The statements stay as drafts and can be published again.`}
                                    form={PeriodController.unpublish.form(
                                        period.id,
                                    )}
                                    submitLabel="Unpublish all"
                                    trigger={
                                        <Button size="sm" variant="outline">
                                            <Undo2 />
                                            Unpublish all
                                        </Button>
                                    }
                                >
                                    {() => null}
                                </FormDialog>
                            )}
                            {toPay.length > 0 && (
                                <FormDialog
                                    title={`Book payouts to ${plural(toPay.length, 'payee')}`}
                                    description="Records a payout of the full amount still to pay for every payee who has something to pay, each booked against the payee's ledgers, largest balance first. A payee already paid on a later period is left out."
                                    form={PeriodController.payoutAll.form(
                                        period.id,
                                    )}
                                    submitLabel="Book all payouts"
                                    trigger={
                                        <Button size="sm" variant="outline">
                                            <Banknote />
                                            Book all payouts
                                        </Button>
                                    }
                                >
                                    {(errors) => (
                                        <>
                                            <Field
                                                label="Paid date"
                                                htmlFor="all_paid_on"
                                                error={errors.paid_on}
                                                required
                                            >
                                                <Input
                                                    id="all_paid_on"
                                                    name="paid_on"
                                                    type="date"
                                                    defaultValue={today()}
                                                    required
                                                />
                                            </Field>
                                            <Field
                                                label="Memo"
                                                htmlFor="all_memo"
                                                error={errors.memo}
                                            >
                                                <Input
                                                    id="all_memo"
                                                    name="memo"
                                                    placeholder="Bank transfer, invoice no.…"
                                                />
                                            </Field>
                                        </>
                                    )}
                                </FormDialog>
                            )}
                        </div>
                    )
                }
            >
                {payees.length === 0 ? (
                    <EmptyState
                        compact
                        title="No payee has earnings, transfers or a balance up to this period. Payees appear once their contracts are assigned to releases with income."
                    />
                ) : (
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <SortableHead column="payee" sorter={sorter}>
                                    Payee
                                </SortableHead>
                                <SortableHead
                                    column="previous_payable"
                                    sorter={sorter}
                                    first="desc"
                                    className="text-right"
                                >
                                    Carried over
                                </SortableHead>
                                <SortableHead
                                    column="payee_share"
                                    sorter={sorter}
                                    first="desc"
                                    className="text-right"
                                >
                                    Share
                                </SortableHead>
                                <SortableHead
                                    column="transfers"
                                    sorter={sorter}
                                    first="desc"
                                    className="text-right"
                                >
                                    Transfers
                                </SortableHead>
                                <SortableHead
                                    column="total_payable"
                                    sorter={sorter}
                                    first="desc"
                                    className="text-right"
                                >
                                    Payable
                                </SortableHead>
                                <SortableHead
                                    column="total_paid"
                                    sorter={sorter}
                                    first="desc"
                                    className="text-right"
                                >
                                    Paid
                                </SortableHead>
                                <SortableHead
                                    column="outstanding"
                                    sorter={sorter}
                                    first="desc"
                                    className="text-right"
                                >
                                    Still to pay
                                </SortableHead>
                                <SortableHead
                                    column="statement"
                                    sorter={sorter}
                                    first="desc"
                                >
                                    Statement
                                </SortableHead>
                                <TableHead className="w-28" />
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {payeeRows.map((row) => (
                                <TableRow key={row.payee_id}>
                                    <TableCell>
                                        <Link
                                            href={payeeBreakdown([
                                                period.id,
                                                row.payee_id,
                                            ])}
                                            className="font-medium underline decoration-muted-foreground/40 underline-offset-4"
                                        >
                                            {row.payee_name}
                                        </Link>
                                        {row.unrecouped && (
                                            <Badge
                                                variant="warning"
                                                className="ml-2"
                                            >
                                                unrecouped ledger
                                            </Badge>
                                        )}
                                        {row.payment_details_changed && (
                                            <Link
                                                href={showPayee(row.payee_id)}
                                                title="The payee changed where they are paid. Check with them before you pay to the new account."
                                            >
                                                <Badge
                                                    variant="warning"
                                                    className="ml-2"
                                                >
                                                    payment details changed
                                                </Badge>
                                            </Link>
                                        )}
                                    </TableCell>
                                    <TableCell className="text-right">
                                        <Amount
                                            value={row.totals.previous_payable}
                                            currency={currency}
                                        />
                                    </TableCell>
                                    <TableCell className="text-right">
                                        <Amount
                                            value={row.totals.payee_share}
                                            currency={currency}
                                        />
                                    </TableCell>
                                    <TableCell className="text-right">
                                        <Amount
                                            value={row.totals.transfers}
                                            currency={currency}
                                        />
                                    </TableCell>
                                    <TableCell className="text-right">
                                        <Amount
                                            value={row.totals.total_payable}
                                            currency={currency}
                                        />
                                    </TableCell>
                                    <TableCell className="text-right">
                                        <Amount
                                            value={row.totals.total_paid}
                                            currency={currency}
                                        />
                                    </TableCell>
                                    <TableCell className="text-right font-medium">
                                        {row.settled_on ? (
                                            <span className="text-sm font-normal text-muted-foreground">
                                                settled on{' '}
                                                <Link
                                                    href={showPeriod(
                                                        row.settled_on.id,
                                                    )}
                                                    className={recordLinkClass}
                                                >
                                                    {row.settled_on.name}
                                                </Link>
                                            </span>
                                        ) : (
                                            <Amount
                                                value={row.totals.outstanding}
                                                currency={currency}
                                            />
                                        )}
                                    </TableCell>
                                    <TableCell>
                                        {row.statement ? (
                                            <Link
                                                href={showStatement(
                                                    row.statement.id,
                                                )}
                                                className={recordLinkClass}
                                            >
                                                {row.statement.published
                                                    ? 'Published'
                                                    : 'Draft'}
                                            </Link>
                                        ) : (
                                            <span className="text-muted-foreground">
                                                –
                                            </span>
                                        )}
                                    </TableCell>
                                    <TableCell>
                                        <div className="flex justify-end">
                                            <Button
                                                variant="ghost"
                                                size="icon"
                                                aria-label={`Generate statement for ${row.payee_name}`}
                                                title="Generate statement"
                                                onClick={() =>
                                                    router.post(
                                                        PeriodController.statements.url(
                                                            period.id,
                                                        ),
                                                        {
                                                            payee_id:
                                                                row.payee_id,
                                                        },
                                                        {
                                                            preserveScroll: true,
                                                        },
                                                    )
                                                }
                                            >
                                                <FileText className="text-muted-foreground" />
                                            </Button>
                                            {owed(row) && (
                                                <FormDialog
                                                    title={`Book payout to ${row.payee_name}`}
                                                    description="Book a payment you have made. It is booked against the payee's ledgers, largest balance first."
                                                    form={PeriodController.payout.form(
                                                        period.id,
                                                    )}
                                                    submitLabel="Book payout"
                                                    trigger={
                                                        <Button
                                                            variant="ghost"
                                                            size="icon"
                                                            aria-label={`Book payout to ${row.payee_name}`}
                                                            title="Book payout"
                                                        >
                                                            <Banknote className="text-muted-foreground" />
                                                        </Button>
                                                    }
                                                >
                                                    {(errors) => (
                                                        <>
                                                            <input
                                                                type="hidden"
                                                                name="payee_id"
                                                                value={
                                                                    row.payee_id
                                                                }
                                                            />
                                                            <Field
                                                                label={`Amount (${currency})`}
                                                                htmlFor="total"
                                                                error={
                                                                    errors.total
                                                                }
                                                                required
                                                                hint={`Up to ${money(floorToCents(row.totals.outstanding), currency)} is payable.`}
                                                            >
                                                                <Input
                                                                    id="total"
                                                                    name="total"
                                                                    type="number"
                                                                    step="0.01"
                                                                    min="0.01"
                                                                    defaultValue={floorToCents(
                                                                        row
                                                                            .totals
                                                                            .outstanding,
                                                                    )}
                                                                    required
                                                                />
                                                            </Field>
                                                            <Field
                                                                label="Paid date"
                                                                htmlFor="paid_on"
                                                                error={
                                                                    errors.paid_on
                                                                }
                                                                required
                                                            >
                                                                <Input
                                                                    id="paid_on"
                                                                    name="paid_on"
                                                                    type="date"
                                                                    defaultValue={today()}
                                                                    required
                                                                />
                                                            </Field>
                                                            <Field
                                                                label="Memo"
                                                                htmlFor="memo"
                                                                error={
                                                                    errors.memo ??
                                                                    errors.payee_id
                                                                }
                                                            >
                                                                <Input
                                                                    id="memo"
                                                                    name="memo"
                                                                    placeholder="Bank transfer, invoice no.…"
                                                                />
                                                            </Field>
                                                        </>
                                                    )}
                                                </FormDialog>
                                            )}
                                        </div>
                                    </TableCell>
                                </TableRow>
                            ))}
                        </TableBody>
                        <TableFooter>
                            <TableRow>
                                <TableCell>Total</TableCell>
                                <TableCell className="text-right">
                                    <Amount
                                        value={totals.previous_payable}
                                        currency={currency}
                                    />
                                </TableCell>
                                <TableCell className="text-right">
                                    <Amount
                                        value={totals.payee_share}
                                        currency={currency}
                                    />
                                </TableCell>
                                <TableCell className="text-right">
                                    <Amount
                                        value={totals.transfers}
                                        currency={currency}
                                    />
                                </TableCell>
                                <TableCell className="text-right">
                                    <Amount
                                        value={totals.total_payable}
                                        currency={currency}
                                    />
                                </TableCell>
                                <TableCell className="text-right">
                                    <Amount
                                        value={totals.total_paid}
                                        currency={currency}
                                    />
                                </TableCell>
                                <TableCell className="text-right">
                                    <Amount
                                        value={totals.outstanding}
                                        currency={currency}
                                    />
                                </TableCell>
                                <TableCell colSpan={2} />
                            </TableRow>
                        </TableFooter>
                    </Table>
                )}
            </Panel>
        </Page>
    );
}
