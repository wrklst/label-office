<?php

use App\Models\Contract;
use App\Models\ContractSplit;
use App\Models\DataImport;
use App\Models\Label;
use App\Models\Payee;
use App\Models\PlayCount;
use App\Models\Release;
use App\Models\Track;
use App\Models\Transaction;

/**
 * A label whose one release was streamed on Spotify and Apple Music and
 * sold on Bandcamp in three months, with what Spotify counted itself.
 *
 * @return array{label: Label, release: Release, track: Track}
 */
function streamedLabel(): array
{
    $label = Label::factory()->create(['name' => 'Example Records']);
    $release = Release::factory()->create(['label_id' => $label->id, 'name' => 'Example Release']);
    $track = Track::factory()->create(['label_id' => $label->id, 'release_id' => $release->id, 'name' => 'Example Track']);
    $shared = ['label_id' => $label->id, 'release_id' => $release->id, 'track_id' => $track->id];

    foreach (['2026-01-31' => 1, '2026-02-28' => 2, '2026-03-31' => 3] as $day => $factor) {
        Transaction::factory()->create([...$shared, 'retailer' => 'Spotify', 'format' => 'Subscription Audio Stream', 'quantity' => 1000 * $factor, 'total' => (string) (3 * $factor), 'timestamp' => $day]);
        Transaction::factory()->create([...$shared, 'retailer' => 'Apple/iTunes', 'format' => 'Subscription Audio Stream', 'quantity' => 200 * $factor, 'total' => (string) $factor, 'timestamp' => $day]);
        Transaction::factory()->create([...$shared, 'retailer' => 'Bandcamp', 'format' => 'Download Album', 'quantity' => $factor, 'total' => (string) (8 * $factor), 'timestamp' => $day, 'region' => 'DE']);
    }

    PlayCount::factory()->create(['label_id' => $label->id, 'track_id' => $track->id, 'platform' => 'spotify', 'plays' => 6600, 'period_start' => '2026-01-01', 'period_end' => '2026-03-31']);

    return compact('label', 'release', 'track');
}

test('the dashboard draws how income developed by platform, and a figure opens the report narrowed to it', function () {
    $this->actingAs(labelAdmin(streamedLabel()['label']));

    $page = visit('/dashboard?from=2026-01-01&to=2026-12-31')
        ->assertSee('How the income developed')
        ->assertSee('Apple Music')
        ->assertSee('Counted by the platforms')
        ->assertSee('6,600')
        ->assertSee('Releases by income')
        // The release sold six albums on Bandcamp, next to its streams.
        ->assertSeeIn('[data-movers] thead', 'Sold')
        ->assertSeeIn('[data-movers] [data-sold]', '6')
        ->assertPresent('[data-development="total"] [data-month="2026-03"]')
        // March is the highest month: once the columns have grown, its parts fill the column and no more, so it ends on the top line of the scale and not above it.
        ->wait(1)
        ->assertScript('(() => { const column = document.querySelector(\'[data-development="total"] [data-month="2026-03"] > div\'); const top = Math.min(...[...column.children].map((part) => part.getBoundingClientRect().top)); const line = column.getBoundingClientRect().top + parseFloat(getComputedStyle(column).paddingTop); return Math.abs(top - line) < 1; })()', true);

    // Sold counts the downloads and records, which is where a shop such as Bandcamp shows: six albums in three months, three of them in March.
    $page->click('[aria-label="What the chart shows"] button:has-text("Sold")')
        ->assertPresent('[data-development="sold"] [data-month="2026-03"]')
        ->hover('[data-development="sold"] [data-month="2026-03"]')
        ->assertSeeIn('[data-development="sold"] [role="status"] li', 'Bandcamp')
        ->assertSeeIn('[data-development="sold"] [role="status"] li', '3')
        ->assertDontSeeIn('[data-development="sold"] [role="status"]', 'Spotify')
        // Three is the most a month sold: the scale runs to four with two in the middle, never to a half copy.
        ->assertDontSeeIn('[data-development="sold"]', '1.5');

    // "Per stream" is a figure above the chart too: the one pressed is the chart's.
    $page->click('[aria-label="What the chart shows"] button:has-text("Per stream")')
        ->assertPresent('[data-development="rate"] svg path')
        ->click('[data-stat="Streams on statements"]')
        ->assertPathIs('/reports')
        ->assertQueryStringHas('kind', 'streams')
        ->assertQueryStringHas('from', '2026-01-01')
        ->assertSee('Streams: what earned most')
        ->assertNoJavaScriptErrors();
});

