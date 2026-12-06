import { Link } from '@inertiajs/react';
import { BadgeCheck } from 'lucide-react';
import { useState } from 'react';
import TrackController from '@/actions/App/Http/Controllers/TrackController';
import { FilterBar } from '@/components/filter-bar';
import { DeleteButton } from '@/components/delete-button';
import { Field } from '@/components/field';
import { FormDialog } from '@/components/form-dialog';
import { EmptyState, Page, Panel } from '@/components/page';
import { Pagination } from '@/components/pagination';
import { TrackActions } from '@/components/player/track-actions';
import { RecordLink, recordLinkClass } from '@/components/record-link';
import { SortableHead } from '@/components/sortable-head';
import { TrackDialog, trackDeleteDescription } from '@/components/track-dialog';
import type { EditableTrack } from '@/components/track-fields';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { useFilters } from '@/hooks/use-filters';
import { serverSorter } from '@/hooks/use-table-sort';
import { date, plural, today } from '@/lib/format';
import type { SortDirection } from '@/hooks/use-table-sort';
import { show as showRelease } from '@/routes/releases';
import { index } from '@/routes/tracks';
import type { Option, Paginated } from '@/types';

type Track = EditableTrack & {
    artist: string | null;
    credited_artist: string | null;
    audio_file_id: number | null;
    cover_file_id: number | null;
    release: { id: number; name: string; catalog_number: string | null } | null;
    releases: { id: number; name: string }[];
    without_contract_on: string[];
    platform_titles: { title: string; platforms: string[]; seen: string }[];
    contract: Option | null;
};

type Props = {
    tracks: Paginated<Track>;
    filters: {
        search: string;
        release: number | null;
        artist: number | null;
        without_contract: boolean;
        title_differs: boolean;
        not_registered: boolean;
        sort: string | null;
        direction: SortDirection | null;
    };
    genreOptions: string[];
};

