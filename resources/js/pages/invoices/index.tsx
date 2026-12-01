import { Link, router, usePage } from '@inertiajs/react';
import { ExternalLink, RefreshCw } from 'lucide-react';
import { useState } from 'react';
import InvoiceController from '@/actions/App/Http/Controllers/InvoiceController';
import { Amount } from '@/components/amount';
import { DeleteButton } from '@/components/delete-button';
import { Field, SelectInput } from '@/components/field';
import { FormDialog } from '@/components/form-dialog';
import { InvoiceStatusBadge, StatementInvoicing } from '@/components/invoicing';
import type { InvoiceStatus, StatementState } from '@/components/invoicing';
import { EmptyState, Notice, Page, Panel } from '@/components/page';
import { Pagination } from '@/components/pagination';
import { recordLinkClass } from '@/components/record-link';
import { SortableHead } from '@/components/sortable-head';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { Textarea } from '@/components/ui/textarea';
import { useFilters } from '@/hooks/use-filters';
import { serverSorter } from '@/hooks/use-table-sort';
import { date, money } from '@/lib/format';
import { show as showImport } from '@/routes/data-imports';
import { edit as connections } from '@/routes/connections';
import { index } from '@/routes/invoices';
import type { Paginated } from '@/types';

type Statement = {
    id: number;
    name: string;
    service: string | null;
    label: string;
    from: string | null;
    until: string | null;
    paid_on: string | null;
    total: string;
    invoiced: string;
    remaining: string;
    state: StatementState;
};

type Invoice = {
    id: number;
    number: string | null;
    recipient: string | null;
    net_total: string;
    status: InvoiceStatus;
    error: string | null;
    issued_on: string | null;
    paid_on: string | null;
    lexware_url: string | null;
    statements: { id: number; label: string; amount: string }[];
};

type Contact = { id: string; name: string };

type Found = {
    service: string;
    contacts: Contact[];
    invoices: {
        id: string;
        number: string | null;
        issued_on: string | null;
        status: InvoiceStatus;
        gross_total: string;
        net_total: string | null;
        service_from: string | null;
        service_until: string | null;
        recipient: string;
        suggested: { id: number; amount: string }[];
    }[];
    error: string | null;
};

type Props = {
    open: Statement[];
    invoices: Paginated<Invoice>;
    filters: Record<string, string | null>;
    currency: string;
    lexware: {
        connected: boolean;
        contact: Contact | null;
        note: string | null;
        services: { key: string; name: string }[];
    };
    found?: Found;
};

/** The chosen statements as the form sends them: statements[0][id], statements[0][amount], … */
function StatementInputs({ amounts }: { amounts: [number, string][] }) {
    return amounts.map(([id, amount], position) => (
        <span key={id}>
            <input
                type="hidden"
                name={`statements[${position}][id]`}
                value={id}
            />
            <input
                type="hidden"
                name={`statements[${position}][amount]`}
                value={amount}
            />
        </span>
    ));
}

/** The first error about the chosen statements, e.g. an amount over what is left. */
const statementError = (errors: Record<string, string>) =>
    Object.entries(errors).find(([key]) => key.startsWith('statements'))?.[1];

function RecordDialog({
    amounts,
    currency,
}: {
    amounts: [number, string][];
    currency: string;
}) {
    const total = amounts.reduce((sum, [, amount]) => sum + Number(amount), 0);

    return (
        <FormDialog
            trigger={
                <Button
                    variant="outline"
                    size="sm"
                    disabled={amounts.length === 0}
                >
                    Record invoice
                </Button>
            }
            title="Record an invoice"
            description={`For an invoice you wrote elsewhere: ${money(total, currency)} net for the chosen statements.`}
            form={InvoiceController.store.form()}
            submitLabel="Record invoice"
        >
            {(errors) => (
                <>
                    <StatementInputs amounts={amounts} />
                    <Field
                        label="Invoice number"
                        htmlFor="number"
                        error={errors.number}
                    >
                        <Input id="number" name="number" autoComplete="off" />
                    </Field>
                    <Field
                        label="Invoice date"
                        htmlFor="issued_on"
                        error={errors.issued_on}
                    >
                        <Input id="issued_on" name="issued_on" type="date" />
                    </Field>
                    <Field
                        label="Paid on"
                        htmlFor="paid_on"
                        error={errors.paid_on}
                        hint="Leave it empty while the money has not arrived."
                    >
                        <Input id="paid_on" name="paid_on" type="date" />
                    </Field>
                    {statementError(errors) && (
                        <p className="text-sm text-red-600">
                            {statementError(errors)}
                        </p>
                    )}
                </>
            )}
        </FormDialog>
    );
}

