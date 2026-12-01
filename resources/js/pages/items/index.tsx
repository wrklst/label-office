import { Link } from '@inertiajs/react';
import { Link2 } from 'lucide-react';
import { useState } from 'react';
import ItemController from '@/actions/App/Http/Controllers/ItemController';
import { FilterBar } from '@/components/filter-bar';
import { Amount } from '@/components/amount';
import { DeleteButton } from '@/components/delete-button';
import { Field } from '@/components/field';
import { RecordSelect } from '@/components/record-select';
import { FormDialog } from '@/components/form-dialog';
import { RecordLink, recordLinkClass } from '@/components/record-link';
import { EmptyState, Notice, Page, Panel } from '@/components/page';
import { Pagination } from '@/components/pagination';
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
import { index } from '@/routes/items';
import { index as transactions } from '@/routes/transactions';
import type { Option, Paginated } from '@/types';
import { count, plural } from '@/lib/format';

type Item = {
    id: number;
    name: string;
    artist_name: string | null;
    track_name: string | null;
    catalog_number: string | null;
    isrc: string | null;
    upc: string | null;
    format_group: string | null;
    is_additionals: boolean;
    release_id: number | null;
    track_id: number | null;
    contract_id: number | null;
    transactions_count: number;
    release: { id: number; name: string; catalog_number: string | null } | null;
    track: Option | null;
    contract: Option | null;
    total: string;
};

type Props = {
    items: Paginated<Item>;
    filters: {
        search: string;
        unassigned: boolean;
        release: number | null;
        sort: string | null;
        direction: SortDirection | null;
    };
    unassignedCount: number;
};

function AssignFields({
    item,
    errors,
}: {
    item: Item;
    errors: Record<string, string>;
}) {
    const [releaseId, setReleaseId] = useState<number | ''>(
        item.release_id ?? '',
    );
    const [trackId, setTrackId] = useState<number | ''>(item.track_id ?? '');

    return (
        <>
            <div className="rounded-md bg-muted px-3 py-2 text-xs text-muted-foreground">
                From the file:{' '}
                {[
                    item.artist_name,
                    item.name,
                    item.isrc && `ISRC ${item.isrc}`,
                    item.upc && `UPC ${item.upc}`,
                    item.catalog_number,
                ]
                    .filter(Boolean)
                    .join(' · ')}
            </div>
            <Field
                label="Release"
                htmlFor="release_id"
                error={errors.release_id}
            >
                <RecordSelect
                    id="release_id"
                    name="release_id"
                    records="releases"
                    value={releaseId}
                    onChange={(id) => {
                        setReleaseId(id);
                        setTrackId('');
                    }}
                    placeholder="Unassigned"
                />
            </Field>
            <Field
                label="Track"
                htmlFor="track_id"
                error={errors.track_id}
                hint="Leave empty when the item is the whole release, e.g. an album download."
            >
                <RecordSelect
                    id="track_id"
                    name="track_id"
                    records="tracks"
                    value={trackId}
                    onChange={(id) => setTrackId(id)}
                    params={{ release_id: releaseId }}
                    placeholder="Whole release"
                    disabled={releaseId === ''}
                />
            </Field>
            <Field
                label="Contract override"
                htmlFor="contract_id"
                error={errors.contract_id}
                hint="Only for items with their own deal, such as a licensed vinyl run. Otherwise the track contract applies."
            >
                <RecordSelect
                    id="contract_id"
                    name="contract_id"
                    records="contracts"
                    defaultValue={item.contract_id}
                    placeholder="Use track contract"
                />
            </Field>
        </>
    );
}