export default function Tracks({ tracks, filters, genreOptions }: Props) {
    const { apply } = useFilters(index.url(), filters);
    const sorter = serverSorter(filters, apply);
    const filtered =
        filters.search !== '' ||
        filters.release !== null ||
        filters.artist !== null ||
        filters.without_contract ||
        filters.title_differs ||
        filters.not_registered;
    const [selection, setSelection] = useState<number[]>([]);
    const selected = tracks.data
        .filter((track) => selection.includes(track.id))
        .map((track) => track.id);
    const toggle = (ids: number[], on: boolean) =>
        setSelection((current) => [
            ...current.filter((id) => !ids.includes(id)),
            ...(on ? ids : []),
        ]);
    // The column is for labels that mark registrations: it shows once a listed track is marked, or the list is narrowed by it.
    const marks =
        filters.not_registered ||
        tracks.data.some((track) => track.registered_on !== null);

    return (
        <Page
            title="Tracks"
            description="Every recording across all releases. A recording on several releases, such as a single and an album, is listed once with all of them; pick a release to see and edit its own entry."
        >
            <FilterBar
                url={index.url()}
                filters={filters}
                search="Search title or ISRC…"
                selects={[
                    {
                        name: 'release',
                        label: 'Release',
                        placeholder: 'All releases',
                        records: 'releases',
                        className: 'w-full sm:w-72',
                    },
                    {
                        name: 'artist',
                        label: 'Artist',
                        placeholder: 'All artists',
                        records: 'artists',
                        className: 'w-full sm:w-64',
                    },
                ]}
                checks={[
                    { name: 'without_contract', label: 'Without contract' },
                    {
                        name: 'title_differs',
                        label: 'Title differs on a platform',
                    },
                    { name: 'not_registered', label: 'Out, not registered' },
                ]}
            />

            {selected.length > 0 && (
                <FormDialog
                    title="Registered for neighbouring rights"
                    description={`The day ${plural(selected.length, 'track')} ${selected.length === 1 ? 'was' : 'were'} registered with the society that collects your neighbouring rights. Leave the date empty to mark ${selected.length === 1 ? 'it' : 'them'} as not registered.`}
                    form={TrackController.registered.form()}
                    trigger={
                        <Button variant="outline" className="self-start">
                            <BadgeCheck />
                            Mark selected as registered…
                        </Button>
                    }
                >
                    {(errors) => (
                        <>
                            {selected.map((id) => (
                                <input
                                    key={id}
                                    type="hidden"
                                    name="ids[]"
                                    value={id}
                                />
                            ))}
                            <Field
                                label="Registered on"
                                htmlFor="registered_on"
                                error={errors.registered_on ?? errors.ids}
                            >
                                <Input
                                    id="registered_on"
                                    name="registered_on"
                                    type="date"
                                    defaultValue={today()}
                                />
                            </Field>
                        </>
                    )}
                </FormDialog>
            )}

            {tracks.total === 0 ? (
                <EmptyState
                    title={filtered ? 'No track matches' : 'No tracks yet'}
                    description={
                        filtered
                            ? undefined
                            : 'Tracks are added with their release or created from your imports.'
                    }
                />
            ) : (
                <Panel flush>
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead className="w-10">
                                    <input
                                        type="checkbox"
                                        aria-label="Select all tracks on this page"
                                        className="size-4 rounded border-input accent-primary"
                                        checked={
                                            selected.length ===
                                            tracks.data.length
                                        }
                                        onChange={(event) =>
                                            toggle(
                                                tracks.data.map(
                                                    (track) => track.id,
                                                ),
                                                event.target.checked,
                                            )
                                        }
                                    />
                                </TableHead>
                                <SortableHead column="name" sorter={sorter}>
                                    Title
                                </SortableHead>
                                <SortableHead column="artist" sorter={sorter}>
                                    Artist
                                </SortableHead>
                                <SortableHead column="release" sorter={sorter}>
                                    Release
                                </SortableHead>
                                <SortableHead column="isrc" sorter={sorter}>
                                    ISRC
                                </SortableHead>
                                {marks && <TableHead>Registered</TableHead>}
                                <SortableHead column="contract" sorter={sorter}>
                                    Contract
                                </SortableHead>
                                <TableHead>Listen</TableHead>
                                <TableHead className="w-20" />
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {tracks.data.map((track) => (
                                <TableRow key={track.id}>
                                    <TableCell>
                                        <input
                                            type="checkbox"
                                            aria-label={`Select ${track.name}`}
                                            className="size-4 rounded border-input accent-primary"
                                            checked={selected.includes(
                                                track.id,
                                            )}
                                            onChange={(event) =>
                                                toggle(
                                                    [track.id],
                                                    event.target.checked,
                                                )
                                            }
                                        />
                                    </TableCell>
                                    <TableCell className="font-medium">
                                        <RecordLink to="track" id={track.id}>
                                            {track.name}
                                        </RecordLink>
                                        {track.version && (
                                            <span className="ml-1 font-normal text-muted-foreground">
                                                ({track.version})
                                            </span>
                                        )}
                                        {track.platform_titles.map((other) => (
                                            <Badge
                                                key={other.title}
                                                variant="warning"
                                                className="ml-2"
                                                title={other.platforms.join(
                                                    ', ',
                                                )}
                                            >
                                                “{other.title}” on{' '}
                                                {plural(
                                                    other.platforms.length,
                                                    'platform',
                                                )}
                                            </Badge>
                                        ))}
                                    </TableCell>
                                    <TableCell>
                                        <RecordLink
                                            to="artist"
                                            id={track.artist_id}
                                        >
                                            {track.artist ?? '–'}
                                        </RecordLink>
                                    </TableCell>
                                    <TableCell>
                                        {track.releases.map(
                                            (release, position) => (
                                                <span key={release.id}>
                                                    {position > 0 && ', '}
                                                    <Link
                                                        href={showRelease(
                                                            release.id,
                                                        )}
                                                        className={
                                                            recordLinkClass
                                                        }
                                                    >
                                                        {release.name}
                                                    </Link>
                                                </span>
                                            ),
                                        )}
                                    </TableCell>
                                    <TableCell className="font-mono text-xs">
                                        {track.isrc ?? '–'}
                                    </TableCell>
                                    {marks && (
                                        <TableCell className="text-muted-foreground">
                                            {date(track.registered_on)}
                                        </TableCell>
                                    )}
                                    <TableCell>
                                        {track.contract ? (
                                            track.contract.name
                                        ) : (
                                            <Badge variant="warning">
                                                No contract
                                            </Badge>
                                        )}
                                        {track.without_contract_on.map(
                                            (release) => (
                                                <Badge
                                                    key={release}
                                                    variant="warning"
                                                    className="ml-2"
                                                >
                                                    No contract on {release}
                                                </Badge>
                                            ),
                                        )}
                                    </TableCell>
                                    <TableCell>
                                        {track.audio_file_id ? (
                                            <TrackActions
                                                track={{
                                                    id: track.id,
                                                    fileId: track.audio_file_id,
                                                    title: track.version
                                                        ? `${track.name} (${track.version})`
                                                        : track.name,
                                                    artist: track.credited_artist,
                                                    artistId: track.artist_id,
                                                    release: track.release && {
                                                        id: track.release.id,
                                                        name: track.release
                                                            .name,
                                                    },
                                                    coverFileId:
                                                        track.cover_file_id,
                                                }}
                                            />
                                        ) : (
                                            <span className="text-xs text-muted-foreground">
                                                No audio
                                            </span>
                                        )}
                                    </TableCell>
                                    <TableCell>
                                        <div className="flex justify-end">
                                            <TrackDialog
                                                track={track}
                                                genreOptions={genreOptions}
                                                releaseId={
                                                    filters.release ?? undefined
                                                }
                                            />
                                            <DeleteButton
                                                url={TrackController.destroy.url(
                                                    track.id,
                                                )}
                                                title={`Delete ${track.name}?`}
                                                description={trackDeleteDescription(
                                                    track.releases,
                                                )}
                                            />
                                        </div>
                                    </TableCell>
                                </TableRow>
                            ))}
                        </TableBody>
                    </Table>
                    <Pagination page={tracks} noun="tracks" />
                </Panel>
            )}
        </Page>
    );
}

Tracks.layout = { breadcrumbs: [{ title: 'Tracks', href: index() }] };
