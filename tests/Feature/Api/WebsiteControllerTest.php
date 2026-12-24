<?php

use App\Enums\ApiAccess;
use App\Enums\ArtistFileKind;
use App\Enums\ReleaseFileKind;
use App\Models\Artist;
use App\Models\ArtistFile;
use App\Models\Label;
use App\Models\PlatformLink;
use App\Models\Release;
use App\Models\ReleaseFile;
use App\Models\Track;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;

beforeEach(function () {
    $this->travelTo('2026-12-04 12:00:00');
});

/**
 * A release that is out, with its main artist.
 */
function releaseThatIsOut(Label $label, array $attributes = []): Release
{
    return Release::factory()->create([
        'label_id' => $label->id,
        'artist_id' => Artist::factory()->create(['label_id' => $label->id, 'name' => 'Example Artist']),
        'released_on' => '2026-11-01',
        ...$attributes,
    ]);
}

test('a website token lists the releases that are out or open for pre-order, newest first', function () {
    $label = Label::factory()->create();
    releaseThatIsOut($label, ['name' => 'Out since November']);
    releaseThatIsOut($label, ['name' => 'Out today', 'released_on' => '2026-12-04']);
    releaseThatIsOut($label, ['name' => 'Open for pre-order', 'released_on' => '2027-01-15', 'preorder_on' => '2026-12-01']);
    releaseThatIsOut($label, ['name' => 'Not announced yet', 'released_on' => '2027-01-15', 'preorder_on' => '2026-12-20']);
    releaseThatIsOut($label, ['name' => 'Without a date', 'released_on' => null]);
    releaseThatIsOut(Label::factory()->create(), ['name' => 'Of another label']);

    withApiToken(apiToken($label, ApiAccess::Website))->getJson('/api/v1/website/releases')
        ->assertOk()
        ->assertJsonPath('data.*.name', ['Open for pre-order', 'Out today', 'Out since November'])
        ->assertJsonPath('meta.total', 3);
});

test('a release has the fields a website shows and nothing of the back office', function () {
    $label = Label::factory()->create();
    $guest = Artist::factory()->create(['label_id' => $label->id, 'name' => 'Example Guest']);
    $release = releaseThatIsOut($label, [
        'name' => 'Example Release', 'version' => 'Deluxe', 'catalog_number' => 'EX001', 'upc' => '4000000000017', 'release_type' => 'album',
        'genre' => 'Electronic', 'subgenre' => 'House', 'language' => 'en', 'explicit' => 'clean', 'p_line' => '2026 Example Records',
        'c_line' => '2026 Example Records', 'press_release' => 'The text for the public.', 'original_released_on' => '2020-05-01',
        'notes' => 'Internal note', 'todo' => 'Internal to-do', 'key_facts' => 'Internal facts', 'files_url' => 'https://files.example.com/secret',
        'mechanicals_rate' => 9.1, 'ppd_rate' => 5, 'reserves_rate' => 20,
    ]);
    $release->artists()->attach($guest, ['role' => 'featuring', 'position' => 0]);
    PlatformLink::factory()->create(['label_id' => $label->id, 'release_id' => $release->id, 'platform' => 'bandcamp', 'url' => 'https://example.bandcamp.com/album/example-release']);
    PlatformLink::factory()->create(['label_id' => $label->id, 'release_id' => $release->id, 'platform' => 'spotify', 'url' => 'https://open.spotify.com/album/dismissed', 'dismissed_at' => now()]);

    withApiToken(apiToken($label, ApiAccess::Website))->getJson('/api/v1/website/releases')
        ->assertOk()
        ->assertExactJson(['data' => [[
            'id' => $release->id,
            'name' => 'Example Release',
            'version' => 'Deluxe',
            'artist' => 'Example Artist feat. Example Guest',
            'artists' => [
                ['id' => $release->artist_id, 'name' => 'Example Artist', 'role' => 'primary'],
                ['id' => $guest->id, 'name' => 'Example Guest', 'role' => 'featuring'],
            ],
            'catalog_number' => 'EX001',
            'upc' => '4000000000017',
            'type' => 'album',
            'released_on' => '2026-11-01',
            'preorder_on' => null,
            'original_released_on' => '2020-05-01',
            'genre' => 'Electronic',
            'subgenre' => 'House',
            'language' => 'en',
            'explicit' => 'clean',
            'p_line' => '2026 Example Records',
            'c_line' => '2026 Example Records',
            'description' => 'The text for the public.',
            'cover' => null,
            'links' => [['platform' => 'bandcamp', 'name' => 'Bandcamp', 'url' => 'https://example.bandcamp.com/album/example-release']],
        ]], 'links' => [
            'first' => url('/api/v1/website/releases?page=1'), 'last' => url('/api/v1/website/releases?page=1'), 'prev' => null, 'next' => null,
        ], 'meta' => [
            'current_page' => 1, 'from' => 1, 'last_page' => 1, 'path' => url('/api/v1/website/releases'), 'per_page' => 24, 'to' => 1, 'total' => 1,
            'links' => [
                ['url' => null, 'label' => '&laquo; Previous', 'page' => null, 'active' => false],
                ['url' => url('/api/v1/website/releases?page=1'), 'label' => '1', 'page' => 1, 'active' => true],
                ['url' => null, 'label' => 'Next &raquo;', 'page' => null, 'active' => false],
            ],
        ]]);
});