function DraftDialog({
    amounts,
    statements,
    currency,
    lexware,
    contacts,
}: {
    amounts: [number, string][];
    statements: Statement[];
    currency: string;
    lexware: Props['lexware'];
    contacts: Contact[];
}) {
    const [contactId, setContactId] = useState(contacts[0]?.id ?? '');
    const chosen = statements.filter((statement) =>
        amounts.some(([id]) => id === statement.id),
    );
    const froms = chosen
        .map((statement) => statement.from)
        .filter(Boolean) as string[];
    const untils = chosen
        .map((statement) => statement.until)
        .filter(Boolean) as string[];
    const total = amounts.reduce((sum, [, amount]) => sum + Number(amount), 0);

    return (
        <FormDialog
            trigger={
                <Button size="sm" disabled={amounts.length === 0}>
                    Create draft in Lexware Office
                </Button>
            }
            title="Create a draft in Lexware Office"
            description={`One line per statement, ${money(total, currency)} net in all. You check and finalize the draft in Lexware Office.`}
            form={InvoiceController.draft.form()}
            submitLabel="Create draft"
        >
            {(errors) => (
                <>
                    <StatementInputs amounts={amounts} />
                    <input
                        type="hidden"
                        name="contact_name"
                        value={
                            contacts.find((contact) => contact.id === contactId)
                                ?.name ?? ''
                        }
                    />
                    <Field
                        label="Customer in Lexware Office"
                        htmlFor="contact_id"
                        error={errors.contact_id}
                        hint={
                            contacts.length === 0
                                ? 'Choose Zebralution or Rightz Audio under In Lexware Office on this page first.'
                                : 'The company the statements come from. Choose the other service under In Lexware Office for its customers.'
                        }
                        required
                    >
                        <SelectInput
                            id="contact_id"
                            name="contact_id"
                            value={contactId}
                            onChange={(event) =>
                                setContactId(event.target.value)
                            }
                            options={contacts}
                            placeholder="Choose the customer"
                            required
                        />
                    </Field>
                    <div className="grid grid-cols-2 gap-3">
                        <Field
                            label="Service period from"
                            htmlFor="service_from"
                            error={errors.service_from}
                            required
                        >
                            <Input
                                id="service_from"
                                name="service_from"
                                type="date"
                                defaultValue={froms.sort()[0] ?? ''}
                                required
                            />
                        </Field>
                        <Field
                            label="until"
                            htmlFor="service_until"
                            error={errors.service_until}
                            required
                        >
                            <Input
                                id="service_until"
                                name="service_until"
                                type="date"
                                defaultValue={untils.sort().at(-1) ?? ''}
                                required
                            />
                        </Field>
                    </div>
                    <Field
                        label="Under each line"
                        htmlFor="note"
                        error={errors.note}
                        hint="Printed under each line after its period, e.g. the account number and the supplier ID the distributor asks for. The last one is offered again."
                    >
                        <Textarea
                            id="note"
                            name="note"
                            defaultValue={lexware.note ?? ''}
                            rows={2}
                        />
                    </Field>
                    {(statementError(errors) ?? errors.lexware) && (
                        <p className="text-sm text-red-600">
                            {statementError(errors) ?? errors.lexware}
                        </p>
                    )}
                </>
            )}
        </FormDialog>
    );
}

