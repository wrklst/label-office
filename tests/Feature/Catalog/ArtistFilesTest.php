<?php

use App\Enums\ArtistFileKind;
use App\Enums\LabelRole;
use App\Models\Artist;
use App\Models\ArtistFile;
use App\Models\Label;
use App\Models\Payee;
use App\Models\Release;
use App\Models\ReleaseFile;
use App\Models\User;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    Storage::fake('local');
    $this->label = Label::factory()->create();
    $this->artist = Artist::factory()->create(['label_id' => $this->label->id, 'name' => 'Example Artist']);
    $this->actingAs(labelAdmin($this->label));
});

function storedArtistFile(Artist $artist, array $attributes = [], string $contents = 'file contents'): ArtistFile
{
    $file = ArtistFile::factory()->create(['label_id' => $artist->label_id, 'artist_id' => $artist->id, ...$attributes]);
    Storage::disk('local')->put($file->path, $contents);

    return $file;
}

test('an uploaded file is kept with the artist on the private disk, under an unguessable name and not for a website', function () {
    $this->post(route('artist-files.store', $this->artist), ['file' => UploadedFile::fake()->create('Press shot.jpg', 20, 'image/jpeg')])
        ->assertSessionHasNoErrors();

    $file = ArtistFile::query()->withoutGlobalScopes()->sole();

    expect($file->original_name)->toBe('Press shot.jpg')
        ->and($file->artist_id)->toBe($this->artist->id)
        ->and($file->label_id)->toBe($this->label->id)
        ->and($file->is_public)->toBeFalse()
        ->and($file->path)->toStartWith("artists/{$this->label->id}/{$this->artist->id}/")
        ->and($file->path)->not->toContain('Press')
        ->and($file->checksum)->toHaveLength(64);

    Storage::disk('local')->assertExists($file->path);
    Storage::disk('public')->assertMissing($file->path);
});

test('an uploaded file is typed by what it is unless a type is chosen', function (string $name, string $mimeType, ?string $chosen, ArtistFileKind $expected) {
    $this->post(route('artist-files.store', $this->artist), ['file' => UploadedFile::fake()->create($name, 20, $mimeType), 'kind' => $chosen])
        ->assertSessionHasNoErrors();

    expect(ArtistFile::query()->withoutGlobalScopes()->sole()->kind)->toBe($expected);
})->with([
    'an image' => ['photo.png', 'image/png', null, ArtistFileKind::Photo],
    'a video' => ['live.mp4', 'video/mp4', null, ArtistFileKind::Video],
    'a text' => ['biography.pdf', 'application/pdf', null, ArtistFileKind::Document],
    'anything else' => ['stems.zip', 'application/zip', null, ArtistFileKind::Other],
    'a chosen type' => ['hospitality.pdf', 'application/pdf', 'rider', ArtistFileKind::Rider],
]);

test('files that could run in a browser or on a server are refused', function (string $name) {
    $this->post(route('artist-files.store', $this->artist), ['file' => UploadedFile::fake()->create($name, 5)])
        ->assertSessionHasErrors(['file' => 'Files of this type cannot be stored here.']);

    $this->assertDatabaseCount('artist_files', 0);
})->with(['shell.php', 'page.html', 'logo.svg']);

test('an upload of an unknown type is refused', function () {
    $this->post(route('artist-files.store', $this->artist), ['file' => UploadedFile::fake()->create('photo.jpg', 5, 'image/jpeg'), 'kind' => 'passport'])
        ->assertSessionHasErrors('kind');

    $this->assertDatabaseCount('artist_files', 0);
});

test('an image is shown in place and any other file, or any file on request, is sent as a download', function () {
    $photo = storedArtistFile($this->artist, ['original_name' => 'Press shot.jpg', 'mime_type' => 'image/jpeg']);
    $rider = storedArtistFile($this->artist, ['kind' => 'rider', 'original_name' => 'Rider.pdf', 'mime_type' => 'application/pdf', 'path' => 'artists/example/rider.pdf']);

    $shown = $this->get(route('artist-files.show', $photo->id))->assertOk()->assertHeader('Content-Type', 'image/jpeg');
    expect($shown->headers->get('Content-Disposition'))->toStartWith('inline')
        ->and($shown->headers->get('Cache-Control'))->toContain('no-store');

    $this->get(route('artist-files.show', ['artist_file' => $photo->id, 'download' => 1]))->assertOk()->assertDownload('Press shot.jpg');
    $this->get(route('artist-files.show', $rider->id))->assertOk()->assertDownload('Rider.pdf')->assertHeader('Content-Type', 'application/octet-stream');
});