test('one release comes with its tracks in their order', function () {
    $label = Label::factory()->create();
    $release = releaseThatIsOut($label);
    $remixer = Artist::factory()->create(['label_id' => $label->id, 'name' => 'Example Remixer']);
    $second = Track::factory()->create(['label_id' => $label->id, 'release_id' => $release->id, 'artist_id' => $release->artist_id, 'name' => 'Second', 'track_number' => 2, 'isrc' => 'DEXXX2600002', 'duration' => 200, 'lyrics' => 'Words']);
    Track::factory()->create(['label_id' => $label->id, 'release_id' => $release->id, 'artist_id' => $release->artist_id, 'name' => 'First', 'track_number' => 1]);
    $second->artists()->attach($remixer, ['role' => 'remixer', 'position' => 0]);
    PlatformLink::factory()->create(['label_id' => $label->id, 'track_id' => $second->id, 'platform' => 'bandcamp', 'url' => 'https://example.bandcamp.com/track/second']);

    withApiToken(apiToken($label, ApiAccess::Website))->getJson("/api/v1/website/releases/{$release->id}")
        ->assertOk()
        ->assertJsonPath('data.tracks.*.name', ['First', 'Second'])
        ->assertJsonPath('data.tracks.1', [
            'id' => $second->id,
            'disc' => null,
            'number' => 2,
            'name' => 'Second',
            'version' => null,
            'artist' => 'Example Artist',
            'artists' => [
                ['id' => $release->artist_id, 'name' => 'Example Artist', 'role' => 'primary'],
                ['id' => $remixer->id, 'name' => 'Example Remixer', 'role' => 'remixer'],
            ],
            'isrc' => 'DEXXX2600002',
            'duration' => 200,
            'explicit' => null,
            'links' => [['platform' => 'bandcamp', 'name' => 'Bandcamp', 'url' => 'https://example.bandcamp.com/track/second']],
        ]);
});

test('a release that is not public, or of another label, gets 404', function () {
    $label = Label::factory()->create();
    $unannounced = releaseThatIsOut($label, ['released_on' => '2027-01-15']);
    $foreign = releaseThatIsOut(Label::factory()->create());
    $token = apiToken($label, ApiAccess::Website);

    withApiToken($token)->getJson("/api/v1/website/releases/{$unannounced->id}")->assertNotFound();
    withApiToken($token)->getJson("/api/v1/website/releases/{$foreign->id}")->assertNotFound();
});

