<?php

use App\Models\Contract;
use App\Models\Label;
use App\Models\PlatformLink;
use App\Models\Release;
use App\Models\ReleaseFile;
use App\Models\Track;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

test('files are uploaded on the release page, the cover shows and audio gets a player', function () {
    Storage::fake('local');
    $scenario = royaltyScenario();
    $scenario['track']->update(['track_number' => 1]);
    $this->actingAs($scenario['admin']);

    $cover = tempnam(sys_get_temp_dir(), 'cover').'.png';
    imagepng(imagecreatetruecolor(20, 20), $cover);
    $audio = sys_get_temp_dir().'/01 Example Track.mp3';
    file_put_contents($audio, 'ID3'.str_repeat("\0", 64));

    $page = visit("/releases/{$scenario['release']->id}")
        ->assertSee('No cover yet')
        ->assertSee('No audio')
        ->click('[role="tab"]:has-text("Files")')
        ->select('select[aria-label="Upload as"]', 'cover')
        ->attach('[data-release-upload] input[type="file"]', $cover)
        ->assertSee('uploaded.')
        ->assertSeeIn('[role="tab"]:has-text("Files")', '1');

    $page->select('select[aria-label="Upload as"]', '')
        ->attach('[data-release-upload] input[type="file"]', $audio)
        ->assertSee('01 Example Track.mp3')
        // The count on the tab follows what the server answered: the upload is done.
        ->assertSeeIn('[role="tab"]:has-text("Files")', '2')
        ->assertQueryStringHas('tab', 'files')
        ->click('[role="tab"]:has-text("Overview")')
        ->assertPresent('img[alt="Cover of Example Release"]')
        ->assertPresent('[aria-label="Play Example Track"]')
        ->assertQueryStringMissing('tab')
        ->assertNoJavaScriptErrors();

    $stored = ReleaseFile::query()->withoutGlobalScopes()->where('kind', 'audio')->sole();

    expect($stored->track_id)->toBe($scenario['track']->id);
});

test('several files added at once are all stored', function () {
    Storage::fake('local');
    $scenario = royaltyScenario();
    $this->actingAs($scenario['admin']);

    $page = visit("/releases/{$scenario['release']->id}?tab=files");

    $page->script(<<<'JS'
        const input = document.querySelector('[data-release-upload] input[type="file"]');
        const files = new DataTransfer();
        ['one.txt', 'two.txt', 'three.txt', 'four.txt'].forEach((name) => files.items.add(new File([name], name, { type: 'text/plain' })));
        input.files = files.files;
        input.dispatchEvent(new Event('change', { bubbles: true }));
    JS);

    $stored = fn (): int => ReleaseFile::query()->withoutGlobalScopes()->count();

    for ($waited = 0; $waited < 40 && $stored() < 4; $waited++) {
        $page->wait(0.25);
    }

    $page->assertSee('one.txt')
        ->assertSee('four.txt')
        ->assertMissing('.filepond--item')
        ->assertNoJavaScriptErrors();

    expect($stored())->toBe(4);
});

test('track details are edited in the one track dialog, from the release page and from the track page', function () {
    $scenario = royaltyScenario();
    $this->actingAs($scenario['admin']);

    visit("/releases/{$scenario['release']->id}")
        ->click('[aria-label="Edit Example Track"]')
        ->fill('version', 'Club Mix')
        ->fill('bpm', '124')
        ->fill('credits_composers', 'First Writer, Second Writer')
        ->press('Save track')
        ->assertSee('Track saved.')
        ->assertSee('(Club Mix)')
        ->assertNoJavaScriptErrors();

    expect($scenario['track']->refresh()->credits)->toBe(['composers' => ['First Writer', 'Second Writer']]);

    visit("/tracks/{$scenario['track']->id}")
        ->press('Edit')
        ->assertValue('[role="dialog"] input[name="version"]', 'Club Mix')
        ->assertValue('[role="dialog"] input[name="credits[composers]"]', 'First Writer, Second Writer')
        ->fill('musical_key', 'F minor')
        ->press('Save track')
        ->assertSee('Track saved.')
        ->assertPathIs("/tracks/{$scenario['track']->id}")
        ->assertNoJavaScriptErrors();

    expect($scenario['track']->refresh()->musical_key)->toBe('F minor');

    visit('/tracks')
        ->click('[aria-label="Edit Example Track"]')
        ->assertValue('[role="dialog"] input[name="musical_key"]', 'F minor')
        ->assertNoJavaScriptErrors();
});