test('an image of an artist is sent in a small size for the list', function () {
    $photo = storedArtistFile($this->artist, ['original_name' => 'Press shot.png', 'mime_type' => 'image/png', 'path' => 'artists/example/photo.png'], UploadedFile::fake()->image('photo.png', 400, 300)->getContent());

    $this->get(route('artist-files.show', ['artist_file' => $photo->id, 'size' => 'thumb']))->assertOk()->assertHeader('Content-Type', 'image/jpeg');

    expect(Storage::disk('local')->files('artists/example/thumbs'))->toHaveCount(1);

    $photo->delete();

    expect(Storage::disk('local')->files('artists/example/thumbs'))->toBeEmpty();
})->skip(! extension_loaded('gd'), 'Needs the GD extension.');

test('a small size of an image kept in a bucket is sent from the server, and again without a request to the bucket', function () {
    config(['filesystems.disks.s3.driver' => 's3']);
    $photo = ArtistFile::factory()->create(['label_id' => $this->label->id, 'artist_id' => $this->artist->id, 'disk' => 's3', 'path' => 'artists/example/photo.jpg']);
    Storage::disk('s3')->put('artists/example/photo.jpg', UploadedFile::fake()->image('photo.jpg', 400, 300)->getContent());
    $address = route('artist-files.show', ['artist_file' => $photo->id, 'size' => 'thumb']);
    $this->get($address)->assertOk();
    // From here on any request to the bucket fails.
    Storage::set('s3', Mockery::mock(Filesystem::class));

    $response = $this->get($address);

    $response->assertOk()->assertHeader('Content-Type', 'image/jpeg');
    expect(Storage::disk('local')->files('artists/example/thumbs'))->toHaveCount(1);
})->skip(! extension_loaded('gd'), 'Needs the GD extension.');

test('a file is given another type or marked for a website, one without the other', function () {
    $file = storedArtistFile($this->artist);

    $this->patch(route('artist-files.update', $file->id), ['kind' => 'banner'])->assertSessionHasNoErrors();
    expect($file->refresh()->kind)->toBe(ArtistFileKind::Banner)->and($file->is_public)->toBeFalse();

    $this->patch(route('artist-files.update', $file->id), ['is_public' => true])->assertSessionHasNoErrors();
    expect($file->refresh()->is_public)->toBeTrue()->and($file->kind)->toBe(ArtistFileKind::Banner);

    $this->patch(route('artist-files.update', $file->id), ['kind' => 'passport'])->assertSessionHasErrors('kind');
    expect($file->refresh()->kind)->toBe(ArtistFileKind::Banner);
});

test('files of an artist are out of reach for other labels, payees and guests', function () {
    $file = storedArtistFile($this->artist);

    $this->actingAs(labelAdmin(Label::factory()->create()));
    $this->get(route('artist-files.show', $file->id))->assertNotFound();
    $this->patch(route('artist-files.update', $file->id), ['is_public' => true])->assertNotFound();
    $this->delete(route('artist-files.destroy', $file->id))->assertNotFound();
    $this->post(route('artist-files.store', $this->artist), ['file' => UploadedFile::fake()->create('photo.jpg', 5, 'image/jpeg')])->assertNotFound();

    $payeeUser = User::factory()->create(['current_label_id' => $this->label->id]);
    $this->label->users()->attach($payeeUser, ['role' => LabelRole::Payee->value, 'payee_id' => Payee::factory()->create(['label_id' => $this->label->id])->id]);
    $this->actingAs($payeeUser)->get(route('artist-files.show', $file->id))->assertRedirect(route('portal.index'));

    auth()->logout();
    $this->get(route('artist-files.show', $file->id))->assertRedirect(route('login'));

    expect($file->refresh()->is_public)->toBeFalse();
    $this->assertDatabaseCount('artist_files', 1);
    Storage::disk('local')->assertExists($file->path);
});

