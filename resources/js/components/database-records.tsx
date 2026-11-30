import { Deferred, router, usePage } from '@inertiajs/react';
import { ExternalLink, RefreshCw } from 'lucide-react';
import { Panel } from '@/components/page';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Skeleton } from '@/components/ui/skeleton';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { databasesRefresh, discogs, musicbrainz } from '@/routes/releases';

type DatabaseRecord = {
    platform: 'musicbrainz' | 'discogs';
    name: string;
    url: string | null;
    differences: { field: string; ours: string; theirs: string }[] | null;
    error: string | null;
};

function Records({ releaseId }: { releaseId: number }) {
    const { databases } = usePage<{ databases: DatabaseRecord[] }>().props;

    return (
        <div className="divide-y">
            {databases.map((database) => (
                <div key={database.platform} className="grid gap-2 p-4">
                    <div className="flex flex-wrap items-center gap-2 text-sm">
                        <span className="font-medium">{database.name}</span>
                        {database.url === null ? (
                            <Badge variant="outline">Not linked</Badge>
                        ) : database.error ? (
                            <Badge variant="outline">Not read</Badge>
                        ) : database.differences?.length === 0 ? (
                            <Badge variant="secondary">Matches</Badge>
                        ) : (
                            <Badge>
                                {database.differences?.length} differences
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
                    {database.url === null && (
                        <div className="flex flex-wrap items-center gap-3 text-sm text-muted-foreground">
                            <span>
                                Look for links under platform links finds it by
                                barcode when it is there already.
                            </span>
                            <Button variant="outline" size="sm" asChild>
                                <a
                                    href={
                                        database.platform === 'musicbrainz'
                                            ? musicbrainz.url(releaseId)
                                            : discogs.url(releaseId)
                                    }
                                    {...(database.platform === 'musicbrainz'
                                        ? {
                                              target: '_blank',
                                              rel: 'noreferrer',
                                          }
                                        : {})}
                                >
                                    Add to {database.name}
                                </a>
                            </Button>
                        </div>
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
                                    {database.differences.map((difference) => (
                                        <TableRow key={difference.field}>
                                            <TableCell className="font-medium">
                                                {difference.field}
                                            </TableCell>
                                            <TableCell>
                                                {difference.ours || '–'}
                                            </TableCell>
                                            <TableCell>
                                                {difference.theirs || '–'}
                                            </TableCell>
                                        </TableRow>
                                    ))}
                                </TableBody>
                            </Table>
                        )}
                </div>
            ))}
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
            description="The release's pages in the public music databases, compared with the data here. Case, spacing, quotes and dashes do not count as differences."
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
