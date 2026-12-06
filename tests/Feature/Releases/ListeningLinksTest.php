<?php

use App\Jobs\GenerateAudioPreview;
use App\Models\Artist;
use App\Models\Label;
use App\Models\LinkPage;
use App\Models\Release;
use App\Models\ReleaseFile;
use App\Models\Track;
use App\Services\Releases\AudioPreviews;
use App\Services\Releases\LinkPageCounts;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    // Opening a listening link asks for the WebM copies of its tracks: nothing here runs ffmpeg for them.
    Queue::fake();
    Process::preventStrayProcesses();
    $this->travelTo('2026-12-06 12:00:00');
    $this->label = Label::factory()->create(['name' => 'Example Records']);
    $artist = Artist::factory()->create(['label_id' => $this->label->id, 'name' => 'Example Artist']);
    $this->release = Release::factory()->create(['label_id' => $this->label->id, 'artist_id' => $artist->id, 'name' => 'Example Release', 'released_on' => '2027-02-01']);
});

/**
 * A track of the release with a WAV master and, unless told otherwise, the MP3 copy made of it.
 */
function trackWithMaster(Release $release, string $name, int $number, bool $copy = true): Track
{
    $track = Track::factory()->create(['label_id' => $release->label_id, 'release_id' => $release->id, 'name' => $name, 'track_number' => $number]);
    $file = ReleaseFile::factory()->create([
        'label_id' => $release->label_id, 'release_id' => $release->id, 'track_id' => $track->id, 'kind' => 'audio',
        'path' => "releases/{$release->id}/{$track->id}.wav", 'original_name' => "{$name}.wav", 'mime_type' => 'audio/wav',
    ]);
    Storage::disk('local')->put($file->path, "the master of {$name}");

    if ($copy) {
        $file->update(['preview_status' => 'ready', 'preview_path' => "releases/{$release->id}/previews/{$track->id}.mp3"]);
        Storage::disk('local')->put((string) $file->preview_path, "the mp3 copy of {$name}");
    }

    return $track;
}

function listeningLink(Release $release, array $attributes = []): LinkPage
{
    return LinkPage::factory()->create(['label_id' => $release->label_id, 'release_id' => $release->id, 'code' => LinkPage::newCode(listening: true), 'listening' => true, 'entries' => [], ...$attributes]);
}

test('a listening link is made with an address twice as long as that of a link page', function () {
    $admin = labelAdmin($this->label);

    $this->actingAs($admin)->post(route('link-pages.store', $this->release), ['listening' => 1])->assertSessionHasNoErrors();
    $this->actingAs($admin)->post(route('link-pages.store', $this->release))->assertSessionHasNoErrors();

    [$listening, $plain] = LinkPage::query()->orderBy('id')->get()->all();

    expect($listening->listening)->toBeTrue()
        ->and(strlen($listening->code))->toBe(16)
        ->and($plain->listening)->toBeFalse()
        ->and(strlen($plain->code))->toBe(8);

    $this->actingAs($admin)->get(route('releases.show', $this->release))->assertInertia(fn (Assert $page) => $page
        ->where('linkPages.0.listening', true)->where('linkPages.0.plays', 0)
        ->where('linkPages.1.listening', false));
});

test('whoever has the address plays the MP3 copies of the tracks in their order, never a master, without an account or a cookie', function () {
    $second = trackWithMaster($this->release, 'Second Track', 2);
    $first = trackWithMaster($this->release, 'First Track', 1);
    $unfinished = trackWithMaster($this->release, 'Unfinished Track', 3, copy: false);
    $page = listeningLink($this->release);

    $this->get(route('link-pages.show', $page->code))->assertOk()->assertHeaderMissing('Set-Cookie')
        ->assertSeeInOrder(['First Track', 'Second Track'])
        ->assertSee('data-src="'.e($page->playAddress($first->id)).'"', false)
        ->assertSee('aria-label="Play First Track"', false)
        // The page's own player: the browser's, which offers the file to keep in its menu, is not on it.
        ->assertDontSee('<audio', false)
        ->assertDontSee('Unfinished Track')
        ->assertDontSee('Download MP3');

    $response = $this->get($page->playAddress($second->id))->assertOk()->assertHeaderMissing('Set-Cookie')->assertHeader('Content-Type', 'audio/mpeg');

    expect($response->baseResponse->getFile()->getContent())->toBe('the mp3 copy of Second Track')
        ->and($response->headers->get('Content-Disposition'))->toContain('inline')->toContain('Second Track.mp3');

    $this->get($page->playAddress($unfinished->id))->assertNotFound();
});