test('a token that reads the label gets the upcoming releases too, when it asks for them', function (ApiAccess $access) {
    $label = Label::factory()->create();
    releaseThatIsOut($label, ['name' => 'Out']);
    $upcoming = releaseThatIsOut($label, ['name' => 'Upcoming', 'released_on' => '2027-01-15']);
    releaseThatIsOut($label, ['name' => 'Without a date', 'released_on' => null]);
    $foreign = releaseThatIsOut(Label::factory()->create(), ['released_on' => '2027-01-15']);
    $token = apiToken($label, $access);

    withApiToken($token)->getJson('/api/v1/website/releases?upcoming=1')->assertOk()->assertJsonPath('data.*.name', ['Upcoming', 'Out', 'Without a date']);
    withApiToken($token)->getJson("/api/v1/website/releases/{$upcoming->id}?upcoming=1")->assertOk()->assertJsonPath('data.name', 'Upcoming');
    withApiToken($token)->getJson("/api/v1/website/releases/{$foreign->id}?upcoming=1")->assertNotFound();

    withApiToken($token)->getJson('/api/v1/website/releases')->assertJsonPath('data.*.name', ['Out']);
    withApiToken($token)->getJson("/api/v1/website/releases/{$upcoming->id}")->assertNotFound();
})->with([ApiAccess::Read, ApiAccess::Write]);

test('a website token never gets the upcoming releases', function () {
    $label = Label::factory()->create();
    $upcoming = releaseThatIsOut($label, ['name' => 'Kept Back', 'released_on' => '2027-01-15']);
    $token = apiToken($label, ApiAccess::Website);

    withApiToken($token)->getJson('/api/v1/website/releases?upcoming=1')->assertForbidden()->assertDontSee('Kept Back');
    withApiToken($token)->getJson("/api/v1/website/releases/{$upcoming->id}?upcoming=1")->assertForbidden();
});

test('the cover of an upcoming release opens for an hour, and its address can not be made to last', function () {
    $label = Label::factory()->create();
    $release = releaseThatIsOut($label, ['released_on' => '2027-01-15']);
    Storage::disk('local')->put('releases/cover.jpg', UploadedFile::fake()->image('cover.jpg', 800, 800)->getContent());
    $cover = ReleaseFile::factory()->create(['label_id' => $label->id, 'release_id' => $release->id, 'kind' => ReleaseFileKind::Cover, 'path' => 'releases/cover.jpg', 'original_name' => 'cover.jpg', 'mime_type' => 'image/jpeg']);

    $address = withApiToken(apiToken($label, ApiAccess::Read))->getJson("/api/v1/website/releases/{$release->id}?upcoming=1")->json('data.cover.medium');

    expect($address)->toContain("v={$cover->id}");
    expect($this->get($address)->assertOk()->headers->get('Cache-Control'))->toContain('no-store')->not->toContain('public');
    $this->get(preg_replace('/expires=\d+&/', '', $address))->assertForbidden();
    // A lasting address, as one gets while a release is public, does not open an upcoming one.
    $lasting = URL::signedRoute('api.website.cover', ['release' => $release->id, 'size' => 'medium']);
    $this->get($lasting)->assertNotFound();
    $this->get("{$lasting}&upcoming=1")->assertForbidden();

    $this->travel(61)->minutes();
    $this->get($address)->assertForbidden();
});

test('the releases can be narrowed to an artist and to a search, and a page holds 100 at most', function () {
    $label = Label::factory()->create();
    $first = releaseThatIsOut($label, ['name' => 'Alpha', 'catalog_number' => 'EX001']);
    $other = Artist::factory()->create(['label_id' => $label->id, 'name' => 'Other Artist']);
    releaseThatIsOut($label, ['name' => 'Beta', 'catalog_number' => 'EX002', 'artist_id' => $other->id]);
    $token = apiToken($label, ApiAccess::Website);

    withApiToken($token)->getJson("/api/v1/website/releases?artist={$first->artist_id}")->assertJsonPath('data.*.name', ['Alpha']);
    withApiToken($token)->getJson('/api/v1/website/releases?search=EX002')->assertJsonPath('data.*.name', ['Beta']);
    withApiToken($token)->getJson('/api/v1/website/releases?per_page=5000')->assertJsonPath('meta.per_page', 100);
});

