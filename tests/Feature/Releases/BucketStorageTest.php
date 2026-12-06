<?php

use App\Enums\AudioPreviewStatus;
use App\Enums\ReleaseFileKind;
use App\Models\DataImport;
use App\Models\Label;
use App\Models\Release;
use App\Models\ReleaseFile;
use App\Models\Transaction;
use App\Services\Imports\ImportRunner;
use App\Services\Releases\ReleaseImageSize;
use App\Services\Releases\ReleaseImageVariants;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('s3');
    config(['filesystems.disks.s3.driver' => 's3']);
});

test('an upload goes to the configured disk and the file remembers it', function () {
    config(['royalties.storage.disk' => 's3']);
    $label = Label::factory()->create();
    $release = Release::factory()->create(['label_id' => $label->id]);

    $this->actingAs(labelAdmin($label))
        ->post(route('release-files.store', $release->id), ['file' => UploadedFile::fake()->create('notes.txt', 4, 'text/plain')])
        ->assertSessionHasNoErrors();

    $file = ReleaseFile::query()->withoutGlobalScopes()->sole();

    expect($file->disk)->toBe('s3');
    Storage::disk('s3')->assertExists($file->path);
    Storage::disk('local')->assertMissing($file->path);
});

test('a file in a bucket is served by a short-lived link instead of through the server', function () {
    $label = Label::factory()->create();
    $file = ReleaseFile::factory()->create(['label_id' => $label->id, 'release_id' => Release::factory()->create(['label_id' => $label->id]), 'disk' => 's3', 'path' => 'releases/example.pdf', 'mime_type' => 'application/pdf', 'original_name' => 'Example.pdf']);
    Storage::disk('s3')->put('releases/example.pdf', 'example');

    $response = $this->actingAs(labelAdmin($label))->get(route('release-files.show', $file->id));

    $response->assertRedirect();

    expect($response->headers->get('Location'))->toContain('releases/example.pdf')->toContain('expiration=')
        ->and($response->headers->get('Cache-Control'))->toContain('no-store');
});

test('a file in the bucket of another label is not handed out', function () {
    $file = ReleaseFile::factory()->create(['disk' => 's3', 'path' => 'releases/example.pdf']);
    Storage::disk('s3')->put('releases/example.pdf', 'example');

    $this->actingAs(labelAdmin(Label::factory()->create()))->get(route('release-files.show', $file->id))->assertNotFound();
});

test('a smaller size of an image in a bucket is made from a download and kept on the server, in place of the one an earlier version kept in the bucket', function () {
    $file = ReleaseFile::factory()->create(['disk' => 's3', 'path' => 'releases/cover.jpg', 'mime_type' => 'image/jpeg', 'kind' => ReleaseFileKind::Cover]);
    Storage::disk('s3')->put('releases/cover.jpg', UploadedFile::fake()->image('cover.jpg', 1200, 1200)->getContent());
    Storage::disk('s3')->put("releases/thumbs/{$file->id}-thumb-0123456789abcdef.jpg", 'kept by an earlier version');

    $variant = app(ReleaseImageVariants::class)->path($file, ReleaseImageSize::Thumb);

    expect($variant)->toStartWith("releases/thumbs/{$file->id}-thumb-")
        ->and(getimagesizefromstring(Storage::disk('local')->get($variant))[0])->toBe(96);
    expect(Storage::disk('s3')->allFiles())->toBe(['releases/cover.jpg']);
});

test('a smaller size that is kept on the server is sent without a request to the bucket', function () {
    $label = Label::factory()->create();
    $file = ReleaseFile::factory()->create(['label_id' => $label->id, 'release_id' => Release::factory()->create(['label_id' => $label->id]), 'disk' => 's3', 'path' => 'releases/cover.jpg', 'mime_type' => 'image/jpeg', 'kind' => ReleaseFileKind::Cover]);
    Storage::disk('s3')->put('releases/cover.jpg', UploadedFile::fake()->image('cover.jpg', 300, 300)->getContent());
    $address = route('release-files.show', [$file->id, 'size' => 'thumb']);
    $this->actingAs(labelAdmin($label))->get($address)->assertOk();
    // From here on any request to the bucket fails.
    Storage::set('s3', Mockery::mock(Filesystem::class));

    $response = $this->get($address);

    $response->assertOk()->assertHeader('Content-Type', 'image/jpeg');
    expect((string) $response->headers->get('Cache-Control'))->toContain('private')->toContain('max-age=86400')->not->toContain('no-store');
});