test('delivery details are entered on the release form and shown on the release', function () {
    $scenario = royaltyScenario();
    $this->actingAs($scenario['admin']);

    visit("/releases/{$scenario['release']->id}/edit")
        ->select('status', 'in_progress')
        ->select('release_type', 'ep')
        ->fill('genre', 'Electronic')
        ->fill('blocked_territories', 'ru, il')
        ->fill('press_release', 'A record about examples.')
        ->press('Save release')
        ->assertSee('Release saved.')
        ->assertSee('In progress')
        ->click('[role="tab"]:has-text("Details")')
        ->assertSee('Electronic')
        ->assertSee('Russia, Israel')
        ->assertSee('A record about examples.')
        ->assertNoJavaScriptErrors();
});

test('a platform link is added to a release by hand and listed with its platform', function () {
    $scenario = royaltyScenario();
    $this->actingAs($scenario['admin']);

    visit("/releases/{$scenario['release']->id}?tab=links")
        ->assertSee('Where to find it')
        ->assertSee('No links yet')
        ->press('Add link')
        ->fill('#platform_link_url', 'https://example.bandcamp.com/album/example-release')
        ->press('Save link')
        ->assertSee('Link added.')
        ->assertSeeIn('[data-platform-links] li span.font-medium', 'Bandcamp')
        ->assertSeeIn('[data-platform-links] a', 'https://example.bandcamp.com/album/example-release')
        ->assertNoJavaScriptErrors();
});

test('the files of a release are shown by type, images with a thumbnail and audio with play and queue buttons', function () {
    $scenario = royaltyScenario();
    $this->actingAs($scenario['admin']);
    $file = fn (array $attributes): ReleaseFile => ReleaseFile::factory()->create(['label_id' => $scenario['release']->label_id, 'release_id' => $scenario['release']->id, ...$attributes]);
    $artwork = $file(['kind' => 'artwork', 'mime_type' => 'image/png', 'original_name' => 'poster.png']);
    $file(['kind' => 'audio', 'mime_type' => 'audio/mpeg', 'original_name' => 'loose take.mp3', 'track_id' => null]);
    $file(['kind' => 'document', 'mime_type' => 'application/pdf', 'original_name' => 'press sheet.pdf']);

    visit("/releases/{$scenario['release']->id}?tab=files")
        ->assertSee('poster.png')
        ->assertPresent("img[src*='/{$artwork->id}?size=thumb']")
        ->assertPresent('[aria-label="Play loose take.mp3"]')
        ->assertPresent('[aria-label="Add loose take.mp3 to queue"]')
        ->click('[role="tab"]:has-text("Audio")')
        ->assertSee('loose take.mp3')
        ->assertDontSee('poster.png')
        ->assertDontSee('press sheet.pdf')
        ->click('[role="tab"]:has-text("All")')
        ->assertSee('press sheet.pdf')
        ->assertNoJavaScriptErrors();
});

