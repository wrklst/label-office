<?php

use App\Enums\LabelRole;
use App\Models\Artist;
use App\Models\Label;
use App\Models\Payee;
use App\Models\Release;
use App\Models\ReleaseFile;
use App\Models\Track;
use App\Models\User;
use App\Services\Releases\AudioTags;
use Illuminate\Process\Factory;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Symfony\Component\Process\ExecutableFinder;

beforeEach(function () {
    Storage::fake('local');
    // ffmpeg writes nothing here, so every file goes in as it is; the tests about tags stand in for it.
    Process::fake();
    $this->label = Label::factory()->create();
    $this->release = Release::factory()->create(['label_id' => $this->label->id, 'name' => 'Example Release']);
    $this->actingAs(labelAdmin($this->label));
});

function subvertTrack(Release $release, array $attributes = []): Track
{
    return Track::factory()->create(['label_id' => $release->label_id, 'release_id' => $release->id, ...$attributes]);
}

/**
 * Keep a file with the release. $bytes makes a file of that size
 * without writing its content, for the size limits.
 */
function subvertFile(Release $release, string $name, array $attributes = [], ?int $bytes = null): ReleaseFile
{
    $file = ReleaseFile::factory()->create([
        'label_id' => $release->label_id, 'release_id' => $release->id, 'kind' => 'audio', 'mime_type' => 'audio/wav',
        'original_name' => $name, 'path' => "releases/{$release->label_id}/{$release->id}/".fake()->uuid(), ...$attributes,
    ]);
    Storage::disk('local')->put($file->path, "contents of {$name}");

    if ($bytes !== null) {
        $handle = fopen(Storage::disk('local')->path($file->path), 'r+');
        ftruncate($handle, $bytes);
        fclose($handle);
    }

    return $file;
}

/**
 * Stand in for ffmpeg: write the tagged copy, by default one that names the file it was made of.
 */
function fakeTagging(?string $copy = null): void
{
    Process::fake(function (PendingProcess $process) use ($copy) {
        $source = $process->command[array_search('-i', $process->command, true) + 1];
        file_put_contents((string) last($process->command), $copy ?? 'tagged '.file_get_contents($source));

        return Process::result();
    });
}

/**
 * @return array<string, string> name in the archive => content
 */
function zipContents(TestResponse $response): array
{
    $zip = new ZipArchive;
    $zip->open($response->baseResponse->getFile()->getPathname());
    $contents = [];

    for ($index = 0; $index < $zip->numFiles; $index++) {
        $contents[(string) $zip->getNameIndex($index)] = (string) $zip->getFromIndex($index);
    }

    return $contents;
}

test('the Subvert ZIP holds the cover and one audio file per track, flat and in track order', function () {
    $this->release->update(['name' => 'Example: Release?', 'version' => 'Deluxe']);
    $second = subvertTrack($this->release, ['name' => 'Closing/Time', 'track_number' => 2, 'version' => 'Club Mix']);
    $first = subvertTrack($this->release, ['name' => 'Opening', 'track_number' => 1]);
    subvertFile($this->release, 'Front.PNG', ['kind' => 'cover', 'mime_type' => 'image/png']);
    subvertFile($this->release, 'two.FLAC', ['track_id' => $second->id]);
    subvertFile($this->release, 'one.wav', ['track_id' => $first->id]);
    subvertFile($this->release, 'unassigned.wav');
    subvertFile($this->release, 'One Sheet.pdf', ['kind' => 'document', 'mime_type' => 'application/pdf']);

    $response = $this->get(route('releases.subvert-package', $this->release))->assertOk()->assertHeader('Content-Type', 'application/zip');

    expect(zipContents($response))->toBe([
        'cover.png' => 'contents of Front.PNG',
        '01 Opening.wav' => 'contents of one.wav',
        '02 Closing Time (Club Mix).flac' => 'contents of two.FLAC',
    ])
        ->and($response->headers->get('Content-Disposition'))->toContain('filename="Example Release (Deluxe).zip"');
});

