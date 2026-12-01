import { Link, router } from '@inertiajs/react';
import { Plus, Send } from 'lucide-react';
import { useState } from 'react';
import PeriodController from '@/actions/App/Http/Controllers/PeriodController';
import { Amount } from '@/components/amount';
import { Field, SelectInput } from '@/components/field';
import { FormDialog } from '@/components/form-dialog';
import { EmptyState, Notice, Page, Panel } from '@/components/page';
import { Pagination } from '@/components/pagination';
import { recordLinkClass } from '@/components/record-link';
import { SortableHead } from '@/components/sortable-head';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
    Table,
    TableBody,
    TableCell,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { useFilters } from '@/hooks/use-filters';
import { serverSorter } from '@/hooks/use-table-sort';
import type { SortDirection } from '@/hooks/use-table-sort';
import { count, date } from '@/lib/format';
import { index as payouts } from '@/routes/payouts';
import { index, show } from '@/routes/periods';
import { index as statements } from '@/routes/statements';
import type { Paginated } from '@/types';

type Period = {
    id: number;
    name: string;
    starts_on: string;
    ends_on: string;
    payouts_count: number;
    statements_count: number;
    paid: string;
};

type Proposal = { name: string; starts_on: string; ends_on: string };

const RHYTHMS = {
    month: 'Monthly',
    quarter: 'Quarterly',
    half: 'Half-yearly',
    year: 'Yearly',
};

type Plan = {
    rhythm: keyof typeof RHYTHMS;
    next: Record<keyof typeof RHYTHMS, Proposal>;
    due: Proposal[];
};

/**
 * The fields of a new period, filled in for the rhythm the label settles
 * in. Choosing another rhythm fills them in again.
 */
function NewPeriodFields({
    plan,
    errors,
}: {
    plan: Plan;
    errors: Record<string, string>;
}) {
    const [rhythm, setRhythm] = useState(plan.rhythm);

    return (
        <>
            <Field
                label="Rhythm"
                htmlFor="rhythm"
                hint="Fills in the name and dates. The periods after this one are proposed in the same rhythm and named the same way."
            >
                <SelectInput
                    id="rhythm"
                    value={rhythm}
                    onChange={(event) =>
                        setRhythm(event.target.value as Plan['rhythm'])
                    }
                    options={Object.entries(RHYTHMS).map(([id, name]) => ({
                        id,
                        name,
                    }))}
                />
            </Field>
            <PeriodFields
                key={rhythm}
                period={plan.next[rhythm]}
                errors={errors}
            />
        </>
    );
}

export function PeriodFields({
    period,
    errors,
}: {
    period: { name: string; starts_on: string; ends_on: string };
    errors: Record<string, string>;
}) {
    return (
        <>
            <Field label="Name" htmlFor="name" error={errors.name} required>
                <Input
                    id="name"
                    name="name"
                    defaultValue={period.name}
                    required
                />
            </Field>
            <div className="grid gap-4 sm:grid-cols-2">
                <Field
                    label="From"
                    htmlFor="starts_on"
                    error={errors.starts_on}
                    required
                >
                    <Input
                        id="starts_on"
                        name="starts_on"
                        type="date"
                        defaultValue={period.starts_on}
                        required
                    />
                </Field>
                <Field
                    label="To"
                    htmlFor="ends_on"
                    error={errors.ends_on}
                    required
                >
                    <Input
                        id="ends_on"
                        name="ends_on"
                        type="date"
                        defaultValue={period.ends_on}
                        required
                    />
                </Field>
            </div>
            <p className="text-xs text-muted-foreground">
                Transactions count in the period their paid date falls in.
                Periods may not overlap.
            </p>
        </>
    );
}