test('the artists are those with a public release, and one comes with those releases', function () {
    $label = Label::factory()->create();
    $release = releaseThatIsOut($label, ['name' => 'Out']);
    $credited = Artist::factory()->create(['label_id' => $label->id, 'name' => 'Credited Artist']);
    $release->artists()->attach($credited, ['role' => 'with', 'position' => 0]);
    $remixer = Artist::factory()->create(['label_id' => $label->id, 'name' => 'Only A Remixer']);
    Track::factory()->create(['label_id' => $label->id, 'release_id' => $release->id])->artists()->attach($remixer, ['role' => 'remixer', 'position' => 0]);
    $unannounced = Artist::factory()->create(['label_id' => $label->id, 'name' => 'Not Announced']);
    releaseThatIsOut($label, ['name' => 'Later', 'artist_id' => $unannounced->id, 'released_on' => '2027-01-15']);
    releaseThatIsOut($label, ['name' => 'Also later', 'artist_id' => $release->artist_id, 'released_on' => '2027-01-15']);
    $token = apiToken($label, ApiAccess::Website);

    withApiToken($token)->getJson('/api/v1/website/artists')
        ->assertOk()
        ->assertJsonPath('data.*.name', ['Credited Artist', 'Example Artist']);

    withApiToken($token)->getJson("/api/v1/website/artists/{$release->artist_id}")
        ->assertOk()
        ->assertJsonPath('data.name', 'Example Artist')
        ->assertJsonPath('data.image', null)
        ->assertJsonPath('data.releases.*.name', ['Out']);

    withApiToken($token)->getJson("/api/v1/website/artists/{$unannounced->id}")->assertNotFound();
    withApiToken($token)->getJson("/api/v1/website/artists/{$remixer->id}")->assertNotFound();
});

test('the label endpoint names the label and counts what is public', function () {
    $label = Label::factory()->create(['name' => 'Example Records']);
    releaseThatIsOut($label);

    withApiToken(apiToken($label, ApiAccess::Website))->getJson('/api/v1/website')
        ->assertOk()
        ->assertExactJson(['data' => ['name' => 'Example Records', 'releases' => 1, 'artists' => 1]]);
});

test('the website endpoints need a token', function () {
    $this->getJson('/api/v1/website/releases')->assertUnauthorized();
});

test('a page on another address may ask from the browser', function () {
    $label = Label::factory()->create();

    withApiToken(apiToken($label, ApiAccess::Website))
        ->withHeader('Origin', 'https://example-records.test')
        ->getJson('/api/v1/website/releases')
        ->assertOk()
        ->assertHeader('Access-Control-Allow-Origin', '*');
});

test('the cover of a public release opens under its signed address without a token', function () {
    $label = Label::factory()->create();
    $release = releaseThatIsOut($label);
    Storage::disk('local')->put('releases/cover.jpg', UploadedFile::fake()->image('cover.jpg', 800, 800)->getContent());
    $cover = ReleaseFile::factory()->create(['label_id' => $label->id, 'release_id' => $release->id, 'kind' => ReleaseFileKind::Cover, 'path' => 'releases/cover.jpg', 'original_name' => 'cover.jpg', 'mime_type' => 'image/jpeg']);

    $address = withApiToken(apiToken($label, ApiAccess::Website))->getJson("/api/v1/website/releases/{$release->id}")->json('data.cover.medium');

    expect($address)->toBe(URL::signedRoute('api.website.cover', ['release' => $release->id, 'size' => 'medium', 'v' => $cover->id]));

    $image = $this->get($address)->assertOk()->assertHeader('Content-Type', 'image/jpeg');

    expect($image->headers->get('Cache-Control'))->toContain('public')
        ->and(getimagesizefromstring($image->streamedContent())[0])->toBe(600);
});