test('the files in the Subvert ZIP are stored without compression', function () {
    $track = subvertTrack($this->release, ['name' => 'Opening', 'track_number' => 1]);
    subvertFile($this->release, 'front.jpg', ['kind' => 'cover', 'mime_type' => 'image/jpeg']);
    subvertFile($this->release, 'one.wav', ['track_id' => $track->id], 50_000);

    $response = $this->get(route('releases.subvert-package', $this->release))->assertOk();

    $zip = new ZipArchive;
    $zip->open($response->baseResponse->getFile()->getPathname());

    expect($zip->statName('01 Opening.wav'))->toMatchArray(['size' => 50_000, 'comp_size' => 50_000, 'comp_method' => ZipArchive::CM_STORE]);
});

test('each track is sent in its best format, and in the newest file of that', function () {
    $track = subvertTrack($this->release, ['name' => 'Opening', 'track_number' => 1]);
    $other = subvertTrack($this->release, ['name' => 'Closing', 'track_number' => 2]);
    subvertFile($this->release, 'front.jpg', ['kind' => 'cover', 'mime_type' => 'image/jpeg']);
    subvertFile($this->release, 'old master.wav', ['track_id' => $track->id, 'created_at' => '2026-01-01 10:00:00']);
    subvertFile($this->release, 'new master.aiff', ['track_id' => $track->id, 'created_at' => '2026-03-01 10:00:00']);
    subvertFile($this->release, 'newest.mp3', ['track_id' => $track->id, 'mime_type' => 'audio/mpeg', 'created_at' => '2026-04-01 10:00:00']);
    subvertFile($this->release, 'only.mp3', ['track_id' => $other->id, 'mime_type' => 'audio/mpeg', 'created_at' => '2026-01-01 10:00:00']);
    subvertFile($this->release, 'newer.m4a', ['track_id' => $other->id, 'mime_type' => 'audio/mp4', 'created_at' => '2026-04-01 10:00:00']);

    $response = $this->get(route('releases.subvert-package', $this->release))->assertOk();

    expect(zipContents($response))->toBe([
        'cover.jpg' => 'contents of front.jpg',
        '01 Opening.aiff' => 'contents of new master.aiff',
        '02 Closing.mp3' => 'contents of only.mp3',
    ]);
});

test('tracks of a release with several discs carry the disc number first', function () {
    subvertFile($this->release, 'front.jpg', ['kind' => 'cover', 'mime_type' => 'image/jpeg']);

    foreach ([[2, 1, 'Third'], [1, 2, 'Second'], [1, 1, 'First']] as [$disc, $number, $name]) {
        $track = subvertTrack($this->release, ['name' => $name, 'disc_number' => $disc, 'track_number' => $number]);
        subvertFile($this->release, "{$name}.wav", ['track_id' => $track->id]);
    }

    $response = $this->get(route('releases.subvert-package', $this->release))->assertOk();

    expect(array_keys(zipContents($response)))->toBe(['cover.jpg', '1-01 First.wav', '1-02 Second.wav', '2-01 Third.wav']);
});

test('tracks without usable track numbers are numbered by their position', function () {
    subvertFile($this->release, 'front.jpg', ['kind' => 'cover', 'mime_type' => 'image/jpeg']);

    foreach ([[7, 'Numbered'], [null, 'Unnumbered']] as [$number, $name]) {
        $track = subvertTrack($this->release, ['name' => $name, 'track_number' => $number]);
        subvertFile($this->release, "{$name}.wav", ['track_id' => $track->id]);
    }

    $response = $this->get(route('releases.subvert-package', $this->release))->assertOk();

    expect(array_keys(zipContents($response)))->toBe(['cover.jpg', '01 Numbered.wav', '02 Unnumbered.wav']);
});

