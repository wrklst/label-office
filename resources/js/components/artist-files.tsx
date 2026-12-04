import { router } from '@inertiajs/react';
import { Download, FileText } from 'lucide-react';
import { useState } from 'react';
import ArtistFileController from '@/actions/App/Http/Controllers/ArtistFileController';
import { DeleteButton } from '@/components/delete-button';
import { SelectInput } from '@/components/field';
import { FileDrop } from '@/components/file-drop';
import { EmptyState } from '@/components/page';
import { SortableHead } from '@/components/sortable-head';
import { Button } from '@/components/ui/button';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { useTableSort } from '@/hooks/use-table-sort';
import { date, fileSize } from '@/lib/format';
import { cn } from '@/lib/utils';
import { show } from '@/routes/artist-files';

export type ArtistFile = {
    id: number;
    original_name: string;
    mime_type: string | null;
    size: number;
    kind: string;
    is_public: boolean;
    is_image: boolean;
    uploaded_at: string | null;
};

type FileChanges = { kind?: string; is_public?: boolean };

const FILE_COLUMNS = {
    original_name: (row: ArtistFile) => row.original_name,
    kind: (row: ArtistFile) => row.kind,
    is_public: (row: ArtistFile) => Number(row.is_public),
    size: (row: ArtistFile) => row.size,
    uploaded_at: (row: ArtistFile) => row.uploaded_at,
};

/**
 * The files of an artist: upload, say what each one is and whether a
 * website may show it, download and delete.
 */