test('the cover of a public release is made from a cover kept in a bucket and sent from the server', function () {
    config(['filesystems.disks.s3.driver' => 's3']);
    $label = Label::factory()->create();
    $release = releaseThatIsOut($label);
    Storage::disk('s3')->put('releases/cover.jpg', UploadedFile::fake()->image('cover.jpg', 800, 800)->getContent());
    ReleaseFile::factory()->create(['label_id' => $label->id, 'release_id' => $release->id, 'kind' => ReleaseFileKind::Cover, 'disk' => 's3', 'path' => 'releases/cover.jpg', 'original_name' => 'cover.jpg', 'mime_type' => 'image/jpeg']);

    $image = $this->get(URL::signedRoute('api.website.cover', ['release' => $release->id, 'size' => 'medium']));

    $image->assertOk();
    expect(getimagesizefromstring($image->streamedContent())[0])->toBe(600);
});

test('a smaller copy of a picture marked for the website is made from a picture kept in a bucket and sent from the server', function () {
    config(['filesystems.disks.s3.driver' => 's3']);
    $label = Label::factory()->create();
    $release = releaseThatIsOut($label);
    Storage::disk('s3')->put('artists/press.jpg', UploadedFile::fake()->image('press.jpg', 1600, 1200)->getContent());
    $photo = ArtistFile::factory()->public()->create(['label_id' => $label->id, 'artist_id' => $release->artist_id, 'disk' => 's3', 'path' => 'artists/press.jpg', 'original_name' => 'press.jpg']);

    $image = $this->get(URL::signedRoute('api.website.artist-file-image', ['artist_file' => $photo->id, 'size' => 'medium']));

    $image->assertOk();
    expect(getimagesizefromstring($image->streamedContent())[0])->toBe(600);
});

test('a cover address without its signature gets 403, and one of a release no longer public 404', function () {
    $label = Label::factory()->create();
    $release = releaseThatIsOut($label);
    Storage::disk('local')->put('releases/cover.jpg', UploadedFile::fake()->image('cover.jpg', 800, 800)->getContent());
    ReleaseFile::factory()->create(['label_id' => $label->id, 'release_id' => $release->id, 'kind' => ReleaseFileKind::Cover, 'path' => 'releases/cover.jpg', 'original_name' => 'cover.jpg', 'mime_type' => 'image/jpeg']);
    $address = URL::signedRoute('api.website.cover', ['release' => $release->id, 'size' => 'medium']);

    $this->get("/api/v1/website/releases/{$release->id}/cover-medium.jpg")->assertForbidden();
    $this->get(str_replace('cover-medium', 'cover-large', $address))->assertForbidden();

    $release->update(['released_on' => '2027-01-15']);

    $this->get($address)->assertNotFound();
});

test('the picture of an artist opens under its signed address only while the artist has a public release', function () {
    $label = Label::factory()->create();
    $release = releaseThatIsOut($label);
    Storage::disk('local')->put('artists/picture.jpg', UploadedFile::fake()->image('picture.jpg')->getContent());
    $release->artist->update(['image_path' => 'local:artists/picture.jpg']);

    $address = withApiToken(apiToken($label, ApiAccess::Website))->getJson("/api/v1/website/artists/{$release->artist_id}")->json('data.image');

    $this->get($address)->assertOk();
    $this->get("/api/v1/website/artists/{$release->artist_id}/image")->assertForbidden();

    $release->update(['released_on' => '2027-01-15']);

    $this->get($address)->assertNotFound();
});

