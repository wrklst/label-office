<?php

use App\Models\Artist;
use App\Models\Label;
use App\Models\LinkPage;
use App\Models\PlatformLink;
use App\Models\Release;
use App\Models\ReleaseFile;
use App\Models\Track;
use App\Services\Releases\LinkPageCounts;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

/**
 * "Example Release" by "Example Artist" on "Example Records", with a page on Spotify and one on Bandcamp.
 */
function releaseWithLinks(): Release
{
    $label = Label::factory()->create(['name' => 'Example Records']);
    $artist = Artist::factory()->create(['label_id' => $label->id, 'name' => 'Example Artist']);
    $release = Release::factory()->create(['label_id' => $label->id, 'artist_id' => $artist->id, 'name' => 'Example Release', 'catalog_number' => 'EX001']);

    foreach (['spotify' => 'https://open.spotify.com/album/example', 'bandcamp' => 'https://example.bandcamp.com/album/example-release'] as $platform => $url) {
        PlatformLink::factory()->create(['label_id' => $label->id, 'release_id' => $release->id, 'platform' => $platform, 'url' => $url]);
    }

    return $release;
}

test('a link page is made on the release page, arranged and saved, and its preview shows the saved page', function () {
    $release = releaseWithLinks();
    $this->actingAs(labelAdmin($release->label));

    $page = visit("/releases/{$release->id}?tab=links")
        ->press('Make a link page')
        ->assertSee('On a phone')
        ->assertSee('This page links to no imprint')
        ->assertSee('This page links to no privacy policy')
        ->assertSee('Links followed')
        ->assertValue('[aria-label="Address of link 1"]', 'https://example.bandcamp.com/album/example-release')
        ->assertValue('[aria-label="Address of link 2"]', 'https://open.spotify.com/album/example');

    $linkPage = LinkPage::query()->withoutGlobalScopes()->sole();

    $page->assertValue('[aria-label="Address of the page"]', route('link-pages.show', [$linkPage->code, 'example-release']))
        ->click('[aria-label="Move link 2 up"]')
        ->assertValue('[aria-label="Address of link 1"]', 'https://open.spotify.com/album/example')
        ->fill('[aria-label="Address of a new link"]', 'https://shop.example.com/vinyl')
        ->press('Add link')
        ->fill('[aria-label="Name of link 3"]', 'Vinyl')
        ->click('[aria-label="Remove link 2"]')
        ->fill('name', 'Instagram')
        ->assertSee('Not saved yet.')
        ->assertSee('On the release, not on this page:')
        ->press('Save page')
        ->assertSee('Link page saved.')
        ->assertDontSee('Not saved yet.')
        ->withinFrame('iframe[title="The page on a phone"]', fn ($frame) => $frame
            ->assertSee('Example Release')
            ->assertSee('Spotify')
            ->assertSee('Vinyl')
            ->assertDontSee('Bandcamp'))
        ->assertSeeIn('[data-shared-preview]', 'Example Artist – Example Release')
        ->assertSeeIn('[data-shared-preview]', 'On Spotify, Vinyl.')
        ->assertNoJavaScriptErrors();

    expect($linkPage->refresh()->name)->toBe('Instagram')
        ->and($linkPage->entries)->toBe([
            ['platform' => 'spotify', 'url' => 'https://open.spotify.com/album/example', 'label' => null],
            ['platform' => 'other', 'url' => 'https://shop.example.com/vinyl', 'label' => 'Vinyl'],
        ]);

    visit("/releases/{$release->id}?tab=links")
        ->assertSeeIn('[data-link-pages]', 'Instagram')
        ->assertSeeIn('[data-link-pages]', '2 links · 0 visits · 0 clicks')
        ->assertNoJavaScriptErrors();
});

test('on a phone the public page shows its links one below the other and nothing runs off the screen', function () {
    $release = releaseWithLinks();
    $linkPage = LinkPage::factory()->create([
        'label_id' => $release->label_id, 'release_id' => $release->id, 'description' => 'Out now on vinyl and everywhere you listen.',
        'entries' => [
            ['platform' => 'bandcamp', 'url' => 'https://example.bandcamp.com/album/example-release', 'label' => null],
            ['platform' => 'qobuz', 'url' => 'https://www.qobuz.com/album/example', 'label' => null],
            ['platform' => 'other', 'url' => 'https://shop.example.com/vinyl', 'label' => 'A shop with a very long name that has to wrap onto a second line of the button'],
        ],
    ]);

    $offScreen = visit("/lnk/{$linkPage->code}/example-release")->resize(390, 844)
        ->assertSee('Example Release')
        ->assertSee('Qobuz')
        ->assertNoJavaScriptErrors()
        ->script(<<<'JS'
            (() => {
                const width = document.documentElement.clientWidth;

                return [...document.querySelectorAll('body *')]
                    .filter((el) => el.getBoundingClientRect().right > width + 1 || el.getBoundingClientRect().left < -1)
                    .map((el) => el.tagName + ' ' + (el.textContent || '').trim().slice(0, 30));
            })()
        JS);

    expect($offScreen)->toBe([]);
});

