import { Link, setLayoutProps, useForm } from '@inertiajs/react';
import {
    ArrowDown,
    ArrowUp,
    Check,
    Copy,
    ExternalLink,
    Link2,
    Plus,
    X,
} from 'lucide-react';
import { useState } from 'react';
import LinkPageController from '@/actions/App/Http/Controllers/LinkPageController';
import { DeleteButton } from '@/components/delete-button';
import { Field, SelectInput } from '@/components/field';
import InputError from '@/components/input-error';
import { Notice, Page, Panel, Stat } from '@/components/page';
import { PlatformIcon } from '@/components/platform-icon';
import type { PlatformLinksProps } from '@/components/platform-links';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { useClipboard } from '@/hooks/use-clipboard';
import { count, plural } from '@/lib/format';
import { edit as editLabelSettings } from '@/routes/label-settings';
import { index as releasesIndex, show as showRelease } from '@/routes/releases';

/** A link as the form holds it: an empty platform is found from the address when the page is saved. */
type Entry = { platform: string; url: string; label: string };

type Props = {
    linkPage: {
        id: number;
        name: string | null;
        description: string | null;
        color: string;
        entries: { platform: string; url: string; label: string | null }[];
        /** A listening link: it also plays the release. */
        listening: boolean;
        downloads: boolean;
        listening_until: string | null;
        url: string;
        short_url: string;
        /** Changes whenever the saved page changes. */
        version: string;
    };
    release: { id: number; name: string };
    /** The tracks of a listening link, and whether each has an MP3 to play. */
    tracks: { id: number; title: string; playable: boolean }[];
    /** Whether the audio is loaded from a storage bucket and not from this server. */
    audioInBucket: boolean;
    /** What a service that shows a preview of the address reads from the saved page. */
    shared: {
        title: string;
        summary: string | null;
        image: string | null;
        host: string;
    };
    platformLinks: PlatformLinksProps;
    /** How often the page was opened and its links followed, in all and in the last 30 days. */
    counts: {
        visits: number;
        visits_recent: number;
        clicks: number;
        clicks_recent: number;
        links: { name: string; clicks: number; clicks_recent: number }[];
        plays: number;
        plays_recent: number;
        downloads: number;
        /** By track id. */
        tracks: Record<number, { plays: number; downloads: number }>;
    };
    hasPrivacyPolicy: boolean;
    hasImprint: boolean;
};

