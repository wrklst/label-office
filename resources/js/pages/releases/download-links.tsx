import { Form, usePoll } from '@inertiajs/react';
import { Check, Copy, ExternalLink, Link2 } from 'lucide-react';
import { useEffect } from 'react';
import DownloadLinkController from '@/actions/App/Http/Controllers/DownloadLinkController';
import { EmptyState, Page, Panel } from '@/components/page';
import { RecordLink } from '@/components/record-link';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useClipboard } from '@/hooks/use-clipboard';
import { count, date, dateTime, fileSize, plural } from '@/lib/format';
import { index as downloadLinks } from '@/routes/download-links';
import { index as releasesIndex } from '@/routes/releases';

type DownloadLink = {
    id: number;
    url: string;
    created_at: string | null;
    expires_at: string;
    expired: boolean;
    releases: number;
    packed: number;
    bytes: number;
    pending: number;
    left_out: { id: number; name: string | null; reasons: string[] }[];
};

function LinkPanel({ link }: { link: DownloadLink }) {
    const [copied, copy] = useClipboard();

    return (
        <Panel
            title={`Made ${dateTime(link.created_at)}`}
            description={
                link.expired
                    ? 'Expired. It is deleted with its ZIPs tonight.'
                    : `Works until ${date(link.expires_at)}.`
            }
            actions={
                <Form
                    {...DownloadLinkController.destroy.form(link.id)}
                    options={{ preserveScroll: true }}
                    onBefore={() =>
                        window.confirm(
                            'Whoever has the link can no longer download anything from it, and its ZIPs are deleted.',
                        )
                    }
                >
                    {({ processing }) => (
                        <Button
                            variant="outline"
                            size="sm"
                            disabled={processing}
                        >
                            Stop this link
                        </Button>
                    )}
                </Form>
            }
        >
            <div className="space-y-4 text-sm">
                <div className="flex gap-2">
                    <Input
                        readOnly
                        value={link.url}
                        aria-label="Download link"
                        className="font-mono text-xs"
                        onFocus={(event) => event.currentTarget.select()}
                    />
                    <Button
                        variant="outline"
                        onClick={() => void copy(link.url)}
                    >
                        {copied === link.url ? <Check /> : <Copy />}
                        {copied === link.url ? 'Copied' : 'Copy'}
                    </Button>
                    <Button variant="outline" asChild>
                        <a href={link.url} target="_blank" rel="noreferrer">
                            <ExternalLink />
                            Open
                        </a>
                    </Button>
                </div>
                <p className="flex flex-wrap items-center gap-2">
                    {link.pending > 0 ? (
                        <Badge variant="warning">
                            Packing: {count(link.packed)} of{' '}
                            {count(link.releases - link.left_out.length)} ready
                        </Badge>
                    ) : (
                        <Badge variant="success">Ready</Badge>
                    )}
                    <span className="text-muted-foreground">
                        {plural(link.packed, 'release')} as ZIPs,{' '}
                        {fileSize(link.bytes)}, and the metadata as CSV.
                    </span>
                </p>
                {link.left_out.length > 0 && (
                    <div className="space-y-2">
                        <p className="font-medium">Not in the link</p>
                        <ul className="space-y-1">
                            {link.left_out.map((release) => (
                                <li key={release.id}>
                                    <RecordLink to="release" id={release.id}>
                                        {release.name ?? 'A deleted release'}
                                    </RecordLink>
                                    <span className="text-muted-foreground">
                                        : {release.reasons.join(' ')}
                                    </span>
                                </li>
                            ))}
                        </ul>
                        <p className="text-muted-foreground">
                            Once they are fixed, make a new link: a link keeps
                            the releases as they were packed.
                        </p>
                    </div>
                )}
            </div>
        </Panel>
    );
}

export default function DownloadLinks({
    links,
    days,
}: {
    links: DownloadLink[];
    days: number;
}) {
    const packing = links.some((link) => link.pending > 0);

    // While releases are being packed the page finds out by itself when they are through.
    const { start, stop } = usePoll(5000, {}, { autoStart: false });

    useEffect(() => {
        if (packing) {
            start();
        } else {
            stop();
        }
    }, [packing, start, stop]);

    return (
        <Page
            title="Download links"
            description={`The whole catalog for someone without an account, such as a store that moves your releases over: every release as a ZIP of cover and audio, the way Subvert's uploader takes it, and the metadata as CSV. Only releases whose release date has come are in it. A link works for ${days} days or until you stop it.`}
            actions={
                <Form
                    {...DownloadLinkController.store.form()}
                    options={{ preserveScroll: true }}
                >
                    {({ processing }) => (
                        <Button disabled={processing}>
                            <Link2 />
                            Make a download link
                        </Button>
                    )}
                </Form>
            }
        >
            {links.length === 0 ? (
                <EmptyState
                    title="No download link yet"
                    description="A new link holds every release of the label that is out. The ZIPs are packed in the background, one release after the other; this page shows when they are ready."
                />
            ) : (
                links.map((link) => <LinkPanel key={link.id} link={link} />)
            )}
        </Page>
    );
}

DownloadLinks.layout = {
    breadcrumbs: [
        { title: 'Releases', href: releasesIndex() },
        { title: 'Download links', href: downloadLinks() },
    ],
};
