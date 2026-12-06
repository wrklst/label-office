import type { ReactNode } from 'react';
import { AI_LEVELS } from '@/components/ai-field';
import { Badge } from '@/components/ui/badge';
import { dateTime } from '@/lib/format';

export type SheetWriter = {
    name: string;
    role: string;
    share: string;
    ipi: string | null;
    society: string | null;
    publisher: string | null;
};

export type SheetSample = {
    what: string;
    link: string | null;
    cleared: boolean;
};

/** What a metadata sheet says about one track. */
export type SheetTrack = {
    track_id: number;
    title: string;
    writers: SheetWriter[];
    samples: SheetSample[];
    cover: boolean;
    cover_title: string | null;
    cover_writers: string | null;
    ai_recording: string;
    ai_composition: string;
    ai_lyrics: string;
    explicit: string | null;
    language: string | null;
    lyrics: string | null;
};

export type Sheet = {
    agreement: string;
    confirmed_by: string;
    confirmed_at: string;
    tracks: SheetTrack[];
};

/** What a writer wrote of a track. */
export const WRITER_ROLES: Record<string, string> = {
    music: 'Music',
    words: 'Words',
    both: 'Music and words',
};

export type Deliverable = {
    id: number;
    title: string;
    /** "file", or "metadata" for the sheet the payee fills in. */
    kind: string;
    status: string;
    file: string | null;
    file_id: number | null;
    sheet: Sheet | null;
    sheet_hash: string | null;
    returned_note: string | null;
    delivered_at: string | null;
    accepted_at: string | null;
};

const STATUS: Record<string, string> = {
    open: 'Not delivered',
    delivered: 'Delivered',
    returned: 'Handed back',
    accepted: 'Accepted',
};

/** A sheet is filled in and confirmed, not delivered. */
const SHEET_STATUS: Record<string, string> = {
    ...STATUS,
    open: 'Not filled in',
    delivered: 'Confirmed',
};

const aiLevel = (level: string) =>
    AI_LEVELS[level as keyof typeof AI_LEVELS] ?? level;

/**
 * A metadata sheet as the payee confirmed it, to read: closed until it
 * is opened, with the hash of the text that is kept.
 */
function SheetView({ sheet, hash }: { sheet: Sheet; hash: string | null }) {
    return (
        <details>
            <summary className="cursor-pointer text-muted-foreground">
                Confirmed by {sheet.confirmed_by} on{' '}
                {dateTime(sheet.confirmed_at)}
            </summary>
            <div className="mt-3 grid gap-5">
                {sheet.tracks.map((track) => (
                    <div key={track.track_id} className="grid gap-1.5">
                        <p className="font-medium">{track.title}</p>
                        <div className="overflow-x-auto">
                            <table className="w-full text-left">
                                <thead className="text-xs text-muted-foreground">
                                    <tr>
                                        <th className="py-1 pr-3 font-normal">
                                            Writer
                                        </th>
                                        <th className="py-1 pr-3 font-normal">
                                            Wrote
                                        </th>
                                        <th className="py-1 pr-3 text-right font-normal">
                                            Share
                                        </th>
                                        <th className="py-1 pr-3 font-normal">
                                            IPI
                                        </th>
                                        <th className="py-1 pr-3 font-normal">
                                            Society
                                        </th>
                                        <th className="py-1 font-normal">
                                            Publisher
                                        </th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {track.writers.map((writer, position) => (
                                        <tr key={position} className="border-t">
                                            <td className="py-1 pr-3">
                                                {writer.name}
                                            </td>
                                            <td className="py-1 pr-3">
                                                {WRITER_ROLES[writer.role] ??
                                                    writer.role}
                                            </td>
                                            <td className="py-1 pr-3 text-right tabular-nums">
                                                {writer.share} %
                                            </td>
                                            <td className="py-1 pr-3">
                                                {writer.ipi}
                                            </td>
                                            <td className="py-1 pr-3">
                                                {writer.society}
                                            </td>
                                            <td className="py-1">
                                                {writer.publisher}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                        {track.cover && (
                            <p>
                                Cover of “{track.cover_title}”, written by{' '}
                                {track.cover_writers}
                            </p>
                        )}
                        {track.samples.length === 0 ? (
                            <p className="text-muted-foreground">No samples</p>
                        ) : (
                            <ul className="list-disc pl-5">
                                {track.samples.map((sample, position) => (
                                    <li key={position}>
                                        Sample: {sample.what}
                                        {sample.link && (
                                            <>
                                                {' · '}
                                                <a
                                                    className="underline"
                                                    href={sample.link}
                                                    target="_blank"
                                                    rel="noreferrer"
                                                >
                                                    link
                                                </a>
                                            </>
                                        )}
                                        {' · '}
                                        {sample.cleared
                                            ? 'cleared'
                                            : 'not cleared'}
                                    </li>
                                ))}
                            </ul>
                        )}
                        <p className="text-muted-foreground">
                            AI in the recording: {aiLevel(track.ai_recording)} ·
                            in the composition: {aiLevel(track.ai_composition)}{' '}
                            · in the lyrics: {aiLevel(track.ai_lyrics)}
                            {track.explicit &&
                                ` · ${track.explicit === 'explicit' ? 'Explicit' : 'Clean version'}`}
                            {track.language && ` · language ${track.language}`}
                        </p>
                        {track.lyrics && (
                            <details>
                                <summary className="cursor-pointer text-muted-foreground">
                                    Lyrics
                                </summary>
                                <p className="mt-1 whitespace-pre-wrap">
                                    {track.lyrics}
                                </p>
                            </details>
                        )}
                    </div>
                ))}
                {hash && (
                    <p className="font-mono text-xs break-all text-muted-foreground">
                        SHA-256 of the sheet: {hash}
                    </p>
                )}
            </div>
        </details>
    );
}

/**
 * What an agreement asks to be delivered, each with where it stands.
 * What can be done with an item differs for the label and the payee.
 */
export function DeliverableList({
    deliverables,
    file,
    children,
}: {
    deliverables: Deliverable[];
    /** How the handed-in file is shown: a link for the label, its name for the payee. */
    file?: (deliverable: Deliverable) => ReactNode;
    children: (deliverable: Deliverable) => ReactNode;
}) {
    if (deliverables.length === 0) {
        return null;
    }

    return (
        <ul className="divide-y rounded-lg border text-sm">
            {deliverables.map((deliverable) => (
                <li key={deliverable.id} className="grid gap-2 px-3 py-3">
                    <div className="flex flex-wrap items-start justify-between gap-2">
                        <span className="font-medium">{deliverable.title}</span>
                        <Badge
                            variant={
                                deliverable.status === 'accepted'
                                    ? 'default'
                                    : 'secondary'
                            }
                        >
                            {(deliverable.kind === 'metadata'
                                ? SHEET_STATUS
                                : STATUS)[deliverable.status] ??
                                deliverable.status}
                        </Badge>
                    </div>
                    {deliverable.sheet && (
                        <SheetView
                            sheet={deliverable.sheet}
                            hash={deliverable.sheet_hash}
                        />
                    )}
                    {deliverable.file && (
                        <p className="text-muted-foreground">
                            {file ? file(deliverable) : deliverable.file}
                            {deliverable.delivered_at &&
                                ` · delivered ${dateTime(deliverable.delivered_at)}`}
                        </p>
                    )}
                    {deliverable.returned_note && (
                        <p className="text-amber-700 dark:text-amber-500">
                            Handed back: {deliverable.returned_note}
                        </p>
                    )}
                    {children(deliverable)}
                </li>
            ))}
        </ul>
    );
}