test('an artist comes with the profile the label wrote and the files it marked for the website', function () {
    $label = Label::factory()->create();
    $release = releaseThatIsOut($label, ['name' => 'Out', 'catalog_number' => 'EX001']);
    $release->artist->update([
        'slug' => 'example-artist',
        'on_roster' => true,
        'bio' => 'Makes example music.',
        'links' => [['label' => null, 'url' => 'https://www.instagram.com/example'], ['label' => 'Homepage', 'url' => 'https://artist.example.com']],
        'booking_contact' => 'Example Booking',
        'booking_email' => 'booking@example.com',
        'promo_email' => 'promo@example.com',
        'notes' => 'Never shown to anyone outside.',
    ]);
    $photo = ArtistFile::factory()->public()->create(['label_id' => $label->id, 'artist_id' => $release->artist_id, 'original_name' => 'press.jpg']);
    $rider = ArtistFile::factory()->public()->create(['label_id' => $label->id, 'artist_id' => $release->artist_id, 'kind' => ArtistFileKind::Rider, 'original_name' => 'rider.pdf', 'mime_type' => 'application/pdf', 'size' => 2048]);
    ArtistFile::factory()->create(['label_id' => $label->id, 'artist_id' => $release->artist_id, 'original_name' => 'private-contract.pdf']);

    $artist = withApiToken(apiToken($label, ApiAccess::Website))->getJson('/api/v1/website/artists/example-artist')->assertOk();

    $artist->assertJsonPath('data.releases.*.name', ['Out']);
    expect(json_encode($artist->json()))->not->toContain('Never shown')->not->toContain('private-contract');
    expect(collect($artist->json('data'))->except('releases')->all())->toBe([
        'id' => $release->artist_id,
        'name' => 'Example Artist',
        'slug' => 'example-artist',
        'on_roster' => true,
        'alias_of' => null,
        'spotify_id' => null,
        'image' => null,
        'bio' => 'Makes example music.',
        'links' => [
            ['label' => 'Instagram', 'url' => 'https://www.instagram.com/example', 'platform' => 'instagram'],
            ['label' => 'Homepage', 'url' => 'https://artist.example.com', 'platform' => 'other'],
        ],
        'booking' => ['contact' => 'Example Booking', 'email' => 'booking@example.com'],
        'promo_email' => 'promo@example.com',
        'files' => [
            [
                'id' => $photo->id, 'kind' => 'photo', 'name' => 'press.jpg', 'mime_type' => 'image/jpeg', 'size' => 1024,
                'url' => URL::signedRoute('api.website.artist-file', ['artist_file' => $photo->id]),
                'images' => collect(['thumb', 'medium', 'share', 'large'])->mapWithKeys(fn (string $size): array => [$size => URL::signedRoute('api.website.artist-file-image', ['artist_file' => $photo->id, 'size' => $size])])->all(),
            ],
            [
                'id' => $rider->id, 'kind' => 'rider', 'name' => 'rider.pdf', 'mime_type' => 'application/pdf', 'size' => 2048,
                'url' => URL::signedRoute('api.website.artist-file', ['artist_file' => $rider->id]),
                'images' => null,
            ],
        ],
    ]);
});

test('an artist is found by number or by address, and a list names no profile', function () {
    $label = Label::factory()->create();
    $release = releaseThatIsOut($label);
    $release->artist->update(['slug' => 'example-artist', 'bio' => 'Makes example music.']);
    $token = apiToken($label, ApiAccess::Website);

    withApiToken($token)->getJson("/api/v1/website/artists/{$release->artist_id}")->assertOk()->assertJsonPath('data.slug', 'example-artist');
    withApiToken($token)->getJson('/api/v1/website/artists/example-artist')->assertOk()->assertJsonPath('data.id', $release->artist_id);
    withApiToken($token)->getJson('/api/v1/website/artists/someone-else')->assertNotFound();
    withApiToken($token)->getJson('/api/v1/website/artists')->assertOk()->assertJsonMissingPath('data.0.bio')->assertJsonMissingPath('data.0.files');
});

