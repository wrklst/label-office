import { Form, Link } from '@inertiajs/react';
import {
    Check,
    Copy,
    ExternalLink,
    Headphones,
    Pencil,
    Plus,
} from 'lucide-react';
import LinkPageController from '@/actions/App/Http/Controllers/LinkPageController';
import { EmptyState, Panel } from '@/components/page';
import { recordLinkClass } from '@/components/record-link';
import { Button } from '@/components/ui/button';
import { useClipboard } from '@/hooks/use-clipboard';
import { plural } from '@/lib/format';
import { edit } from '@/routes/link-pages';

export type LinkPagesProps = {
    id: number;
    name: string | null;
    url: string;
    links: number;
    /** How often the page was opened, and how often one of its links was followed. */
    visits: number;
    clicks: number;
    /** A listening link: it also plays the release, and counts the plays. */
    listening: boolean;
    plays: number;
}[];

/**
 * The public pages made for a release: one address each that shows the
 * cover and where the release is heard and bought.
 */
export function LinkPages({
    releaseId,
    linkPages,
}: {
    releaseId: number;
    linkPages: LinkPagesProps;
}) {
    const [copied, copy] = useClipboard();

    return (
        <Panel
            title="Link pages"
            description="Public pages of this release with its cover and the links you choose, in your order: one address to share instead of many. A listening link also plays the release, for the press and DJs you send it to before it is out. None exists until you make one."
            actions={
                <div className="flex flex-wrap gap-2">
                    <Form
                        {...LinkPageController.store.form(releaseId)}
                        options={{ preserveScroll: true }}
                    >
                        {({ processing }) => (
                            <>
                                <input
                                    type="hidden"
                                    name="listening"
                                    value="1"
                                />
                                <Button
                                    variant="outline"
                                    size="sm"
                                    disabled={processing}
                                    title="A page that plays the release, for press and DJs, at an address nobody finds who was not given it."
                                >
                                    <Headphones />
                                    Make a listening link
                                </Button>
                            </>
                        )}
                    </Form>
                    <Form
                        {...LinkPageController.store.form(releaseId)}
                        options={{ preserveScroll: true }}
                    >
                        {({ processing }) => (
                            <Button
                                variant="outline"
                                size="sm"
                                disabled={processing}
                            >
                                <Plus />
                                Make a link page
                            </Button>
                        )}
                    </Form>
                </div>
            }
            flush
        >
            {linkPages.length === 0 ? (
                <EmptyState
                    compact
                    title="No link page yet."
                    description="A new one starts with the links under Where to find it, shops first, and can be arranged before you share it."
                />
            ) : (
                <ul data-link-pages className="divide-y">
                    {linkPages.map((page) => (
                        <li
                            key={page.id}
                            className="flex flex-wrap items-center gap-x-3 gap-y-1 px-4 py-2 text-sm"
                        >
                            <Link
                                href={edit(page.id)}
                                className={`w-40 shrink-0 truncate font-medium ${recordLinkClass}`}
                            >
                                {page.name ??
                                    (page.listening
                                        ? 'Listening link'
                                        : 'Link page')}
                            </Link>
                            <span className="min-w-0 flex-1 truncate font-mono text-xs text-muted-foreground">
                                {page.url}
                            </span>
                            <span className="shrink-0 text-muted-foreground">
                                {plural(page.links, 'link')} ·{' '}
                                {plural(page.visits, 'visit')} ·{' '}
                                {plural(page.clicks, 'click')}
                                {page.listening &&
                                    ` · ${plural(page.plays, 'play')}`}
                            </span>
                            <div className="flex shrink-0">
                                <Button
                                    variant="ghost"
                                    size="icon"
                                    aria-label="Copy the address"
                                    title="Copy the address"
                                    onClick={() => void copy(page.url)}
                                >
                                    {copied === page.url ? (
                                        <Check className="text-muted-foreground" />
                                    ) : (
                                        <Copy className="text-muted-foreground" />
                                    )}
                                </Button>
                                <Button variant="ghost" size="icon" asChild>
                                    <a
                                        href={page.url}
                                        target="_blank"
                                        rel="noreferrer"
                                        aria-label="Open the page"
                                        title="Open the page"
                                    >
                                        <ExternalLink className="text-muted-foreground" />
                                    </a>
                                </Button>
                                <Button variant="ghost" size="icon" asChild>
                                    <Link
                                        href={edit(page.id)}
                                        aria-label="Arrange the page"
                                        title="Arrange the page"
                                    >
                                        <Pencil className="text-muted-foreground" />
                                    </Link>
                                </Button>
                            </div>
                        </li>
                    ))}
                </ul>
            )}
        </Panel>
    );
}
