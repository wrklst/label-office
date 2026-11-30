<?php

use App\Http\Middleware\HandleInertiaRequests;
use App\Models\Artist;
use App\Models\Label;
use App\Models\PlatformLink;
use App\Models\Release;
use App\Models\ReleaseFile;
use App\Models\Track;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->label = Label::factory()->create(['name' => 'Example Records']);
    $this->artist = Artist::factory()->create(['label_id' => $this->label->id, 'name' => 'Example Artist']);
    $this->release = Release::factory()->create([
        'label_id' => $this->label->id, 'artist_id' => $this->artist->id, 'name' => 'Example Release', 'version' => null,
        'release_type' => 'ep', 'upc' => '4012345678901', 'catalog_number' => 'EX001', 'language' => 'en',
        'released_on' => '2026-05-01', 'blocked_territories' => null, 'genre' => 'Electronic', 'subgenre' => 'Techno',
    ]);
    $this->guest = Artist::factory()->create(['label_id' => $this->label->id, 'name' => 'Guest Artist']);
    $this->first = Track::factory()->create([
        'label_id' => $this->label->id, 'release_id' => $this->release->id, 'artist_id' => $this->artist->id,
        'name' => 'First Track', 'version' => null, 'track_number' => 1, 'disc_number' => 1, 'duration' => 342, 'isrc' => 'DEX012600001', 'credits' => ['composers' => ['Example Composer']],
    ]);
    $this->second = Track::factory()->create([
        'label_id' => $this->label->id, 'release_id' => $this->release->id, 'artist_id' => $this->artist->id,
        'name' => 'Second Track', 'version' => 'Guest Artist Remix', 'track_number' => 2, 'disc_number' => 1, 'duration' => 65, 'isrc' => null, 'credits' => null,
    ]);
    $this->second->artists()->attach($this->guest->id, ['role' => 'featuring', 'position' => 0]);
    PlatformLink::factory()->create(['label_id' => $this->label->id, 'release_id' => $this->release->id, 'platform' => 'bandcamp', 'url' => 'https://example.bandcamp.com/album/example-release']);
    PlatformLink::factory()->create(['label_id' => $this->label->id, 'release_id' => $this->release->id, 'platform' => 'tidal', 'url' => 'https://tidal.com/album/1']);
    $this->actingAs(labelAdmin($this->label));

    // The request the release page sends for the deferred comparison.
    $this->databases = fn (): array => collect($this->get(route('releases.show', $this->release), [
        'X-Inertia' => 'true',
        'X-Inertia-Version' => app(HandleInertiaRequests::class)->version(request()),
        'X-Inertia-Partial-Component' => 'releases/show',
        'X-Inertia-Partial-Data' => 'databases',
    ])->json('props.databases'))->keyBy('platform')->all();
});

test('the release opens in MusicBrainz release editor filled in', function () {
    $response = $this->get(route('releases.musicbrainz', $this->release))->assertOk()
        ->assertSee('action="https://musicbrainz.org/release/add"', false);

    $fields = $response->viewData('fields');

    expect($fields)->toMatchArray([
        'name' => 'Example Release',
        'artist_credit.names.0.name' => 'Example Artist',
        'type' => 'EP',
        'status' => 'Official',
        'barcode' => '4012345678901',
        'language' => 'en',
        'labels.0.name' => 'Example Records',
        'labels.0.catalog_number' => 'EX001',
        'events.0.date.year' => '2026',
        'events.0.date.month' => '5',
        'events.0.date.day' => '1',
        'events.0.country' => 'XW',
        'mediums.0.format' => 'Digital Media',
        'mediums.0.track.0.name' => 'First Track',
        'mediums.0.track.0.length' => '5:42',
        'mediums.0.track.1.name' => 'Second Track (Guest Artist Remix)',
        'mediums.0.track.1.length' => '1:05',
        'mediums.0.track.1.artist_credit.names.0.name' => 'Example Artist',
        'mediums.0.track.1.artist_credit.names.0.join_phrase' => ' feat. ',
        'mediums.0.track.1.artist_credit.names.1.name' => 'Guest Artist',
        'urls.0.url' => 'https://example.bandcamp.com/album/example-release',
        'urls.0.link_type' => '74',
        'urls.1.url' => 'https://tidal.com/album/1',
        'redirect_uri' => route('releases.musicbrainz-added', $this->release),
    ])
        // A track by the release's artist alone takes the release's credit; an unknown platform gets no type.
        ->not->toHaveKey('mediums.0.track.0.artist_credit.names.0.name')
        ->not->toHaveKey('urls.1.link_type');
});