test('deleting a file or its artist removes the stored file, and the picture of the artist with them', function () {
    $first = storedArtistFile($this->artist, ['path' => 'artists/example/first.jpg']);
    $second = storedArtistFile($this->artist, ['path' => 'artists/example/second.jpg']);
    Storage::disk('local')->put('artists/example/picture.jpg', 'picture');
    $this->artist->update(['image_path' => 'local:artists/example/picture.jpg']);

    $this->delete(route('artist-files.destroy', $first->id))->assertSessionHasNoErrors();
    Storage::disk('local')->assertMissing($first->path);
    Storage::disk('local')->assertExists($second->path);

    $this->delete(route('artists.destroy', $this->artist->id));
    Storage::disk('local')->assertMissing($second->path);
    Storage::disk('local')->assertMissing('artists/example/picture.jpg');
    $this->assertDatabaseCount('artist_files', 0);
});

test('the artist page lists the files without saying where they are stored', function () {
    storedArtistFile($this->artist, ['kind' => 'banner', 'is_public' => true, 'original_name' => 'Banner.jpg']);
    storedArtistFile(Artist::factory()->create(['label_id' => $this->label->id]));

    $this->get(route('artists.show', $this->artist->id))->assertInertia(fn (Assert $page) => $page
        ->has('files', 1)
        ->where('files.0.original_name', 'Banner.jpg')
        ->where('files.0.kind', 'banner')
        ->where('files.0.is_public', true)
        ->where('files.0.is_image', true)
        ->missing('files.0.path')
        ->missing('files.0.disk')
        ->has('fileKinds', count(ArtistFileKind::cases()))
        ->where('fileKinds.0', ['value' => 'photo', 'label' => 'Press photo']));
});

test('an image stored with the artist becomes their picture as a reduced copy of its own, which stays when the file is deleted', function () {
    $photo = storedArtistFile($this->artist, ['original_name' => 'Press shot.png', 'mime_type' => 'image/png', 'path' => 'artists/example/photo.png'], UploadedFile::fake()->image('photo.png', 1600, 900)->getContent());
    $profile = route('artists.show', ['artist' => $this->artist->id, 'tab' => 'profile']);

    $this->from($profile)->post(route('artists.image.store', $this->artist), ['artist_file' => $photo->id])->assertRedirect($profile);

    [$disk, $path] = explode(':', $this->artist->refresh()->image_path, 2);

    expect($path)->not->toBe($photo->path)
        ->and($path)->toStartWith("artists/{$this->label->id}/")
        ->and(getimagesizefromstring(Storage::disk($disk)->get($path))[0])->toBe(1200);

    $this->delete(route('artist-files.destroy', $photo));

    Storage::disk('local')->assertMissing($photo->path);
    $this->get(route('artists.image.show', $this->artist))->assertOk();
})->skip(! extension_loaded('gd'), 'Needs the GD extension.');

test('an image kept in a bucket becomes the picture of the artist as a reduced copy', function () {
    config(['filesystems.disks.s3.driver' => 's3']);
    $photo = ArtistFile::factory()->create(['label_id' => $this->label->id, 'artist_id' => $this->artist->id, 'disk' => 's3', 'mime_type' => 'image/png', 'path' => 'artists/example/photo.png']);
    Storage::disk('s3')->put('artists/example/photo.png', UploadedFile::fake()->image('photo.png', 1600, 900)->getContent());

    $this->post(route('artists.image.store', $this->artist), ['artist_file' => $photo->id])->assertRedirect();

    [$disk, $path] = explode(':', (string) $this->artist->refresh()->image_path, 2);
    expect(getimagesizefromstring(Storage::disk($disk)->get($path))[0])->toBe(1200);
})->skip(! extension_loaded('gd'), 'Needs the GD extension.');

test('a file of another artist is not found as a picture, and a file that is no image is refused', function () {
    $theirs = storedArtistFile(Artist::factory()->create(['label_id' => $this->label->id]), ['mime_type' => 'image/png']);
    $rider = storedArtistFile($this->artist, ['original_name' => 'Rider.pdf', 'mime_type' => 'application/pdf']);

    $this->post(route('artists.image.store', $this->artist), ['artist_file' => $theirs->id])->assertNotFound();
    $this->post(route('artists.image.store', $this->artist), ['artist_file' => $rider->id])->assertSessionHasErrors('artist_file');

    expect($this->artist->refresh()->image_path)->toBeNull();
});

