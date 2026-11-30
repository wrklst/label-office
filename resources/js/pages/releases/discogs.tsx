import { Link, setLayoutProps } from '@inertiajs/react';
import { Check, Copy, ExternalLink } from 'lucide-react';
import { Page, Panel } from '@/components/page';
import { Button } from '@/components/ui/button';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { useClipboard } from '@/hooks/use-clipboard';
import { edit, index, show } from '@/routes/releases';

type Props = {
    release: { id: number; name: string; discogs_id: string | null };
    sheet: {
        fields: { name: string; value: string; hint: string | null }[];
        tracks: {
            position: string;
            artist: string | null;
            title: string;
            credits: string[];
            duration: string | null;
        }[];
    };
    form: string;
};

/**
 * A value with a button that copies it, to paste into Discogs' form.
 */
function Copyable({ value, label }: { value: string; label: string }) {
    const [copied, copy] = useClipboard();

    return (
        <span className="flex items-start gap-1">
            <span className="whitespace-pre-line">{value}</span>
            <Button
                type="button"
                variant="ghost"
                size="icon"
                className="size-6 shrink-0"
                aria-label={`Copy ${label}`}
                onClick={() => copy(value)}
            >
                {copied === value ? <Check /> : <Copy />}
            </Button>
        </span>
    );
}

export default function DiscogsSheet({ release, sheet, form }: Props) {
    setLayoutProps({
        breadcrumbs: [
            { title: 'Releases', href: index() },
            { title: release.name, href: show(release.id) },
            { title: 'Discogs', href: '#' },
        ],
    });

    return (
        <Page
            title={`${release.name} on Discogs`}
            description="Discogs only takes new releases through its submission form. Everything it asks for is here, written the way Discogs wants it, to copy field by field."
            actions={
                <Button asChild>
                    <a href={form} target="_blank" rel="noreferrer">
                        <ExternalLink />
                        Open Discogs' form
                    </a>
                </Button>
            }
        >
            <Panel title="Release" flush>
                <Table>
                    <TableBody>
                        {sheet.fields.map((field) => (
                            <TableRow key={field.name}>
                                <TableCell className="w-56 align-top font-medium">
                                    {field.name}
                                </TableCell>
                                <TableCell className="align-top">
                                    <Copyable
                                        value={field.value}
                                        label={field.name}
                                    />
                                    {field.hint && (
                                        <span className="block text-xs text-muted-foreground">
                                            {field.hint}
                                        </span>
                                    )}
                                </TableCell>
                            </TableRow>
                        ))}
                    </TableBody>
                </Table>
            </Panel>
            <Panel
                title="Tracklist"
                description="An artist is only given where it differs from the release's. Credits go on the track in Discogs."
                flush
            >
                <Table>
                    <TableHeader>
                        <TableRow>
                            <TableHead className="w-16">Position</TableHead>
                            <TableHead>Artist</TableHead>
                            <TableHead>Title</TableHead>
                            <TableHead>Credits</TableHead>
                            <TableHead className="w-24">Duration</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {sheet.tracks.map((track) => (
                            <TableRow key={track.position}>
                                <TableCell className="align-top">
                                    {track.position}
                                </TableCell>
                                <TableCell className="align-top">
                                    {track.artist && (
                                        <Copyable
                                            value={track.artist}
                                            label={`artist of ${track.position}`}
                                        />
                                    )}
                                </TableCell>
                                <TableCell className="align-top">
                                    <Copyable
                                        value={track.title}
                                        label={`title of ${track.position}`}
                                    />
                                </TableCell>
                                <TableCell className="align-top text-sm">
                                    {track.credits.map((credit) => (
                                        <span key={credit} className="block">
                                            {credit}
                                        </span>
                                    ))}
                                </TableCell>
                                <TableCell className="align-top">
                                    {track.duration && (
                                        <Copyable
                                            value={track.duration}
                                            label={`duration of ${track.position}`}
                                        />
                                    )}
                                </TableCell>
                            </TableRow>
                        ))}
                    </TableBody>
                </Table>
            </Panel>
            <p className="text-sm text-muted-foreground">
                Add the cover in Discogs after submitting. Once Discogs has the
                release, put its number under{' '}
                <Link href={edit(release.id)} className="underline">
                    Edit → Discogs ID
                </Link>
                {release.discogs_id && ` (now ${release.discogs_id})`}.
            </p>
        </Page>
    );
}
