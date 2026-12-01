import { Link } from '@inertiajs/react';
import { Pencil, Plus } from 'lucide-react';
import LedgerController from '@/actions/App/Http/Controllers/LedgerController';
import { Amount } from '@/components/amount';
import { DeleteButton } from '@/components/delete-button';
import { CheckField, Field } from '@/components/field';
import { FormDialog } from '@/components/form-dialog';
import { EmptyState, Page, Panel } from '@/components/page';
import { RecordLink } from '@/components/record-link';
import { SortableHead } from '@/components/sortable-head';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { useTableSort } from '@/hooks/use-table-sort';
import { index } from '@/routes/ledgers';
import { percent, plural } from '@/lib/format';
import { create as createTransaction } from '@/routes/transactions';

type Ledger = {
    id: number;
    name: string;
    splits_count: number;
    transfers_count: number;
    payees: { id: number; name: string; balance: string | null }[];
    contracts: { id: number; name: string }[];
    split_ids: number[];
};

type Split = {
    id: number;
    payee: string | null;
    contract: string | null;
    share: string;
    territory: string | null;
    ledger_id: number | null;
};

/**
 * Name and the splits that book to the ledger. An empty split is always
 * sent, so ticking none takes every split back to the primary ledger.
 */
function LedgerFields({
    ledger,
    ledgers,
    splits,
    errors,
}: {
    ledger?: Ledger;
    ledgers: Ledger[];
    splits: Split[];
    errors: Record<string, string>;
}) {
    const names = new Map(ledgers.map(({ id, name }) => [id, name]));

    return (
        <>
            <Field label="Name" htmlFor="name" error={errors.name} required>
                <Input
                    id="name"
                    name="name"
                    defaultValue={ledger?.name}
                    placeholder="Album A advance"
                    required
                    autoFocus
                />
            </Field>
            <Field
                label="Splits that book to it"
                hint="What these splits earn goes to this ledger instead of the payee's primary ledger. Usually one: the artist's split in the contract of the release the advance was paid for."
            >
                <input type="hidden" name="splits[]" value="" />
                {splits.length === 0 ? (
                    <p className="text-sm text-muted-foreground">
                        No contract has a split yet. Add the contract with its
                        splits under Deals → Contracts first.
                    </p>
                ) : (
                    <div className="grid max-h-64 gap-2 overflow-y-auto rounded-md border p-3">
                        {splits.map((split) => (
                            <CheckField
                                key={split.id}
                                name="splits[]"
                                value={split.id}
                                defaultChecked={
                                    ledger !== undefined &&
                                    split.ledger_id === ledger.id
                                }
                                label={`${split.payee ?? 'Unknown payee'} · ${split.contract ?? 'Unknown contract'} · ${percent(split.share, 2)}${split.territory ? ` in ${split.territory}` : ''}`}
                                hint={
                                    split.ledger_id !== null &&
                                    split.ledger_id !== ledger?.id
                                        ? `Books to ${names.get(split.ledger_id) ?? 'another ledger'} now`
                                        : undefined
                                }
                            />
                        ))}
                    </div>
                )}
            </Field>
        </>
    );
}

/** What a ledger is for and the three steps of using one, with an example. */
function HowItWorks() {
    return (
        <Panel
            title="How a ledger works"
            description="Every payee has a balance of their own, the primary ledger: everything they earn goes in, advances and payouts come out. An extra ledger keeps one deal apart, so an advance is paid back only from that deal."
        >
            <ol className="grid list-decimal gap-1.5 pl-5 text-sm">
                <li>
                    Create a ledger for the deal, for example "Album A advance",
                    and tick the split whose earnings should pay the advance
                    back: the artist's split in album A's contract.
                </li>
                <li>
                    Book the advance under{' '}
                    <Link
                        href={createTransaction()}
                        className="underline underline-offset-4"
                    >
                        Transactions → New transaction
                    </Link>{' '}
                    as a transfer to the artist, with album A as the release and
                    Ledger on Automatic. It lands on this ledger.
                </li>
                <li>
                    Album A's earnings fill this ledger until the advance is
                    paid back; only then is any of it payable. What the artist
                    earns elsewhere stays on their primary ledger and is payable
                    as usual.
                </li>
            </ol>
            <p className="mt-3 text-sm text-muted-foreground">
                Example: an artist got 1,000 for album A, and album B earns them
                300. On one balance the 300 would go towards the advance and
                they would get nothing. With album A on its own ledger the 300
                is payable now. Ledgers never offset each other: 800 short on
                one and 300 up on another means 300 is owed. Without such an
                advance you need no ledger here.
            </p>
        </Panel>
    );
}

const SORT_COLUMNS = {
    name: (row: Ledger) => row.name,
    payees: (row: Ledger) => row.payees.map(({ name }) => name).join(', '),
    contracts: (row: Ledger) =>
        row.contracts.map(({ name }) => name).join(', '),
};