function ToInvoice({
    open,
    currency,
    lexware,
    contacts,
    amounts,
    setAmounts,
}: {
    open: Statement[];
    currency: string;
    lexware: Props['lexware'];
    contacts: Contact[];
    amounts: Record<number, string>;
    setAmounts: (amounts: Record<number, string>) => void;
}) {
    const chosen = Object.entries(amounts).map(
        ([id, amount]) => [Number(id), amount] as [number, string],
    );
    const toggle = (statement: Statement, on: boolean) => {
        const next = { ...amounts };

        if (on) {
            next[statement.id] = statement.remaining;
        } else {
            delete next[statement.id];
        }

        setAmounts(next);
    };

    return (
        <Panel
            title="To invoice"
            description="Distributor statements the distributor pays only once you have invoiced them. Choose one or several for one invoice; to split a statement over two invoices, lower its amount."
            actions={
                <div className="flex flex-wrap gap-2">
                    <RecordDialog amounts={chosen} currency={currency} />
                    {lexware.connected && (
                        <DraftDialog
                            key={[
                                ...chosen.map(([id]) => id),
                                ...contacts.map((contact) => contact.id),
                            ].join()}
                            amounts={chosen}
                            statements={open}
                            currency={currency}
                            lexware={lexware}
                            contacts={contacts}
                        />
                    )}
                </div>
            }
            flush
        >
            {open.length === 0 ? (
                <EmptyState
                    compact
                    title="Every distributor statement is invoiced."
                />
            ) : (
                <Table>
                    <TableHeader>
                        <TableRow>
                            <TableHead className="w-10" />
                            <TableHead>Distributor statement</TableHead>
                            <TableHead>Statement date</TableHead>
                            <TableHead className="text-right">Total</TableHead>
                            <TableHead className="text-right">
                                To invoice
                            </TableHead>
                            <TableHead>Status</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {open.map((statement) => (
                            <TableRow key={statement.id}>
                                <TableCell>
                                    <Checkbox
                                        aria-label={`Choose ${statement.label}`}
                                        checked={
                                            amounts[statement.id] !== undefined
                                        }
                                        onCheckedChange={(on) =>
                                            toggle(statement, on === true)
                                        }
                                    />
                                </TableCell>
                                <TableCell>
                                    <Link
                                        href={showImport(statement.id)}
                                        className={recordLinkClass}
                                    >
                                        {statement.label}
                                    </Link>
                                    {statement.label !== statement.name && (
                                        <div className="text-xs text-muted-foreground">
                                            {statement.name}
                                        </div>
                                    )}
                                </TableCell>
                                <TableCell className="whitespace-nowrap">
                                    {date(statement.paid_on)}
                                </TableCell>
                                <TableCell className="text-right">
                                    <Amount
                                        value={statement.total}
                                        currency={currency}
                                    />
                                </TableCell>
                                <TableCell className="text-right">
                                    {amounts[statement.id] === undefined ? (
                                        <Amount
                                            value={statement.remaining}
                                            currency={currency}
                                        />
                                    ) : (
                                        <Input
                                            aria-label={`Amount of ${statement.label} on this invoice`}
                                            inputMode="decimal"
                                            value={amounts[statement.id]}
                                            onChange={(event) =>
                                                setAmounts({
                                                    ...amounts,
                                                    [statement.id]:
                                                        event.target.value,
                                                })
                                            }
                                            className="ml-auto h-8 w-28 text-right"
                                        />
                                    )}
                                </TableCell>
                                <TableCell>
                                    <StatementInvoicing
                                        state={statement.state}
                                    />
                                </TableCell>
                            </TableRow>
                        ))}
                    </TableBody>
                </Table>
            )}
        </Panel>
    );
}

