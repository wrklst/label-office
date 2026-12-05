import { Head, usePoll } from '@inertiajs/react';
import { Download, FileSpreadsheet } from 'lucide-react';
import { useEffect } from 'react';
import { Button } from '@/components/ui/button';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { count, date, fileSize, plural } from '@/lib/format';
import { download, metadata } from '@/routes/download-links';

type Release = {
    id: number;
    name: string;
    version: string | null;
    catalog_number: string | null;
    upc: string | null;
    artist: string | null;
    released_on: string | null;
    tracks: number;
    bytes: number | null;
};

/**
 * The page a download link opens, for someone without an account.
 */
export default function DownloadLink({
    label,
    token,
    expires_at,
    releases,
}: {
    label: string;
    token: string;
    expires_at: string;
    releases: Release[];
}) {
    const packing = releases.some((release) => release.bytes === null);

    // While releases are being packed the page finds out by itself when they are through.
    const { start, stop } = usePoll(10000, {}, { autoStart: false });

    useEffect(() => {
        if (packing) {
            start();
        } else {
            stop();
        }
    }, [packing, start, stop]);

    return (
        <>
            <Head title={`${label}: releases to download`}>
                <meta name="robots" content="noindex, nofollow" />
            </Head>
            <main className="mx-auto max-w-5xl space-y-6 p-6 text-foreground">
                <div className="space-y-2">
                    <h1 className="text-2xl font-semibold tracking-tight">
                        {label}
                    </h1>
                    <p className="text-muted-foreground">
                        {plural(releases.length, 'release')}, each as a ZIP with
                        its cover and one audio file per track, named and
                        numbered in track order, and the metadata of all of them
                        as one CSV with a line per track. This link works until{' '}
                        {date(expires_at)}.
                    </p>
                </div>
                <Button variant="outline" asChild>
                    <a href={metadata.url({ token })}>
                        <FileSpreadsheet />
                        Metadata CSV
                    </a>
                </Button>
                <div className="rounded-lg border">
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead>Cat. no.</TableHead>
                                <TableHead>Release</TableHead>
                                <TableHead>Artist</TableHead>
                                <TableHead>UPC / EAN</TableHead>
                                <TableHead>Released</TableHead>
                                <TableHead className="text-right">
                                    Tracks
                                </TableHead>
                                <TableHead className="text-right">
                                    ZIP
                                </TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {releases.map((release) => (
                                <TableRow key={release.id}>
                                    <TableCell className="font-mono text-xs">
                                        {release.catalog_number ?? '–'}
                                    </TableCell>
                                    <TableCell className="font-medium">
                                        {release.name}
                                        {release.version &&
                                            ` (${release.version})`}
                                    </TableCell>
                                    <TableCell>
                                        {release.artist ?? '–'}
                                    </TableCell>
                                    <TableCell className="font-mono text-xs text-muted-foreground">
                                        {release.upc ?? '–'}
                                    </TableCell>
                                    <TableCell className="text-muted-foreground">
                                        {date(release.released_on)}
                                    </TableCell>
                                    <TableCell className="text-right tabular-nums">
                                        {count(release.tracks)}
                                    </TableCell>
                                    <TableCell className="text-right">
                                        {release.bytes === null ? (
                                            <span className="text-sm text-muted-foreground">
                                                Being packed
                                            </span>
                                        ) : (
                                            <Button
                                                variant="outline"
                                                size="sm"
                                                asChild
                                            >
                                                <a
                                                    href={download.url({
                                                        token,
                                                        release: release.id,
                                                    })}
                                                >
                                                    <Download />
                                                    {fileSize(release.bytes)}
                                                </a>
                                            </Button>
                                        )}
                                    </TableCell>
                                </TableRow>
                            ))}
                        </TableBody>
                    </Table>
                </div>
            </main>
        </>
    );
}