test('an upload that is an MP3 itself is played as it is', function () {
    $track = Track::factory()->create(['label_id' => $this->label->id, 'release_id' => $this->release->id, 'name' => 'Example Track']);
    $file = ReleaseFile::factory()->create(['label_id' => $this->label->id, 'release_id' => $this->release->id, 'track_id' => $track->id, 'kind' => 'audio', 'path' => 'releases/own.mp3', 'original_name' => 'own.mp3', 'mime_type' => 'audio/mpeg']);
    Storage::disk('local')->put($file->path, 'an mp3 upload');
    $page = listeningLink($this->release);

    expect($this->get($page->playAddress($track->id))->assertOk()->baseResponse->getFile()->getContent())->toBe('an mp3 upload');
});

test('a page plays nothing that is not a track of its own release, and a link page plays nothing at all', function () {
    $own = trackWithMaster($this->release, 'Own Track', 1);
    $other = trackWithMaster(Release::factory()->create(['label_id' => $this->label->id]), 'Other Track', 1);
    $foreign = trackWithMaster(Release::factory()->create(), 'Foreign Track', 1);
    $listening = listeningLink($this->release);
    $plain = LinkPage::factory()->create(['label_id' => $this->label->id, 'release_id' => $this->release->id]);

    $this->get($listening->playAddress($own->id))->assertOk();
    $this->get($listening->playAddress($other->id))->assertNotFound();
    $this->get($listening->playAddress($foreign->id))->assertNotFound();
    $this->get($plain->playAddress($own->id))->assertNotFound();
    $this->get(route('link-pages.show', $plain->code))->assertOk()->assertDontSee('data-track', false);
});

test('a link page does not become a listening link by being saved as one', function () {
    $own = trackWithMaster($this->release, 'Own Track', 1);
    $plain = LinkPage::factory()->create(['label_id' => $this->label->id, 'release_id' => $this->release->id]);

    $this->actingAs(labelAdmin($this->label))
        ->put(route('link-pages.update', $plain), ['color' => '#112233', 'entries' => [], 'listening' => true, 'downloads' => true, 'listening_until' => '2027-01-01'])
        ->assertSessionHasNoErrors();
    auth()->logout();

    expect($plain->refresh()->only(['listening', 'downloads', 'listening_until']))->toBe(['listening' => false, 'downloads' => false, 'listening_until' => null]);
    $this->get($plain->playAddress($own->id))->assertNotFound();
});

test('the tracks are downloaded only from a page that allows it', function () {
    $track = trackWithMaster($this->release, 'Example Track', 1);
    $page = listeningLink($this->release);
    $download = route('link-pages.audio', [$page->code, $track->id, 'download' => 1]);

    $this->get($download)->assertNotFound();

    $this->actingAs(labelAdmin($this->label))->put(route('link-pages.update', $page), ['color' => '#112233', 'entries' => [], 'downloads' => true])->assertSessionHasNoErrors();
    auth()->logout();

    $this->get(route('link-pages.show', $page->code))->assertSee('Download MP3')->assertSee('href="'.route('link-pages.audio', [$page->code, $track->id, 'download' => 1], false).'"', false);

    expect($this->get($download)->assertOk()->headers->get('Content-Disposition'))->toContain('attachment')->toContain('Example Track.mp3');
});

test('what is played is not handed out as a file: the address answers a player and nothing that says it is something else', function () {
    $track = trackWithMaster($this->release, 'Example Track', 1);
    $page = listeningLink($this->release);
    $audio = $page->playAddress($track->id);

    $this->get($audio, ['Sec-Fetch-Dest' => 'audio'])->assertOk();
    // Opened in a tab, saved from a link, fetched by a script.
    $this->get($audio, ['Sec-Fetch-Dest' => 'document'])->assertNotFound();
    $this->get($audio, ['Sec-Fetch-Dest' => 'empty'])->assertNotFound();
    // A browser too old to say what asks still plays.
    $this->get($audio)->assertOk();

    $page->update(['downloads' => true]);

    // Where the label allows the tracks to be kept, the link to keep one opens as a file.
    $this->get(route('link-pages.audio', [$page->code, $track->id, 'download' => 1]), ['Sec-Fetch-Dest' => 'document'])->assertOk();
    $this->get($audio, ['Sec-Fetch-Dest' => 'document'])->assertNotFound();
});