function InLexware({
    lexware,
    found,
    open,
    chosen,
    currency,
}: {
    lexware: Props['lexware'];
    found: Found | undefined;
    open: Statement[];
    chosen: [number, string][];
    currency: string;
}) {
    const [searching, setSearching] = useState<string | null>(null);
    const search = (service: string) =>
        router.reload({
            only: ['found'],
            data: { service },
            onStart: () => setSearching(service),
            onFinish: () => setSearching(null),
        });
    const searched = lexware.services.find(
        (service) => service.key === found?.service,
    );
    // "2026/Q1 + 2026/Q2", or "2026/Q3 (€9.20)" for part of a statement.
    const labels = (suggested: { id: number; amount: string }[]) =>
        suggested
            .map(({ id, amount }) => {
                const statement = open.find((each) => each.id === id);

                return statement && Number(amount) < Number(statement.remaining)
                    ? `${statement.label} (${money(amount, currency)})`
                    : statement?.label;
            })
            .join(' + ');
    const link = (id: string, statements: [number, string][]) =>
        router.post(
            InvoiceController.link.url(),
            {
                lexware_id: id,
                statements: statements.map(([statement, amount]) => ({
                    id: statement,
                    amount,
                })),
            },
            { preserveScroll: true },
        );

    return (
        <Panel
            title="In Lexware Office"
            description="Invoices you wrote in Lexware Office to Zebralution or Rightz Audio, not linked here yet. The statements still open that an invoice bills, by its service period and its amount, are suggested."
        >
            <div className="flex flex-wrap items-center gap-2">
                <span className="text-sm text-muted-foreground">
                    Invoices to
                </span>
                {lexware.services.map((service) => (
                    <Button
                        key={service.key}
                        size="sm"
                        variant={
                            found?.service === service.key
                                ? 'default'
                                : 'outline'
                        }
                        disabled={searching !== null}
                        onClick={() => search(service.key)}
                    >
                        {searching === service.key
                            ? 'Searching…'
                            : service.name}
                    </Button>
                ))}
            </div>
            {found?.error && (
                <p className="mt-3 text-sm text-red-600">{found.error}</p>
            )}
            {found && !found.error && found.invoices.length === 0 && (
                <p className="mt-3 text-sm text-muted-foreground">
                    {found.contacts.length === 0
                        ? `No customer of ${searched?.name ?? 'this service'} in Lexware Office.`
                        : `Every invoice to ${found.contacts.map((contact) => contact.name).join(', ')} is linked here.`}
                </p>
            )}
            {found && found.invoices.length > 0 && (
                <Table className="mt-3">
                    <TableHeader>
                        <TableRow>
                            <TableHead>Invoice</TableHead>
                            <TableHead>Date</TableHead>
                            <TableHead>Customer</TableHead>
                            <TableHead>Service period</TableHead>
                            <TableHead className="text-right">Net</TableHead>
                            <TableHead>Status</TableHead>
                            <TableHead>Bills</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {found.invoices.map((invoice) => (
                            <TableRow key={invoice.id}>
                                <TableCell className="font-medium">
                                    {invoice.number ?? 'Draft'}
                                </TableCell>
                                <TableCell className="whitespace-nowrap">
                                    {date(invoice.issued_on)}
                                </TableCell>
                                <TableCell>{invoice.recipient}</TableCell>
                                <TableCell className="whitespace-nowrap">
                                    {invoice.service_from
                                        ? `${date(invoice.service_from)} – ${date(invoice.service_until)}`
                                        : '–'}
                                </TableCell>
                                <TableCell className="text-right">
                                    <Amount
                                        value={
                                            invoice.net_total ??
                                            invoice.gross_total
                                        }
                                        currency={currency}
                                    />
                                </TableCell>
                                <TableCell>
                                    <InvoiceStatusBadge
                                        status={invoice.status}
                                    />
                                </TableCell>
                                <TableCell>
                                    <div className="flex flex-wrap items-center gap-2">
                                        {invoice.suggested.length > 0 && (
                                            <Button
                                                size="sm"
                                                onClick={() =>
                                                    link(
                                                        invoice.id,
                                                        invoice.suggested.map(
                                                            ({
                                                                id,
                                                                amount,
                                                            }) => [id, amount],
                                                        ),
                                                    )
                                                }
                                            >
                                                Link to{' '}
                                                {labels(invoice.suggested)}
                                            </Button>
                                        )}
                                        <Button
                                            size="sm"
                                            variant="outline"
                                            disabled={chosen.length === 0}
                                            title={
                                                chosen.length === 0
                                                    ? 'Choose the statements it bills under To invoice first.'
                                                    : undefined
                                            }
                                            onClick={() =>
                                                link(invoice.id, chosen)
                                            }
                                        >
                                            Link to the chosen statements
                                        </Button>
                                    </div>
                                </TableCell>
                            </TableRow>
                        ))}
                    </TableBody>
                </Table>
            )}
        </Panel>
    );
}