export default function Ledgers({
    ledgers,
    splits,
    balanceAt,
}: {
    ledgers: Ledger[];
    splits: Split[];
    balanceAt: string | null;
}) {
    const { rows, sorter } = useTableSort(ledgers, SORT_COLUMNS);

    return (
        <Page
            title="Ledgers"
            description="Extra balances that keep one deal of a payee apart, so an advance is paid back only from the release it was paid for."
            actions={
                <FormDialog
                    title="New ledger"
                    form={LedgerController.store.form()}
                    submitLabel="Create ledger"
                    trigger={
                        <Button>
                            <Plus />
                            New ledger
                        </Button>
                    }
                >
                    {(errors) => (
                        <LedgerFields
                            ledgers={ledgers}
                            splits={splits}
                            errors={errors}
                        />
                    )}
                </FormDialog>
            }
        >
            <HowItWorks />
            {ledgers.length === 0 ? (
                <EmptyState
                    title="Only the primary ledgers so far"
                    description="That is all a label needs until it pays an advance that should be paid back from one release only."
                />
            ) : (
                <Panel flush>
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <SortableHead column="name" sorter={sorter}>
                                    Name
                                </SortableHead>
                                <SortableHead column="payees" sorter={sorter}>
                                    {balanceAt
                                        ? `Payees and what they have on it, end of ${balanceAt}`
                                        : 'Payees'}
                                </SortableHead>
                                <SortableHead
                                    column="contracts"
                                    sorter={sorter}
                                >
                                    Used in contracts
                                </SortableHead>
                                <TableHead className="w-20" />
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {rows.map((ledger) => (
                                <TableRow key={ledger.id}>
                                    <TableCell className="font-medium">
                                        {ledger.name}
                                    </TableCell>
                                    <TableCell>
                                        {ledger.payees.length === 0
                                            ? '–'
                                            : ledger.payees.map((payee) => (
                                                  <div
                                                      key={payee.id}
                                                      className="flex items-baseline gap-2"
                                                  >
                                                      <RecordLink
                                                          to="payee"
                                                          id={payee.id}
                                                      >
                                                          {payee.name}
                                                      </RecordLink>
                                                      {payee.balance !==
                                                          null && (
                                                          <Amount
                                                              value={
                                                                  payee.balance
                                                              }
                                                          />
                                                      )}
                                                      {payee.balance !== null &&
                                                          Number(
                                                              payee.balance,
                                                          ) < 0 && (
                                                              <Badge variant="warning">
                                                                  unrecouped
                                                              </Badge>
                                                          )}
                                                  </div>
                                              ))}
                                    </TableCell>
                                    <TableCell className="text-muted-foreground">
                                        {ledger.contracts.length > 0
                                            ? ledger.contracts.map(
                                                  (contract, position) => (
                                                      <span key={contract.id}>
                                                          {position > 0 && ', '}
                                                          <RecordLink
                                                              to="contract"
                                                              id={contract.id}
                                                          >
                                                              {contract.name}
                                                          </RecordLink>
                                                      </span>
                                                  ),
                                              )
                                            : ledger.transfers_count > 0
                                              ? `No split books to it; ${plural(ledger.transfers_count, 'transfer')} booked by hand`
                                              : 'Not used yet: tick a split under Edit'}
                                    </TableCell>
                                    <TableCell>
                                        <div className="flex justify-end">
                                            <FormDialog
                                                title={`Edit ${ledger.name}`}
                                                form={LedgerController.update.form(
                                                    ledger.id,
                                                )}
                                                trigger={
                                                    <Button
                                                        variant="ghost"
                                                        size="icon"
                                                        aria-label={`Edit ${ledger.name}`}
                                                    >
                                                        <Pencil className="text-muted-foreground" />
                                                    </Button>
                                                }
                                            >
                                                {(errors) => (
                                                    <LedgerFields
                                                        ledger={ledger}
                                                        ledgers={ledgers}
                                                        splits={splits}
                                                        errors={errors}
                                                    />
                                                )}
                                            </FormDialog>
                                            <DeleteButton
                                                url={LedgerController.destroy.url(
                                                    ledger.id,
                                                )}
                                                title={`Delete ${ledger.name}?`}
                                                description={`${plural(ledger.splits_count, 'split')}, ${plural(ledger.transfers_count, 'transfer')} and any payouts booked to this ledger move to the payee's primary ledger. Balances will change.`}
                                            />
                                        </div>
                                    </TableCell>
                                </TableRow>
                            ))}
                        </TableBody>
                    </Table>
                </Panel>
            )}
        </Page>
    );
}

Ledgers.layout = { breadcrumbs: [{ title: 'Ledgers', href: index() }] };