test('a link followed on the public page is counted under its name as the visitor leaves', function () {
    $release = releaseWithLinks();
    // The link leads back to the page itself, so that following it asks nothing of the outside world.
    $linkPage = LinkPage::factory()->create([
        'label_id' => $release->label_id, 'release_id' => $release->id, 'code' => 'SDG22HJJ',
        'entries' => [['platform' => 'other', 'url' => '/lnk/SDG22HJJ/followed', 'label' => 'Vinyl']],
    ]);

    // A browser driven by a test says so about itself and would not be counted as a visitor.
    visit('/lnk/SDG22HJJ')->withUserAgent('Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.0 Mobile/15E148 Safari/604.1')
        ->assertSee('Example Release')
        ->click('Vinyl')
        ->assertPathIs('/lnk/SDG22HJJ/followed')
        ->wait(1)
        ->assertNoJavaScriptErrors();

    LinkPageCounts::write();

    expect(LinkPageCounts::of($linkPage))->toMatchArray(['visits' => 2, 'clicks' => 1, 'links' => [['name' => 'Vinyl', 'clicks' => 1, 'clicks_recent' => 1]]]);
});

test('the example privacy policy only gets into the field once its reader has said what it is, and is not published with its gaps', function () {
    $label = Label::factory()->create(['name' => 'Example Records', 'legal_name' => 'Example Records GmbH']);
    $this->actingAs(labelAdmin($label));

    visit('/settings/label')
        ->assertValue('#privacy_policy', '')
        ->click('[data-public-text="privacy_policy"] button:has-text("Read the example")')
        ->assertSee('Example only, not legal advice')
        ->assertDisabled('[role="dialog"] button:has-text("Copy into the field")')
        ->check('I understand that this is an unreviewed example')
        ->press('Copy into the field')
        ->assertValueIsNot('#privacy_policy', '')
        ->click('[data-public-text="privacy_policy"] button:not([type="button"])')
        ->assertSee('The policy still has parts in [[double brackets]].')
        ->assertNoJavaScriptErrors();

    expect($label->refresh()->privacy_policy)->toBeNull();
});

test('a listening link is made on the release page, allows downloads once that is saved, and plays the tracks to whoever has its address', function () {
    // The page asks for the WebM copy of its track: nothing here runs ffmpeg for it.
    Queue::fake();
    $release = releaseWithLinks();
    [$track] = array_map(function (int $number) use ($release): Track {
        $track = Track::factory()->create(['label_id' => $release->label_id, 'release_id' => $release->id, 'name' => $number === 1 ? 'Example Track' : 'Second Track', 'track_number' => $number]);
        $file = ReleaseFile::factory()->create([
            'label_id' => $release->label_id, 'release_id' => $release->id, 'track_id' => $track->id, 'kind' => 'audio',
            'path' => "releases/browser/example-{$number}.mp3", 'original_name' => "example-{$number}.mp3", 'mime_type' => 'audio/mpeg',
        ]);
        // Sound a browser can play, whatever the file says it is.
        Storage::disk('local')->put($file->path, wavFile(5));

        return $track;
    }, [1, 2]);
    $this->actingAs(labelAdmin($release->label));

    $page = visit("/releases/{$release->id}?tab=links")
        ->press('Make a listening link')
        ->assertSee('Listening link made.')
        ->assertSeeIn('[data-listening-tracks]', 'Example Track')
        ->assertSeeIn('[data-listening-tracks] li:first-child', '0 plays')
        ->assertSee('Tracks played')
        // Listening only until the label says otherwise: the page offers no file.
        ->withinFrame('iframe[title="The page on a phone"]', fn ($frame) => $frame
            ->assertSee('Second Track')
            ->assertDontSee('Download MP3'))
        ->check('The tracks can be downloaded as MP3')
        ->press('Save page')
        ->assertSee('Listening link saved.')
        ->withinFrame('iframe[title="The page on a phone"]', fn ($frame) => $frame->assertCount('a.download', 2))
        ->assertNoJavaScriptErrors();

    $linkPage = LinkPage::query()->withoutGlobalScopes()->sole();

    expect($linkPage->listening)->toBeTrue()->and($linkPage->downloads)->toBeTrue();

    auth()->logout();

    visit(route('link-pages.show', $linkPage->code))
        ->assertSee('Example Release')
        // The page's own player and none of the browser's, whose menu offers the file to keep.
        ->assertMissing('audio')
        ->assertPresent("[data-track][data-src*='/audio/{$track->id}.mp3']")
        // One player for the page, set to the first track, and a button for each track.
        ->assertScript('document.querySelectorAll("input[type=range]").length', 1)
        ->assertSeeIn('[data-player]', 'Example Track')
        ->click('button[aria-label="Play Second Track"]')
        ->assertPresent('button[aria-label="Pause Second Track"]')
        ->assertPresent('[data-track][aria-current="true"] button[aria-label="Pause Second Track"]')
        ->assertSeeIn('[data-player]', 'Second Track')
        ->assertDontSee('This track could not be played.')
        // The button of the player pauses what is played and goes on with it.
        ->click('[data-player] button[aria-label="Pause"]')
        ->assertPresent('button[aria-label="Play Second Track"]')
        ->click('[data-player] button[aria-label="Play"]')
        ->assertPresent('button[aria-label="Pause Second Track"]')
        // Another track takes the player over.
        ->click('button[aria-label="Play Example Track"]')
        ->assertPresent('button[aria-label="Pause Example Track"]')
        ->assertPresent('button[aria-label="Play Second Track"]')
        ->assertSeeIn('[data-player]', 'Example Track')
        ->assertDontSee('This track could not be played.')
        ->assertCount('a.download', 2)
        ->assertNoJavaScriptErrors();
});