test('deleting an image in a bucket removes its smaller sizes from the server and those an earlier version kept in the bucket', function () {
    $file = ReleaseFile::factory()->create(['disk' => 's3', 'path' => 'releases/cover.jpg', 'mime_type' => 'image/jpeg', 'kind' => ReleaseFileKind::Cover]);
    Storage::disk('s3')->put('releases/cover.jpg', UploadedFile::fake()->image('cover.jpg', 300, 300)->getContent());
    Storage::disk('s3')->put("releases/thumbs/{$file->id}-medium-0123456789abcdef.jpg", 'kept by an earlier version');
    app(ReleaseImageVariants::class)->path($file, ReleaseImageSize::Thumb);

    $file->delete();

    expect(Storage::disk('s3')->allFiles())->toBe([]);
    expect(Storage::disk('local')->allFiles())->toBe([]);
});

test('a statement stored in a bucket is imported, and one uploaded before the move is still found on the server', function (string $storedOn) {
    config(['royalties.storage.disk' => 's3']);
    $label = currentLabel(['currency' => 'EUR']);
    Storage::disk($storedOn)->put('imports/example.csv', "date,total,release name\n2026-03-31,12.50,Example Release\n");

    $import = app(ImportRunner::class)->run(DataImport::factory()->create([
        'label_id' => $label->id, 'importer' => 'template', 'status' => 'pending', 'file_path' => 'imports/example.csv',
    ]), $label);

    expect($import->transactions_count)->toBe(1)
        ->and(Transaction::query()->sole()->total)->toBe('12.500000000000000');
})->with(['s3', 'local']);

test('moving copies release files, playback copies and statements to the bucket and keeps the originals', function () {
    $file = ReleaseFile::factory()->create([
        'disk' => 'local', 'path' => 'releases/1/master.wav', 'preview_path' => 'previews/1/master.mp3', 'preview_status' => AudioPreviewStatus::Ready,
        'stream_path' => 'previews/1/master.webm',
    ]);
    $gone = ReleaseFile::factory()->create(['disk' => 'local', 'path' => 'releases/1/gone.wav']);
    DataImport::factory()->create(['file_path' => 'imports/1/statement.csv']);
    Storage::disk('local')->put('releases/1/master.wav', 'master');
    Storage::disk('local')->put('previews/1/master.mp3', 'preview');
    Storage::disk('local')->put('imports/1/statement.csv', 'statement');

    $this->artisan('royalties:move-files', ['--to' => 's3'])
        ->expectsOutputToContain('Copied 1 release file and 1 statement file to [s3]. Missing at the source: 1. Failed: 0.')
        ->assertSuccessful();

    expect($file->refresh()->disk)->toBe('s3')
        // The WebM copy of a listening link stays behind and is made again where the file is now.
        ->and($file->stream_path)->toBeNull()
        ->and($gone->refresh()->disk)->toBe('local')
        ->and(Storage::disk('s3')->get('releases/1/master.wav'))->toBe('master')
        ->and(Storage::disk('s3')->get('previews/1/master.mp3'))->toBe('preview')
        ->and(Storage::disk('s3')->get('imports/1/statement.csv'))->toBe('statement');
    Storage::disk('local')->assertExists('releases/1/master.wav');
});

test('a dry run of a move changes nothing', function () {
    $file = ReleaseFile::factory()->create(['disk' => 'local', 'path' => 'releases/1/master.wav']);
    Storage::disk('local')->put('releases/1/master.wav', 'master');

    $this->artisan('royalties:move-files', ['--to' => 's3', '--dry-run' => true])
        ->expectsOutputToContain('Would copy 1 release file')
        ->assertSuccessful();

    expect($file->refresh()->disk)->toBe('local');
    Storage::disk('s3')->assertMissing('releases/1/master.wav');
});

test('a move needs a disk that exists', function () {
    $this->artisan('royalties:move-files', ['--to' => 'nowhere'])->assertFailed();
});