test('the Subvert ZIP is refused with every reason when the release is not ready', function () {
    $noAudio = subvertTrack($this->release, ['name' => 'Opening', 'track_number' => 1]);
    $wrongFormat = subvertTrack($this->release, ['name' => 'Closing', 'track_number' => 2]);
    subvertFile($this->release, 'closing.ogg', ['track_id' => $wrongFormat->id, 'mime_type' => 'audio/ogg']);

    $this->get(route('releases.subvert-package', $this->release))
        ->assertRedirect(route('releases.show', $this->release))
        ->assertSessionHasErrors(['subvert_package' => implode("\n", [
            'The release has no cover.',
            'Track 1 “Opening” has no audio file.',
            'Track 2 “Closing” only has audio Subvert does not accept (“closing.ogg”); it takes MP3, FLAC, WAV or AIFF.',
        ])]);
});

test('the Subvert ZIP is refused for a single reason', function (Closure $arrange, string $message) {
    $track = subvertTrack($this->release, ['name' => 'Opening', 'track_number' => 1]);
    $arrange($this->release, $track);

    $this->get(route('releases.subvert-package', $this->release))
        ->assertRedirect(route('releases.show', $this->release))
        ->assertSessionHasErrors(['subvert_package' => $message]);
})->with([
    'no cover' => [
        fn (Release $release, Track $track) => subvertFile($release, 'one.wav', ['track_id' => $track->id]),
        'The release has no cover.',
    ],
    'a cover of 10 MB' => [
        function (Release $release, Track $track): void {
            subvertFile($release, 'front.png', ['kind' => 'cover', 'mime_type' => 'image/png'], 10_000_000);
            subvertFile($release, 'one.wav', ['track_id' => $track->id]);
        },
        'The cover is 10.0 MB; Subvert accepts covers under 10 MB.',
    ],
    'a track without audio' => [
        fn (Release $release) => subvertFile($release, 'front.jpg', ['kind' => 'cover', 'mime_type' => 'image/jpeg']),
        'Track 1 “Opening” has no audio file.',
    ],
    'audio in a format Subvert does not take' => [
        function (Release $release, Track $track): void {
            subvertFile($release, 'front.jpg', ['kind' => 'cover', 'mime_type' => 'image/jpeg']);
            subvertFile($release, 'one.m4a', ['track_id' => $track->id, 'mime_type' => 'audio/mp4']);
        },
        'Track 1 “Opening” only has audio Subvert does not accept (“one.m4a”); it takes MP3, FLAC, WAV or AIFF.',
    ],
    'more than 2 GB in total' => [
        function (Release $release, Track $track): void {
            subvertFile($release, 'front.jpg', ['kind' => 'cover', 'mime_type' => 'image/jpeg']);
            subvertFile($release, 'one.wav', ['track_id' => $track->id], 1_200_000_000);
            subvertFile($release, 'two.wav', ['track_id' => subvertTrack($release, ['name' => 'Closing', 'track_number' => 2])->id], 900_000_000);
        },
        'The files add up to 2.10 GB; Subvert accepts ZIP files up to 2 GB.',
    ],
    'a stored file that is gone' => [
        function (Release $release, Track $track): void {
            subvertFile($release, 'front.jpg', ['kind' => 'cover', 'mime_type' => 'image/jpeg']);
            Storage::disk('local')->delete(subvertFile($release, 'one.wav', ['track_id' => $track->id])->path);
        },
        'The audio file “one.wav” of Track 1 “Opening” is missing from storage.',
    ],
]);

test('a release without tracks has nothing to send to Subvert', function () {
    subvertFile($this->release, 'front.jpg', ['kind' => 'cover', 'mime_type' => 'image/jpeg']);

    $this->get(route('releases.subvert-package', $this->release))
        ->assertSessionHasErrors(['subvert_package' => 'The release has no tracks.']);
});

