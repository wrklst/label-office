<?php

use App\Enums\AirplayOrigin;
use App\Enums\AirplaySiteCategory;
use App\Models\Airplay;
use App\Models\AirplayFinding;
use App\Models\AirplaySite;
use App\Models\Artist;
use App\Models\DataImport;
use App\Models\Label;
use App\Models\Release;
use App\Models\Track;
use App\Models\Transaction;
use App\Services\Imports\ImportRunner;
use Illuminate\Support\Facades\Storage;

test('an airplay is added by hand and shows where it is known from', function () {
    $label = Label::factory()->create();
    Airplay::factory()->create(['label_id' => $label->id, 'track_name' => 'Example Track', 'station' => 'Example Radio', 'origin' => AirplayOrigin::Statement]);
    $this->actingAs(labelAdmin($label));

    visit('/airplays')
        ->assertSeeIn('[data-slot="table"]', 'Neighbouring rights statement')
        ->click('New airplay')
        ->fill('track_name', 'Sample Track')
        ->fill('station', 'Sample FM')
        ->press('[role="dialog"] button:has-text("Create airplay")')
        ->assertSee('Airplay created.')
        ->assertSeeIn('[data-slot="table"]', 'Sample FM')
        ->assertSeeIn('[data-slot="table"]', 'Entered by hand')
        ->assertMissing('[role="dialog"]')
        ->assertNoJavaScriptErrors();
});

test('a finding is kept as a new airplay and leaves the list of findings', function () {
    $label = Label::factory()->create();
    $track = Track::factory()->create(['label_id' => $label->id, 'name' => 'Example Track']);
    AirplayFinding::factory()->create([
        'label_id' => $label->id, 'track_id' => $track->id, 'title' => 'Playlist of the morning show', 'domain' => 'radio.example.com', 'is_radio' => true,
    ]);
    $this->actingAs(labelAdmin($label));

    visit('/airplays')
        ->assertSee('Findings to review (1)')
        ->assertSee('Radio or mix site')
        ->press('Keep')
        ->assertDontSee('Findings to review')
        ->assertSee('radio.example.com')
        ->assertSee('Web search')
        ->assertSee('Not researched yet')
        ->assertNoJavaScriptErrors();

    expect(Airplay::query()->withoutGlobalScope('label')->sole()->origin)->toBe(AirplayOrigin::Search);
});

test('saying that a finding is on a shop removes it and enters the site in the register', function () {
    $label = Label::factory()->create();
    $track = Track::factory()->create(['label_id' => $label->id, 'name' => 'Example Track']);
    AirplayFinding::factory()->create([
        'label_id' => $label->id, 'track_id' => $track->id, 'title' => 'Example Track to buy', 'domain' => 'www.shop.example.net', 'is_radio' => false,
        'excerpt' => "First line the page said\nSecond line the page said",
    ]);
    AirplayFinding::factory()->create(['label_id' => $label->id, 'track_id' => $track->id, 'title' => 'Playlist of the morning show', 'domain' => 'radio.example.com', 'is_radio' => false]);
    $this->actingAs(labelAdmin($label));

    visit('/airplays')
        ->assertSee('Findings to review (2)')
        ->assertSee('Site not categorised')
        ->assertSee('Second line the page said')
        ->select('[aria-label="What kind of site shop.example.net is"]', 'shop')
        ->assertSee('Findings to review (1)')
        ->assertDontSee('Example Track to buy')
        ->assertSee('Sites (1)')
        ->click('Show the sites')
        ->assertSeeIn('[data-slot="table"]:has-text("Said by")', 'shop.example.net')
        ->assertSeeIn('[data-slot="table"]:has-text("Said by")', 'You')
        ->assertNoJavaScriptErrors();

    expect(AirplaySite::query()->withoutGlobalScope('label')->sole()->only(['domain', 'category']))->toBe(['domain' => 'shop.example.net', 'category' => AirplaySiteCategory::Shop]);
});

