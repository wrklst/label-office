import { Link, useForm } from '@inertiajs/react';
import { ArrowDown, ArrowUp, Plus, X } from 'lucide-react';
import MyReleaseController from '@/actions/App/Http/Controllers/MyReleaseController';
import { DeliverableList } from '@/components/agreement-deliverables';
import { AiField } from '@/components/ai-field';
import { Field, SelectInput } from '@/components/field';
import { FileDrop } from '@/components/file-drop';
import InputError from '@/components/input-error';
import { Notice, Page, Panel } from '@/components/page';
import { waitingForTracklist } from '@/components/release-intake';
import type {
    IntakeItem,
    ReleaseFields,
    TracklistRow,
} from '@/components/release-intake';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { index as myDetails } from '@/routes/my-details';
import { index } from '@/routes/my-releases';

type Intake = {
    id: number;
    status: string;
    note: string | null;
    label: string | null;
    release: string;
    opened_at: string | null;
    items: IntakeItem[];
    tracklist: TracklistRow[];
    fields: ReleaseFields;
    can_deliver: boolean;
    max_megabytes: number;
    cover_pixels: number;
};

type RoleOption = { value: string; label: string };

/** Read-only once the label accepted it, or while the intake is not open. */
const locked = (intake: Intake, item: IntakeItem | undefined) =>
    !intake.can_deliver || item?.status === 'accepted';

export default function MyRelease({
    intake,
    roleOptions,
    genreOptions,
}: {
    intake: Intake;
    roleOptions: RoleOption[];
    genreOptions: string[];
}) {
    const label = intake.label ?? 'The label';
    const tracklist = intake.items.find((item) => item.step === 'tracklist');
    const fields = intake.items.find((item) => item.step === 'release_fields');
    const mastersWait = waitingForTracklist(intake.items);

    return (
        <Page
            title={intake.release}
            description={`What ${label} asks you for before the agreement is drafted. Hand in each part; the label accepts it or hands it back with a note. Nothing changes on the release until they accept it.`}
            actions={
                <Button variant="outline" asChild>
                    <Link href={index()}>All my releases</Link>
                </Button>
            }
        >
            {intake.note && (
                <Notice title={`From ${label}`}>
                    <p className="whitespace-pre-wrap">{intake.note}</p>
                </Notice>
            )}

            <Panel
                title="What you hand in"
                description={
                    intake.status === 'complete'
                        ? 'The label accepted everything. The agreement comes next.'
                        : intake.can_deliver
                          ? 'Each part on its own: you can send one now and the next later. Until the label accepts a part you can change it and send it again.'
                          : 'The label closed this.'
                }
            >
                <DeliverableList deliverables={intake.items}>
                    {(deliverable) => {
                        const item = deliverable as IntakeItem;

                        if (locked(intake, item)) {
                            return null;
                        }

                        switch (item.step) {
                            case 'tracklist':
                            case 'release_fields':
                                return (
                                    <div>
                                        <Button
                                            size="sm"
                                            variant={
                                                item.data
                                                    ? 'outline'
                                                    : 'default'
                                            }
                                            asChild
                                        >
                                            <a href={`#${item.step}`}>
                                                {item.data
                                                    ? 'Change it below'
                                                    : 'Fill it in below'}
                                            </a>
                                        </Button>
                                    </div>
                                );
                            case 'track_sheet':
                                return (
                                    <div>
                                        <Button
                                            size="sm"
                                            variant={
                                                item.sheet
                                                    ? 'outline'
                                                    : 'default'
                                            }
                                            asChild
                                        >
                                            <Link
                                                href={MyReleaseController.sheet.url(
                                                    [
                                                        intake.id,
                                                        item.track_id ?? 0,
                                                    ],
                                                )}
                                            >
                                                {item.sheet
                                                    ? 'Change the sheet'
                                                    : 'Fill in the sheet'}
                                            </Link>
                                        </Button>
                                    </div>
                                );
                            case 'payee_details':
                                return (
                                    <p className="text-muted-foreground">
                                        Counts as delivered once you have
                                        confirmed your details with an address,
                                        a country and where you are paid,{' '}
                                        <Link
                                            className="underline"
                                            href={myDetails()}
                                        >
                                            under My details
                                        </Link>
                                        .
                                    </p>
                                );
                            default:
                                return item.step === 'master' && mastersWait ? (
                                    <p className="text-muted-foreground">
                                        You can hand in the master once the
                                        label has accepted the tracklist.
                                    </p>
                                ) : (
                                    <div className="grid gap-1">
                                        <FileDrop
                                            url={MyReleaseController.deliver.url(
                                                [intake.id, item.id],
                                            )}
                                            signUrl={MyReleaseController.signUpload.url(
                                                intake.id,
                                            )}
                                            accept={
                                                item.step === 'cover'
                                                    ? [
                                                          'image/jpeg',
                                                          'image/png',
                                                          'image/webp',
                                                      ]
                                                    : undefined
                                            }
                                            multiple={false}
                                            maxMegabytes={intake.max_megabytes}
                                            label={
                                                item.file
                                                    ? 'Drop a file to replace it'
                                                    : 'Drop the file'
                                            }
                                        />
                                        {item.step === 'cover' && (
                                            <p className="text-xs text-muted-foreground">
                                                Square, at least{' '}
                                                {intake.cover_pixels} ×{' '}
                                                {intake.cover_pixels} pixels, as
                                                JPEG, PNG or WebP.
                                            </p>
                                        )}
                                        {item.step === 'master' && (
                                            <p className="text-xs text-muted-foreground">
                                                The audio file of this track,
                                                such as WAV, FLAC or AIFF.
                                            </p>
                                        )}
                                    </div>
                                );
                        }
                    }}
                </DeliverableList>
            </Panel>

            {tracklist && (
                <TracklistForm
                    intakeId={intake.id}
                    rows={intake.tracklist}
                    locked={locked(intake, tracklist)}
                />
            )}

            {fields && (
                <ReleaseFieldsForm
                    intakeId={intake.id}
                    fields={intake.fields}
                    locked={locked(intake, fields)}
                    roleOptions={roleOptions}
                    genreOptions={genreOptions}
                />
            )}
        </Page>
    );
}

