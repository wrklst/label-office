import { Link, useForm } from '@inertiajs/react';
import { Plus, X } from 'lucide-react';
import MyAgreementController from '@/actions/App/Http/Controllers/MyAgreementController';
import { WRITER_ROLES } from '@/components/agreement-deliverables';
import type {
    SheetSample,
    SheetTrack,
    SheetWriter,
} from '@/components/agreement-deliverables';
import { AiField } from '@/components/ai-field';
import { CheckField, Field, SelectInput } from '@/components/field';
import InputError from '@/components/input-error';
import { Notice, Page, Panel } from '@/components/page';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { index, show } from '@/routes/my-agreements';

const NEW_WRITER: SheetWriter = {
    name: '',
    role: 'music',
    share: '',
    ipi: '',
    society: '',
    publisher: '',
};

const NEW_SAMPLE: SheetSample = { what: '', link: '', cleared: false };

/** The columns of a writer, shared by the heads and the lines. */
const WRITER_COLUMNS =
    'gap-2 md:grid-cols-[minmax(0,2fr)_10rem_5.5rem_8.5rem_6.5rem_minmax(0,2fr)_2.25rem]';

export default function MetadataSheet({
    agreement,
    deliverable,
    tracks: opened,
}: {
    agreement: { id: number; name: string; label: string | null };
    deliverable: {
        id: number;
        title: string;
        status: string;
        returned_note: string | null;
    };
    tracks: SheetTrack[];
}) {
    const form = useForm({
        confirmed: false,
        // A track nobody is named on yet opens with one empty line to fill in.
        tracks: opened.map((track) => ({
            ...track,
            writers: track.writers.length > 0 ? track.writers : [NEW_WRITER],
        })),
    });
    const errors = form.errors as Record<string, string>;
    const tracks = form.data.tracks;
    const label = agreement.label ?? 'the label';

    // What was marked is checked again when the sheet is confirmed again: a mark does not stay on a line that was corrected.
    const setTrack = (position: number, changes: Partial<SheetTrack>) => {
        form.clearErrors();
        form.setData(
            'tracks',
            tracks.map((track, current) =>
                current === position ? { ...track, ...changes } : track,
            ),
        );
    };
    const setRow = <Row,>(
        rows: Row[],
        position: number,
        changes: Partial<Row>,
    ) =>
        rows.map((row, current) =>
            current === position ? { ...row, ...changes } : row,
        );
    const without = <Row,>(rows: Row[], position: number) =>
        rows.filter((_, current) => current !== position);
    const firstError = (prefix: string, fields: string[]) =>
        fields.map((field) => errors[`${prefix}.${field}`]).find(Boolean);

    return (
        <Page
            title={deliverable.title}
            description={`For “${agreement.name}” with ${label}. Say for every track who wrote it and with which share, what it samples, whether it is a cover and how AI was used. Societies, shops and distributors ask the label for exactly this.`}
            actions={
                <Button variant="outline" asChild>
                    <Link href={show(agreement.id)}>Back to the agreement</Link>
                </Button>
            }
        >
            {deliverable.returned_note && (
                <Notice title={`${label} handed the sheet back`}>
                    {deliverable.returned_note}
                </Notice>
            )}

            <form
                className="grid gap-6"
                onSubmit={(event) => {
                    event.preventDefault();
                    form.post(
                        MyAgreementController.confirmSheet.url([
                            agreement.id,
                            deliverable.id,
                        ]),
                        { preserveScroll: true },
                    );
                }}
            >
                {tracks.map((track, position) => {
                    const total = track.writers.reduce(
                        (sum, writer) => sum + (Number(writer.share) || 0),
                        0,
                    );
                    const at = `tracks.${position}`;

                    return (
                        <Panel key={track.track_id} title={track.title}>
                            <div className="grid gap-6">
                                <div className="grid gap-2">
                                    <div className="flex flex-wrap items-baseline justify-between gap-2">
                                        <h3 className="text-sm font-medium">
                                            Who wrote it
                                        </h3>
                                        <p
                                            className={
                                                Math.abs(total - 100) > 0.01
                                                    ? 'text-xs text-amber-700 dark:text-amber-500'
                                                    : 'text-xs text-muted-foreground'
                                            }
                                        >
                                            The shares add up to{' '}
                                            {Math.round(total * 100) / 100} % of
                                            100 %
                                        </p>
                                    </div>
                                    <p className="text-xs text-muted-foreground">
                                        Everyone who wrote the music or the
                                        words, by the name they are registered
                                        under, with their share of the whole
                                        song. The IPI number and the society,
                                        such as GEMA or PRS, are for writers who
                                        are members of one.
                                    </p>
                                    <div
                                        aria-hidden
                                        className={`hidden text-xs text-muted-foreground md:grid ${WRITER_COLUMNS}`}
                                    >
                                        <span>Name</span>
                                        <span>Wrote</span>
                                        <span>Share in %</span>
                                        <span>IPI number</span>
                                        <span>Society</span>
                                        <span>Publisher</span>
                                    </div>
                                    {track.writers.map((writer, row) => {
                                        const set = (
                                            changes: Partial<SheetWriter>,
                                        ) =>
                                            setTrack(position, {
                                                writers: setRow(
                                                    track.writers,
                                                    row,
                                                    changes,
                                                ),
                                            });

                                        return (
                                            <div
                                                key={row}
                                                className="grid gap-1"
                                            >
                                                <div
                                                    className={`grid ${WRITER_COLUMNS}`}
                                                >
                                                    <Input
                                                        aria-label="Writer"
                                                        placeholder="Name"
                                                        value={writer.name}
                                                        onChange={(event) =>
                                                            set({
                                                                name: event
                                                                    .target
                                                                    .value,
                                                            })
                                                        }
                                                    />
                                                    <SelectInput
                                                        aria-label="Wrote"
                                                        value={writer.role}
                                                        onChange={(event) =>
                                                            set({
                                                                role: event
                                                                    .target
                                                                    .value,
                                                            })
                                                        }
                                                    >
                                                        {Object.entries(
                                                            WRITER_ROLES,
                                                        ).map(
                                                            ([value, text]) => (
                                                                <option
                                                                    key={value}
                                                                    value={
                                                                        value
                                                                    }
                                                                >
                                                                    {text}
                                                                </option>
                                                            ),
                                                        )}
                                                    </SelectInput>
                                                    <Input
                                                        aria-label="Share in percent"
                                                        placeholder="%"
                                                        type="number"
                                                        min="0"
                                                        max="100"
                                                        step="any"
                                                        value={writer.share}
                                                        onChange={(event) =>
                                                            set({
                                                                share: event
                                                                    .target
                                                                    .value,
                                                            })
                                                        }
                                                    />
                                                    <Input
                                                        aria-label="IPI number"
                                                        placeholder="IPI"
                                                        value={writer.ipi ?? ''}
                                                        onChange={(event) =>
                                                            set({
                                                                ipi: event
                                                                    .target
                                                                    .value,
                                                            })
                                                        }
                                                    />
                                                    <Input
                                                        aria-label="Society"
                                                        placeholder="Society"
                                                        value={
                                                            writer.society ?? ''
                                                        }
                                                        onChange={(event) =>
                                                            set({
                                                                society:
                                                                    event.target
                                                                        .value,
                                                            })
                                                        }
                                                    />
                                                    <Input
                                                        aria-label="Publisher"
                                                        placeholder="Publisher, if any"
                                                        value={
                                                            writer.publisher ??
                                                            ''
                                                        }
                                                        onChange={(event) =>
                                                            set({
                                                                publisher:
                                                                    event.target
                                                                        .value,
                                                            })
                                                        }
                                                    />
                                                    <Button
                                                        type="button"
                                                        variant="ghost"
                                                        size="icon"
                                                        aria-label="Remove this writer"
                                                        disabled={
                                                            track.writers
                                                                .length === 1
                                                        }
                                                        onClick={() =>
                                                            setTrack(position, {
                                                                writers:
                                                                    without(
                                                                        track.writers,
                                                                        row,
                                                                    ),
                                                            })
                                                        }
                                                    >
                                                        <X />
                                                    </Button>
                                                </div>
                                                <InputError
                                                    message={firstError(
                                                        `${at}.writers.${row}`,
                                                        [
                                                            'name',
                                                            'role',
                                                            'share',
                                                            'ipi',
                                                            'society',
                                                            'publisher',
                                                        ],
                                                    )}
                                                />
                                            </div>
                                        );
                                    })}
                                    <InputError
                                        message={errors[`${at}.writers`]}
                                    />
                                    <div className="flex flex-wrap gap-2">
                                        <Button
                                            type="button"
                                            variant="outline"
                                            size="sm"
                                            onClick={() =>
                                                setTrack(position, {
                                                    writers: [
                                                        ...track.writers,
                                                        NEW_WRITER,
                                                    ],
                                                })
                                            }
                                        >
                                            <Plus />
                                            Add a writer
                                        </Button>
                                        {position > 0 && (
                                            <Button
                                                type="button"
                                                variant="outline"
                                                size="sm"
                                                onClick={() =>
                                                    setTrack(position, {
                                                        writers: tracks[
                                                            position - 1
                                                        ].writers.map(
                                                            (writer) => ({
                                                                ...writer,
                                                            }),
                                                        ),
                                                    })
                                                }
                                            >
                                                Same writers as the track above
                                            </Button>
                                        )}
                                    </div>
                                </div>

                                <div className="grid gap-2">
                                    <h3 className="text-sm font-medium">
                                        Samples
                                    </h3>
                                    <p className="text-xs text-muted-foreground">
                                        Anything taken from another recording,
                                        also a short one, and whether its use is
                                        cleared with whoever owns it. Add
                                        nothing when the track samples nothing.
                                    </p>
                                    {track.samples.map((sample, row) => {
                                        const set = (
                                            changes: Partial<SheetSample>,
                                        ) =>
                                            setTrack(position, {
                                                samples: setRow(
                                                    track.samples,
                                                    row,
                                                    changes,
                                                ),
                                            });

                                        return (
                                            <div
                                                key={row}
                                                className="grid gap-1"
                                            >
                                                <div className="grid items-center gap-2 md:grid-cols-[minmax(0,2fr)_minmax(0,2fr)_auto_2.25rem]">
                                                    <Input
                                                        aria-label="What is sampled"
                                                        placeholder="What is sampled, and from which recording"
                                                        value={sample.what}
                                                        onChange={(event) =>
                                                            set({
                                                                what: event
                                                                    .target
                                                                    .value,
                                                            })
                                                        }
                                                    />
                                                    <Input
                                                        aria-label="Link to the sampled recording"
                                                        placeholder="Link, if there is one"
                                                        type="url"
                                                        value={
                                                            sample.link ?? ''
                                                        }
                                                        onChange={(event) =>
                                                            set({
                                                                link: event
                                                                    .target
                                                                    .value,
                                                            })
                                                        }
                                                    />
                                                    <CheckField
                                                        label="Cleared"
                                                        checked={sample.cleared}
                                                        onChange={(event) =>
                                                            set({
                                                                cleared:
                                                                    event.target
                                                                        .checked,
                                                            })
                                                        }
                                                    />
                                                    <Button
                                                        type="button"
                                                        variant="ghost"
                                                        size="icon"
                                                        aria-label="Remove this sample"
                                                        onClick={() =>
                                                            setTrack(position, {
                                                                samples:
                                                                    without(
                                                                        track.samples,
                                                                        row,
                                                                    ),
                                                            })
                                                        }
                                                    >
                                                        <X />
                                                    </Button>
                                                </div>
                                                <InputError
                                                    message={firstError(
                                                        `${at}.samples.${row}`,
                                                        [
                                                            'what',
                                                            'link',
                                                            'cleared',
                                                        ],
                                                    )}
                                                />
                                            </div>
                                        );
                                    })}
                                    <div>
                                        <Button
                                            type="button"
                                            variant="outline"
                                            size="sm"
                                            onClick={() =>
                                                setTrack(position, {
                                                    samples: [
                                                        ...track.samples,
                                                        NEW_SAMPLE,
                                                    ],
                                                })
                                            }
                                        >
                                            <Plus />
                                            Add a sample
                                        </Button>
                                    </div>
                                </div>

                                <div className="grid gap-3">
                                    <CheckField
                                        label="This is a cover"
                                        hint="A new recording of a song that someone else wrote."
                                        checked={track.cover}
                                        onChange={(event) =>
                                            setTrack(position, {
                                                cover: event.target.checked,
                                            })
                                        }
                                    />
                                    {track.cover && (
                                        <div className="grid gap-4 md:grid-cols-2">
                                            <Field
                                                label="Title of the original"
                                                htmlFor={`cover_title_${position}`}
                                                error={
                                                    errors[`${at}.cover_title`]
                                                }
                                                required
                                            >
                                                <Input
                                                    id={`cover_title_${position}`}
                                                    value={
                                                        track.cover_title ?? ''
                                                    }
                                                    onChange={(event) =>
                                                        setTrack(position, {
                                                            cover_title:
                                                                event.target
                                                                    .value,
                                                        })
                                                    }
                                                />
                                            </Field>
                                            <Field
                                                label="Who wrote the original"
                                                htmlFor={`cover_writers_${position}`}
                                                error={
                                                    errors[
                                                        `${at}.cover_writers`
                                                    ]
                                                }
                                                required
                                            >
                                                <Input
                                                    id={`cover_writers_${position}`}
                                                    value={
                                                        track.cover_writers ??
                                                        ''
                                                    }
                                                    onChange={(event) =>
                                                        setTrack(position, {
                                                            cover_writers:
                                                                event.target
                                                                    .value,
                                                        })
                                                    }
                                                />
                                            </Field>
                                        </div>
                                    )}
                                </div>

                                <div className="grid gap-4 md:grid-cols-3">
                                    <AiField
                                        label="AI in the recording"
                                        name={`ai_recording_${position}`}
                                        error={errors[`${at}.ai_recording`]}
                                        value={track.ai_recording}
                                        onChange={(event) =>
                                            setTrack(position, {
                                                ai_recording:
                                                    event.target.value,
                                            })
                                        }
                                    />
                                    <AiField
                                        label="AI in the composition"
                                        name={`ai_composition_${position}`}
                                        error={errors[`${at}.ai_composition`]}
                                        value={track.ai_composition}
                                        onChange={(event) =>
                                            setTrack(position, {
                                                ai_composition:
                                                    event.target.value,
                                            })
                                        }
                                    />
                                    <AiField
                                        label="AI in the lyrics"
                                        name={`ai_lyrics_${position}`}
                                        error={errors[`${at}.ai_lyrics`]}
                                        value={track.ai_lyrics}
                                        onChange={(event) =>
                                            setTrack(position, {
                                                ai_lyrics: event.target.value,
                                            })
                                        }
                                    />
                                    <Field
                                        label="Explicit"
                                        htmlFor={`explicit_${position}`}
                                        error={errors[`${at}.explicit`]}
                                    >
                                        <SelectInput
                                            id={`explicit_${position}`}
                                            placeholder="Neither"
                                            value={track.explicit ?? ''}
                                            onChange={(event) =>
                                                setTrack(position, {
                                                    explicit:
                                                        event.target.value,
                                                })
                                            }
                                        >
                                            <option value="explicit">
                                                Explicit
                                            </option>
                                            <option value="clean">
                                                Clean version
                                            </option>
                                        </SelectInput>
                                    </Field>
                                    <Field
                                        label="Language"
                                        htmlFor={`language_${position}`}
                                        error={errors[`${at}.language`]}
                                        hint="e.g. en, de, zxx for instrumental"
                                    >
                                        <Input
                                            id={`language_${position}`}
                                            maxLength={8}
                                            value={track.language ?? ''}
                                            onChange={(event) =>
                                                setTrack(position, {
                                                    language:
                                                        event.target.value,
                                                })
                                            }
                                        />
                                    </Field>
                                </div>

                                <Field
                                    label="Lyrics"
                                    htmlFor={`lyrics_${position}`}
                                    error={errors[`${at}.lyrics`]}
                                    hint="Leave empty for an instrumental."
                                >
                                    <Textarea
                                        id={`lyrics_${position}`}
                                        rows={4}
                                        value={track.lyrics ?? ''}
                                        onChange={(event) =>
                                            setTrack(position, {
                                                lyrics: event.target.value,
                                            })
                                        }
                                    />
                                </Field>
                            </div>
                        </Panel>
                    );
                })}

                <Panel
                    title="Confirm"
                    description={`The sheet is kept exactly as you confirm it, with your name and the time. ${label} reads it and takes it over for the tracks, or hands it back with a note. Until it is accepted you can change it and confirm again.`}
                >
                    <div className="grid gap-4">
                        <div>
                            <CheckField
                                label="This sheet is complete and correct"
                                hint="Every writer is named, and every sample and cover."
                                checked={form.data.confirmed}
                                onChange={(event) => {
                                    form.clearErrors();
                                    form.setData(
                                        'confirmed',
                                        event.target.checked,
                                    );
                                }}
                            />
                            <InputError
                                message={errors.confirmed ?? errors.tracks}
                            />
                        </div>
                        {form.hasErrors && (
                            <p className="text-sm text-red-600">
                                Not confirmed yet: see what is marked above.
                            </p>
                        )}
                        <div>
                            <Button disabled={form.processing}>
                                Confirm the sheet
                            </Button>
                        </div>
                    </div>
                </Panel>
            </form>
        </Page>
    );
}

MetadataSheet.layout = {
    breadcrumbs: [{ title: 'My agreements', href: index() }],
};
