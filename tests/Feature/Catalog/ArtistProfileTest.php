<?php

use App\Models\Artist;
use App\Models\ArtistFile;
use App\Models\Label;
use App\Models\Release;
use App\Models\Track;
use App\Services\Website\ArtistProfile;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->label = Label::factory()->create();
    $this->artist = Artist::factory()->create(['label_id' => $this->label->id, 'name' => 'Example Artist']);
});

/**
 * What the profile form sends when nothing is wrong with it.
 *
 * @return array<string, mixed>
 */
function artistProfileInput(array $changes = []): array
{
    return [
        'slug' => 'example-artist',
        'on_roster' => '1',
        'bio' => "First paragraph.\n\nSecond paragraph.",
        'links' => [
            ['label' => '', 'url' => 'https://example.bandcamp.com'],
            ['label' => 'Feature in a magazine', 'url' => 'https://magazine.example/features/example-artist'],
        ],
        'booking_contact' => 'Sample Agency',
        'booking_email' => 'booking@example.com',
        'promo_email' => 'promos@example.com',
        ...$changes,
    ];
}

test('a new artist gets an address from its name that no other artist of the label has', function () {
    $second = Artist::factory()->create(['label_id' => $this->label->id, 'name' => 'Example Artist']);
    $elsewhere = Artist::factory()->create(['label_id' => Label::factory()->create()->id, 'name' => 'Example Artist']);
    $unnamed = Artist::factory()->create(['label_id' => $this->label->id, 'name' => '!!!']);
    $chosen = Artist::factory()->create(['label_id' => $this->label->id, 'name' => 'Sample Ensemble', 'slug' => 'the-ensemble']);

    expect($this->artist->slug)->toBe('example-artist')
        ->and($second->slug)->toBe('example-artist-2')
        ->and($elsewhere->slug)->toBe('example-artist')
        ->and($unnamed->slug)->toBe('artist')
        ->and($chosen->slug)->toBe('the-ensemble');
});

test('the profile of an artist is saved with its links in their order', function () {
    $this->actingAs(labelAdmin($this->label))
        ->from(route('artists.show', ['artist' => $this->artist->id, 'tab' => 'profile']))
        ->put(route('artists.profile', $this->artist), artistProfileInput(['slug' => ' Example-Artist-Live ']))
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('artists.show', ['artist' => $this->artist->id, 'tab' => 'profile']));

    $this->artist->refresh();

    expect($this->artist->slug)->toBe('example-artist-live')
        ->and($this->artist->on_roster)->toBeTrue()
        ->and($this->artist->bio)->toBe("First paragraph.\n\nSecond paragraph.")
        ->and($this->artist->links)->toBe([
            ['label' => null, 'url' => 'https://example.bandcamp.com'],
            ['label' => 'Feature in a magazine', 'url' => 'https://magazine.example/features/example-artist'],
        ])
        ->and($this->artist->booking_contact)->toBe('Sample Agency')
        ->and($this->artist->booking_email)->toBe('booking@example.com')
        ->and($this->artist->promo_email)->toBe('promos@example.com')
        ->and($this->artist->name)->toBe('Example Artist');
});

test('emptying the profile removes every link and contact', function () {
    $this->artist->update(artistProfileInput());

    $this->actingAs(labelAdmin($this->label))
        ->put(route('artists.profile', $this->artist), ['slug' => 'example-artist', 'on_roster' => '0', 'bio' => '', 'links' => '', 'booking_contact' => '', 'booking_email' => '', 'promo_email' => ''])
        ->assertSessionHasNoErrors();

    expect($this->artist->refresh()->only(['on_roster', 'bio', 'links', 'booking_contact', 'booking_email', 'promo_email']))
        ->toBe(['on_roster' => false, 'bio' => null, 'links' => [], 'booking_contact' => null, 'booking_email' => null, 'promo_email' => null]);
});