test('a cover just under 10 MB is accepted', function () {
    $track = subvertTrack($this->release, ['name' => 'Opening', 'track_number' => 1]);
    subvertFile($this->release, 'front.png', ['kind' => 'cover', 'mime_type' => 'image/png'], 9_999_999);
    subvertFile($this->release, 'one.wav', ['track_id' => $track->id]);

    $this->get(route('releases.subvert-package', $this->release))->assertOk();
});

test('a cover of 10 MB or more is sent as a JPEG made from it, on the server or in a bucket', function (string $disk) {
    config(['filesystems.disks.s3.driver' => 's3']);
    $track = subvertTrack($this->release, ['name' => 'Opening', 'track_number' => 1]);
    subvertFile($this->release, 'one.wav', ['track_id' => $track->id]);
    $cover = subvertFile($this->release, 'Front.png', ['kind' => 'cover', 'mime_type' => 'image/png', 'disk' => $disk]);
    $image = imagecreatetruecolor(40, 40);
    ob_start();
    imagepng($image);
    // A real image, made as large as a print-ready cover by padding after its end, which readers skip.
    Storage::disk($disk)->put($cover->path, ob_get_clean().str_repeat("\0", 10_000_000));

    $contents = zipContents($this->get(route('releases.subvert-package', $this->release))->assertOk());

    expect(array_keys($contents))->toBe(['cover.jpg', '01 Opening.wav'])
        ->and(getimagesizefromstring($contents['cover.jpg']))->toMatchArray([0 => 40, 1 => 40, 'mime' => 'image/jpeg']);
})->with(['local', 's3']);

test('the ZIP for a store is out of reach for other labels, payees and guests', function (string $route) {
    $url = route($route, $this->release);

    $this->actingAs(labelAdmin(Label::factory()->create()))->get($url)->assertNotFound();

    $payeeUser = User::factory()->create(['current_label_id' => $this->label->id]);
    $this->label->users()->attach($payeeUser, ['role' => LabelRole::Payee->value, 'payee_id' => Payee::factory()->create(['label_id' => $this->label->id])->id]);
    $this->actingAs($payeeUser)->get($url)->assertRedirect(route('portal.index'));

    auth()->logout();
    $this->get($url)->assertRedirect(route('login'));
})->with(['releases.subvert-package', 'releases.bandcamp-package']);

test('the Bandcamp ZIP holds the cover, one lossless file per track and the sheet to copy from', function () {
    $this->release->update(['catalog_number' => 'EX001']);
    $first = subvertTrack($this->release, ['name' => 'Opening', 'track_number' => 1, 'isrc' => 'ZZTST2600001']);
    $second = subvertTrack($this->release, ['name' => 'Closing', 'track_number' => 2]);
    subvertFile($this->release, 'front.jpg', ['kind' => 'cover', 'mime_type' => 'image/jpeg']);
    subvertFile($this->release, 'one.wav', ['track_id' => $first->id, 'created_at' => '2026-01-01 10:00:00']);
    subvertFile($this->release, 'one.mp3', ['track_id' => $first->id, 'mime_type' => 'audio/mpeg', 'created_at' => '2026-04-01 10:00:00']);
    subvertFile($this->release, 'two.flac', ['track_id' => $second->id]);

    $response = $this->get(route('releases.bandcamp-package', $this->release))->assertOk();
    $contents = zipContents($response);

    expect(array_keys($contents))->toBe(['cover.jpg', '01 Opening.wav', '02 Closing.flac', 'release.txt'])
        ->and($contents['release.txt'])->toContain('Title: Example Release', 'Catalog number: EX001', 'Opening', 'ISRC ZZTST2600001')
        ->and($response->headers->get('Content-Disposition'))->toContain('filename="Example Release - Bandcamp.zip"');
});