function MarkPaidDialog({
    invoice,
    paidOnly,
}: {
    invoice: Invoice;
    /** An invoice from Lexware Office, of which only the day it was paid is missing. */
    paidOnly: boolean;
}) {
    return (
        <FormDialog
            trigger={
                <Button variant="ghost" size="sm">
                    Edit
                </Button>
            }
            title={`Invoice ${invoice.number ?? ''}`.trim()}
            form={InvoiceController.update.form(invoice.id)}
        >
            {(errors) => (
                <>
                    {!paidOnly && (
                        <>
                            <Field
                                label="Invoice number"
                                htmlFor={`number-${invoice.id}`}
                                error={errors.number}
                            >
                                <Input
                                    id={`number-${invoice.id}`}
                                    name="number"
                                    defaultValue={invoice.number ?? ''}
                                />
                            </Field>
                            <Field
                                label="Invoice date"
                                htmlFor={`issued-${invoice.id}`}
                                error={errors.issued_on}
                            >
                                <Input
                                    id={`issued-${invoice.id}`}
                                    name="issued_on"
                                    type="date"
                                    defaultValue={invoice.issued_on ?? ''}
                                />
                            </Field>
                        </>
                    )}
                    <Field
                        label="Paid on"
                        htmlFor={`paid-${invoice.id}`}
                        error={errors.paid_on}
                        hint={
                            paidOnly
                                ? 'Lexware Office reports it paid without the day. Without it the income is in no period.'
                                : undefined
                        }
                        required={paidOnly}
                    >
                        <Input
                            id={`paid-${invoice.id}`}
                            name="paid_on"
                            type="date"
                            defaultValue={invoice.paid_on ?? ''}
                        />
                    </Field>
                </>
            )}
        </FormDialog>
    );
}

function Invoices({
    invoices,
    filters,
    currency,
    lexwareConnected,
}: {
    invoices: Paginated<Invoice>;
    filters: Record<string, string | null>;
    currency: string;
    lexwareConnected: boolean;
}) {
    const { apply } = useFilters(index.url(), filters);
    const sorter = serverSorter(filters, apply, 'invoices');

    return (
        <Panel
            title="Invoices"
            description="Every invoice recorded here, with the distributor statements it bills."
            flush
        >
            {invoices.total === 0 ? (
                <EmptyState compact title="No invoices yet." />
            ) : (
                <>
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead>Invoice</TableHead>
                                <SortableHead
                                    column="issued_on"
                                    sorter={sorter}
                                >
                                    Date
                                </SortableHead>
                                <TableHead>Bills</TableHead>
                                <TableHead className="text-right">
                                    Net
                                </TableHead>
                                <SortableHead column="status" sorter={sorter}>
                                    Status
                                </SortableHead>
                                <SortableHead column="paid_on" sorter={sorter}>
                                    Paid on
                                </SortableHead>
                                <TableHead className="w-12" />
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {invoices.data.map((invoice) => (
                                <TableRow key={invoice.id}>
                                    <TableCell>
                                        <div className="font-medium">
                                            {invoice.number ??
                                                (invoice.lexware_url
                                                    ? 'Draft'
                                                    : '–')}
                                        </div>
                                        {invoice.recipient && (
                                            <div className="text-xs text-muted-foreground">
                                                {invoice.recipient}
                                            </div>
                                        )}
                                        {invoice.error && (
                                            <div className="text-xs text-red-600">
                                                {invoice.error}
                                            </div>
                                        )}
                                        {invoice.status === 'failed' && (
                                            <div className="text-xs text-muted-foreground">
                                                If the draft exists in Lexware
                                                Office, delete this record: that
                                                frees its statements, and the
                                                draft can be linked under In
                                                Lexware Office.
                                            </div>
                                        )}
                                    </TableCell>
                                    <TableCell className="whitespace-nowrap">
                                        {date(invoice.issued_on)}
                                    </TableCell>
                                    <TableCell>
                                        <ul className="space-y-0.5">
                                            {invoice.statements.map(
                                                (statement) => (
                                                    <li key={statement.id}>
                                                        <Link
                                                            href={showImport(
                                                                statement.id,
                                                            )}
                                                            className={
                                                                recordLinkClass
                                                            }
                                                        >
                                                            {statement.label}
                                                        </Link>{' '}
                                                        <span className="text-xs text-muted-foreground">
                                                            {money(
                                                                statement.amount,
                                                                currency,
                                                            )}
                                                        </span>
                                                    </li>
                                                ),
                                            )}
                                        </ul>
                                    </TableCell>
                                    <TableCell className="text-right">
                                        <Amount
                                            value={invoice.net_total}
                                            currency={currency}
                                        />
                                    </TableCell>
                                    <TableCell>
                                        <InvoiceStatusBadge
                                            status={invoice.status}
                                        />
                                    </TableCell>
                                    <TableCell className="whitespace-nowrap">
                                        {date(invoice.paid_on)}
                                    </TableCell>
                                    <TableCell>
                                        <div className="flex items-center justify-end gap-1">
                                            {invoice.lexware_url && (
                                                <Button
                                                    variant="ghost"
                                                    size="sm"
                                                    asChild
                                                >
                                                    <a
                                                        href={
                                                            invoice.lexware_url
                                                        }
                                                        target="_blank"
                                                        rel="noreferrer"
                                                    >
                                                        Lexware <ExternalLink />
                                                    </a>
                                                </Button>
                                            )}
                                            {(!invoice.lexware_url ||
                                                !lexwareConnected ||
                                                (invoice.status === 'paid' &&
                                                    !invoice.paid_on)) && (
                                                <MarkPaidDialog
                                                    invoice={invoice}
                                                    paidOnly={
                                                        !!invoice.lexware_url &&
                                                        lexwareConnected
                                                    }
                                                />
                                            )}
                                            <DeleteButton
                                                url={InvoiceController.destroy.url(
                                                    invoice.id,
                                                )}
                                                title={`Delete invoice ${invoice.number ?? ''}?`.replace(
                                                    ' ?',
                                                    '?',
                                                )}
                                                description={`Its distributor statements count as not invoiced by it any more.${
                                                    invoice.status === 'paid'
                                                        ? ' It is paid: the income of those statements goes out of its period again.'
                                                        : ''
                                                }${
                                                    invoice.lexware_url
                                                        ? ' Lexware Office keeps the invoice; void or delete it there if it should not exist.'
                                                        : ''
                                                }`}
                                            />
                                        </div>
                                    </TableCell>
                                </TableRow>
                            ))}
                        </TableBody>
                    </Table>
                    <Pagination page={invoices} noun="invoices" />
                </>
            )}
        </Panel>
    );
}