export default function Periods({
    periods,
    filters,
    plan,
    unpublished,
}: {
    periods: Paginated<Period>;
    filters: { sort: string | null; direction: SortDirection | null };
    plan: Plan;
    unpublished: string[];
}) {
    const { apply } = useFilters(index.url(), filters);
    const sorter = serverSorter(filters, apply);
    const newPeriod = (
        <FormDialog
            title="New period"
            form={PeriodController.store.form()}
            submitLabel="Create period"
            trigger={
                <Button>
                    <Plus />
                    New period
                </Button>
            }
        >
            {(errors) => <NewPeriodFields plan={plan} errors={errors} />}
        </FormDialog>
    );

    return (
        <Page
            title="Periods"
            description="An accounting period is the time span you settle with your payees, usually a quarter or half year. Open a period to check the figures, generate statements and record payouts."
            actions={newPeriod}
        >
            {periods.total === 0 ? (
                <EmptyState
                    title="No periods yet"
                    description={`Start with ${plan.next[plan.rhythm].name}. You can create earlier periods afterwards; balances always carry forward by date.`}
                    action={newPeriod}
                />
            ) : (
                <>
                    {plan.due.length > 0 && (
                        <Notice
                            title={
                                plan.due.length === 1
                                    ? `${plan.due[0].name} has ended and has no period yet`
                                    : `${count(plan.due.length)} periods have ended and are not created yet`
                            }
                            action={
                                <Button
                                    size="sm"
                                    onClick={() =>
                                        router.post(PeriodController.due.url())
                                    }
                                >
                                    <Plus />
                                    {plan.due.length === 1
                                        ? `Create ${plan.due[0].name}`
                                        : `Create ${count(plan.due.length)} periods`}
                                </Button>
                            }
                        >
                            <p>
                                {plan.due.map((due) => due.name).join(', ')}:{' '}
                                {date(plan.due[0].starts_on)} –{' '}
                                {date(plan.due[plan.due.length - 1].ends_on)},
                                following your latest period without a gap and
                                named the same way.
                            </p>
                        </Notice>
                    )}
                    {unpublished.length > 0 && (
                        <Notice
                            title={
                                unpublished.length === 1
                                    ? `${unpublished[0]} is not published to your payees yet`
                                    : `${count(unpublished.length)} periods are not published to your payees yet`
                            }
                            action={
                                <FormDialog
                                    title={`Publish ${unpublished.join(', ')}?`}
                                    description="Statements are generated from the figures as they are now and shown to every payee with something to state, under My statements. A period with nothing to state is closed instead. Published statements can be taken back on each period's page."
                                    form={PeriodController.publishAll.form()}
                                    submitLabel="Publish"
                                    trigger={
                                        <Button size="sm">
                                            <Send />
                                            {unpublished.length === 1
                                                ? `Publish ${unpublished[0]}`
                                                : `Publish ${count(unpublished.length)} periods`}
                                        </Button>
                                    }
                                >
                                    {() => null}
                                </FormDialog>
                            }
                        >
                            <p>
                                {unpublished.join(', ')}. Publishing generates
                                their statements from the figures as they are
                                now and shows each payee theirs under My
                                statements. Check the data of each period first:
                                income without a release or contract stays with
                                the label.
                            </p>
                        </Notice>
                    )}
                    <Panel flush>
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <SortableHead column="name" sorter={sorter}>
                                        Period
                                    </SortableHead>
                                    <SortableHead
                                        column="starts_on"
                                        sorter={sorter}
                                        first="desc"
                                    >
                                        From
                                    </SortableHead>
                                    <SortableHead
                                        column="ends_on"
                                        sorter={sorter}
                                        first="desc"
                                    >
                                        To
                                    </SortableHead>
                                    <SortableHead
                                        column="statements_count"
                                        sorter={sorter}
                                        first="desc"
                                        className="text-right"
                                    >
                                        Statements
                                    </SortableHead>
                                    <SortableHead
                                        column="payouts_count"
                                        sorter={sorter}
                                        first="desc"
                                        className="text-right"
                                    >
                                        Payouts
                                    </SortableHead>
                                    <SortableHead
                                        column="paid"
                                        sorter={sorter}
                                        first="desc"
                                        className="text-right"
                                    >
                                        Paid out
                                    </SortableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {periods.data.map((period) => (
                                    <TableRow key={period.id}>
                                        <TableCell>
                                            <Link
                                                href={show(period.id)}
                                                className="font-medium underline decoration-muted-foreground/40 underline-offset-4"
                                            >
                                                {period.name}
                                            </Link>
                                        </TableCell>
                                        <TableCell>
                                            {date(period.starts_on)}
                                        </TableCell>
                                        <TableCell>
                                            {date(period.ends_on)}
                                        </TableCell>
                                        <TableCell className="text-right tabular-nums">
                                            {period.statements_count > 0 ? (
                                                <Link
                                                    href={statements({
                                                        query: {
                                                            period: period.id,
                                                        },
                                                    })}
                                                    className={recordLinkClass}
                                                >
                                                    {count(
                                                        period.statements_count,
                                                    )}
                                                </Link>
                                            ) : (
                                                count(period.statements_count)
                                            )}
                                        </TableCell>
                                        <TableCell className="text-right tabular-nums">
                                            {period.payouts_count > 0 ? (
                                                <Link
                                                    href={payouts({
                                                        query: {
                                                            period: period.id,
                                                        },
                                                    })}
                                                    className={recordLinkClass}
                                                >
                                                    {count(
                                                        period.payouts_count,
                                                    )}
                                                </Link>
                                            ) : (
                                                count(period.payouts_count)
                                            )}
                                        </TableCell>
                                        <TableCell className="text-right">
                                            <Amount value={period.paid} />
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                        <Pagination page={periods} noun="periods" />
                    </Panel>
                </>
            )}
        </Page>
    );
}

Periods.layout = { breadcrumbs: [{ title: 'Periods', href: index() }] };