test('a profile that a website could not show is refused', function (array $changes, string $field, string $message) {
    Artist::factory()->create(['label_id' => $this->label->id, 'name' => 'Sample Ensemble']);

    $this->actingAs(labelAdmin($this->label))
        ->put(route('artists.profile', $this->artist), artistProfileInput($changes))
        ->assertSessionHasErrors([$field => $message]);

    expect($this->artist->refresh()->bio)->toBeNull();
})->with([
    'no address' => [['slug' => ''], 'slug', 'The slug field is required.'],
    'an address with a space' => [['slug' => 'example artist'], 'slug', 'The address may only have lower-case letters, digits and single hyphens between them.'],
    'the address of another artist' => [['slug' => 'sample-ensemble'], 'slug', 'Another artist of this label has this address already.'],
    'a link that runs a script' => [['links' => [['label' => 'Click', 'url' => 'javascript:alert(1)']]], 'links.0.url', 'A link has to be a web address starting with https:// or http://.'],
    'a link without an address' => [['links' => [['label' => 'Bandcamp', 'url' => '']]], 'links.0.url', 'Enter the address of the link, or remove the row.'],
    'a booking address that is none' => [['booking_email' => 'not an address'], 'booking_email', 'The booking email field must be a valid email address.'],
    'a promo address that is none' => [['promo_email' => 'not an address'], 'promo_email', 'The promo email field must be a valid email address.'],
]);

test('an address taken in another label is free in this one', function () {
    Artist::factory()->create(['label_id' => Label::factory()->create()->id, 'name' => 'Sample Ensemble']);

    $this->actingAs(labelAdmin($this->label))
        ->put(route('artists.profile', $this->artist), artistProfileInput(['slug' => 'sample-ensemble']))
        ->assertSessionHasNoErrors();

    expect($this->artist->refresh()->slug)->toBe('sample-ensemble');
});

test('the profile of an artist of another label cannot be saved', function () {
    $this->actingAs(labelAdmin(Label::factory()->create()))
        ->put(route('artists.profile', $this->artist), artistProfileInput())
        ->assertNotFound();

    expect($this->artist->refresh()->bio)->toBeNull();
});