export default function InvoicesPage({
    open,
    invoices,
    filters,
    currency,
    lexware,
    found,
}: Props) {
    const { errors } = usePage<{ errors: Record<string, string> }>().props;
    const [amounts, setAmounts] = useState<Record<number, string>>({});
    const [refreshing, setRefreshing] = useState(false);
    const chosen = Object.entries(amounts)
        .filter(([id]) => open.some((statement) => statement.id === Number(id)))
        .map(([id, amount]) => [Number(id), amount] as [number, string]);
    const contacts = [lexware.contact, ...(found?.contacts ?? [])].filter(
        (contact, position, all): contact is Contact =>
            contact !== null &&
            all.findIndex((other) => other?.id === contact.id) === position,
    );

    return (
        <Page
            title="Invoices"
            description="Zebralution and Rightz Audio pay a statement only once you have invoiced it. Each statement stays under To invoice until invoices cover it, and the dashboard counts those still open."
            actions={
                lexware.connected ? (
                    <Button
                        variant="outline"
                        disabled={refreshing}
                        onClick={() =>
                            router.post(
                                InvoiceController.refresh.url(),
                                {},
                                {
                                    preserveScroll: true,
                                    onStart: () => setRefreshing(true),
                                    onFinish: () => setRefreshing(false),
                                },
                            )
                        }
                    >
                        <RefreshCw />
                        {refreshing
                            ? 'Updating…'
                            : 'Update from Lexware Office'}
                    </Button>
                ) : (
                    <Button variant="outline" asChild>
                        <Link href={connections()}>Connect Lexware Office</Link>
                    </Button>
                )
            }
        >
            {errors.lexware && (
                <Notice title="Lexware Office">{errors.lexware}</Notice>
            )}
            <ToInvoice
                open={open}
                currency={currency}
                lexware={lexware}
                contacts={contacts}
                amounts={Object.fromEntries(chosen)}
                setAmounts={setAmounts}
            />
            {lexware.connected && (
                <InLexware
                    lexware={lexware}
                    found={found}
                    open={open}
                    chosen={chosen}
                    currency={currency}
                />
            )}
            <Invoices
                invoices={invoices}
                filters={filters}
                currency={currency}
                lexwareConnected={lexware.connected}
            />
        </Page>
    );
}

InvoicesPage.layout = {
    breadcrumbs: [{ title: 'Invoices', href: index() }],
};