test('the report holds the plays the platforms counted against the income, and a row, a platform or a kind narrows it', function () {
    ['label' => $label, 'release' => $release, 'track' => $track] = streamedLabel();
    $this->actingAs(labelAdmin($label));

    visit('/reports')
        ->assertSee('The catalogue')
        ->assertSee('Whole selection')
        ->assertPresent('[data-platform="spotify"] svg')
        ->click('[aria-label="What the chart shows"] button:has-text("Streams")')
        ->assertPresent('[data-development="streams"] [data-lines="counted"] path')
        // A release leads to its tracks, a track to its months.
        ->click("[data-catalogue=\"release\"] [data-row=\"{$release->id}\"]")
        ->assertQueryStringHas('release', (string) $release->id)
        ->assertPresent("[data-catalogue=\"track\"] [data-row=\"{$track->id}\"]")
        ->click("[data-catalogue=\"track\"] [data-row=\"{$track->id}\"]")
        ->assertQueryStringHas('track', (string) $track->id)
        ->assertPresent('[data-catalogue="month"] [data-row="2026-03"]')
        ->click('[data-platform="spotify"] a')
        ->assertQueryStringHas('platform', 'spotify')
        ->assertDontSee('Apple Music')
        ->assertNoJavaScriptErrors();
});

test('the columns switched off are remembered with the account, and the PDF and the CSV are asked for those shown', function () {
    ['label' => $label] = streamedLabel();
    $admin = labelAdmin($label);
    $this->actingAs($admin);

    visit('/reports')
        ->assertSee('Payee share')
        ->assertAttributeDoesntContain('a:has-text("CSV")', 'href', 'columns=')
        ->click('[aria-label="Columns shown"] button:has-text("Shares")')
        ->click('[aria-label="Columns shown"] button:has-text("Downloads")')
        ->assertDontSee('Payee share')
        ->assertAttributeContains('a:has-text("CSV")', 'href', 'columns=streams%2Cother%2Ccosts')
        ->assertAttributeContains('a:has-text("PDF")', 'href', 'columns=streams%2Cother%2Ccosts')
        // This waits until the choice has reached the server.
        ->assertNoJavaScriptErrors();

    expect($admin->refresh()->hidden_report_columns)->toBe(['downloads', 'shares']);

    // Another browser of the same person: nothing of the choice is kept in this one.
    visit('/reports')
        ->assertSee('The catalogue')
        ->assertDontSee('Payee share')
        ->assertAttribute('[aria-label="Columns shown"] button:has-text("Shares")', 'aria-pressed', 'false')
        ->assertAttribute('[aria-label="Columns shown"] button:has-text("Streams")', 'aria-pressed', 'true')
        ->assertAttributeContains('a:has-text("PDF")', 'href', 'columns=streams%2Cother%2Ccosts')
        ->assertNoJavaScriptErrors();
});