test('the release MusicBrainz made is linked and its ISRCs go on to MagicISRC', function () {
    $mbid = '7f0b2c6e-1d3a-4b5c-9e8f-0a1b2c3d4e5f';

    $response = $this->get(route('releases.musicbrainz-added', ['release' => $this->release, 'release_mbid' => $mbid]));

    expect(PlatformLink::query()->where('release_id', $this->release->id)->where('platform', 'musicbrainz')->value('url'))
        ->toBe("https://musicbrainz.org/release/{$mbid}");

    $location = $response->assertRedirect()->headers->get('Location');
    parse_str((string) parse_url($location, PHP_URL_QUERY), $query);

    expect($location)->toStartWith('https://magicisrc.kepstin.ca/?')
        ->and($query)->toMatchArray(['musicbrainzid' => $mbid, 'isrc1-1' => 'DEX012600001'])
        ->and($query)->not->toHaveKey('isrc1-2');
});

test('without ISRCs MusicBrainz comes back to the release, and only with a release id', function () {
    $this->first->update(['isrc' => null]);

    $this->get(route('releases.musicbrainz-added', ['release' => $this->release, 'release_mbid' => '7f0b2c6e-1d3a-4b5c-9e8f-0a1b2c3d4e5f']))
        ->assertRedirect(route('releases.show', $this->release));

    $this->get(route('releases.musicbrainz-added', ['release' => $this->release, 'release_mbid' => 'not-an-id']))->assertNotFound();
});

test('the Discogs sheet writes the release as the submission form asks for it', function () {
    ReleaseFile::factory()->create(['label_id' => $this->label->id, 'release_id' => $this->release->id, 'track_id' => $this->first->id, 'kind' => 'audio', 'original_name' => 'first.flac']);

    $this->get(route('releases.discogs', $this->release))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('releases/discogs')
        ->where('sheet.fields', fn ($fields) => collect($fields)->pluck('value', 'name')->only(['Artist', 'Catalog number', 'Quantity', 'Format descriptions', 'Country', 'Released', 'Barcode', 'Submission notes'])->all() === [
            'Artist' => 'Example Artist',
            'Catalog number' => 'EX001',
            'Quantity' => '2',
            'Format descriptions' => 'FLAC, EP',
            'Country' => 'Worldwide',
            'Released' => '2026-05-01',
            'Barcode' => '4012345678901',
            'Submission notes' => "Digital release, submitted by the label. Available at:\nhttps://example.bandcamp.com/album/example-release",
        ])
        ->where('sheet.tracks.0', ['position' => '1', 'artist' => null, 'title' => 'First Track', 'credits' => ['Composed By – Example Composer'], 'duration' => '5:42'])
        ->where('sheet.tracks.1.title', 'Second Track (Guest Artist Remix)')
        ->where('sheet.tracks.1.credits', ['Featuring – Guest Artist']));
});

test('the Discogs draft carries the release as the internal request takes it, with the cover', function () {
    $cover = ReleaseFile::factory()->create(['label_id' => $this->label->id, 'release_id' => $this->release->id, 'kind' => 'cover', 'original_name' => 'cover.jpg']);

    $this->get(route('releases.discogs', $this->release))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('draft.cover_url', route('release-files.show', $cover))
        ->where('draft.sub_notes', "Digital release, submitted by the label. Available at:\nhttps://example.bandcamp.com/album/example-release")
        ->where('draft.full_data', fn (string $json) => json_decode($json, true) === [
            'title' => 'Example Release',
            'artists' => [['name' => 'Example Artist', 'join' => ',']],
            'extraartists' => [],
            'country' => 'Worldwide',
            'released' => '2026-05-01',
            'labels' => [['name' => 'Example Records', 'catno' => 'EX001']],
            'format' => [['name' => 'File', 'qty' => '2', 'desc' => ['EP'], 'text' => '']],
            'tracks' => [
                ['pos' => '1', 'artists' => [], 'extraartists' => [['name' => 'Example Composer', 'role' => 'Composed By']], 'title' => 'First Track', 'duration' => '5:42'],
                ['pos' => '2', 'artists' => [], 'extraartists' => [['name' => 'Guest Artist', 'role' => 'Featuring']], 'title' => 'Second Track (Guest Artist Remix)', 'duration' => '1:05'],
            ],
            'notes' => '',
        ])
        ->where('script.url', route('discogs-userscript'))
        ->where('sheet.fields', fn ($fields) => collect($fields)->where('in_draft', false)->pluck('name')->all() === ['Genre', 'Style', 'Barcode']));
});