function Editor({
    linkPage,
    release,
    tracks,
    audioInBucket,
    shared,
    platformLinks,
    counts,
    hasPrivacyPolicy,
    hasImprint,
}: Props) {
    const kind = linkPage.listening ? 'Listening link' : 'Link page';
    const [copied, copy] = useClipboard();
    const [newUrl, setNewUrl] = useState('');
    const form = useForm({
        name: linkPage.name ?? '',
        description: linkPage.description ?? '',
        color: linkPage.color,
        downloads: linkPage.downloads,
        listening_until: linkPage.listening_until ?? '',
        entries: linkPage.entries.map((entry) => ({
            ...entry,
            label: entry.label ?? '',
        })) as Entry[],
    });
    const errors = form.errors as Record<string, string>;
    const entries = form.data.entries;
    const platformName = (platform: string) =>
        platformLinks.platforms.find((option) => option.value === platform)
            ?.label ?? '';
    const missing = platformLinks.links.filter(
        (link) => !entries.some((entry) => entry.url === link.url),
    );

    const setEntry = (position: number, changes: Partial<Entry>) =>
        form.setData(
            'entries',
            entries.map((entry, current) =>
                current === position ? { ...entry, ...changes } : entry,
            ),
        );
    const move = (position: number, by: -1 | 1) => {
        const moved = [...entries];
        [moved[position], moved[position + by]] = [
            moved[position + by],
            moved[position],
        ];
        form.setData('entries', moved);
    };
    const add = (url: string, platform = '') => {
        if (url.trim() === '') {
            return;
        }

        form.setData('entries', [
            ...entries,
            { platform, url: url.trim(), label: '' },
        ]);
        setNewUrl('');
    };

    const submit = (event: React.FormEvent) => {
        event.preventDefault();
        form.put(LinkPageController.update.url(linkPage.id), {
            preserveScroll: true,
        });
    };

    setLayoutProps({
        breadcrumbs: [
            { title: 'Releases', href: releasesIndex() },
            {
                title: release.name,
                href: showRelease(release.id, { query: { tab: 'links' } }),
            },
            { title: linkPage.name ?? kind, href: '#' },
        ],
    });

    return (
        <Page
            title={linkPage.name ?? kind}
            description={
                linkPage.listening
                    ? `A page that plays ${release.name}, for the people you send its address to: press, DJs, a shop. Whoever has the address can hear it, without an account, so the address is long and found by nobody who was not given it. It counts how often it is opened and each track is played, and keeps nothing about who it was.`
                    : `A public page of ${release.name}: its cover and where it is heard and bought. Whoever has the address can open it, without an account. It counts how often it is opened and its links are followed, and keeps nothing about who it was.`
            }
            actions={
                <DeleteButton
                    label="Delete"
                    url={LinkPageController.destroy.url(linkPage.id)}
                    title={`Delete this ${kind.toLowerCase()}?`}
                    description="Its address stops working for everyone who has it, and no new page gets the same address."
                />
            }
        >
            {!hasImprint && (
                <Notice
                    title="This page links to no imprint"
                    action={
                        <Button variant="outline" size="sm" asChild>
                            <Link href={editLabelSettings()}>
                                Label settings
                            </Link>
                        </Button>
                    }
                >
                    <p>
                        The page is public, and your label has not written an
                        imprint. In many countries, Germany among them, a public
                        page of a business has to say who is behind it. An
                        example to start from is under Settings → Label →
                        Imprint; once you have saved yours, every link page
                        links to it at its foot.
                    </p>
                </Notice>
            )}
            {!hasPrivacyPolicy && (
                <Notice
                    title="This page links to no privacy policy"
                    action={
                        <Button variant="outline" size="sm" asChild>
                            <Link href={editLabelSettings()}>
                                Label settings
                            </Link>
                        </Button>
                    }
                >
                    <p>
                        The page is public, and your label has not written a
                        privacy policy. In many countries a public page needs
                        one. An example to start from is under Settings → Label
                        → Privacy policy; once you have saved yours, every link
                        page links to it at its foot.
                    </p>
                </Notice>
            )}
            <div className="grid gap-6 xl:grid-cols-[minmax(0,1fr)_26rem]">
                <form onSubmit={submit} className="grid content-start gap-6">
                    <Panel title="Address">
                        <div className="grid gap-2">
                            <div className="flex flex-wrap gap-2">
                                <Input
                                    readOnly
                                    value={linkPage.url}
                                    aria-label="Address of the page"
                                    className="min-w-0 flex-1 font-mono text-xs"
                                    onFocus={(event) =>
                                        event.currentTarget.select()
                                    }
                                />
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={() => void copy(linkPage.url)}
                                >
                                    {copied === linkPage.url ? (
                                        <Check />
                                    ) : (
                                        <Copy />
                                    )}
                                    {copied === linkPage.url
                                        ? 'Copied'
                                        : 'Copy'}
                                </Button>
                                <Button variant="outline" asChild>
                                    <a
                                        href={linkPage.url}
                                        target="_blank"
                                        rel="noreferrer"
                                    >
                                        <ExternalLink />
                                        Open
                                    </a>
                                </Button>
                            </div>
                            <p className="text-xs text-muted-foreground">
                                The name after the code is only there to be
                                read. Where space is short,{' '}
                                <span className="font-mono">
                                    {linkPage.short_url}
                                </span>{' '}
                                opens the same page.
                            </p>
                        </div>
                    </Panel>

                    <Panel title="Page">
                        <div className="grid gap-4">
                            <Field
                                label="What it is for"
                                htmlFor="name"
                                error={errors.name}
                                hint="Only you see this, to tell the pages of a release apart: Instagram, the newsletter, a poster."
                            >
                                <Input
                                    id="name"
                                    value={form.data.name}
                                    maxLength={80}
                                    onChange={(event) =>
                                        form.setData('name', event.target.value)
                                    }
                                />
                            </Field>
                            <Field
                                label="Text"
                                htmlFor="description"
                                error={errors.description}
                                hint="Shown under the title, and under the address where it is shared. Without one, a shared address names the first platforms."
                            >
                                <Textarea
                                    id="description"
                                    rows={3}
                                    maxLength={500}
                                    value={form.data.description}
                                    onChange={(event) =>
                                        form.setData(
                                            'description',
                                            event.target.value,
                                        )
                                    }
                                />
                            </Field>
                            <Field
                                label="Colour"
                                htmlFor="color"
                                error={errors.color}
                                hint="The colour of the page, taken from the cover when the page was made. What is written on it turns light or dark to suit."
                            >
                                <div className="flex items-center gap-3">
                                    <input
                                        id="color"
                                        type="color"
                                        value={form.data.color}
                                        onChange={(event) =>
                                            form.setData(
                                                'color',
                                                event.target.value,
                                            )
                                        }
                                        className="h-9 w-14 cursor-pointer rounded-md border border-input bg-transparent p-1"
                                    />
                                    <span className="font-mono text-xs text-muted-foreground">
                                        {form.data.color}
                                    </span>
                                </div>
                            </Field>
                        </div>
                    </Panel>

                    {linkPage.listening && (
                        <Panel
                            title="Listening"
                            description="The page plays a copy of each track made for listening, never a master, on its own player and without offering the file. A track is counted as played when someone starts it."
                        >
                            <div className="grid gap-4">
                                {audioInBucket && (
                                    <Notice title="The audio comes from your storage bucket">
                                        Everything else on the page is sent by
                                        this server; a track that is played is
                                        loaded from the bucket your files are
                                        kept in. Your privacy policy has to name
                                        that provider.
                                    </Notice>
                                )}
                                <ul
                                    data-listening-tracks
                                    className="divide-y rounded-lg border text-sm"
                                >
                                    {tracks.map((track) => (
                                        <li
                                            key={track.id}
                                            className="flex items-center justify-between gap-3 px-3 py-1.5"
                                        >
                                            <span className="min-w-0 truncate">
                                                {track.title}
                                            </span>
                                            <span className="shrink-0 text-muted-foreground tabular-nums">
                                                {track.playable
                                                    ? `${plural(counts.tracks[track.id]?.plays ?? 0, 'play')}${
                                                          form.data.downloads ||
                                                          counts.tracks[
                                                              track.id
                                                          ]?.downloads
                                                              ? ` · ${plural(counts.tracks[track.id]?.downloads ?? 0, 'download')}`
                                                              : ''
                                                      }`
                                                    : 'No MP3 copy yet: not on the page'}
                                            </span>
                                        </li>
                                    ))}
                                    {tracks.length === 0 && (
                                        <li className="px-3 py-1.5 text-muted-foreground">
                                            The release has no tracks yet.
                                        </li>
                                    )}
                                </ul>
                                <label className="flex items-center gap-2 text-sm">
                                    <input
                                        type="checkbox"
                                        className="size-4 rounded border-input accent-primary"
                                        checked={form.data.downloads}
                                        onChange={(event) =>
                                            form.setData(
                                                'downloads',
                                                event.target.checked,
                                            )
                                        }
                                    />
                                    The tracks can be downloaded as MP3
                                </label>
                                <Field
                                    label="Plays until"
                                    htmlFor="listening_until"
                                    error={errors.listening_until}
                                    hint="The last day the tracks are played and downloaded. After it the page stays, with its cover and links and without the tracks. Empty: until you delete the page."
                                >
                                    <Input
                                        id="listening_until"
                                        type="date"
                                        className="w-44"
                                        value={form.data.listening_until}
                                        onChange={(event) =>
                                            form.setData(
                                                'listening_until',
                                                event.target.value,
                                            )
                                        }
                                    />
                                </Field>
                            </div>
                        </Panel>
                    )}
                    <Panel
                        title="Links"
                        description="From top to bottom as the page shows them. A name replaces the name of the platform, for example “Vinyl” for a shop."
                        flush
                    >
                        {entries.length === 0 ? (
                            <p className="p-4 text-sm text-muted-foreground">
                                No links on this page yet.
                            </p>
                        ) : (
                            <ol data-link-page-entries className="divide-y">
                                {entries.map((entry, position) => (
                                    <li
                                        // The position is the identity of a row: two rows may hold the same address while being typed.
                                        key={position}
                                        className="flex flex-wrap items-start gap-2 px-4 py-3"
                                    >
                                        <div className="order-1 flex shrink-0 items-center 2xl:order-none">
                                            <Button
                                                type="button"
                                                variant="ghost"
                                                size="icon"
                                                disabled={position === 0}
                                                aria-label={`Move link ${position + 1} up`}
                                                onClick={() =>
                                                    move(position, -1)
                                                }
                                            >
                                                <ArrowUp className="text-muted-foreground" />
                                            </Button>
                                            <Button
                                                type="button"
                                                variant="ghost"
                                                size="icon"
                                                disabled={
                                                    position ===
                                                    entries.length - 1
                                                }
                                                aria-label={`Move link ${position + 1} down`}
                                                onClick={() =>
                                                    move(position, 1)
                                                }
                                            >
                                                <ArrowDown className="text-muted-foreground" />
                                            </Button>
                                        </div>
                                        <div className="order-1 flex min-w-0 flex-1 items-center gap-2 sm:w-44 sm:flex-none 2xl:order-none">
                                            {entry.platform === '' ? (
                                                <Link2 className="size-4 shrink-0 text-muted-foreground" />
                                            ) : (
                                                <PlatformIcon
                                                    platform={entry.platform}
                                                    name={platformName(
                                                        entry.platform,
                                                    )}
                                                />
                                            )}
                                            <SelectInput
                                                aria-label={`Platform of link ${position + 1}`}
                                                value={entry.platform}
                                                onChange={(event) =>
                                                    setEntry(position, {
                                                        platform:
                                                            event.target.value,
                                                    })
                                                }
                                            >
                                                <option value="">
                                                    Automatic
                                                </option>
                                                {platformLinks.platforms.map(
                                                    (platform) => (
                                                        <option
                                                            key={platform.value}
                                                            value={
                                                                platform.value
                                                            }
                                                        >
                                                            {platform.label}
                                                        </option>
                                                    ),
                                                )}
                                            </SelectInput>
                                        </div>
                                        <div className="order-3 grid w-full gap-1 sm:pl-20 2xl:order-none 2xl:w-auto 2xl:min-w-0 2xl:flex-1 2xl:pl-0">
                                            <Input
                                                type="url"
                                                required
                                                aria-label={`Address of link ${position + 1}`}
                                                value={entry.url}
                                                // A changed address may belong to another platform: it is found again when the page is saved.
                                                onChange={(event) =>
                                                    setEntry(position, {
                                                        url: event.target.value,
                                                        platform: '',
                                                    })
                                                }
                                            />
                                            <InputError
                                                message={
                                                    errors[
                                                        `entries.${position}.url`
                                                    ]
                                                }
                                            />
                                        </div>
                                        <div className="order-4 grid w-full gap-1 sm:order-1 sm:w-auto sm:min-w-0 sm:flex-1 2xl:order-none 2xl:w-40 2xl:flex-none">
                                            <Input
                                                aria-label={`Name of link ${position + 1}`}
                                                placeholder={
                                                    platformName(
                                                        entry.platform,
                                                    ) || 'Name'
                                                }
                                                maxLength={60}
                                                value={entry.label}
                                                onChange={(event) =>
                                                    setEntry(position, {
                                                        label: event.target
                                                            .value,
                                                    })
                                                }
                                            />
                                            <InputError
                                                message={
                                                    errors[
                                                        `entries.${position}.label`
                                                    ]
                                                }
                                            />
                                        </div>
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            size="icon"
                                            className="order-2 shrink-0 2xl:order-none"
                                            aria-label={`Remove link ${position + 1}`}
                                            onClick={() =>
                                                form.setData(
                                                    'entries',
                                                    entries.filter(
                                                        (_, current) =>
                                                            current !==
                                                            position,
                                                    ),
                                                )
                                            }
                                        >
                                            <X className="text-muted-foreground" />
                                        </Button>
                                    </li>
                                ))}
                            </ol>
                        )}
                        <div className="grid gap-2 border-t px-4 py-3">
                            <div className="flex flex-wrap gap-2">
                                <Input
                                    type="url"
                                    aria-label="Address of a new link"
                                    placeholder="https://example.bandcamp.com/album/example-release"
                                    className="min-w-0 flex-1"
                                    value={newUrl}
                                    onChange={(event) =>
                                        setNewUrl(event.target.value)
                                    }
                                    // Enter adds the link instead of saving the page with the address still in this field.
                                    onKeyDown={(event) => {
                                        if (event.key === 'Enter') {
                                            event.preventDefault();
                                            add(newUrl);
                                        }
                                    }}
                                />
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={() => add(newUrl)}
                                >
                                    <Plus />
                                    Add link
                                </Button>
                            </div>
                            <InputError message={errors.entries} />
                            {missing.length > 0 && (
                                <div className="flex flex-wrap items-center gap-2 text-sm">
                                    <span className="text-muted-foreground">
                                        On the release, not on this page:
                                    </span>
                                    {missing.map((link) => (
                                        <Button
                                            key={link.id}
                                            type="button"
                                            variant="outline"
                                            size="sm"
                                            title={link.url}
                                            onClick={() =>
                                                add(link.url, link.platform)
                                            }
                                        >
                                            <PlatformIcon
                                                platform={link.platform}
                                                name={link.platform_name}
                                            />
                                            {link.platform_name}
                                        </Button>
                                    ))}
                                </div>
                            )}
                        </div>
                    </Panel>

                    <div className="flex flex-wrap items-center gap-3">
                        <Button disabled={form.processing}>Save page</Button>
                        {form.isDirty && (
                            <p className="text-sm text-muted-foreground">
                                Not saved yet. The page and the previews show
                                what was saved last.
                            </p>
                        )}
                    </div>
                </form>

                <div className="grid content-start gap-6">
                    <Panel
                        title="On a phone"
                        description="The saved page as a visitor sees it."
                    >
                        <iframe
                            title="The page on a phone"
                            // As a preview it is not counted as a visit, and its links count nothing.
                            src={`${linkPage.url}?preview=1&v=${linkPage.version}`}
                            className="mx-auto block h-[42rem] w-[375px] max-w-full rounded-[1.75rem] border-4 border-foreground/80"
                        />
                    </Panel>
                    <Panel
                        title="Shared in a message or post"
                        description="Apps that show a preview of an address take the cover, the title and one line from the saved page. Each draws them its own way; an app that has shown the address before may keep its old preview for some days."
                    >
                        <div
                            data-shared-preview
                            className="flex overflow-hidden rounded-xl border"
                        >
                            {shared.image ? (
                                <img
                                    src={shared.image}
                                    alt=""
                                    className="size-24 shrink-0 object-cover"
                                />
                            ) : (
                                <div className="size-24 shrink-0 bg-muted" />
                            )}
                            <div className="grid min-w-0 content-center gap-0.5 px-3 py-2 text-sm">
                                <p className="truncate font-medium">
                                    {shared.title}
                                </p>
                                {shared.summary && (
                                    <p className="line-clamp-2 text-muted-foreground">
                                        {shared.summary}
                                    </p>
                                )}
                                <p className="truncate text-xs text-muted-foreground">
                                    {shared.host}
                                </p>
                            </div>
                        </div>
                    </Panel>
                    <Panel
                        title="Visits"
                        description="How often the page was opened and its links were followed, as one number per day: nothing about who it was. Programs, previews of the address and the preview above are left out. The numbers can be a minute behind."
                    >
                        <div className="grid gap-3">
                            <div className="grid grid-cols-2 gap-3">
                                <Stat
                                    label="Opened"
                                    value={count(counts.visits)}
                                    hint={`${count(counts.visits_recent)} in the last 30 days`}
                                />
                                <Stat
                                    label="Links followed"
                                    value={count(counts.clicks)}
                                    hint={`${count(counts.clicks_recent)} in the last 30 days`}
                                />
                                {linkPage.listening && (
                                    <>
                                        <Stat
                                            label="Tracks played"
                                            value={count(counts.plays)}
                                            hint={`${count(counts.plays_recent)} in the last 30 days`}
                                        />
                                        <Stat
                                            label="Tracks downloaded"
                                            value={count(counts.downloads)}
                                        />
                                    </>
                                )}
                            </div>
                            {counts.links.length > 0 && (
                                <ul
                                    data-link-page-counts
                                    className="divide-y rounded-lg border text-sm"
                                >
                                    {counts.links.map((link) => (
                                        <li
                                            key={link.name}
                                            className="flex items-center justify-between gap-3 px-3 py-1.5"
                                        >
                                            <span className="min-w-0 truncate">
                                                {link.name}
                                            </span>
                                            <span className="shrink-0 text-muted-foreground tabular-nums">
                                                {count(link.clicks)}
                                            </span>
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </div>
                    </Panel>
                </div>
            </div>
        </Page>
    );
}

/**
 * Arrange one link page of a release. The form starts over whenever the
 * saved page changed, so it shows the platforms found on saving.
 */
export default function LinkPageEditor(props: Props) {
    return <Editor key={props.linkPage.version} {...props} />;
}
