import { Form, Link } from '@inertiajs/react';
import ReleaseIntakeController from '@/actions/App/Http/Controllers/ReleaseIntakeController';
import { AI_LEVELS } from '@/components/ai-field';
import { DeliverableList } from '@/components/agreement-deliverables';
import type { Deliverable } from '@/components/agreement-deliverables';
import { CheckField, Field } from '@/components/field';
import { FormDialog } from '@/components/form-dialog';
import { Panel } from '@/components/page';
import { RecordSelect } from '@/components/record-select';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Textarea } from '@/components/ui/textarea';
import { date } from '@/lib/format';
import {
    create as createAgreement,
    show as showAgreement,
} from '@/routes/agreements';
import { show as showFile } from '@/routes/release-files';

/** One row of a tracklist: a track the release has, or a new one when it names none. */
export type TracklistRow = {
    track_id: number | null;
    name: string;
    version: string | null;
    isrc: string | null;
    featuring: string | null;
};

export type ArtistCredit = { name: string; role: string };

/** What a payee says about a release, named as the release form names it. */
export type ReleaseFields = {
    genre: string | null;
    subgenre: string | null;
    language: string | null;
    p_line: string | null;
    c_line: string | null;
    explicit: string | null;
    ai_artwork: string | null;
    artists: ArtistCredit[];
};

/** An item of an intake: a deliverable with the step it is, and what was sent for a form. */
export type IntakeItem = Deliverable & {
    step: string;
    track_id: number | null;
    data: (Partial<ReleaseFields> & { tracks?: TracklistRow[] }) | null;
};

export const FIELD_LABELS: Record<keyof ReleaseFields, string> = {
    genre: 'Genre',
    subgenre: 'Subgenre',
    language: 'Language',
    p_line: '℗ line',
    c_line: '© line',
    explicit: 'Explicit',
    ai_artwork: 'AI in the artwork',
    artists: 'Further artists',
};

const FORMS = ['tracklist', 'release_fields', 'track_sheet'];

const fieldText = (
    key: keyof ReleaseFields,
    fields: Partial<ReleaseFields>,
) => {
    const value = fields[key];

    if (key === 'artists') {
        return (
            ((value as ArtistCredit[] | undefined) ?? [])
                .map((credit) => `${credit.name} (${credit.role})`)
                .join(', ') || '—'
        );
    }

    if (key === 'explicit') {
        return value === 'explicit'
            ? 'Explicit'
            : value === 'clean'
              ? 'Clean version'
              : 'Not explicit';
    }

    if (key === 'ai_artwork') {
        const level = value as string | null | undefined;

        return level
            ? (AI_LEVELS[level as keyof typeof AI_LEVELS] ?? level)
            : 'Not declared';
    }

    return (value as string | null | undefined) || '—';
};

/**
 * What the payee sent for the release beside what it has now; a field
 * that changes is marked.
 */
export function FieldChanges({
    sent,
    now,
}: {
    sent: Partial<ReleaseFields>;
    now: Partial<ReleaseFields>;
}) {
    return (
        <table className="w-full text-left text-sm">
            <thead className="text-xs text-muted-foreground">
                <tr>
                    <th className="py-1 pr-3 font-normal">Field</th>
                    <th className="py-1 pr-3 font-normal">The release now</th>
                    <th className="py-1 font-normal">Sent</th>
                </tr>
            </thead>
            <tbody>
                {(Object.keys(FIELD_LABELS) as (keyof ReleaseFields)[]).map(
                    (key) => {
                        const before = fieldText(key, now);
                        const after = fieldText(key, sent);

                        return (
                            <tr key={key} className="border-t">
                                <td className="py-1 pr-3 text-muted-foreground">
                                    {FIELD_LABELS[key]}
                                </td>
                                <td className="py-1 pr-3">{before}</td>
                                <td
                                    className={
                                        before === after
                                            ? 'py-1'
                                            : 'py-1 font-medium text-amber-700 dark:text-amber-500'
                                    }
                                >
                                    {after}
                                </td>
                            </tr>
                        );
                    },
                )}
            </tbody>
        </table>
    );
}