test('the userscript is public and only runs on this installation', function () {
    auth()->logout();

    $this->get(route('discogs-userscript'))->assertOk()
        ->assertHeader('Content-Type', 'text/javascript; charset=utf-8')
        ->assertSee('// @match        '.url('/').'/*', false)
        ->assertSee('https://www.discogs.com/submission/release/create', false);
});

test('the release page compares MusicBrainz as the browser read it and Discogs as the server reads it, again on request', function () {
    PlatformLink::factory()->create(['label_id' => $this->label->id, 'release_id' => $this->release->id, 'platform' => 'musicbrainz', 'url' => 'https://musicbrainz.org/release/7f0b2c6e-1d3a-4b5c-9e8f-0a1b2c3d4e5f']);
    PlatformLink::factory()->create(['label_id' => $this->label->id, 'release_id' => $this->release->id, 'platform' => 'discogs', 'url' => 'https://www.discogs.com/release/123456-Example-Artist-Example-Release']);
    $musicBrainz = [
        'id' => '7f0b2c6e-1d3a-4b5c-9e8f-0a1b2c3d4e5f', 'title' => 'example release', 'barcode' => '4012345678901', 'date' => '2026-05',
        'artist-credit' => [['name' => 'Example Artist', 'joinphrase' => '']],
        'label-info' => [['catalog-number' => 'EX 001', 'label' => ['name' => 'Example Records']]],
        'media' => [['tracks' => [
            ['title' => 'First Track', 'length' => 343000, 'recording' => ['isrcs' => []]],
            ['title' => 'Second Track (Guest Artist Remix)', 'length' => 65000, 'recording' => ['isrcs' => []]],
        ]]],
    ];
    Http::fake([
        'https://api.discogs.com/releases/123456' => Http::response([
            'title' => 'Example Release', 'released' => '2026-05-00',
            'artists' => [['name' => 'Example Artist (2)', 'anv' => '', 'join' => ',']],
            'labels' => [['name' => 'Example Records', 'catno' => 'EX001']],
            'identifiers' => [['type' => 'Barcode', 'value' => '4 012345 678901']],
            'tracklist' => [
                ['type_' => 'track', 'position' => '1', 'title' => 'First Track', 'duration' => '5:42'],
                ['type_' => 'track', 'position' => '2', 'title' => 'Second Track', 'duration' => '1:05'],
            ],
        ]),
    ]);

    $first = ($this->databases)();

    expect($first['musicbrainz'])->toMatchArray([
        'differences' => null,
        'error' => null,
        'lookup' => ['search' => null, 'release' => 'https://musicbrainz.org/ws/2/release/7f0b2c6e-1d3a-4b5c-9e8f-0a1b2c3d4e5f?fmt=json&inc=artist-credits+labels+recordings+isrcs+url-rels', 'barcode' => null],
    ])->and($first['discogs']['differences'])->toBe([
        ['field' => 'Release date', 'ours' => '2026-05-01', 'theirs' => '2026-05'],
        ['field' => 'Track 2', 'ours' => 'Second Track (Guest Artist Remix)', 'theirs' => 'Second Track'],
    ]);

    $this->post(route('releases.musicbrainz-record', $this->release), ['record' => json_encode($musicBrainz)])->assertRedirect()->assertSessionHasNoErrors();

    expect(($this->databases)()['musicbrainz'])->toMatchArray(['lookup' => null, 'differences' => [
        ['field' => 'Release date', 'ours' => '2026-05-01', 'theirs' => '2026-05'],
        ['field' => 'Track 1 ISRC', 'ours' => 'DEX012600001', 'theirs' => ''],
    ]]);

    // Check again: the browser reads MusicBrainz anew.
    $this->post(route('releases.databases-refresh', $this->release))->assertRedirect();
    expect(($this->databases)()['musicbrainz']['lookup'])->not->toBeNull();
    $this->post(route('releases.musicbrainz-record', $this->release), ['record' => json_encode([...$musicBrainz, 'date' => '2026-05-01'])]);

    expect(($this->databases)()['musicbrainz']['differences'])->toBe([
        ['field' => 'Track 1 ISRC', 'ours' => 'DEX012600001', 'theirs' => ''],
    ]);
    Http::assertNotSent(fn ($request) => str_contains($request->url(), 'musicbrainz.org'));
});

