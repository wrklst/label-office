import { useState } from 'react';
import { CheckField, Field } from '@/components/field';
import { plural } from '@/lib/format';
import { RecordSelect } from '@/components/record-select';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';

/** What the artist form edits, on the list and on the artist's own page. */
export type EditableArtist = {
    id: number;
    name: string;
    alias_of_id: number | null;
    spotify_id: string | null;
    discogs_search_name: string | null;
    notes: string | null;
    /** What the artist is on, in any role; the artist page and list send them. */
    releases_count?: number;
    tracks_count?: number;
};

export function ArtistFields({
    artist,
    errors,
}: {
    artist?: EditableArtist;
    errors: Record<string, string>;
}) {
    const [mainArtist, setMainArtist] = useState<{
        id: number | '';
        name: string;
    }>({ id: artist?.alias_of_id ?? '', name: '' });
    const releases = artist?.releases_count ?? 0;
    const tracks = artist?.tracks_count ?? 0;

    return (
        <>
            <Field label="Name" htmlFor="name" error={errors.name} required>
                <Input
                    id="name"
                    name="name"
                    defaultValue={artist?.name}
                    required
                />
            </Field>
            <Field
                label="Alias of"
                htmlFor="alias_of_id"
                error={errors.alias_of_id}
                hint="Set this when the artist is another name of an artist already in the catalog."
            >
                <RecordSelect
                    id="alias_of_id"
                    name="alias_of_id"
                    records="artists"
                    params={{ exclude: artist?.id, main_only: 1 }}
                    defaultValue={artist?.alias_of_id}
                    onChange={(id, option) =>
                        setMainArtist({ id, name: option?.name ?? '' })
                    }
                    placeholder="Not an alias"
                />
            </Field>
            {artist && mainArtist.id !== '' && releases + tracks > 0 && (
                <CheckField
                    name="move_credits"
                    value="1"
                    label={`Move its ${plural(releases, 'release')} and ${plural(tracks, 'track')} to ${mainArtist.name || 'the main artist'}`}
                    hint="Without it, they stay on this name."
                />
            )}
            <Field
                label="Spotify ID"
                htmlFor="spotify_id"
                error={errors.spotify_id}
            >
                <Input
                    id="spotify_id"
                    name="spotify_id"
                    defaultValue={artist?.spotify_id ?? ''}
                />
            </Field>
            <Field label="Notes" htmlFor="notes" error={errors.notes}>
                <Textarea
                    id="notes"
                    name="notes"
                    defaultValue={artist?.notes ?? ''}
                />
            </Field>
        </>
    );
}
