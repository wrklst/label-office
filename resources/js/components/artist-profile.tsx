import { Form } from '@inertiajs/react';
import { ArrowUp, Plus, X } from 'lucide-react';
import { useState } from 'react';
import ArtistController from '@/actions/App/Http/Controllers/ArtistController';
import { CheckField, Field } from '@/components/field';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';

type ProfileLink = {
    label: string | null;
    url: string;
    /** The name of the place the link leads to, shown when it has no text of its own. */
    place?: string;
};

export type ArtistProfile = {
    slug: string | null;
    on_roster: boolean;
    bio: string | null;
    booking_contact: string | null;
    booking_email: string | null;
    promo_email: string | null;
    links: ProfileLink[];
};

/**
 * The links of an artist in the order a website shows them. The rows are
 * submitted with the enclosing form as `links[n][label]` / `links[n][url]`.
 */
function LinkRows({
    defaultValue,
    errors,
}: {
    defaultValue: ProfileLink[];
    errors: Record<string, string>;
}) {
    const [rows, setRows] = useState<ProfileLink[]>(defaultValue);
    const change = (position: number, changes: Partial<ProfileLink>) =>
        setRows(
            rows.map((row, index) =>
                index === position ? { ...row, ...changes } : row,
            ),
        );

    return (
        <div data-artist-links className="grid gap-2">
            {/* Sent only when no link is left: next to links[0][…] fields Inertia cannot read the form. */}
            {rows.length === 0 && <input type="hidden" name="links" value="" />}
            {rows.map((row, position) => (
                <div key={position} className="grid gap-1">
                    <div className="grid grid-cols-[minmax(0,1fr)_2.25rem_2.25rem] gap-2">
                        <div className="grid gap-2 sm:grid-cols-[minmax(0,2fr)_minmax(0,3fr)]">
                            <Input
                                aria-label="Text of the link"
                                name={`links[${position}][label]`}
                                value={row.label ?? ''}
                                onChange={(event) =>
                                    change(position, {
                                        label: event.target.value,
                                    })
                                }
                                placeholder={row.place || 'Text, e.g. Bandcamp'}
                            />
                            <Input
                                aria-label="Address of the link"
                                name={`links[${position}][url]`}
                                type="url"
                                value={row.url}
                                onChange={(event) =>
                                    change(position, {
                                        url: event.target.value,
                                        place: undefined,
                                    })
                                }
                                placeholder="https://"
                                required
                            />
                        </div>
                        <Button
                            type="button"
                            variant="ghost"
                            size="icon"
                            aria-label="Move the link up"
                            disabled={position === 0}
                            onClick={() =>
                                setRows(
                                    rows.map((current, index) =>
                                        index === position - 1
                                            ? row
                                            : index === position
                                              ? rows[position - 1]
                                              : current,
                                    ),
                                )
                            }
                        >
                            <ArrowUp className="text-muted-foreground" />
                        </Button>
                        <Button
                            type="button"
                            variant="ghost"
                            size="icon"
                            aria-label="Remove the link"
                            onClick={() =>
                                setRows(
                                    rows.filter(
                                        (_row, index) => index !== position,
                                    ),
                                )
                            }
                        >
                            <X className="text-muted-foreground" />
                        </Button>
                    </div>
                    <InputError message={errors[`links.${position}.url`]} />
                    <InputError message={errors[`links.${position}.label`]} />
                </div>
            ))}
            <div>
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    onClick={() => setRows([...rows, { label: '', url: '' }])}
                >
                    <Plus />
                    Add link
                </Button>
            </div>
        </div>
    );
}

/**
 * What a website shows about an artist: whether they are on the roster,
 * their address, biography, links and contacts.
 */
export function ArtistProfileForm({
    artistId,
    profile,
}: {
    artistId: number;
    profile: ArtistProfile;
}) {
    return (
        <Form
            {...ArtistController.profile.form(artistId)}
            options={{ preserveScroll: true }}
            className="grid max-w-3xl gap-5"
        >
            {({ errors, processing }) => (
                <>
                    <CheckField
                        name="on_roster"
                        withZero
                        defaultChecked={profile.on_roster}
                        label="On the roster"
                        hint="An artist of the label, with a page of their own on a website. Everyone else on a release is a collaborator, such as a remixer or an artist on a compilation."
                    />
                    <Field
                        label="Address"
                        htmlFor="slug"
                        error={errors.slug}
                        hint="How the artist is named in the address of their page, such as example-artist. A website finds the artist by it, so change it only when the page moves too."
                        required
                    >
                        <Input
                            id="slug"
                            name="slug"
                            defaultValue={profile.slug ?? ''}
                            className="max-w-sm font-mono text-sm"
                            required
                        />
                    </Field>
                    <Field
                        label="Biography"
                        htmlFor="bio"
                        error={errors.bio}
                        hint="An empty line starts a new paragraph."
                    >
                        <Textarea
                            id="bio"
                            name="bio"
                            rows={12}
                            defaultValue={profile.bio ?? ''}
                        />
                    </Field>
                    <Field
                        label="Links"
                        error={errors.links}
                        hint="Pages of the artist, features, videos and mixes, in the order they are shown. A link without a text is shown under the name of the place it leads to."
                    >
                        <LinkRows
                            key={JSON.stringify(profile.links)}
                            defaultValue={profile.links}
                            errors={errors}
                        />
                    </Field>
                    <div className="grid gap-4 sm:grid-cols-2">
                        <Field
                            label="Booking"
                            htmlFor="booking_contact"
                            error={errors.booking_contact}
                            hint="Who books the artist: a name, an agency, or both."
                        >
                            <Input
                                id="booking_contact"
                                name="booking_contact"
                                defaultValue={profile.booking_contact ?? ''}
                            />
                        </Field>
                        <Field
                            label="Booking email"
                            htmlFor="booking_email"
                            error={errors.booking_email}
                        >
                            <Input
                                id="booking_email"
                                name="booking_email"
                                type="email"
                                defaultValue={profile.booking_email ?? ''}
                            />
                        </Field>
                    </div>
                    <Field
                        label="Promo email"
                        htmlFor="promo_email"
                        error={errors.promo_email}
                        hint="Where others send their music to the artist."
                        className="sm:max-w-sm"
                    >
                        <Input
                            id="promo_email"
                            name="promo_email"
                            type="email"
                            defaultValue={profile.promo_email ?? ''}
                        />
                    </Field>
                    <div>
                        <Button disabled={processing}>Save profile</Button>
                    </div>
                </>
            )}
        </Form>
    );
}