test('the Bandcamp ZIP is refused for a track that only has an MP3, and not for its size', function () {
    $track = subvertTrack($this->release, ['name' => 'Opening', 'track_number' => 1]);
    subvertFile($this->release, 'front.png', ['kind' => 'cover', 'mime_type' => 'image/png'], 12_000_000);
    $audio = subvertFile($this->release, 'one.mp3', ['track_id' => $track->id, 'mime_type' => 'audio/mpeg']);

    $this->get(route('releases.bandcamp-package', $this->release))
        ->assertRedirect(route('releases.show', $this->release))
        ->assertSessionHasErrors(['bandcamp_package' => 'Track 1 “Opening” only has audio Bandcamp does not accept (“one.mp3”); it takes WAV, AIFF or FLAC.']);

    $audio->update(['original_name' => 'one.wav']);

    $this->get(route('releases.bandcamp-package', $this->release))->assertOk();
});

test('a package is removed from the server once it was sent', function (string $route) {
    $track = subvertTrack($this->release, ['name' => 'Opening', 'track_number' => 1]);
    subvertFile($this->release, 'front.jpg', ['kind' => 'cover', 'mime_type' => 'image/jpeg']);
    subvertFile($this->release, 'one.wav', ['track_id' => $track->id]);
    $response = $this->get(route($route, $this->release))->assertOk();
    $path = $response->baseResponse->getFile()->getPathname();

    ob_start();
    $response->baseResponse->sendContent();
    ob_end_clean();

    expect(file_exists($path))->toBeFalse();
})->with(['releases.subvert-package', 'releases.bandcamp-package', 'releases.package']);

test('a track that is on two releases is sent with the audio uploaded on the other one', function () {
    $single = Release::factory()->create(['label_id' => $this->label->id, 'name' => 'Example Single']);
    $track = subvertTrack($this->release, ['name' => 'Opening', 'track_number' => 1, 'isrc' => null]);
    subvertFile($this->release, 'front.jpg', ['kind' => 'cover', 'mime_type' => 'image/jpeg']);
    subvertFile($single, 'single master.wav', ['track_id' => $track->id]);

    expect(zipContents($this->get(route('releases.subvert-package', $this->release))->assertOk()))->toMatchArray(['01 Opening.wav' => 'contents of single master.wav']);
});

test('a track without audio on this release is sent with the audio of its recording from another release', function () {
    $single = Release::factory()->create(['label_id' => $this->label->id, 'name' => 'Example Single']);
    $onSingle = subvertTrack($single, ['name' => 'Opening', 'isrc' => 'ZZEXA2600001']);
    $onAlbum = subvertTrack($this->release, ['name' => 'Opening', 'track_number' => 1, 'isrc' => 'ZZEXA2600001']);
    $other = subvertTrack($this->release, ['name' => 'Closing', 'track_number' => 2, 'isrc' => 'ZZEXA2600002']);
    subvertFile($this->release, 'front.jpg', ['kind' => 'cover', 'mime_type' => 'image/jpeg']);
    subvertFile($single, 'single master.wav', ['track_id' => $onSingle->id]);

    $this->get(route('releases.subvert-package', $this->release))
        ->assertRedirect(route('releases.show', $this->release))
        ->assertSessionHasErrors(['subvert_package' => 'Track 2 “Closing” has no audio file.']);

    subvertFile($this->release, 'closing.wav', ['track_id' => $other->id]);

    expect(zipContents($this->get(route('releases.subvert-package', $this->release))->assertOk()))->toMatchArray(['01 Opening.wav' => 'contents of single master.wav']);
    expect($onAlbum->refresh()->files)->toHaveCount(0);
});