test('a track is played from the address the page wrote, for twelve hours, and from no other', function () {
    $track = trackWithMaster($this->release, 'Example Track', 1);
    $other = trackWithMaster($this->release, 'Other Track', 2);
    $page = listeningLink($this->release);
    $audio = $page->playAddress($track->id);

    $this->get($audio)->assertOk();
    // The address as anyone could write it from the address of the page, one that was changed, and the signature of another track.
    $this->get(route('link-pages.audio', [$page->code, $track->id]))->assertNotFound();
    $this->get($audio.'0')->assertNotFound();
    $this->get(str_replace("/{$track->id}.mp3", "/{$other->id}.mp3", $audio))->assertNotFound();

    $this->travel(12)->hours();
    $this->get($audio)->assertOk();
    $this->travel(1)->seconds();
    $this->get($audio)->assertNotFound();

    // Opened again, the page has an address that answers.
    $this->get($page->playAddress($track->id))->assertOk();
});

test('a track is played as WebM once that copy is made, which opening the page asks for once', function () {
    $track = trackWithMaster($this->release, 'Example Track', 1);
    $file = ReleaseFile::query()->sole();
    $page = listeningLink($this->release, ['downloads' => true]);
    $stream = $page->playAddress($track->id, stream: true);

    // No copy yet: the MP3 is played, and the copy is asked for, once however often the page is opened.
    $this->get(route('link-pages.show', $page->code))->assertOk()->assertDontSee('data-stream', false);
    $this->get(route('link-pages.show', $page->code))->assertOk();
    $this->get($stream)->assertNotFound();
    Queue::assertPushed(GenerateAudioPreview::class, 1);
    Queue::assertPushed(GenerateAudioPreview::class, fn (GenerateAudioPreview $job): bool => $job->releaseFileId === $file->id && $job->stream);

    Process::fake(function (PendingProcess $process) {
        file_put_contents((string) last($process->command), 'the webm copy');

        return Process::result();
    });

    expect(app(AudioPreviews::class)->generateStream($file))->toBeTrue();
    // Opus in WebM, of the first audio stream, with no title or artist written into it.
    Process::assertRan(fn (PendingProcess $process): bool => in_array('libopus', $process->command, true)
        && in_array('webm', $process->command, true)
        && ! in_array('-metadata', $process->command, true));

    expect($file->refresh()->stream_path)->toEndWith('.webm');

    $this->get(route('link-pages.show', $page->code))->assertOk()
        ->assertSee('data-stream="'.e($stream).'"', false)
        ->assertSee('data-src="'.e($page->playAddress($track->id)).'"', false);

    $response = $this->get($stream, ['Sec-Fetch-Dest' => 'audio'])->assertOk()->assertHeader('Content-Type', 'audio/webm');

    expect($response->baseResponse->getFile()->getContent())->toBe('the webm copy')
        // Its name says nothing of the track.
        ->and($response->headers->get('Content-Disposition'))->toContain('inline')->toContain('listen.webm')->not->toContain('Example Track');

    // The copy is for listening: what is kept is the MP3, and neither opens in a tab.
    $this->get(route('link-pages.stream', [$page->code, $track->id, 'download' => 1]))->assertNotFound();
    $this->get($stream, ['Sec-Fetch-Dest' => 'document'])->assertNotFound();
    Queue::assertPushed(GenerateAudioPreview::class, 1);

    // A copy that is gone from the disk is not found, so the page goes on with the MP3.
    Storage::disk('local')->delete((string) $file->stream_path);
    $this->get($stream, ['Sec-Fetch-Dest' => 'audio'])->assertNotFound();

    // The copy of an upload that was replaced since is none: the MP3 is played until the new one is made.
    $file->update(['checksum' => hash('sha256', 'another master')]);
    $this->get(route('link-pages.show', $page->code))->assertOk()->assertDontSee('data-stream', false);
});

test('a track whose WebM copy cannot be made is played as MP3', function () {
    $track = trackWithMaster($this->release, 'Example Track', 1);
    $page = listeningLink($this->release);
    Process::fake(fn () => Process::result(errorOutput: "Unknown encoder 'libopus'\n", exitCode: 1));

    expect(app(AudioPreviews::class)->generateStream(ReleaseFile::query()->sole()))->toBeFalse();

    $this->get(route('link-pages.show', $page->code))->assertOk()->assertDontSee('data-stream', false);
    $this->get($page->playAddress($track->id, stream: true))->assertNotFound();
    $this->get($page->playAddress($track->id))->assertOk()->assertHeader('Content-Type', 'audio/mpeg');
});