const NEW_ROW: TracklistRow = {
    track_id: null,
    name: '',
    version: '',
    isrc: '',
    featuring: '',
};

/**
 * The tracks of the release in their order. A row the label made already
 * keeps its track; a new row becomes a new track once accepted.
 */
function TracklistForm({
    intakeId,
    rows,
    locked,
}: {
    intakeId: number;
    rows: TracklistRow[];
    locked: boolean;
}) {
    const form = useForm({
        tracks: rows.length > 0 ? rows : [NEW_ROW],
    });
    const errors = form.errors as Record<string, string>;
    const tracks = form.data.tracks;
    const set = (position: number, changes: Partial<TracklistRow>) =>
        form.setData(
            'tracks',
            tracks.map((row, current) =>
                current === position ? { ...row, ...changes } : row,
            ),
        );
    const move = (from: number, to: number) => {
        const moved = [...tracks];
        [moved[from], moved[to]] = [moved[to], moved[from]];
        form.setData('tracks', moved);
    };

    return (
        <section id="tracklist">
            <Panel
                title="Tracklist"
                description={
                    locked
                        ? 'The label accepted the tracklist. It can no longer be changed here.'
                        : 'Every track in its order: the title, a version such as Radio Edit, the ISRC if you have one, and who is featured, separated by commas. Leave the ISRC empty for the label to fill in.'
                }
            >
                <form
                    className="grid gap-3"
                    onSubmit={(event) => {
                        event.preventDefault();
                        form.post(MyReleaseController.tracklist.url(intakeId), {
                            preserveScroll: true,
                        });
                    }}
                >
                    <fieldset disabled={locked} className="grid gap-3">
                        <div className="hidden gap-2 text-xs text-muted-foreground md:grid md:grid-cols-[2rem_minmax(0,2fr)_minmax(0,1fr)_9rem_minmax(0,1.5fr)_5.5rem]">
                            <span>#</span>
                            <span>Title</span>
                            <span>Version</span>
                            <span>ISRC</span>
                            <span>Featuring</span>
                            <span />
                        </div>
                        {tracks.map((row, position) => {
                            const at = `tracks.${position}`;

                            return (
                                <div key={position} className="grid gap-1">
                                    <div className="grid gap-2 md:grid-cols-[2rem_minmax(0,2fr)_minmax(0,1fr)_9rem_minmax(0,1.5fr)_5.5rem] md:items-center">
                                        <span className="text-sm text-muted-foreground tabular-nums">
                                            {position + 1}
                                        </span>
                                        <Input
                                            aria-label={`Title of track ${position + 1}`}
                                            value={row.name}
                                            onChange={(event) =>
                                                set(position, {
                                                    name: event.target.value,
                                                })
                                            }
                                            required
                                            maxLength={255}
                                        />
                                        <Input
                                            aria-label={`Version of track ${position + 1}`}
                                            value={row.version ?? ''}
                                            onChange={(event) =>
                                                set(position, {
                                                    version: event.target.value,
                                                })
                                            }
                                            maxLength={255}
                                        />
                                        <Input
                                            aria-label={`ISRC of track ${position + 1}`}
                                            className="font-mono"
                                            value={row.isrc ?? ''}
                                            onChange={(event) =>
                                                set(position, {
                                                    isrc: event.target.value,
                                                })
                                            }
                                            maxLength={16}
                                        />
                                        <Input
                                            aria-label={`Featured on track ${position + 1}`}
                                            value={row.featuring ?? ''}
                                            onChange={(event) =>
                                                set(position, {
                                                    featuring:
                                                        event.target.value,
                                                })
                                            }
                                            maxLength={500}
                                        />
                                        <div className="flex gap-0.5">
                                            <Button
                                                type="button"
                                                variant="ghost"
                                                size="icon"
                                                aria-label="Move up"
                                                disabled={position === 0}
                                                onClick={() =>
                                                    move(position, position - 1)
                                                }
                                            >
                                                <ArrowUp />
                                            </Button>
                                            <Button
                                                type="button"
                                                variant="ghost"
                                                size="icon"
                                                aria-label="Move down"
                                                disabled={
                                                    position ===
                                                    tracks.length - 1
                                                }
                                                onClick={() =>
                                                    move(position, position + 1)
                                                }
                                            >
                                                <ArrowDown />
                                            </Button>
                                            <Button
                                                type="button"
                                                variant="ghost"
                                                size="icon"
                                                aria-label="Remove"
                                                disabled={tracks.length === 1}
                                                onClick={() =>
                                                    form.setData(
                                                        'tracks',
                                                        tracks.filter(
                                                            (_, current) =>
                                                                current !==
                                                                position,
                                                        ),
                                                    )
                                                }
                                            >
                                                <X />
                                            </Button>
                                        </div>
                                    </div>
                                    <InputError
                                        message={
                                            errors[`${at}.name`] ??
                                            errors[`${at}.isrc`] ??
                                            errors[`${at}.version`] ??
                                            errors[`${at}.featuring`] ??
                                            errors[`${at}.track_id`]
                                        }
                                    />
                                </div>
                            );
                        })}
                        <InputError message={errors.tracks} />
                        {!locked && (
                            <div className="flex flex-wrap gap-2">
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={() =>
                                        form.setData('tracks', [
                                            ...tracks,
                                            NEW_ROW,
                                        ])
                                    }
                                >
                                    <Plus />
                                    Add a track
                                </Button>
                                <Button disabled={form.processing}>
                                    Send the tracklist
                                </Button>
                            </div>
                        )}
                    </fieldset>
                </form>
            </Panel>
        </section>
    );
}