const title = (row: { name: string; version: string | null }) =>
    row.version ? `${row.name} (${row.version})` : row.name;

/**
 * The tracklist the payee sent, each row said against the track it
 * names: new, unchanged, or what it was. A track the list leaves out
 * stays on the release.
 */
export function TracklistChanges({
    sent,
    now,
}: {
    sent: TracklistRow[];
    now: TracklistRow[];
}) {
    const before = new Map(now.map((row) => [row.track_id, row]));
    const listed = new Set(sent.map((row) => row.track_id));

    return (
        <table className="w-full text-left text-sm">
            <thead className="text-xs text-muted-foreground">
                <tr>
                    <th className="py-1 pr-3 font-normal">#</th>
                    <th className="py-1 pr-3 font-normal">Title</th>
                    <th className="py-1 pr-3 font-normal">ISRC</th>
                    <th className="py-1 pr-3 font-normal">Featuring</th>
                    <th className="py-1 font-normal">
                        Against the release now
                    </th>
                </tr>
            </thead>
            <tbody>
                {sent.map((row, position) => {
                    const was = row.track_id
                        ? before.get(row.track_id)
                        : undefined;
                    const changes = was
                        ? [
                              title(was) !== title(row) &&
                                  `was “${title(was)}”`,
                              row.isrc &&
                                  row.isrc !== was.isrc &&
                                  `ISRC was ${was.isrc ?? 'empty'}`,
                              (row.featuring ?? '') !== (was.featuring ?? '') &&
                                  `featuring was ${was.featuring || 'nobody'}`,
                              now.indexOf(was) !== position &&
                                  `was number ${now.indexOf(was) + 1}`,
                          ].filter(Boolean)
                        : [];

                    return (
                        <tr key={position} className="border-t">
                            <td className="py-1 pr-3 tabular-nums">
                                {position + 1}
                            </td>
                            <td className="py-1 pr-3">{title(row)}</td>
                            <td className="py-1 pr-3 font-mono text-xs">
                                {row.isrc ??
                                    (was?.isrc ? `${was.isrc} (kept)` : '')}
                            </td>
                            <td className="py-1 pr-3">{row.featuring}</td>
                            <td
                                className={
                                    !was || changes.length > 0
                                        ? 'py-1 font-medium text-amber-700 dark:text-amber-500'
                                        : 'py-1 text-muted-foreground'
                                }
                            >
                                {!was
                                    ? 'New track'
                                    : changes.length > 0
                                      ? changes.join('; ')
                                      : 'Unchanged'}
                            </td>
                        </tr>
                    );
                })}
                {now
                    .filter((row) => !listed.has(row.track_id))
                    .map((row) => (
                        <tr key={`kept-${row.track_id}`} className="border-t">
                            <td className="py-1 pr-3" />
                            <td className="py-1 pr-3 text-muted-foreground">
                                {title(row)}
                            </td>
                            <td className="py-1 pr-3 font-mono text-xs">
                                {row.isrc}
                            </td>
                            <td className="py-1 pr-3">{row.featuring}</td>
                            <td className="py-1 text-muted-foreground">
                                Not on the list: stays on the release. Take it
                                off under Edit if it should go.
                            </td>
                        </tr>
                    ))}
            </tbody>
        </table>
    );
}

export type Intakes = {
    list: {
        id: number;
        status: string;
        note: string | null;
        payee_id: number;
        payee: string;
        agreement_id: number | null;
        opened_at: string | null;
        completed_at: string | null;
        unlinked: boolean;
        items: IntakeItem[];
    }[];
    now: { tracks: TracklistRow[]; fields: ReleaseFields } | null;
    kinds: { value: string; label: string }[];
};

const STATUS: Record<string, string> = {
    open: 'Waiting for the payee',
    complete: 'Everything accepted',
};