test('after its last day a listening link plays nothing and stays as a page', function () {
    $track = trackWithMaster($this->release, 'Example Track', 1);
    $page = listeningLink($this->release, ['downloads' => true]);

    $this->actingAs(labelAdmin($this->label))->put(route('link-pages.update', $page), ['color' => '#112233', 'entries' => [], 'downloads' => true, 'listening_until' => '2026-12-06'])->assertSessionHasNoErrors();
    auth()->logout();

    $this->get(route('link-pages.show', $page->code))->assertOk()->assertSee('data-track', false);
    $this->get($page->playAddress($track->id))->assertOk();

    $this->travelTo('2026-12-07 00:00:01');

    $this->get(route('link-pages.show', $page->code))->assertOk()->assertSee('Example Release')->assertDontSee('data-track', false)->assertDontSee('data-player', false)->assertDontSee('Download MP3');
    $this->get($page->playAddress($track->id))->assertNotFound();
    $this->get(route('link-pages.audio', [$page->code, $track->id, 'download' => 1]))->assertNotFound();
});

test('a day that is none is refused as the last day', function () {
    $page = listeningLink($this->release);

    $this->actingAs(labelAdmin($this->label))->put(route('link-pages.update', $page), ['color' => '#112233', 'entries' => [], 'listening_until' => 'soon'])->assertSessionHasErrors('listening_until');
});

test('a play is counted once when a track is started and a download each time, per track and as plain numbers', function () {
    $first = trackWithMaster($this->release, 'First Track', 1);
    $second = trackWithMaster($this->release, 'Second Track', 2);
    $page = listeningLink($this->release, ['downloads' => true]);
    $audio = $page->playAddress($first->id);

    // Started in one browser, which then asks for the rest of the file and seeks in it; and started in another.
    $this->get($audio, ['Range' => 'bytes=0-'])->assertStatus(206);
    $this->get($audio, ['Range' => 'bytes=10-'])->assertStatus(206);
    $this->get($audio, ['Range' => 'bytes=0-1'])->assertStatus(206);
    $this->get($audio, ['Range' => 'bytes=0-20'])->assertStatus(206);
    $this->get(route('link-pages.audio', [$page->code, $second->id, 'download' => 1]))->assertOk();
    $this->get($audio, ['User-Agent' => 'facebookexternalhit/1.1'])->assertOk();
    $this->get($page->playAddress($second->id, preview: true))->assertOk();

    expect(LinkPageCounts::write())->toBe(2)
        ->and(LinkPageCounts::of($page))->toMatchArray([
            'visits' => 0, 'clicks' => 0, 'links' => [], 'plays' => 2, 'plays_recent' => 2, 'downloads' => 1,
            'tracks' => [$first->id => ['plays' => 2, 'downloads' => 0], $second->id => ['plays' => 0, 'downloads' => 1]],
        ]);

    $this->actingAs(labelAdmin($this->label))->get(route('link-pages.edit', $page))->assertInertia(fn (Assert $inertia) => $inertia
        ->where('linkPage.listening', true)
        ->where('linkPage.downloads', true)
        ->where('tracks', [['id' => $first->id, 'title' => 'First Track', 'playable' => true], ['id' => $second->id, 'title' => 'Second Track', 'playable' => true]])
        ->where('audioInBucket', false)
        ->where('counts.plays', 2)
        ->where("counts.tracks.{$second->id}.downloads", 1));
});

test('the page as its maker previews it plays without counting', function () {
    $track = trackWithMaster($this->release, 'Example Track', 1);
    $page = listeningLink($this->release);

    $this->get(route('link-pages.show', [$page->code, 'preview' => 1]))->assertOk()
        ->assertSee(e($page->playAddress($track->id, preview: true)), false);
});

test('the page to arrange a listening link says when its audio is kept in a bucket', function () {
    $track = Track::factory()->create(['label_id' => $this->label->id, 'release_id' => $this->release->id, 'name' => 'Example Track']);
    $file = ReleaseFile::factory()->create(['label_id' => $this->label->id, 'release_id' => $this->release->id, 'track_id' => $track->id, 'kind' => 'audio', 'disk' => 's3', 'path' => 'releases/own.mp3', 'original_name' => 'own.mp3', 'mime_type' => 'audio/mpeg']);
    Storage::disk('s3')->put($file->path, 'an mp3 upload');

    $this->actingAs(labelAdmin($this->label))->get(route('link-pages.edit', listeningLink($this->release)))
        ->assertInertia(fn (Assert $inertia) => $inertia->where('audioInBucket', true)->where('tracks.0.playable', true));
});
