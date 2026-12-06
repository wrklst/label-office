<?php

use App\Models\Artist;
use App\Models\Label;
use App\Models\LinkPage;
use App\Models\Release;
use App\Models\ReleaseFile;
use App\Models\Track;
use App\Services\Releases\LinkPageCounts;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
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
        ->assertSee('src="'.route('link-pages.audio', [$page->code, $first->id], false).'"', false)
        ->assertSee('preload="none"', false)
        ->assertDontSee('Unfinished Track')
        ->assertDontSee('Download MP3');

    $response = $this->get(route('link-pages.audio', [$page->code, $second->id]))->assertOk()->assertHeaderMissing('Set-Cookie')->assertHeader('Content-Type', 'audio/mpeg');

    expect($response->baseResponse->getFile()->getContent())->toBe('the mp3 copy of Second Track')
        ->and($response->headers->get('Content-Disposition'))->toContain('inline')->toContain('Second Track.mp3');

    $this->get(route('link-pages.audio', [$page->code, $unfinished->id]))->assertNotFound();
});

test('an upload that is an MP3 itself is played as it is', function () {
    $track = Track::factory()->create(['label_id' => $this->label->id, 'release_id' => $this->release->id, 'name' => 'Example Track']);
    $file = ReleaseFile::factory()->create(['label_id' => $this->label->id, 'release_id' => $this->release->id, 'track_id' => $track->id, 'kind' => 'audio', 'path' => 'releases/own.mp3', 'original_name' => 'own.mp3', 'mime_type' => 'audio/mpeg']);
    Storage::disk('local')->put($file->path, 'an mp3 upload');
    $page = listeningLink($this->release);

    expect($this->get(route('link-pages.audio', [$page->code, $track->id]))->assertOk()->baseResponse->getFile()->getContent())->toBe('an mp3 upload');
});

test('a page plays nothing that is not a track of its own release, and a link page plays nothing at all', function () {
    $own = trackWithMaster($this->release, 'Own Track', 1);
    $other = trackWithMaster(Release::factory()->create(['label_id' => $this->label->id]), 'Other Track', 1);
    $foreign = trackWithMaster(Release::factory()->create(), 'Foreign Track', 1);
    $listening = listeningLink($this->release);
    $plain = LinkPage::factory()->create(['label_id' => $this->label->id, 'release_id' => $this->release->id]);

    $this->get(route('link-pages.audio', [$listening->code, $other->id]))->assertNotFound();
    $this->get(route('link-pages.audio', [$listening->code, $foreign->id]))->assertNotFound();
    $this->get(route('link-pages.audio', [$plain->code, $own->id]))->assertNotFound();
    $this->get(route('link-pages.show', $plain->code))->assertOk()->assertDontSee('<audio', false);
});

test('a link page does not become a listening link by being saved as one', function () {
    $own = trackWithMaster($this->release, 'Own Track', 1);
    $plain = LinkPage::factory()->create(['label_id' => $this->label->id, 'release_id' => $this->release->id]);

    $this->actingAs(labelAdmin($this->label))
        ->put(route('link-pages.update', $plain), ['color' => '#112233', 'entries' => [], 'listening' => true, 'downloads' => true, 'listening_until' => '2027-01-01'])
        ->assertSessionHasNoErrors();
    auth()->logout();

    expect($plain->refresh()->only(['listening', 'downloads', 'listening_until']))->toBe(['listening' => false, 'downloads' => false, 'listening_until' => null]);
    $this->get(route('link-pages.audio', [$plain->code, $own->id]))->assertNotFound();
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

test('after its last day a listening link plays nothing and stays as a page', function () {
    $track = trackWithMaster($this->release, 'Example Track', 1);
    $page = listeningLink($this->release, ['downloads' => true]);

    $this->actingAs(labelAdmin($this->label))->put(route('link-pages.update', $page), ['color' => '#112233', 'entries' => [], 'downloads' => true, 'listening_until' => '2026-12-06'])->assertSessionHasNoErrors();
    auth()->logout();

    $this->get(route('link-pages.show', $page->code))->assertOk()->assertSee('<audio', false);
    $this->get(route('link-pages.audio', [$page->code, $track->id]))->assertOk();

    $this->travelTo('2026-12-07 00:00:01');

    $this->get(route('link-pages.show', $page->code))->assertOk()->assertSee('Example Release')->assertDontSee('<audio', false)->assertDontSee('Download MP3');
    $this->get(route('link-pages.audio', [$page->code, $track->id]))->assertNotFound();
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
    $audio = route('link-pages.audio', [$page->code, $first->id]);

    // Started in one browser, which then asks for the rest of the file and seeks in it; and started in another.
    $this->get($audio, ['Range' => 'bytes=0-'])->assertStatus(206);
    $this->get($audio, ['Range' => 'bytes=10-'])->assertStatus(206);
    $this->get($audio, ['Range' => 'bytes=0-1'])->assertStatus(206);
    $this->get($audio, ['Range' => 'bytes=0-20'])->assertStatus(206);
    $this->get(route('link-pages.audio', [$page->code, $second->id, 'download' => 1]))->assertOk();
    $this->get($audio, ['User-Agent' => 'facebookexternalhit/1.1'])->assertOk();
    $this->get(route('link-pages.audio', [$page->code, $second->id, 'preview' => 1]))->assertOk();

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
        ->assertSee(route('link-pages.audio', [$page->code, $track->id, 'preview' => 1], false), false);
});

test('the page to arrange a listening link says when its audio is kept in a bucket', function () {
    $track = Track::factory()->create(['label_id' => $this->label->id, 'release_id' => $this->release->id, 'name' => 'Example Track']);
    $file = ReleaseFile::factory()->create(['label_id' => $this->label->id, 'release_id' => $this->release->id, 'track_id' => $track->id, 'kind' => 'audio', 'disk' => 's3', 'path' => 'releases/own.mp3', 'original_name' => 'own.mp3', 'mime_type' => 'audio/mpeg']);
    Storage::disk('s3')->put($file->path, 'an mp3 upload');

    $this->actingAs(labelAdmin($this->label))->get(route('link-pages.edit', listeningLink($this->release)))
        ->assertInertia(fn (Assert $inertia) => $inertia->where('audioInBucket', true)->where('tracks.0.playable', true));
});