test('the audio of a store ZIP is a copy that carries the tags of its track, and the master stays as it is', function () {
    $artist = Artist::factory()->create(['label_id' => $this->label->id, 'name' => 'Example Artist']);
    $guest = Artist::factory()->create(['label_id' => $this->label->id, 'name' => 'Example Guest']);
    $this->label->update(['name' => 'Example Records']);
    $this->release->update([
        'artist_id' => $artist->id, 'version' => 'Deluxe', 'catalog_number' => 'EX001', 'upc' => '0828768767023',
        'released_on' => '2026-11-24', 'genre' => 'Techno', 'p_line' => '2026 Example Records',
    ]);
    // "u" and its dots as two characters, as a title typed on a Mac may hold them.
    $first = subvertTrack($this->release, [
        'artist_id' => $artist->id, 'name' => "Gru\u{0308}n", 'version' => 'Club Mix', 'track_number' => 1, 'isrc' => 'ZZTST2600001',
        'credits' => ['composers' => ['Ada Example', 'Ben Example']],
    ]);
    $first->artists()->attach($guest->id, ['role' => 'featuring', 'position' => 0]);
    $second = subvertTrack($this->release, ['name' => 'Closing', 'track_number' => 2]);
    subvertFile($this->release, 'front.jpg', ['kind' => 'cover', 'mime_type' => 'image/jpeg']);
    $master = subvertFile($this->release, 'one.FLAC', ['track_id' => $first->id]);
    subvertFile($this->release, 'two.wav', ['track_id' => $second->id]);
    fakeTagging();

    $response = $this->get(route('releases.subvert-package', $this->release))->assertOk();

    $source = Storage::disk('local')->path($master->path);

    expect(array_values(zipContents($response)))->toBe(['contents of front.jpg', 'tagged contents of one.FLAC', 'tagged contents of two.wav'])
        ->and(Storage::disk('local')->get($master->path))->toBe('contents of one.FLAC');

    Process::assertRanTimes(fn (PendingProcess $process): bool => is_array($process->command), 2);
    Process::assertRan(function (PendingProcess $process) use ($source): bool {
        return $process->timeout === 600 && array_slice($process->command, 0, -1) === [
            'ffmpeg', '-hide_banner', '-nostdin', '-y', '-protocol_whitelist', 'file,crypto', '-f', 'flac', '-i', $source,
            '-map', '0', '-c', 'copy', '-fflags', '+bitexact',
            '-metadata', "title=Gr\u{00FC}n (Club Mix)",
            '-metadata', 'artist=Example Artist feat. Example Guest',
            '-metadata', 'album=Example Release (Deluxe)',
            '-metadata', 'album_artist=Example Artist',
            '-metadata', 'track=1/2',
            '-metadata', 'date=2026-11-24',
            '-metadata', 'genre=Techno',
            '-metadata', 'copyright=2026 Example Records',
            '-metadata', 'composer=Ada Example, Ben Example',
            '-metadata', 'LABEL=Example Records',
            '-metadata', 'ISRC=ZZTST2600001',
            '-metadata', 'CATALOGNUMBER=EX001',
            '-metadata', 'BARCODE=0828768767023',
            '-f', 'flac',
        ] && ! file_exists((string) last($process->command));
    });
});

test('the tags are written the way each format keeps them', function (string $name, string $format, array $written, array $notWritten) {
    $this->label->update(['name' => 'Example Records']);
    $track = subvertTrack($this->release, ['name' => 'Opening', 'track_number' => 1, 'disc_number' => 2, 'isrc' => 'ZZTST2600001']);
    subvertTrack($this->release, ['name' => 'Earlier', 'track_number' => 1, 'disc_number' => 1]);
    subvertFile($this->release, 'front.jpg', ['kind' => 'cover', 'mime_type' => 'image/jpeg']);
    subvertFile($this->release, $name, ['track_id' => $track->id]);
    subvertFile($this->release, 'earlier.flac', ['track_id' => Track::query()->where('name', 'Earlier')->value('id')]);
    fakeTagging();

    $this->get(route('releases.subvert-package', $this->release))->assertOk();

    Process::assertRan(fn (PendingProcess $process): bool => array_slice($process->command, -3, 2) === ['-f', $format]
        && array_diff([...$written, 'track=1/1', 'disc=2/2'], $process->command) === []
        && array_intersect($notWritten, $process->command) === []);
})->with([
    'MP3' => ['one.mp3', 'mp3', ['-id3v2_version', 'TSRC=ZZTST2600001', 'publisher=Example Records'], ['-write_id3v2', 'ISRC=ZZTST2600001']],
    'AIFF' => ['one.AIF', 'aiff', ['-id3v2_version', '-write_id3v2', 'TSRC=ZZTST2600001', 'publisher=Example Records'], ['LABEL=Example Records']],
    'WAV' => ['one.wav', 'wav', ['0:a', 'ISRC=ZZTST2600001', 'LABEL=Example Records'], ['-id3v2_version', '-write_id3v2', 'TSRC=ZZTST2600001']],
]);

