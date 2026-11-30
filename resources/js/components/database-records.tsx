import { Deferred, Form, router, usePage } from '@inertiajs/react';
import { ExternalLink, RefreshCw } from 'lucide-react';
import { useEffect, useState } from 'react';
import PlatformLinkController from '@/actions/App/Http/Controllers/PlatformLinkController';
import { Panel } from '@/components/page';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Skeleton } from '@/components/ui/skeleton';
import { xsrfToken } from '@/lib/direct-upload';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import {
    databasesRefresh,
    discogs,
    musicbrainz,
    musicbrainzRecord,
} from '@/routes/releases';

type Lookup = {
    search: string | null;
    release: string;
    barcode: string | null;
};

type DatabaseRecord = {
    platform: 'musicbrainz' | 'discogs';
    name: string;
    url: string | null;
    differences: { field: string; ours: string; theirs: string }[] | null;
    error: string | null;
    lookup: Lookup | null;
};

const digits = (text: string | null | undefined): string =>
    (text ?? '').replace(/\D/g, '').replace(/^0+/, '');

async function read(url: string): Promise<string> {
    const response = await fetch(url);

    if (!response.ok) {
        throw new Error(String(response.status));
    }

    return response.text();
}

/**
 * Reads the release on MusicBrainz from this browser: the linked one, or
 * the one with the release's barcode, or null when there is none. The
 * answer goes to the server as MusicBrainz gave it. MusicBrainz blocks
 * many server addresses; the browser asks from the user's own address.
 */
async function readMusicBrainz(lookup: Lookup): Promise<string | null> {
    let release = lookup.release;

    if (lookup.search) {
        const found = JSON.parse(await read(lookup.search)) as {
            releases?: { id: string; barcode?: string | null }[];
        };
        const match = (found.releases ?? []).find(
            (candidate) =>
                digits(lookup.barcode) !== '' &&
                digits(candidate.barcode) === digits(lookup.barcode),
        );

        if (!match) {
            return null;
        }

        release = release.replace('{id}', match.id);
        // MusicBrainz allows one request a second.
        await new Promise((resolve) => setTimeout(resolve, 1100));
    }

    return read(release);
}

/**
 * Hands what was read to the server with a plain request, not a page
 * visit, which would cancel a visit the user has started meanwhile.
 */
async function keep(releaseId: number, record: string | null): Promise<void> {
    const response = await fetch(musicbrainzRecord.url(releaseId), {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            Accept: 'application/json',
            'X-XSRF-TOKEN': xsrfToken(),
        },
        body: JSON.stringify({ record }),
    });

    if (!response.ok) {
        throw new Error(String(response.status));
    }
}

/** The release pages each database's field takes, checked by the browser before saving. */
const PAGES = {
    musicbrainz: {
        pattern: 'https?://(www\\.|beta\\.)?musicbrainz\\.org/release/.+',
        placeholder: 'https://musicbrainz.org/release/…',
        hint: 'Found by its barcode when MusicBrainz has it.',
    },
    discogs: {
        pattern: 'https?://(www\\.)?discogs\\.com/(.+/)?release/(edit/)?\\d+.*',
        placeholder: 'https://www.discogs.com/release/123456',
        hint: 'Found through MusicBrainz or the Discogs ID in the release form when they have it.',
    },
};

/**
 * For a release not linked to a database: paste the address of its page
 * there when it is on it already, or add it.
 */
function LinkExisting({
    database,
    releaseId,
}: {
    database: DatabaseRecord;
    releaseId: number;
}) {
    const page = PAGES[database.platform];

    return (
        <div className="grid gap-2 text-sm">
            <p className="text-muted-foreground">
                {page.hint} Already on {database.name}? Paste the address of its
                release page.
            </p>
            <div className="flex flex-wrap items-start gap-2">
                <Form
                    {...PlatformLinkController.store.form()}
                    options={{ preserveScroll: true }}
                    resetOnSuccess
                    data-link-existing={database.platform}
                    className="flex min-w-64 flex-1 flex-wrap items-start gap-2"
                >
                    {({ errors, processing }) => (
                        <>
                            <input
                                type="hidden"
                                name="release_id"
                                value={releaseId}
                            />
                            <input
                                type="hidden"
                                name="platform"
                                value={database.platform}
                            />
                            <div className="grid min-w-56 flex-1 gap-1">
                                <Input
                                    name="url"
                                    type="url"
                                    required
                                    pattern={page.pattern}
                                    title={`The address of a release page on ${database.name}, like ${page.placeholder}`}
                                    placeholder={page.placeholder}
                                    aria-label={`Address on ${database.name}`}
                                />
                                {errors.url && (
                                    <p className="text-sm text-red-600">
                                        {errors.url}
                                    </p>
                                )}
                            </div>
                            <Button size="sm" disabled={processing}>
                                Link
                            </Button>
                        </>
                    )}
                </Form>
                <Button variant="outline" size="sm" asChild>
                    <a
                        href={
                            database.platform === 'musicbrainz'
                                ? musicbrainz.url(releaseId)
                                : discogs.url(releaseId)
                        }
                        {...(database.platform === 'musicbrainz'
                            ? { target: '_blank', rel: 'noreferrer' }
                            : {})}
                    >
                        Add to {database.name}
                    </a>
                </Button>
            </div>
        </div>
    );
}