test('the artist page opens on the tab in its address, with the profile as it was typed', function () {
    $this->artist->update(artistProfileInput(['links' => [
        ['label' => null, 'url' => 'https://example.bandcamp.com'],
        ['label' => 'Feature in a magazine', 'url' => 'https://magazine.example/features/example-artist'],
    ]]));

    $this->actingAs(labelAdmin($this->label))
        ->get(route('artists.show', ['artist' => $this->artist->id, 'tab' => 'profile']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('filters.tab', 'profile')
            ->where('profile.slug', 'example-artist')
            ->where('profile.on_roster', true)
            ->where('profile.booking_contact', 'Sample Agency')
            ->where('profile.links.0', ['label' => null, 'url' => 'https://example.bandcamp.com', 'place' => 'Bandcamp'])
            ->where('profile.links.1.place', 'magazine.example'));

    $this->get(route('artists.show', $this->artist->id))->assertInertia(fn (Assert $page) => $page->where('filters.tab', null));
});

test('the other pages of the release and track lists open on the tab of their list', function () {
    $release = Release::factory()->create(['label_id' => $this->label->id, 'artist_id' => $this->artist->id]);
    Release::factory()->count(25)->create(['label_id' => $this->label->id, 'artist_id' => $this->artist->id]);
    Track::factory()->count(26)->create(['label_id' => $this->label->id, 'release_id' => $release->id, 'artist_id' => $this->artist->id]);

    // Releases are on the first tab, which the address leaves out, whatever tab the page was opened on.
    $this->actingAs(labelAdmin($this->label))
        ->get(route('artists.show', ['artist' => $this->artist->id, 'tab' => 'contracts']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('releases.next_page_url', fn (string $url): bool => ! str_contains($url, 'tab=') && str_contains($url, 'releases_page=2'))
            ->where('tracks.next_page_url', fn (string $url): bool => str_contains($url, 'tab=tracks') && str_contains($url, 'tracks_page=2')));
});

test('a website gets the profile, the releases that are out and the files marked for it, and nothing else', function () {
    $this->travelTo('2026-06-15 12:00:00');
    $this->artist->update(artistProfileInput(['links' => [
        ['label' => null, 'url' => 'https://www.instagram.com/example.artist/'],
        ['label' => 'Feature in a magazine', 'url' => 'https://magazine.example/features/example-artist'],
        ['label' => null, 'url' => 'https://example.bandcamp.com'],
        ['label' => null, 'url' => 'https://unknown.example/example-artist'],
    ], 'spotify_id' => 'example-spotify-id', 'notes' => 'Internal: asks for an advance.']));

    $own = fn (array $attributes): Release => Release::factory()->create(['label_id' => $this->label->id, 'artist_id' => $this->artist->id, 'preorder_on' => null, ...$attributes]);
    $out = $own(['name' => 'Out Release', 'catalog_number' => 'EX001', 'released_on' => '2026-06-15']);
    $ahead = $own(['name' => 'Preorder Release', 'catalog_number' => 'EX003', 'released_on' => '2026-09-01', 'preorder_on' => '2026-06-01']);
    $own(['name' => 'Unannounced Release', 'released_on' => '2026-09-01']);
    $own(['name' => 'Announced Later', 'released_on' => '2026-09-01', 'preorder_on' => '2026-07-01']);
    $own(['name' => 'Undated Release', 'released_on' => null]);
    $compilation = Release::factory()->create(['label_id' => $this->label->id, 'artist_id' => Artist::factory()->create(['label_id' => $this->label->id, 'name' => 'Sample Ensemble'])->id, 'name' => 'Example Compilation', 'catalog_number' => 'EX002', 'released_on' => '2026-01-10', 'preorder_on' => null]);
    Track::factory()->create(['label_id' => $this->label->id, 'release_id' => $compilation->id, 'artist_id' => $this->artist->id]);
    Release::factory()->create(['label_id' => $this->label->id, 'released_on' => '2026-01-10']);

    $banner = ArtistFile::factory()->public()->create(['label_id' => $this->label->id, 'artist_id' => $this->artist->id, 'kind' => 'banner', 'original_name' => 'Banner.jpg', 'size' => 2048]);
    ArtistFile::factory()->create(['label_id' => $this->label->id, 'artist_id' => $this->artist->id, 'kind' => 'rider', 'original_name' => 'Rider.pdf']);
    ArtistFile::factory()->public()->create(['label_id' => $this->label->id, 'artist_id' => Artist::factory()->create(['label_id' => $this->label->id])->id]);

    expect(ArtistProfile::of($this->artist->refresh()))->toBe([
        'id' => $this->artist->id,
        'name' => 'Example Artist',
        'slug' => 'example-artist',
        'on_roster' => true,
        'bio' => "First paragraph.\n\nSecond paragraph.",
        'links' => [
            ['label' => 'Instagram', 'url' => 'https://www.instagram.com/example.artist/', 'platform' => 'instagram'],
            ['label' => 'Feature in a magazine', 'url' => 'https://magazine.example/features/example-artist', 'platform' => 'other'],
            ['label' => 'Bandcamp', 'url' => 'https://example.bandcamp.com', 'platform' => 'bandcamp'],
            ['label' => 'unknown.example', 'url' => 'https://unknown.example/example-artist', 'platform' => 'other'],
        ],
        'booking' => ['contact' => 'Sample Agency', 'email' => 'booking@example.com'],
        'promo_email' => 'promos@example.com',
        'spotify_id' => 'example-spotify-id',
        'has_picture' => false,
        'releases' => [
            ['id' => $ahead->id, 'name' => 'Preorder Release', 'catalog_number' => 'EX003', 'artist' => 'Example Artist', 'released_on' => '2026-09-01'],
            ['id' => $out->id, 'name' => 'Out Release', 'catalog_number' => 'EX001', 'artist' => 'Example Artist', 'released_on' => '2026-06-15'],
            ['id' => $compilation->id, 'name' => 'Example Compilation', 'catalog_number' => 'EX002', 'artist' => 'Sample Ensemble', 'released_on' => '2026-01-10'],
        ],
        'files' => [
            ['id' => $banner->id, 'kind' => 'banner', 'name' => 'Banner.jpg', 'mime_type' => 'image/jpeg', 'size' => 2048],
        ],
    ]);
});