test('what the payees get comes in after the page, and again for what the report is narrowed to', function () {
    ['label' => $label, 'release' => $release, 'track' => $track] = streamedLabel();
    $contract = Contract::factory()->create(['label_id' => $label->id]);
    $payee = Payee::factory()->create(['label_id' => $label->id]);
    ContractSplit::factory()->create(['contract_id' => $contract->id, 'payee_id' => $payee->id, 'split_amount' => '0.25']);
    $track->update(['contract_id' => $contract->id]);
    // Of the 18 the payee earned, 6 were advanced.
    Transaction::factory()->create(['label_id' => $label->id, 'release_id' => $release->id, 'payee_id' => $payee->id, 'type' => 'transfer', 'total' => '-6', 'timestamp' => '2026-01-10', 'paid_timestamp' => '2026-01-10']);
    // And 7 are owed beyond the earnings, on no release: a row only the shares know of.
    Transaction::factory()->create(['label_id' => $label->id, 'payee_id' => $payee->id, 'type' => 'transfer', 'total' => '7', 'timestamp' => '2026-06-01', 'paid_timestamp' => '2026-06-01']);
    $this->actingAs(labelAdmin($label));

    visit('/reports')
        ->waitForText('still owed to them')
        ->assertSeeIn('[data-shares]', '€18.00')
        ->assertSeeIn('[data-shares]', '€19.00')
        ->assertSeeIn('[data-shares]', '€54.00')
        ->assertSeeIn("[data-catalogue=\"release\"] [data-row=\"{$release->id}\"]", '€12.00')
        ->assertSeeIn('[data-catalogue="release"] [data-row="null"]', 'No release')
        ->assertSeeIn('[data-catalogue="release"] [data-row="null"]', '€7.00')
        // Spotify paid 18 of the 72: a quarter of the share, and of what is still owed.
        ->click('[data-platform="spotify"] a')
        ->waitForText('€4.50 of it')
        ->assertSeeIn('[data-shares]', '€3.00')
        ->assertNoJavaScriptErrors();
});

test('who paid leads from the dashboard to what they paid for, the most first, and back', function () {
    ['label' => $label, 'release' => $release, 'track' => $track] = streamedLabel();
    $quiet = Track::factory()->create(['label_id' => $label->id, 'release_id' => $release->id, 'name' => 'Quiet Track']);
    $import = DataImport::factory()->create(['label_id' => $label->id, 'name' => 'Example Statement']);

    // A society pays for neither streams nor downloads, and says no number of plays.
    foreach ([[$track, '30'], [$quiet, '10']] as [$of, $total]) {
        Transaction::factory()->create(['label_id' => $label->id, 'data_import_id' => $import->id, 'release_id' => $release->id, 'track_id' => $of->id, 'retailer' => 'Gramex Finland', 'format' => 'Neighboring Rights', 'quantity' => null, 'usage_type' => $total === '30' ? 'YLEISRADIO' : 'WEBCASTING', 'total' => $total, 'timestamp' => '2026-06-30', 'region' => 'FI']);
    }

    $this->actingAs(labelAdmin($label));

    visit('/dashboard?from=2026-01-01&to=2026-12-31')
        ->assertSee('Where the income came from')
        ->click('[data-ranked] a:has-text("Gramex Finland")')
        ->assertPathIs('/reports')
        ->assertQueryStringHas('platform', 'x-gramex-finland')
        ->assertQueryStringHas('from', '2026-01-01')
        ->assertSee('Gramex Finland: what earned most')
        ->assertSeeIn("[data-catalogue=\"track\"] [data-row=\"{$track->id}\"] [data-place]", '1')
        ->assertSeeIn("[data-catalogue=\"track\"] [data-row=\"{$track->id}\"]", '75%')
        ->assertSeeIn("[data-catalogue=\"track\"] [data-row=\"{$quiet->id}\"] [data-place]", '2')
        // Tiles and columns nothing is in are left out, and with the columns their switches.
        ->assertMissing('[data-stat="Streams on statements"]')
        ->assertDontSeeIn('[data-catalogue]', 'Per stream')
        ->assertDontSeeIn('[data-catalogue]', 'Expenses')
        ->assertMissing('[aria-label="Columns shown"] button:has-text("Downloads")')
        ->assertSee('What Gramex Finland paid for')
        // Of one track: what it was paid for, without what the others were.
        ->click("[data-catalogue=\"track\"] [data-row=\"{$track->id}\"] button")
        ->assertSee('What Gramex Finland paid for: Example Track')
        ->assertSeeIn('[data-ranked] >> nth=0', 'YLEISRADIO')
        ->assertSeeIn('[data-ranked] >> nth=0', '€30.00')
        ->assertDontSee('WEBCASTING')
        // A use leads to everything it was paid for, not to the one track it was clicked on.
        ->click('[data-ranked] a:has-text("YLEISRADIO")')
        ->assertQueryStringHas('use', 'YLEISRADIO')
        ->assertQueryStringMissing('track')
        ->assertSee('Gramex Finland, YLEISRADIO: what earned most')
        ->assertPresent("[data-catalogue=\"track\"] [data-row=\"{$track->id}\"]")
        ->click('button:has-text("YLEISRADIO")')
        ->assertQueryStringMissing('use')
        ->assertPresent("[data-catalogue=\"track\"] [data-row=\"{$quiet->id}\"]")
        // The same from the import the money came with: Bandcamp and Spotify are not in it.
        ->navigate("/data-imports/{$import->id}")
        ->click('[data-platform="x-gramex-finland"] a')
        ->assertPathIs('/reports')
        ->assertQueryStringHas('import', (string) $import->id)
        ->assertSee('Example Statement')
        ->click('button:has-text("Example Statement")')
        ->assertQueryStringMissing('import')
        ->assertNoJavaScriptErrors();

    // A shop that sells whole albums is ranked by release.
    visit('/dashboard?from=2026-01-01&to=2026-12-31')
        ->click('[data-ranked] a:has-text("Bandcamp")')
        ->assertPresent("[data-catalogue=\"release\"] [data-row=\"{$release->id}\"]")
        ->assertNoJavaScriptErrors();
});