test('a WAV also gets its tags as an ID3 block, where umlauts are written unmistakably', function () {
    $this->release->update(['catalog_number' => 'EX001', 'released_on' => '2026-11-24']);
    $track = subvertTrack($this->release, ['name' => 'Übergrößen', 'track_number' => 1, 'isrc' => 'ZZTST2600001']);
    subvertFile($this->release, 'front.jpg', ['kind' => 'cover', 'mime_type' => 'image/jpeg']);
    subvertFile($this->release, 'one.wav', ['track_id' => $track->id]);
    // What ffmpeg hands back: a WAV with four bytes of audio.
    $wav = 'RIFF'.pack('V', 40).'WAVEfmt '.pack('VvvVVvv', 16, 1, 1, 8000, 16_000, 2, 16).'data'.pack('V', 4).'abcd';
    fakeTagging($wav);
    $utf16 = fn (string $text): string => "\xFF\xFE".mb_convert_encoding($text, 'UTF-16LE', 'UTF-8');

    $tagged = array_values(zipContents($this->get(route('releases.subvert-package', $this->release))->assertOk()))[1];

    $block = substr($tagged, strlen($wav));
    $tag = substr($block, 8, unpack('V', $block, 4)[1]);
    $size = array_values(unpack('C4', $tag, 6));

    // The block says how long it is, and one of odd length is followed by a filler byte.
    expect(substr($tagged, 0, strlen($wav)))->toBe('RIFF'.pack('V', strlen($tagged) - 8).substr($wav, 8))
        ->and(substr($block, 0, 4))->toBe('id3 ')
        ->and(strlen($block))->toBe(8 + strlen($tag) + strlen($tag) % 2)
        ->and(substr($tag, 0, 6))->toBe("ID3\x03\x00\x00")
        ->and(($size[0] << 21) + ($size[1] << 14) + ($size[2] << 7) + $size[3])->toBe(strlen($tag) - 10)
        ->and($tag)->toContain('TIT2'.pack('N', 23)."\x00\x00\x01".$utf16('Übergrößen'))
        ->toContain('TSRC'.pack('N', 27)."\x00\x00\x01".$utf16('ZZTST2600001'))
        ->toContain('TYER'.pack('N', 5)."\x00\x00\x00".'2026')
        ->toContain('TDAT'.pack('N', 5)."\x00\x00\x00".'2411')
        ->toContain('TXXX'.pack('N', 43)."\x00\x00\x01".$utf16('CATALOGNUMBER')."\x00\x00".$utf16('EX001'));
});

test('a file that cannot be tagged goes into the ZIP as it is', function (Closure $ffmpeg, string $reason) {
    $track = subvertTrack($this->release, ['name' => 'Opening', 'track_number' => 1]);
    subvertFile($this->release, 'front.jpg', ['kind' => 'cover', 'mime_type' => 'image/jpeg']);
    subvertFile($this->release, 'one.wav', ['track_id' => $track->id]);
    Process::fake($ffmpeg);
    Log::spy();

    $response = $this->get(route('releases.subvert-package', $this->release))->assertOk();

    expect(zipContents($response))->toBe(['cover.jpg' => 'contents of front.jpg', '01 Opening.wav' => 'contents of one.wav']);
    Log::shouldHaveReceived('warning')->once()->withArgs(fn (string $message, array $context): bool => $context['reason'] === $reason);
})->with([
    'ffmpeg fails' => [fn () => Process::result(errorOutput: "Invalid data found when processing input\n", exitCode: 183), 'Invalid data found when processing input'],
    'ffmpeg writes nothing' => [fn () => Process::result(), 'ffmpeg wrote no file.'],
    'ffmpeg cannot be started' => [fn () => throw new RuntimeException('The command "ffmpeg" could not be found.'), 'The command "ffmpeg" could not be found.'],
]);