test('an artist on the roster is shown before their first release, and the list can be narrowed to the roster', function () {
    $label = Label::factory()->create();
    releaseThatIsOut($label);
    Artist::factory()->create(['label_id' => $label->id, 'name' => 'Newly Signed', 'on_roster' => true]);
    Artist::factory()->create(['label_id' => $label->id, 'name' => 'Nobody Yet']);
    Artist::factory()->create(['label_id' => Label::factory(), 'name' => 'Roster Of Another Label', 'on_roster' => true]);
    $token = apiToken($label, ApiAccess::Website);

    withApiToken($token)->getJson('/api/v1/website/artists')->assertOk()->assertJsonPath('data.*.name', ['Example Artist', 'Newly Signed']);
    withApiToken($token)->getJson('/api/v1/website/artists?roster=1')->assertOk()->assertJsonPath('data.*.name', ['Newly Signed']);
});

test('a file marked for the website opens under its signed address without a token, a picture in place and anything else as a download', function () {
    $label = Label::factory()->create();
    $release = releaseThatIsOut($label);
    Storage::disk('local')->put('artists/press.jpg', UploadedFile::fake()->image('press.jpg', 1600, 1200)->getContent());
    Storage::disk('local')->put('artists/rider.pdf', '%PDF-1.4 example');
    $photo = ArtistFile::factory()->public()->create(['label_id' => $label->id, 'artist_id' => $release->artist_id, 'path' => 'artists/press.jpg', 'original_name' => 'press.jpg']);
    $rider = ArtistFile::factory()->public()->create(['label_id' => $label->id, 'artist_id' => $release->artist_id, 'kind' => ArtistFileKind::Rider, 'path' => 'artists/rider.pdf', 'original_name' => 'rider.pdf', 'mime_type' => 'application/pdf']);

    $files = withApiToken(apiToken($label, ApiAccess::Website))->getJson("/api/v1/website/artists/{$release->artist_id}")->json('data.files');
    Auth::forgetGuards();

    $picture = $this->get($files[0]['url'])->assertOk()->assertHeader('Content-Type', 'image/jpeg');
    expect($picture->headers->get('Content-Disposition'))->toStartWith('inline');

    $download = $this->get($files[1]['url'])->assertOk()->assertHeader('Content-Type', 'application/pdf')->assertHeader('X-Content-Type-Options', 'nosniff');
    expect($download->headers->get('Content-Disposition'))->toStartWith('attachment')
        ->and($download->streamedContent())->toBe('%PDF-1.4 example');

    expect(getimagesizefromstring($this->get($files[0]['images']['medium'])->assertOk()->streamedContent())[0])->toBe(600);
    $this->get(URL::signedRoute('api.website.artist-file-image', ['artist_file' => $rider->id, 'size' => 'medium']))->assertNotFound();
    $this->get("/api/v1/website/artist-files/{$photo->id}")->assertForbidden();
});

test('a file opens under no address unless it is marked for the website and its artist is shown there', function (Closure $change) {
    $label = Label::factory()->create();
    $release = releaseThatIsOut($label);
    Storage::disk('local')->put('artists/press.jpg', UploadedFile::fake()->image('press.jpg')->getContent());
    $file = ArtistFile::factory()->public()->create(['label_id' => $label->id, 'artist_id' => $release->artist_id, 'path' => 'artists/press.jpg']);
    $address = URL::signedRoute('api.website.artist-file', ['artist_file' => $file->id]);
    $smaller = URL::signedRoute('api.website.artist-file-image', ['artist_file' => $file->id, 'size' => 'thumb']);

    $this->get($address)->assertOk();

    $change($file, $release);

    $this->get($address)->assertNotFound();
    $this->get($smaller)->assertNotFound();
})->with([
    'no longer marked for the website' => [fn (ArtistFile $file, Release $release) => $file->update(['is_public' => false])],
    'its artist has no public release any more' => [fn (ArtistFile $file, Release $release) => $release->update(['released_on' => '2027-01-15'])],
]);