test('a release that is on Discogs already is linked by pasting its address into the Discogs row', function () {
    Http::fake(['*' => Http::response([], 404)]);
    $scenario = royaltyScenario();
    // Without a barcode the browser does not search MusicBrainz.
    $scenario['release']->update(['upc' => null]);
    $this->actingAs($scenario['admin']);
    $linked = fn () => PlatformLink::query()->withoutGlobalScopes()->where('release_id', $scenario['release']->id)->where('platform', 'discogs')->value('url');

    $page = visit("/releases/{$scenario['release']->id}?tab=links")
        ->assertSee('Already on Discogs?')
        // A master release is not a release page: the browser keeps the form from being sent.
        ->type('[data-link-existing="discogs"] input[name="url"]', 'https://www.discogs.com/master/654321')
        ->click('[data-link-existing="discogs"] button')
        ->wait(0.5);

    expect($linked())->toBeNull();

    $page->clear('[data-link-existing="discogs"] input[name="url"]')
        ->type('[data-link-existing="discogs"] input[name="url"]', 'https://www.discogs.com/release/123456-Example-Artist-Example-Release')
        ->click('[data-link-existing="discogs"] button')
        ->assertSee('Link added.')
        ->assertNoJavaScriptErrors();

    expect($linked())->toBe('https://www.discogs.com/release/123456-Example-Artist-Example-Release');
});

test('a missing contract is flagged in the release list and added in the track row of the release, which different contracts are not', function () {
    $label = Label::factory()->create();
    $deal = Contract::factory()->create(['label_id' => $label->id, 'name' => 'Example Deal']);
    $otherDeal = Contract::factory()->create(['label_id' => $label->id, 'name' => 'Sample Deal']);
    $partly = Release::factory()->create(['label_id' => $label->id, 'name' => 'Example Release']);
    Track::factory()->create(['label_id' => $label->id, 'release_id' => $partly->id, 'name' => 'Example Track One', 'track_number' => 1, 'contract_id' => $deal->id]);
    Track::factory()->create(['label_id' => $label->id, 'release_id' => $partly->id, 'name' => 'Example Track Two', 'track_number' => 2]);
    $remixes = Release::factory()->create(['label_id' => $label->id, 'name' => 'Example Remixes']);
    Track::factory()->create(['label_id' => $label->id, 'release_id' => $remixes->id, 'contract_id' => $deal->id]);
    Track::factory()->create(['label_id' => $label->id, 'release_id' => $remixes->id, 'contract_id' => $otherDeal->id]);
    $this->actingAs(labelAdmin($label));

    visit('/releases')
        ->assertSee('2 contracts')
        ->click('1 track without contract')
        ->assertPathIs("/releases/{$partly->id}")
        ->assertSee('1 track without contract')
        ->click('button[aria-label="Contract for Example Track Two"]')
        ->waitForText('Sample Deal')
        ->click('Sample Deal')
        ->assertMissing('button[aria-label="Contract for Example Track Two"]')
        ->assertSee('2 contracts')
        ->assertDontSee('1 track without contract')
        ->assertNoJavaScriptErrors();
});

test('the calendar shows a release on its days, moves by the month and hands out the address of its feed', function () {
    $label = Label::factory()->create(['name' => 'Example Records']);
    Release::factory()->create(['label_id' => $label->id, 'name' => 'Example Release', 'released_on' => '2027-01-15', 'preorder_on' => '2026-12-18']);
    $this->actingAs(labelAdmin($label));

    visit('/calendar?month=2027-01')
        ->assertSeeIn('[data-calendar-month]', 'January 2027')
        ->assertSeeIn('[data-day="2027-01-15"]', 'Example Release')
        ->click('[aria-label="The month before"]')
        ->assertSeeIn('[data-calendar-month]', 'December 2026')
        ->assertSeeIn('[data-day="2026-12-18"]', 'Pre-order: Example Release')
        ->press('Subscribe')
        ->press('Make an address')
        ->assertSee('Make a new address')
        ->assertScript('document.querySelector("[aria-label=\"Address of the feed\"]").value.includes("/cal/")', true)
        ->press('Switch off')
        ->assertSee('Make an address')
        ->assertNoJavaScriptErrors();

    expect($label->refresh()->calendar_token)->toBeNull();
});