function Records({ releaseId }: { releaseId: number }) {
    const { databases } = usePage<{ databases: DatabaseRecord[] }>().props;
    const lookup =
        databases.find((database) => database.platform === 'musicbrainz')
            ?.lookup ?? null;
    const [reading, setReading] = useState<'reading' | 'failed' | null>(null);

    useEffect(() => {
        if (!lookup) {
            return;
        }

        let cancelled = false;
        setReading('reading');
        readMusicBrainz(lookup)
            .then((record) => keep(releaseId, record))
            .then(() => {
                // Only the panel is reloaded, and without cancelling or waiting for the user's own visits.
                if (!cancelled) {
                    router.reload({
                        only: ['databases'],
                        async: true,
                        onFinish: () => setReading(null),
                    });
                }
            })
            .catch(() => !cancelled && setReading('failed'));

        return () => {
            cancelled = true;
        };
        // eslint-disable-next-line react-hooks/exhaustive-deps -- read once per address, not per render
    }, [lookup?.search, lookup?.release, releaseId]);

    return (
        <div className="divide-y">
            {databases.map((database) => {
                const browser =
                    database.platform === 'musicbrainz' ? reading : null;

                return (
                    <div key={database.platform} className="grid gap-2 p-4">
                        <div className="flex flex-wrap items-center gap-2 text-sm">
                            <span className="font-medium">{database.name}</span>
                            {browser === 'reading' ? (
                                <Badge variant="outline">Reading…</Badge>
                            ) : database.url === null ? (
                                <Badge variant="outline">Not linked</Badge>
                            ) : browser === 'failed' ||
                              database.differences === null ? (
                                <Badge variant="outline">Not read</Badge>
                            ) : database.differences.length === 0 ? (
                                <Badge variant="secondary">Matches</Badge>
                            ) : (
                                <Badge>
                                    {database.differences.length} differences
                                </Badge>
                            )}
                            {database.url && (
                                <a
                                    href={database.url}
                                    target="_blank"
                                    rel="noreferrer"
                                    className="inline-flex items-center gap-1 text-muted-foreground underline"
                                >
                                    {database.url}
                                    <ExternalLink className="size-3" />
                                </a>
                            )}
                        </div>
                        {database.url === null && browser !== 'reading' && (
                            <LinkExisting
                                database={database}
                                releaseId={releaseId}
                            />
                        )}
                        {browser === 'failed' && (
                            <p className="text-sm text-muted-foreground">
                                MusicBrainz did not answer this browser. Check
                                again later.
                            </p>
                        )}
                        {database.error && (
                            <p className="text-sm text-muted-foreground">
                                {database.error}
                            </p>
                        )}
                        {database.differences &&
                            database.differences.length > 0 && (
                                <Table>
                                    <TableHeader>
                                        <TableRow>
                                            <TableHead className="w-40">
                                                Field
                                            </TableHead>
                                            <TableHead>Here</TableHead>
                                            <TableHead>
                                                On {database.name}
                                            </TableHead>
                                        </TableRow>
                                    </TableHeader>
                                    <TableBody>
                                        {database.differences.map(
                                            (difference) => (
                                                <TableRow
                                                    key={difference.field}
                                                >
                                                    <TableCell className="font-medium">
                                                        {difference.field}
                                                    </TableCell>
                                                    <TableCell>
                                                        {difference.ours || '–'}
                                                    </TableCell>
                                                    <TableCell>
                                                        {difference.theirs ||
                                                            '–'}
                                                    </TableCell>
                                                </TableRow>
                                            ),
                                        )}
                                    </TableBody>
                                </Table>
                            )}
                    </div>
                );
            })}
        </div>
    );
}

/**
 * Whether the release is on MusicBrainz and Discogs, and what they have
 * differently, read after the page has loaded.
 */
export function DatabaseRecords({ releaseId }: { releaseId: number }) {
    return (
        <Panel
            title="MusicBrainz and Discogs"
            description="The release's pages in the public music databases, compared with the data here. MusicBrainz is read from your browser. Case, spacing, quotes and dashes do not count as differences."
            actions={
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    onClick={() =>
                        router.post(
                            databasesRefresh.url(releaseId),
                            {},
                            { preserveScroll: true },
                        )
                    }
                >
                    <RefreshCw />
                    Check again
                </Button>
            }
            flush
        >
            <Deferred
                data="databases"
                fallback={
                    <div className="grid gap-3 p-4">
                        <Skeleton className="h-5 w-2/3 animate-pulse" />
                        <Skeleton className="h-5 w-1/2 animate-pulse" />
                    </div>
                }
                rescue={() => (
                    <p className="p-4 text-sm text-muted-foreground">
                        MusicBrainz and Discogs could not be read just now.
                    </p>
                )}
            >
                <Records releaseId={releaseId} />
            </Deferred>
        </Panel>
    );
}