/**
 * The Intake tab of a release: ask a payee for what the release needs,
 * and accept or hand back each thing they send.
 */
export function ReleaseIntakeTab({
    releaseId,
    intakes,
}: {
    releaseId: number;
    intakes: Intakes;
}) {
    return (
        <div className="grid gap-6">
            {intakes.list.map((intake) => (
                <Panel
                    key={intake.id}
                    title={`From ${intake.payee}`}
                    description={`Opened ${date(intake.opened_at)}. Each part reaches the release only when you accept it. A form is accepted once the payee has sent it; a file that came another way is marked as received.`}
                    actions={
                        <div className="flex flex-wrap items-center gap-2">
                            <Badge
                                variant={
                                    intake.status === 'complete'
                                        ? 'default'
                                        : 'secondary'
                                }
                            >
                                {STATUS[intake.status] ?? intake.status}
                            </Badge>
                            {intake.status === 'complete' &&
                                (intake.agreement_id ? (
                                    <Button size="sm" variant="outline" asChild>
                                        <Link
                                            href={showAgreement(
                                                intake.agreement_id,
                                            )}
                                        >
                                            Open the agreement
                                        </Link>
                                    </Button>
                                ) : (
                                    <Button size="sm" asChild>
                                        <Link
                                            href={createAgreement({
                                                query: { intake: intake.id },
                                            })}
                                        >
                                            Draft the agreement
                                        </Link>
                                    </Button>
                                ))}
                            <Form
                                {...ReleaseIntakeController.close.form(
                                    intake.id,
                                )}
                                options={{ preserveScroll: true }}
                                onBefore={() =>
                                    window.confirm(
                                        `Close the intake from ${intake.payee}? They no longer see it; what was accepted stays.`,
                                    )
                                }
                            >
                                {({ processing }) => (
                                    <Button
                                        size="sm"
                                        variant="ghost"
                                        disabled={processing}
                                    >
                                        Close
                                    </Button>
                                )}
                            </Form>
                        </div>
                    }
                >
                    <div className="grid gap-3">
                        {intake.unlinked && (
                            <p className="text-sm text-red-600">
                                No account is linked to {intake.payee}. Link a
                                member to them under Settings → Team: until then
                                nobody can deliver.
                            </p>
                        )}
                        {intake.note && (
                            <p className="text-sm whitespace-pre-wrap text-muted-foreground">
                                Your note: {intake.note}
                            </p>
                        )}
                        <DeliverableList
                            deliverables={intake.items}
                            file={(item) => (
                                <a
                                    className="underline"
                                    href={`${showFile.url(item.file_id ?? 0)}?download=1`}
                                >
                                    {item.file}
                                </a>
                            )}
                        >
                            {(deliverable) => {
                                const item = deliverable as IntakeItem;
                                const form = FORMS.includes(item.step);

                                return (
                                    <>
                                        {item.status === 'delivered' &&
                                            intakes.now &&
                                            item.data &&
                                            (item.step === 'tracklist' ? (
                                                <div className="overflow-x-auto">
                                                    <TracklistChanges
                                                        sent={
                                                            item.data.tracks ??
                                                            []
                                                        }
                                                        now={intakes.now.tracks}
                                                    />
                                                </div>
                                            ) : (
                                                <div className="overflow-x-auto">
                                                    <FieldChanges
                                                        sent={item.data}
                                                        now={intakes.now.fields}
                                                    />
                                                </div>
                                            ))}
                                        <div className="flex gap-2">
                                            {item.status !== 'accepted' &&
                                                (!form ||
                                                    item.status ===
                                                        'delivered') && (
                                                    <Form
                                                        {...ReleaseIntakeController.accept.form(
                                                            [
                                                                intake.id,
                                                                item.id,
                                                            ],
                                                        )}
                                                        options={{
                                                            preserveScroll: true,
                                                        }}
                                                    >
                                                        {({ processing }) => (
                                                            <Button
                                                                size="sm"
                                                                disabled={
                                                                    processing
                                                                }
                                                            >
                                                                {item.status ===
                                                                'delivered'
                                                                    ? 'Accept'
                                                                    : 'Mark as received'}
                                                            </Button>
                                                        )}
                                                    </Form>
                                                )}
                                            {(item.status === 'delivered' ||
                                                item.status === 'accepted') && (
                                                <FormDialog
                                                    title={`Hand back: ${item.title}`}
                                                    description="The payee is emailed your note and can deliver again."
                                                    form={ReleaseIntakeController.return.form(
                                                        [intake.id, item.id],
                                                    )}
                                                    submitLabel="Hand back"
                                                    trigger={
                                                        <Button
                                                            variant="outline"
                                                            size="sm"
                                                        >
                                                            Hand back
                                                        </Button>
                                                    }
                                                >
                                                    {(errors) => (
                                                        <Field
                                                            label="What is wrong with it"
                                                            htmlFor={`note-${item.id}`}
                                                            error={
                                                                errors.returned_note
                                                            }
                                                            required
                                                        >
                                                            <Textarea
                                                                id={`note-${item.id}`}
                                                                name="returned_note"
                                                                rows={4}
                                                                required
                                                            />
                                                        </Field>
                                                    )}
                                                </FormDialog>
                                            )}
                                        </div>
                                    </>
                                );
                            }}
                        </DeliverableList>
                    </div>
                </Panel>
            ))}

            <Panel
                title="Ask a payee for what the release needs"
                description="The payee signs in to their account and hands in each part under My releases: the tracklist, the details, a metadata sheet and the master of each track, the cover. You accept each part or hand it back with a note; nothing reaches the release before you accept it. Once everything is accepted, you draft the agreement from the release."
            >
                <Form
                    {...ReleaseIntakeController.store.form(releaseId)}
                    options={{ preserveScroll: true }}
                    resetOnSuccess
                    className="grid gap-4"
                >
                    {({ errors, processing }) => (
                        <>
                            <Field
                                label="Payee"
                                htmlFor="intake_payee_id"
                                error={errors.payee_id}
                                required
                                hint="Everyone whose account is linked to the payee sees it, such as their manager."
                            >
                                <RecordSelect
                                    id="intake_payee_id"
                                    records="payees"
                                    name="payee_id"
                                    placeholder="Choose payee…"
                                    required
                                />
                            </Field>
                            <fieldset className="grid gap-2">
                                <legend className="mb-1 text-sm font-medium">
                                    Ask for
                                </legend>
                                {intakes.kinds.map((kind) => (
                                    <CheckField
                                        key={kind.value}
                                        name="asked[]"
                                        value={kind.value}
                                        label={
                                            kind.value === 'track_sheet'
                                                ? 'A metadata sheet for each track'
                                                : kind.value === 'master'
                                                  ? 'The master of each track'
                                                  : kind.value ===
                                                      'payee_details'
                                                    ? 'Their details and where they are paid'
                                                    : kind.label
                                        }
                                        defaultChecked
                                    />
                                ))}
                                {errors.asked && (
                                    <p className="text-sm text-red-600">
                                        {errors.asked}
                                    </p>
                                )}
                            </fieldset>
                            <Field
                                label="Note to the payee"
                                htmlFor="intake_note"
                                error={errors.note}
                                hint="Sent with the email and shown above what they hand in."
                            >
                                <Textarea
                                    id="intake_note"
                                    name="note"
                                    rows={3}
                                />
                            </Field>
                            <div>
                                <Button disabled={processing}>
                                    Open the intake
                                </Button>
                            </div>
                        </>
                    )}
                </Form>
            </Panel>
        </div>
    );
}

/** Says why a file cannot be handed in yet, or nothing. */
export function waitingForTracklist(items: IntakeItem[]) {
    const tracklist = items.find((item) => item.step === 'tracklist');

    return tracklist !== undefined && tracklist.status !== 'accepted';
}