export default function Items({ items, filters, unassignedCount }: Props) {
    const { apply } = useFilters(index.url(), filters);
    const sorter = serverSorter(filters, apply);
    const [selection, setSelection] = useState<number[]>([]);
    const assignable = items.data.filter((item) => !item.is_additionals);
    const selected = assignable
        .filter((item) => selection.includes(item.id))
        .map((item) => item.id);
    const toggle = (ids: number[], on: boolean) =>
        setSelection((current) => [
            ...current.filter((id) => !ids.includes(id)),
            ...(on ? ids : []),
        ]);
    const filtered =
        filters.search !== '' || filters.unassigned || filters.release !== null;

    return (
        <Page
            title="Items"
            description="An item is one sellable thing as it appears in statements: a track or release in a format group. Imports book transactions on items; assigning an item to a release moves all its transactions with it."
        >
            {unassignedCount > 0 && !filters.unassigned && (
                <Notice
                    action={
                        <Button
                            variant="outline"
                            size="sm"
                            onClick={() => apply({ unassigned: true })}
                        >
                            Show unassigned
                        </Button>
                    }
                >
                    {plural(unassignedCount, 'item')}{' '}
                    {unassignedCount === 1 ? 'is' : 'are'} not assigned to a
                    release. Their income stays with the label until you assign
                    them.
                </Notice>
            )}

            <FilterBar
                url={index.url()}
                filters={filters}
                search="Search name, ISRC, UPC…"
                selects={[
                    {
                        name: 'release',
                        label: 'Release',
                        placeholder: 'All releases',
                        records: 'releases',
                        className: 'w-full sm:w-72',
                    },
                ]}
                checks={[{ name: 'unassigned', label: 'Unassigned' }]}
            />

            {selected.length > 0 && (
                <FormDialog
                    title="Assign selected items"
                    description={`${plural(selected.length, 'item')} will be assigned to the release you choose, as the whole release, and their transactions follow.`}
                    form={ItemController.assignMany.form()}
                    submitLabel="Assign"
                    trigger={
                        <Button variant="outline" className="self-start">
                            <Link2 />
                            Assign selected to release…
                        </Button>
                    }
                >
                    {(errors) => (
                        <>
                            {selected.map((id) => (
                                <input
                                    key={id}
                                    type="hidden"
                                    name="ids[]"
                                    value={id}
                                />
                            ))}
                            <Field
                                label="Release"
                                htmlFor="release_id"
                                error={errors.release_id ?? errors.ids}
                            >
                                <RecordSelect
                                    id="release_id"
                                    name="release_id"
                                    records="releases"
                                    placeholder="Choose a release"
                                    required
                                />
                            </Field>
                        </>
                    )}
                </FormDialog>
            )}

            {items.total === 0 ? (
                <EmptyState
                    title={
                        filters.unassigned
                            ? 'Everything is assigned'
                            : filtered
                              ? 'No item matches'
                              : 'No items yet'
                    }
                    description={
                        filtered
                            ? undefined
                            : 'Items appear when you import statements.'
                    }
                />
            ) : (
                <Panel flush>
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead className="w-10">
                                    <input
                                        type="checkbox"
                                        aria-label="Select all items on this page"
                                        className="size-4 rounded border-input accent-primary"
                                        checked={
                                            assignable.length > 0 &&
                                            selected.length ===
                                                assignable.length
                                        }
                                        onChange={(event) =>
                                            toggle(
                                                assignable.map(
                                                    (item) => item.id,
                                                ),
                                                event.target.checked,
                                            )
                                        }
                                    />
                                </TableHead>
                                <SortableHead column="name" sorter={sorter}>
                                    Item
                                </SortableHead>
                                <SortableHead
                                    column="format_group"
                                    sorter={sorter}
                                >
                                    Format group
                                </SortableHead>
                                <SortableHead column="release" sorter={sorter}>
                                    Release
                                </SortableHead>
                                <SortableHead column="isrc" sorter={sorter}>
                                    ISRC / UPC
                                </SortableHead>
                                <SortableHead column="contract" sorter={sorter}>
                                    Contract override
                                </SortableHead>
                                <SortableHead
                                    column="transactions_count"
                                    sorter={sorter}
                                    first="desc"
                                    className="text-right"
                                >
                                    Transactions
                                </SortableHead>
                                <SortableHead
                                    column="total"
                                    sorter={sorter}
                                    first="desc"
                                    className="text-right"
                                >
                                    Total
                                </SortableHead>
                                <TableHead className="w-20" />
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {items.data.map((item) => (
                                <TableRow key={item.id}>
                                    <TableCell>
                                        {!item.is_additionals && (
                                            <input
                                                type="checkbox"
                                                aria-label={`Select ${item.name}`}
                                                className="size-4 rounded border-input accent-primary"
                                                checked={selected.includes(
                                                    item.id,
                                                )}
                                                onChange={(event) =>
                                                    toggle(
                                                        [item.id],
                                                        event.target.checked,
                                                    )
                                                }
                                            />
                                        )}
                                    </TableCell>
                                    <TableCell>
                                        <span
                                            className={
                                                item.is_additionals
                                                    ? 'text-muted-foreground'
                                                    : 'font-medium'
                                            }
                                        >
                                            {item.name}
                                        </span>
                                        {item.artist_name && (
                                            <span className="block text-xs text-muted-foreground">
                                                {item.artist_name}
                                            </span>
                                        )}
                                    </TableCell>
                                    <TableCell className="text-muted-foreground">
                                        {item.format_group ?? '–'}
                                    </TableCell>
                                    <TableCell>
                                        {item.release ? (
                                            <RecordLink
                                                to="release"
                                                id={item.release.id}
                                            >
                                                {item.release.name}
                                            </RecordLink>
                                        ) : (
                                            <Badge variant="destructive">
                                                Unassigned
                                            </Badge>
                                        )}
                                        {item.track && (
                                            <span className="block text-xs text-muted-foreground">
                                                <RecordLink
                                                    to="track"
                                                    id={item.track.id}
                                                >
                                                    {item.track.name}
                                                </RecordLink>
                                            </span>
                                        )}
                                    </TableCell>
                                    <TableCell className="font-mono text-xs text-muted-foreground">
                                        {item.isrc ?? item.upc ?? '–'}
                                    </TableCell>
                                    <TableCell className="text-muted-foreground">
                                        {item.contract ? (
                                            <RecordLink
                                                to="contract"
                                                id={item.contract.id}
                                            >
                                                {item.contract.name}
                                            </RecordLink>
                                        ) : (
                                            '–'
                                        )}
                                    </TableCell>
                                    <TableCell className="text-right tabular-nums">
                                        {item.transactions_count > 0 ? (
                                            <Link
                                                href={transactions({
                                                    query: { item: item.id },
                                                })}
                                                className={recordLinkClass}
                                            >
                                                {count(item.transactions_count)}
                                            </Link>
                                        ) : (
                                            0
                                        )}
                                    </TableCell>
                                    <TableCell className="text-right">
                                        <Amount value={item.total} />
                                    </TableCell>
                                    <TableCell>
                                        {!item.is_additionals && (
                                            <div className="flex justify-end">
                                                <FormDialog
                                                    title="Assign item"
                                                    description={`${plural(item.transactions_count, 'transaction')} will follow the item to the release and track you choose.`}
                                                    form={ItemController.update.form(
                                                        item.id,
                                                    )}
                                                    trigger={
                                                        <Button
                                                            variant="ghost"
                                                            size="icon"
                                                            aria-label={`Assign ${item.name}`}
                                                        >
                                                            <Link2 className="text-muted-foreground" />
                                                        </Button>
                                                    }
                                                >
                                                    {(errors) => (
                                                        <AssignFields
                                                            item={item}
                                                            errors={errors}
                                                        />
                                                    )}
                                                </FormDialog>
                                                <DeleteButton
                                                    url={ItemController.destroy.url(
                                                        item.id,
                                                    )}
                                                    title={`Delete ${item.name}?`}
                                                    blocked={
                                                        item.transactions_count >
                                                        0
                                                            ? `This item has ${plural(item.transactions_count, 'transaction')}. Delete or reassign them first.`
                                                            : null
                                                    }
                                                    description="The item has no transactions and can be removed safely."
                                                />
                                            </div>
                                        )}
                                    </TableCell>
                                </TableRow>
                            ))}
                        </TableBody>
                    </Table>
                    <Pagination page={items} noun="items" />
                </Panel>
            )}
        </Page>
    );
}

Items.layout = { breadcrumbs: [{ title: 'Items', href: index() }] };
