import { router, setLayoutProps } from '@inertiajs/react';
import {
    Check,
    ClipboardCopy,
    Copy,
    ExternalLink,
    FilePlus2,
    TriangleAlert,
} from 'lucide-react';
import { useEffect, useState } from 'react';
import type { ReactNode } from 'react';
import { Page, Panel } from '@/components/page';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { useClipboard } from '@/hooks/use-clipboard';
import { cn } from '@/lib/utils';
import { store as storePlatformLink } from '@/routes/platform-links';
import { index, show } from '@/routes/releases';

type Field = {
    name: string;
    value: string;
    hint: string | null;
    in_draft: boolean;
};

type Props = {
    release: { id: number; name: string };
    discogsUrl: string | null;
    sheet: {
        fields: Field[];
        tracks: {
            position: string;
            artist: string | null;
            title: string;
            credits: string[];
            duration: string | null;
        }[];
    };
    draft: {
        full_data: string;
        sub_notes: string;
        cover_url: string | null;
        cover_name: string | null;
    };
    form: string;
    script: { url: string; version: string };
};

type DraftState =
    | { step: 'idle' }
    | { step: 'creating' }
    | { step: 'created'; id: number; cover: boolean }
    | { step: 'failed'; reason: string };

/**
 * A value with a button that copies it, to paste into Discogs.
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

function FieldTable({ fields }: { fields: Field[] }) {
    return (
        <Table>
            <TableBody>
                {fields.map((field) => (
                    <TableRow key={field.name}>
                        <TableCell className="w-56 align-top font-medium">
                            {field.name}
                        </TableCell>
                        <TableCell className="align-top">
                            <Copyable value={field.value} label={field.name} />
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
    );
}

function Steps({ children }: { children: ReactNode }) {
    return (
        <ol className="grid list-decimal gap-3 pl-5 text-sm marker:font-medium">
            {children}
        </ol>
    );
}

function Choice({
    selected,
    onSelect,
    icon,
    title,
    children,
}: {
    selected: boolean;
    onSelect: () => void;
    icon: ReactNode;
    title: string;
    children: ReactNode;
}) {
    return (
        <button
            type="button"
            aria-pressed={selected}
            onClick={onSelect}
            className={cn(
                'grid gap-1 rounded-lg border p-4 text-left text-sm transition-colors hover:bg-muted/50',
                selected && 'border-primary ring-1 ring-primary',
            )}
        >
            <span className="flex items-center gap-2 font-medium [&>svg]:size-4">
                {icon}
                {title}
            </span>
            <span className="text-muted-foreground">{children}</span>
        </button>
    );
}

/**
 * Why a draft was not made, and what to do.
 */
function failure(reason: string): string {
    if (reason === '404' || reason === '401' || reason === '403') {
        return 'Discogs did not accept the request. Log in to Discogs in this browser and try again. A private window or strict tracking protection keeps the login from being sent.';
    }

    if (reason === 'network' || reason === 'timeout') {
        return 'Discogs could not be reached. Look under your drafts on Discogs whether one was made before you try again.';
    }

    return `Discogs answered in a way this script does not know (${reason}). Discogs may have changed the request; use copy and paste instead.`;
}