test('a link is added to an airplay in its links dialog', function () {
    $label = Label::factory()->create();
    $airplay = Airplay::factory()->create(['label_id' => $label->id, 'track_name' => 'Example Track', 'station' => 'Example Radio']);
    $this->actingAs(labelAdmin($label));

    visit('/airplays')
        ->click('[aria-label="Links for Example Track on Example Radio"]')
        ->fill('url', 'https://example.com/'.str_repeat('a-very-long-playlist-address/', 12))
        ->fill('title', 'Playlist')
        ->press('Add link')
        ->assertSeeIn('[role="dialog"]', 'Entered by hand')
        ->assertScript('document.querySelector(\'[role="dialog"]\').scrollWidth <= document.querySelector(\'[role="dialog"]\').clientWidth', true)
        ->assertNoJavaScriptErrors();

    expect($airplay->refresh()->links[0]['url'])->toStartWith('https://example.com/a-very-long');
});

test('an import held for a possible duplicate is merged from its review screen', function () {
    $label = Label::factory()->create(['currency' => 'EUR']);
    $release = Release::factory()->create(['label_id' => $label->id, 'name' => 'Example Release']);
    $booking = Transaction::factory()->create([
        'label_id' => $label->id, 'release_id' => $release->id, 'data_import_id' => null, 'type' => 'income', 'timestamp' => '2026-03-31',
        'paid_timestamp' => '2026-03-31', 'total' => '25', 'converted_total' => '25', 'currency' => 'EUR', 'format' => 'Performance Rights',
        'importer_source' => 'manual', 'memo' => 'Entered by hand',
    ]);
    Storage::disk('local')->put('imports/duplicates.csv', "paid date,total,release name,format\n2026-03-31,25,Example Release,Neighboring Rights\n");
    $import = app(ImportRunner::class)->run(DataImport::factory()->create([
        'label_id' => $label->id, 'importer' => 'template', 'status' => 'pending', 'file_path' => 'imports/duplicates.csv',
    ]), $label);
    $this->actingAs(labelAdmin($label));

    visit("/data-imports/{$import->id}")
        ->assertSee('Possible duplicates (1)')
        ->assertSee('Entered by hand')
        ->press('Import with these decisions')
        ->assertSee('1 transactions imported.')
        ->assertSee('Duplicates decided at import')
        ->assertNoJavaScriptErrors();

    expect(Transaction::query()->withoutGlobalScope('label')->find($booking->id))->toBeNull()
        ->and(Transaction::query()->withoutGlobalScope('label')->sole()->data_import_id)->toBe($import->id);
});

test('an airplay leads to its track, the track to its artist, and back to its airplay', function () {
    $label = Label::factory()->create();
    $artist = Artist::factory()->create(['label_id' => $label->id, 'name' => 'Example Artist']);
    $release = Release::factory()->create(['label_id' => $label->id, 'name' => 'Example Release']);
    $track = Track::factory()->create(['label_id' => $label->id, 'release_id' => $release->id, 'artist_id' => $artist->id, 'name' => 'Example Track']);
    Airplay::factory()->create(['label_id' => $label->id, 'track_id' => $track->id, 'track_name' => 'Example Track', 'artist_name' => 'Example Artist', 'station' => 'Example Radio']);
    $this->actingAs(labelAdmin($label));

    visit('/airplays')
        ->click('Example Track')
        ->assertPathIs("/tracks/{$track->id}")
        ->assertSee('Where this track was played and how we know.')
        ->assertSee('Example Radio')
        ->assertSee('Example Release')
        ->click('Example Artist')
        ->assertPathIs("/artists/{$artist->id}")
        ->click('[role="tab"]:has-text("Tracks")')
        ->assertSee('Example Release')
        ->click('Example Track')
        ->assertPathIs("/tracks/{$track->id}")
        ->click('Manage airplay and findings')
        ->assertQueryStringHas('track', (string) $track->id)
        ->assertSee('Clear filters')
        ->assertNoJavaScriptErrors();
});