test('the play counts page draws how the plays developed by platform and what was played most, on all of them or on the one chosen', function () {
    $label = Label::factory()->create(['name' => 'Example Records']);
    $release = Release::factory()->create(['label_id' => $label->id, 'name' => 'Example Release']);
    $track = Track::factory()->create(['label_id' => $label->id, 'release_id' => $release->id, 'name' => 'Example Track']);

    foreach (['2026-01-15' => 1, '2026-02-15' => 3, '2026-03-15' => 2] as $day => $factor) {
        PlayCount::factory()->create(['label_id' => $label->id, 'track_id' => $track->id, 'platform' => 'spotify', 'plays' => 1000 * $factor, 'period_start' => $day, 'period_end' => $day]);
        PlayCount::factory()->create(['label_id' => $label->id, 'track_id' => $track->id, 'platform' => 'youtube', 'plays' => 400 * $factor, 'period_start' => $day, 'period_end' => $day]);
    }

    Transaction::factory()->create(['label_id' => $label->id, 'release_id' => $release->id, 'track_id' => $track->id, 'retailer' => 'Spotify', 'format' => 'Subscription Audio Stream', 'quantity' => 900, 'total' => '3', 'timestamp' => '2026-01-31']);
    $this->actingAs(labelAdmin($label));

    visit('/play-counts')
        ->assertSee('How the plays developed')
        ->assertSee('Releases by plays')
        ->assertSee('Tracks by plays')
        ->assertSee('8,400')
        ->assertPresent('[data-development="streams"] [data-month="2026-03"]')
        ->assertPresent('[data-play-report] [data-platform="youtube"] svg')
        ->click('[data-play-report] [data-platform="youtube"] button')
        ->assertSee('Tracks by plays on YouTube')
        ->assertSee('Releases by plays on YouTube')
        ->assertQueryStringHas('platform', 'youtube')
        ->click('button:has-text("All platforms") >> nth=0')
        ->assertDontSee('Tracks by plays on YouTube')
        ->assertNoJavaScriptErrors();
});