export default function DiscogsSheet({
    release,
    discogsUrl,
    sheet,
    draft,
    form,
    script,
}: Props) {
    setLayoutProps({
        breadcrumbs: [
            { title: 'Releases', href: index() },
            { title: release.name, href: show(release.id) },
            { title: 'Discogs', href: '#' },
        ],
    });

    const [way, setWay] = useState<'draft' | 'copy' | null>(null);
    const [installed, setInstalled] = useState<string | null>(null);
    const [state, setState] = useState<DraftState>({ step: 'idle' });

    useEffect(() => {
        setInstalled(
            document.documentElement.dataset.labelOfficeDiscogs ?? null,
        );

        const ready = (event: Event) =>
            setInstalled(
                JSON.parse((event as CustomEvent<string>).detail).version,
            );
        const created = (event: Event) => {
            const { id, cover } = JSON.parse(
                (event as CustomEvent<string>).detail,
            );
            setState({ step: 'created', id, cover });
            router.post(
                storePlatformLink.url(),
                {
                    release_id: release.id,
                    url: `https://www.discogs.com/release/${id}`,
                },
                { preserveScroll: true, preserveState: true },
            );
        };
        const failed = (event: Event) =>
            setState({
                step: 'failed',
                reason: JSON.parse((event as CustomEvent<string>).detail)
                    .reason,
            });

        document.addEventListener('label-office:discogs-ready', ready);
        document.addEventListener('label-office:discogs-created', created);
        document.addEventListener('label-office:discogs-failed', failed);

        return () => {
            document.removeEventListener('label-office:discogs-ready', ready);
            document.removeEventListener(
                'label-office:discogs-created',
                created,
            );
            document.removeEventListener('label-office:discogs-failed', failed);
        };
    }, [release.id]);

    const createDraft = () => {
        setState({ step: 'creating' });
        document.dispatchEvent(
            new CustomEvent('label-office:discogs-create', {
                detail: JSON.stringify(draft),
            }),
        );
    };

    const notInDraft = sheet.fields.filter((field) => !field.in_draft);

    return (
        <Page
            title={`${release.name} on Discogs`}
            description="Discogs takes new releases only through its own website. Choose how to get this release there: as a draft Label Office fills in with your Discogs account, or by copying each value into Discogs' form yourself."
        >
            {discogsUrl && (
                <Alert>
                    <TriangleAlert />
                    <AlertTitle>Already linked to Discogs</AlertTitle>
                    <AlertDescription>
                        <p>
                            This release has a Discogs page:{' '}
                            <a
                                href={discogsUrl}
                                target="_blank"
                                rel="noreferrer"
                                className="underline"
                            >
                                {discogsUrl}
                            </a>
                            . Adding it again makes a duplicate, which Discogs
                            merges or removes.
                        </p>
                    </AlertDescription>
                </Alert>
            )}

            <div className="grid gap-3 md:grid-cols-2">
                <Choice
                    selected={way === 'draft'}
                    onSelect={() => setWay('draft')}
                    icon={<FilePlus2 />}
                    title="Create a draft with your Discogs account"
                >
                    Label Office fills in a draft on Discogs, cover included.
                    You add genre, style, barcode and companies, then submit.
                    Needs a userscript in your browser, and carries a risk for
                    your Discogs account.
                </Choice>
                <Choice
                    selected={way === 'copy'}
                    onSelect={() => setWay('copy')}
                    icon={<ClipboardCopy />}
                    title="Copy and paste"
                >
                    You fill in Discogs' form yourself, copying every value from
                    this page. Slower, but the way Discogs intends, with no
                    risk.
                </Choice>
            </div>

            {way === 'draft' && (
                <>
                    <Alert variant="destructive">
                        <TriangleAlert />
                        <AlertTitle>The risk</AlertTitle>
                        <AlertDescription>
                            <p>
                                Discogs offers no way for other software to add
                                a release. The draft is made through an internal
                                request of Discogs' own website, the same one
                                the open-source Discogs Submitter script uses,
                                sent with the Discogs account you are logged in
                                with in this browser.
                            </p>
                            <p>
                                Discogs' API terms forbid using functions it
                                does not document, and Discogs can restrict or
                                close accounts that break its terms. Discogs can
                                also change the request at any time; then
                                creating drafts stops working until the script
                                is updated, and copy and paste still works.
                            </p>
                            <p>
                                Nothing is published by Label Office: the result
                                is a draft that only you see until you submit
                                it. Use this only if you accept the risk for
                                your Discogs account.
                            </p>
                        </AlertDescription>
                    </Alert>

                    <Panel title="Workflow: create a draft">
                        <Steps>
                            <li>
                                Once per browser: install a userscript manager,{' '}
                                <a
                                    href="https://www.tampermonkey.net"
                                    target="_blank"
                                    rel="noreferrer"
                                    className="underline"
                                >
                                    Tampermonkey
                                </a>{' '}
                                or{' '}
                                <a
                                    href="https://violentmonkey.github.io"
                                    target="_blank"
                                    rel="noreferrer"
                                    className="underline"
                                >
                                    Violentmonkey
                                </a>
                                .
                            </li>
                            <li className="grid gap-2">
                                <span>
                                    Once per browser: install the Label Office
                                    script, then reload this page. It only runs
                                    on this Label Office and only talks to
                                    Discogs when you create a draft.
                                </span>
                                <span className="flex flex-wrap items-center gap-3">
                                    <Button variant="outline" size="sm" asChild>
                                        <a href={script.url}>Install script</a>
                                    </Button>
                                    <span className="text-muted-foreground">
                                        {installed === null
                                            ? 'Not found in this browser yet.'
                                            : installed === script.version
                                              ? 'Installed.'
                                              : `Version ${installed} is installed; install again for version ${script.version}.`}
                                    </span>
                                </span>
                            </li>
                            <li>
                                Log in to{' '}
                                <a
                                    href="https://www.discogs.com/login"
                                    target="_blank"
                                    rel="noreferrer"
                                    className="underline"
                                >
                                    Discogs
                                </a>{' '}
                                in this browser.
                            </li>
                            <li className="grid gap-2">
                                <span>
                                    Create the draft. It gets the title,
                                    artists, label and catalog number, format,
                                    country, release date, the tracklist with
                                    credits and lengths, the submission notes
                                    and the cover. Click once: every click makes
                                    a new draft.
                                </span>
                                <span className="flex flex-wrap items-center gap-3">
                                    <Button
                                        type="button"
                                        onClick={createDraft}
                                        disabled={
                                            installed === null ||
                                            state.step === 'creating' ||
                                            state.step === 'created'
                                        }
                                    >
                                        {state.step === 'creating' ? (
                                            <Spinner />
                                        ) : (
                                            <FilePlus2 />
                                        )}
                                        Create draft on Discogs
                                    </Button>
                                    {state.step === 'created' && (
                                        <span className="text-muted-foreground">
                                            Draft {state.id} made
                                            {state.cover
                                                ? ', cover included.'
                                                : '. The cover could not be added; add it in the draft.'}
                                        </span>
                                    )}
                                </span>
                                {state.step === 'failed' && (
                                    <span
                                        role="alert"
                                        className="text-destructive"
                                    >
                                        {failure(state.reason)}
                                    </span>
                                )}
                            </li>
                            <li className="grid gap-2">
                                <span>
                                    Open the draft and add what it cannot take,
                                    from the list below: genre, style, barcode
                                    and the companies.
                                </span>
                                {state.step === 'created' && (
                                    <span>
                                        <Button
                                            variant="outline"
                                            size="sm"
                                            asChild
                                        >
                                            <a
                                                href={`https://www.discogs.com/release/edit/${state.id}`}
                                                target="_blank"
                                                rel="noreferrer"
                                            >
                                                <ExternalLink />
                                                Open the draft
                                            </a>
                                        </Button>
                                    </span>
                                )}
                            </li>
                            <li>
                                Check every field against Discogs' guidelines
                                and submit the draft. Label Office has already
                                kept its link under the release's platform
                                links, and compares the release with it from
                                then on.
                            </li>
                        </Steps>
                    </Panel>

                    {notInDraft.length > 0 && (
                        <Panel title="Add these in the draft" flush>
                            <FieldTable fields={notInDraft} />
                        </Panel>
                    )}
                </>
            )}

            {way === 'copy' && (
                <>
                    <Panel title="Workflow: copy and paste">
                        <Steps>
                            <li className="grid gap-2">
                                <span>
                                    Open Discogs' form and log in if it asks.
                                </span>
                                <span>
                                    <Button size="sm" asChild>
                                        <a
                                            href={form}
                                            target="_blank"
                                            rel="noreferrer"
                                        >
                                            <ExternalLink />
                                            Open Discogs' form
                                        </a>
                                    </Button>
                                </span>
                            </li>
                            <li>
                                Copy each value of the release below into the
                                form, then each track of the tracklist with its
                                credits.
                            </li>
                            <li>
                                Add the cover
                                {draft.cover_url && (
                                    <>
                                        {' '}
                                        (
                                        <a
                                            href={draft.cover_url}
                                            className="underline"
                                        >
                                            download it here
                                        </a>
                                        )
                                    </>
                                )}
                                .
                            </li>
                            <li>
                                Submit. Then add the link of the new Discogs
                                page to the release under platform links, so
                                Label Office keeps it and compares the release
                                with it.
                            </li>
                        </Steps>
                    </Panel>

                    <Panel title="Release" flush>
                        <FieldTable fields={sheet.fields} />
                    </Panel>
                    <Panel
                        title="Tracklist"
                        description="An artist is only given where it differs from the release's. Credits go on the track in Discogs."
                        flush
                    >
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead className="w-16">
                                        Position
                                    </TableHead>
                                    <TableHead>Artist</TableHead>
                                    <TableHead>Title</TableHead>
                                    <TableHead>Credits</TableHead>
                                    <TableHead className="w-24">
                                        Duration
                                    </TableHead>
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
                                                <span
                                                    key={credit}
                                                    className="block"
                                                >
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
                </>
            )}
        </Page>
    );
}