/**
 * What the release is: genre, language, the lines of rights, explicit
 * content, AI in the artwork and further artists.
 */
function ReleaseFieldsForm({
    intakeId,
    fields,
    locked,
    roleOptions,
    genreOptions,
}: {
    intakeId: number;
    fields: ReleaseFields;
    locked: boolean;
    roleOptions: RoleOption[];
    genreOptions: string[];
}) {
    const form = useForm({
        genre: fields.genre ?? '',
        subgenre: fields.subgenre ?? '',
        language: fields.language ?? '',
        p_line: fields.p_line ?? '',
        c_line: fields.c_line ?? '',
        explicit: fields.explicit ?? '',
        ai_artwork: fields.ai_artwork ?? '',
        artists: fields.artists ?? [],
    });
    const errors = form.errors as Record<string, string>;
    const artists = form.data.artists;
    const text = (
        key: 'genre' | 'subgenre' | 'language' | 'p_line' | 'c_line',
    ) => ({
        id: key,
        value: form.data[key],
        onChange: (event: { target: { value: string } }) =>
            form.setData(key, event.target.value),
    });

    return (
        <section id="release_fields">
            <Panel
                title="Release details"
                description={
                    locked
                        ? 'The label accepted these details. They can no longer be changed here.'
                        : 'What shops and distributors are told about the release. What the label has already is filled in.'
                }
            >
                <form
                    onSubmit={(event) => {
                        event.preventDefault();
                        form.post(
                            MyReleaseController.releaseFields.url(intakeId),
                            { preserveScroll: true },
                        );
                    }}
                >
                    <fieldset
                        disabled={locked}
                        className="grid gap-4 md:grid-cols-2"
                    >
                        <datalist id="intake-genres">
                            {genreOptions.map((genre) => (
                                <option key={genre} value={genre} />
                            ))}
                        </datalist>
                        <Field
                            label="Genre"
                            htmlFor="genre"
                            error={errors.genre}
                        >
                            <Input list="intake-genres" {...text('genre')} />
                        </Field>
                        <Field
                            label="Subgenre"
                            htmlFor="subgenre"
                            error={errors.subgenre}
                        >
                            <Input list="intake-genres" {...text('subgenre')} />
                        </Field>
                        <Field
                            label="Language"
                            htmlFor="language"
                            error={errors.language}
                            hint="e.g. en, de, zxx for instrumental"
                        >
                            <Input maxLength={8} {...text('language')} />
                        </Field>
                        <Field
                            label="Explicit"
                            htmlFor="explicit"
                            error={errors.explicit}
                        >
                            <SelectInput
                                id="explicit"
                                value={form.data.explicit}
                                onChange={(event) =>
                                    form.setData('explicit', event.target.value)
                                }
                                placeholder="Not explicit"
                            >
                                <option value="explicit">Explicit</option>
                                <option value="clean">Clean version</option>
                            </SelectInput>
                        </Field>
                        <Field
                            label="℗ line"
                            htmlFor="p_line"
                            error={errors.p_line}
                            hint="Owner of the recordings, e.g. 2026 Example Records"
                        >
                            <Input {...text('p_line')} />
                        </Field>
                        <Field
                            label="© line"
                            htmlFor="c_line"
                            error={errors.c_line}
                            hint="Owner of artwork and packaging"
                        >
                            <Input {...text('c_line')} />
                        </Field>
                        <AiField
                            label="AI in the artwork"
                            name="ai_artwork"
                            error={errors.ai_artwork}
                            value={form.data.ai_artwork}
                            onChange={(event) =>
                                form.setData('ai_artwork', event.target.value)
                            }
                        />
                        <div className="grid gap-2 md:col-span-2">
                            <p className="text-sm font-medium">
                                Further artists
                            </p>
                            <p className="text-xs text-muted-foreground">
                                Who else is credited on the release besides the
                                main artist, and as what.
                            </p>
                            {artists.map((credit, position) => (
                                <div key={position} className="grid gap-1">
                                    <div className="grid grid-cols-[minmax(0,1fr)_10rem_2.25rem] gap-2">
                                        <Input
                                            aria-label={`Artist ${position + 1}`}
                                            value={credit.name}
                                            onChange={(event) =>
                                                form.setData(
                                                    'artists',
                                                    artists.map(
                                                        (row, current) =>
                                                            current === position
                                                                ? {
                                                                      ...row,
                                                                      name: event
                                                                          .target
                                                                          .value,
                                                                  }
                                                                : row,
                                                    ),
                                                )
                                            }
                                            required
                                            maxLength={255}
                                        />
                                        <SelectInput
                                            aria-label={`Role of artist ${position + 1}`}
                                            value={credit.role}
                                            onChange={(event) =>
                                                form.setData(
                                                    'artists',
                                                    artists.map(
                                                        (row, current) =>
                                                            current === position
                                                                ? {
                                                                      ...row,
                                                                      role: event
                                                                          .target
                                                                          .value,
                                                                  }
                                                                : row,
                                                    ),
                                                )
                                            }
                                            options={roleOptions.map(
                                                (role) => ({
                                                    id: role.value,
                                                    name: role.label,
                                                }),
                                            )}
                                        />
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            size="icon"
                                            aria-label="Remove"
                                            onClick={() =>
                                                form.setData(
                                                    'artists',
                                                    artists.filter(
                                                        (_, current) =>
                                                            current !==
                                                            position,
                                                    ),
                                                )
                                            }
                                        >
                                            <X />
                                        </Button>
                                    </div>
                                    <InputError
                                        message={
                                            errors[
                                                `artists.${position}.name`
                                            ] ??
                                            errors[`artists.${position}.role`]
                                        }
                                    />
                                </div>
                            ))}
                            {!locked && (
                                <div>
                                    <Button
                                        type="button"
                                        variant="outline"
                                        size="sm"
                                        onClick={() =>
                                            form.setData('artists', [
                                                ...artists,
                                                { name: '', role: 'featuring' },
                                            ])
                                        }
                                    >
                                        <Plus />
                                        Add an artist
                                    </Button>
                                </div>
                            )}
                        </div>
                        {!locked && (
                            <div className="md:col-span-2">
                                <Button disabled={form.processing}>
                                    Send the details
                                </Button>
                            </div>
                        )}
                    </fieldset>
                </form>
            </Panel>
        </section>
    );
}

MyRelease.layout = {
    breadcrumbs: [{ title: 'My releases', href: index() }],
};