export function ArtistFiles({
    artistId,
    files,
    kinds,
    maxMegabytes,
}: {
    artistId: number;
    files: ArtistFile[];
    kinds: { value: string; label: string }[];
    maxMegabytes: number;
}) {
    const { rows: sortedFiles, sorter } = useTableSort(files, FILE_COLUMNS);
    const [kind, setKind] = useState('');
    const [tab, setTab] = useState('');
    const [errors, setErrors] = useState<string[]>([]);
    const tabs = [
        { value: '', label: 'All', count: files.length },
        ...kinds
            .map((option) => ({
                ...option,
                count: files.filter((file) => file.kind === option.value)
                    .length,
            }))
            .filter((option) => option.count > 0),
    ];
    // A type whose last file was deleted or retyped has no tab any more.
    const shown = tabs.some((option) => option.value === tab) ? tab : '';

    // A change shows at once, before the server has answered: a tick that
    // waited for the answer could be clicked a second time and taken back.
    // The request is one of its own, so a change made right after it, or
    // an upload that finishes, does not cancel it.
    const [pending, setPending] = useState<Record<number, FileChanges>>({});
    const change = (file: ArtistFile, changes: FileChanges) => {
        setPending((current) => ({
            ...current,
            [file.id]: { ...current[file.id], ...changes },
        }));

        router.patch(ArtistFileController.update.url(file.id), changes, {
            async: true,
            preserveScroll: true,
            preserveState: true,
            onSuccess: () => setErrors([]),
            onError: (response) => setErrors(Object.values(response)),
            onFinish: () =>
                setPending((current) =>
                    Object.fromEntries(
                        Object.entries(current).filter(
                            ([id]) => Number(id) !== file.id,
                        ),
                    ),
                ),
        });
    };

    const fileRows = sortedFiles
        .filter((file) => shown === '' || file.kind === shown)
        .map((file) => ({ ...file, ...pending[file.id] }));

    return (
        <div data-artist-files>
            <div className="grid gap-3 border-b px-4 py-3">
                <FileDrop
                    url={ArtistFileController.store.url(artistId)}
                    data={{ kind: kind || null }}
                    maxMegabytes={maxMegabytes}
                    label="Drop press photos, the banner, riders and other files here"
                />
                <div className="flex flex-wrap items-center gap-3">
                    <SelectInput
                        aria-label="Upload as"
                        value={kind}
                        onChange={(event) => setKind(event.target.value)}
                        className="w-44"
                    >
                        <option value="">Detect type</option>
                        {kinds.map((option) => (
                            <option key={option.value} value={option.value}>
                                As {option.label.toLowerCase()}
                            </option>
                        ))}
                    </SelectInput>
                    <span className="text-xs text-muted-foreground">
                        Up to {maxMegabytes} MB per file. Files are private:
                        only signed-in admins of this label can open them. One
                        ticked under On website may be shown on a website of the
                        label.
                    </span>
                </div>
            </div>

            {errors.length > 0 && (
                <ul
                    role="alert"
                    className="grid gap-1 border-b px-4 py-3 text-sm text-red-600 dark:text-red-400"
                >
                    {errors.map((message) => (
                        <li key={message}>{message}</li>
                    ))}
                </ul>
            )}

            {files.length === 0 ? (
                <EmptyState
                    compact
                    title="No files yet. Upload press photos, a banner for the website, logos, the press kit, riders and anything else that belongs to the artist."
                />
            ) : (
                <>
                    <div
                        role="tablist"
                        aria-label="File types"
                        className="flex flex-wrap gap-1 border-b px-4 py-2"
                    >
                        {tabs.map((option) => (
                            <button
                                key={option.value}
                                type="button"
                                role="tab"
                                aria-selected={shown === option.value}
                                onClick={() => setTab(option.value)}
                                className={cn(
                                    'rounded-md px-3 py-1.5 text-sm transition-colors',
                                    shown === option.value
                                        ? 'bg-muted font-medium'
                                        : 'text-muted-foreground hover:bg-muted/60 hover:text-foreground',
                                )}
                            >
                                {option.label}{' '}
                                <span className="text-xs text-muted-foreground tabular-nums">
                                    {option.count}
                                </span>
                            </button>
                        ))}
                    </div>
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <SortableHead
                                    column="original_name"
                                    sorter={sorter}
                                >
                                    File
                                </SortableHead>
                                <SortableHead column="kind" sorter={sorter}>
                                    Type
                                </SortableHead>
                                <SortableHead
                                    column="is_public"
                                    sorter={sorter}
                                    first="desc"
                                >
                                    On website
                                </SortableHead>
                                <SortableHead
                                    column="size"
                                    sorter={sorter}
                                    first="desc"
                                    className="text-right"
                                >
                                    Size
                                </SortableHead>
                                <SortableHead
                                    column="uploaded_at"
                                    sorter={sorter}
                                    first="desc"
                                >
                                    Uploaded
                                </SortableHead>
                                <TableHead className="w-24" />
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {fileRows.map((file) => (
                                <TableRow key={file.id}>
                                    <TableCell className="max-w-md">
                                        <div className="flex items-center gap-3">
                                            {file.is_image ? (
                                                <a
                                                    href={show.url(file.id)}
                                                    target="_blank"
                                                    rel="noreferrer"
                                                    title="Open the original"
                                                    className="shrink-0"
                                                >
                                                    <img
                                                        src={show.url(file.id, {
                                                            query: {
                                                                size: 'thumb',
                                                            },
                                                        })}
                                                        alt=""
                                                        width={40}
                                                        height={40}
                                                        loading="lazy"
                                                        decoding="async"
                                                        className="size-10 rounded-md border bg-muted object-cover"
                                                    />
                                                </a>
                                            ) : (
                                                <span className="flex size-10 shrink-0 items-center justify-center rounded-md border bg-muted">
                                                    <FileText className="size-4 text-muted-foreground" />
                                                </span>
                                            )}
                                            {file.is_image ? (
                                                <a
                                                    href={show.url(file.id)}
                                                    target="_blank"
                                                    rel="noreferrer"
                                                    className="block min-w-0 truncate font-medium underline decoration-muted-foreground/40 underline-offset-4"
                                                >
                                                    {file.original_name}
                                                </a>
                                            ) : (
                                                <span className="block min-w-0 truncate font-medium">
                                                    {file.original_name}
                                                </span>
                                            )}
                                        </div>
                                    </TableCell>
                                    <TableCell>
                                        <SelectInput
                                            aria-label={`Type of ${file.original_name}`}
                                            value={file.kind}
                                            onChange={(event) =>
                                                change(file, {
                                                    kind: event.target.value,
                                                })
                                            }
                                            className="w-36"
                                        >
                                            {kinds.map((option) => (
                                                <option
                                                    key={option.value}
                                                    value={option.value}
                                                >
                                                    {option.label}
                                                </option>
                                            ))}
                                        </SelectInput>
                                    </TableCell>
                                    <TableCell>
                                        <input
                                            type="checkbox"
                                            aria-label={`Show ${file.original_name} on a website`}
                                            checked={file.is_public}
                                            onChange={(event) =>
                                                change(file, {
                                                    is_public:
                                                        event.target.checked,
                                                })
                                            }
                                            className="size-4 rounded border-input accent-primary"
                                        />
                                    </TableCell>
                                    <TableCell className="text-right whitespace-nowrap tabular-nums">
                                        {fileSize(file.size)}
                                    </TableCell>
                                    <TableCell className="whitespace-nowrap text-muted-foreground">
                                        {date(file.uploaded_at)}
                                    </TableCell>
                                    <TableCell>
                                        <div className="flex justify-end">
                                            <Button
                                                variant="ghost"
                                                size="icon"
                                                asChild
                                            >
                                                <a
                                                    href={show.url(file.id, {
                                                        query: { download: 1 },
                                                    })}
                                                    aria-label={`Download ${file.original_name}`}
                                                >
                                                    <Download className="text-muted-foreground" />
                                                </a>
                                            </Button>
                                            <DeleteButton
                                                url={ArtistFileController.destroy.url(
                                                    file.id,
                                                )}
                                                title={`Delete ${file.original_name}?`}
                                                description="The file is removed from the server for good. Download it first if you have no other copy."
                                            />
                                        </div>
                                    </TableCell>
                                </TableRow>
                            ))}
                        </TableBody>
                    </Table>
                </>
            )}
        </div>
    );
}