test('a picture taken from a file as it is gets the ending of its type, never that of its name, and cannot act as a page', function () {
    // The start of a PNG and then markup: it reads as a PNG and cannot be reduced, under a name a bucket would serve as a web page.
    $header = 'IHDR'.pack('NNCCCCC', 64, 64, 8, 2, 0, 0, 0);
    $contents = "\x89PNG\r\n\x1a\n".pack('N', 13).$header.pack('N', crc32($header))."<script>document.title = 'not a picture'</script>";

    // A real file, so its type is read off its content as for an upload from a browser; a faked one reports the type of its name.
    file_put_contents($temporary = (string) tempnam(sys_get_temp_dir(), 'png'), $contents);

    $this->post(route('artist-files.store', $this->artist), ['file' => new UploadedFile($temporary, 'press.shtml', test: true)])
        ->assertSessionHasNoErrors();
    $file = ArtistFile::query()->sole();

    $this->post(route('artists.image.store', $this->artist), ['artist_file' => $file->id])->assertRedirect();

    [, $path] = explode(':', (string) $this->artist->refresh()->image_path, 2);

    expect($file->mime_type)->toBe('image/png')
        ->and($file->path)->toEndWith('.shtml')
        ->and($path)->toEndWith('.png');

    $this->get(route('artists.image.show', $this->artist))->assertOk()->assertHeader('Content-Security-Policy', "default-src 'none'; sandbox");
});

function storedCover(Release $release, array $attributes = []): ReleaseFile
{
    $cover = ReleaseFile::factory()->create(['label_id' => $release->label_id, 'release_id' => $release->id, 'kind' => 'cover', 'original_name' => 'cover.png', 'mime_type' => 'image/png', 'path' => "releases/example/{$release->id}.png", ...$attributes]);
    Storage::disk('local')->put($cover->path, UploadedFile::fake()->image('cover.png', 600, 600)->getContent());

    return $cover;
}

test('the cover of a release the artist is on becomes their picture as a copy, and no other file of a release does', function () {
    $release = Release::factory()->create(['label_id' => $this->label->id, 'artist_id' => $this->artist->id]);
    $cover = storedCover($release);
    $artwork = storedCover($release, ['kind' => 'artwork', 'path' => 'releases/example/artwork.png']);
    $foreign = storedCover(Release::factory()->create(['label_id' => $this->label->id, 'artist_id' => Artist::factory()->create(['label_id' => $this->label->id])->id]));
    $profile = route('artists.show', ['artist' => $this->artist->id, 'tab' => 'profile']);

    $this->post(route('artists.image.store', $this->artist), ['release_file' => $artwork->id])->assertNotFound();
    $this->post(route('artists.image.store', $this->artist), ['release_file' => $foreign->id])->assertNotFound();

    expect($this->artist->refresh()->image_path)->toBeNull();

    $this->from($profile)->post(route('artists.image.store', $this->artist), ['release_file' => $cover->id])->assertRedirect($profile);

    [$disk, $path] = explode(':', $this->artist->refresh()->image_path, 2);

    expect($path)->not->toBe($cover->path)->and($path)->toStartWith("artists/{$this->label->id}/");
    Storage::disk($disk)->assertExists($path);
    Storage::disk('local')->assertExists($cover->path);
});

test('the artist page offers the covers of the releases the artist is on, the newest release first', function () {
    $older = storedCover(Release::factory()->create(['label_id' => $this->label->id, 'artist_id' => $this->artist->id, 'name' => 'Older Release', 'released_on' => '2023-05-01']));
    $newer = storedCover(Release::factory()->create(['label_id' => $this->label->id, 'artist_id' => $this->artist->id, 'name' => 'Newer Release', 'released_on' => '2024-05-01']));
    Release::factory()->create(['label_id' => $this->label->id, 'artist_id' => $this->artist->id, 'name' => 'Release Without Cover']);
    storedCover(Release::factory()->create(['label_id' => $this->label->id, 'artist_id' => Artist::factory()->create(['label_id' => $this->label->id])->id]));

    $this->get(route('artists.show', $this->artist))->assertInertia(fn (Assert $page) => $page->where('coverFiles', [
        ['id' => $newer->id, 'name' => 'Newer Release'],
        ['id' => $older->id, 'name' => 'Older Release'],
    ]));
});