test('the browser finds the release on MusicBrainz by its barcode, which links it and its Discogs page, and not again once removed', function () {
    Http::fake(['*' => Http::response([], 404)]);

    expect(($this->databases)()['musicbrainz']['lookup'])->toBe([
        'search' => 'https://musicbrainz.org/ws/2/release/?fmt=json&query=barcode%3A4012345678901',
        'release' => 'https://musicbrainz.org/ws/2/release/{id}?fmt=json&inc=artist-credits+labels+recordings+isrcs+url-rels',
        'barcode' => '4012345678901',
    ]);

    $this->post(route('releases.musicbrainz-record', $this->release), ['record' => json_encode(['id' => '11111111-2222-3333-4444-555555555555', 'title' => 'Another Release', 'barcode' => '4000000000009'])])
        ->assertSessionHasErrors('record');
    $this->post(route('releases.musicbrainz-record', $this->release), ['record' => '{"title": "Without an id"}'])
        ->assertSessionHasErrors('record');

    $this->post(route('releases.musicbrainz-record', $this->release), ['record' => json_encode([
        'id' => '7f0b2c6e-1d3a-4b5c-9e8f-0a1b2c3d4e5f', 'title' => 'Example Release', 'barcode' => '04012345678901',
        'relations' => [
            ['type' => 'discogs', 'url' => ['resource' => 'https://example.com/not-discogs']],
            ['type' => 'discogs', 'url' => ['resource' => 'https://www.discogs.com/release/123456']],
        ],
    ])])->assertRedirect()->assertSessionHasNoErrors();

    $links = PlatformLink::query()->where('release_id', $this->release->id)->whereIn('platform', ['musicbrainz', 'discogs'])->get();
    expect($links->pluck('url', 'platform')->all())->toBe([
        'musicbrainz' => 'https://musicbrainz.org/release/7f0b2c6e-1d3a-4b5c-9e8f-0a1b2c3d4e5f',
        'discogs' => 'https://www.discogs.com/release/123456',
    ])->and($links->pluck('origin')->unique()->all())->toBe(['lookup'])
        ->and(($this->databases)()['musicbrainz']['differences'])->not->toBeNull();

    $this->delete(route('platform-links.destroy', $links->firstWhere('platform', 'musicbrainz')))->assertRedirect();

    expect(($this->databases)()['musicbrainz'])->toMatchArray(['url' => null, 'lookup' => null]);
});

test('a barcode MusicBrainz does not know is searched again only on request', function () {
    expect(($this->databases)()['musicbrainz']['lookup'])->not->toBeNull();

    $this->post(route('releases.musicbrainz-record', $this->release), ['record' => null])->assertRedirect()->assertSessionHasNoErrors();

    expect(($this->databases)()['musicbrainz']['lookup'])->toBeNull();

    $this->post(route('releases.databases-refresh', $this->release))->assertRedirect();

    expect(($this->databases)()['musicbrainz']['lookup'])->not->toBeNull();
});

test('a database that does not answer is not asked again on every page view', function () {
    PlatformLink::factory()->create(['label_id' => $this->label->id, 'release_id' => $this->release->id, 'platform' => 'discogs', 'url' => 'https://www.discogs.com/release/123456']);
    Http::fake(['https://api.discogs.com/*' => Http::sequence()->push('', 503)->push(['title' => 'Example Release'])]);

    expect(($this->databases)()['discogs']['error'])->not->toBeNull()
        ->and(($this->databases)()['discogs']['error'])->not->toBeNull();
    Http::assertSentCount(1);

    $this->post(route('releases.databases-refresh', $this->release))->assertRedirect();

    expect(($this->databases)()['discogs']['error'])->toBeNull();
});

test('a release without links offers to add it to both databases', function () {
    $this->get(route('releases.show', $this->release))->assertInertia(fn (Assert $page) => $page
        ->loadDeferredProps(fn (Assert $reload) => $reload
            ->where('databases.0.url', null)
            ->where('databases.0.error', null)
            ->where('databases.1', ['platform' => 'discogs', 'name' => 'Discogs', 'url' => null, 'differences' => null, 'error' => null, 'lookup' => null])));
});