test('ffmpeg is not asked for a format that cannot be tagged, or without anything to write', function () {
    expect(AudioTags::copy(Storage::disk('local')->path('unused'), 'ogg', ['title' => 'Opening']))->toBeNull()
        ->and(AudioTags::copy(Storage::disk('local')->path('unused'), 'wav', []))->toBeNull();
    Process::assertNothingRan();
});

test('ffmpeg really tags every format, keeps the audio as it is and writes umlauts readably', function (string $extension) {
    Process::swap(new Factory);
    $ffmpeg = (string) config('royalties.audio.ffmpeg');

    // A fifth of a second of a 440 Hz tone: 8 kHz, mono, 16 bit.
    $samples = '';
    for ($index = 0; $index < 1600; $index++) {
        $samples .= pack('v', (int) (12_000 * sin(2 * M_PI * 440 * $index / 8000)) & 0xFFFF);
    }
    $wav = tempnam(sys_get_temp_dir(), 'tone-');
    file_put_contents($wav, 'RIFF'.pack('V', 36 + strlen($samples)).'WAVEfmt '.pack('VvvVVvv', 16, 1, 1, 8000, 16_000, 2, 16).'data'.pack('V', strlen($samples)).$samples);
    $source = "{$wav}.{$extension}";
    Process::run([$ffmpeg, '-v', 'error', '-y', '-f', 'wav', '-i', $wav, $source])->throw();
    $audio = fn (string $path): string => Process::run([$ffmpeg, '-v', 'error', '-i', $path, '-map', '0:a', '-f', 'md5', '-'])->throw()->output();

    $copy = AudioTags::copy($source, $extension, [
        'title' => 'Übergrößen', 'artist' => 'Die Beispiel-Ärzte', 'track' => '1/2', 'date' => '2026-11-24', 'label' => 'Früh Records',
        'isrc' => 'ZZTST2600001', 'catalog_number' => 'EX001',
    ]);

    $read = $copy === null ? '' : Process::run([$ffmpeg, '-v', 'error', '-i', $copy, '-f', 'ffmetadata', '-'])->throw()->output();
    $original = $audio($source);
    $copied = $copy === null ? '' : $audio($copy);
    // ffmpeg signs what it writes, and the tone it made here carries that; the copy must not carry it more often.
    $signed = fn (?string $path): int => $path === null ? 0 : substr_count((string) file_get_contents($path), 'Lavf');
    $signatures = [$signed($source), $signed($copy)];
    array_map(fn (?string $path) => $path === null ? null : @unlink($path), [$wav, $source, $copy]);

    expect($copy)->not->toBeNull()
        ->and($original)->toStartWith('MD5=')
        ->and($copied)->toBe($original)
        ->and($read)->toContain('title=Übergrößen', 'artist=Die Beispiel-Ärzte', 'ZZTST2600001')
        ->and($signatures[1])->toBeLessThanOrEqual($signatures[0]);

    if ($extension === 'wav') {
        // ffmpeg has no way to write this field into a WAV: it reads it from the ID3 block added behind the audio.
        expect($read)->toContain('TSRC=ZZTST2600001', 'publisher=Früh Records');
    }
})->with(['wav', 'aiff', 'flac', 'mp3'])->skip(fn (): bool => (new ExecutableFinder)->find((string) config('royalties.audio.ffmpeg')) === null, 'ffmpeg is not installed.');
