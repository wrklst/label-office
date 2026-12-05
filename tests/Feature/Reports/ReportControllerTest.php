<?php

use App\Enums\LabelRole;
use App\Http\Controllers\ReportController;
use App\Models\Artist;
use App\Models\Label;
use App\Models\Payee;
use App\Models\PlayCount;
use App\Models\Release;
use App\Models\Track;
use App\Models\Transaction;
use App\Models\User;
use App\Services\Reports\Selection;
use App\Support\CurrentLabel;
use Illuminate\Http\Request;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * A label with two releases of two artists: one streamed on Spotify in
 * Germany, the other sold as a download on Bandcamp in France.
 *
 * @return array{label: Label, artist: Artist, release: Release, track: Track, other: Release}
 */
function reportedLabel(): array
{
    $label = Label::factory()->create(['name' => 'Example Records']);
    $artist = Artist::factory()->create(['label_id' => $label->id, 'name' => 'Example Artist']);
    $release = Release::factory()->create(['label_id' => $label->id, 'artist_id' => $artist->id, 'name' => 'Example Release']);
    $track = Track::factory()->create(['label_id' => $label->id, 'release_id' => $release->id, 'artist_id' => $artist->id, 'name' => 'Example Track']);
    $other = Release::factory()->create(['label_id' => $label->id, 'artist_id' => Artist::factory()->create(['label_id' => $label->id])->id, 'name' => 'Sample Release']);
    Transaction::factory()->create([
        'label_id' => $label->id, 'release_id' => $release->id, 'track_id' => $track->id, 'retailer' => 'Spotify', 'format' => 'Subscription Audio Stream',
        'quantity' => 1000, 'total' => '3', 'region' => 'DE', 'timestamp' => '2026-01-31', 'paid_timestamp' => '2026-04-15',
    ]);
    Transaction::factory()->create([
        'label_id' => $label->id, 'release_id' => $other->id, 'retailer' => 'Bandcamp', 'format' => 'Download Album',
        'quantity' => 2, 'total' => '16', 'region' => 'FR', 'timestamp' => '2026-03-10', 'paid_timestamp' => '2026-03-10',
    ]);
    Transaction::factory()->labelCost()->create(['label_id' => $label->id, 'total' => '-5', 'timestamp' => '2026-03-01', 'paid_timestamp' => '2026-03-01']);
    PlayCount::factory()->create(['label_id' => $label->id, 'track_id' => $track->id, 'platform' => 'spotify', 'plays' => 1200, 'period_start' => '2026-01-01', 'period_end' => '2026-01-31']);

    return compact('label', 'artist', 'release', 'track', 'other');
}

test('the report and its PDF send a guest to sign in and a payee to their own pages', function (string $route) {
    $label = Label::factory()->create();
    $payee = User::factory()->create(['current_label_id' => $label->id]);
    $label->users()->attach($payee, ['role' => LabelRole::Payee->value, 'payee_id' => Payee::factory()->create(['label_id' => $label->id])->id]);

    $this->get(route($route))->assertRedirect(route('login'));
    $this->actingAs($payee)->get(route($route))->assertRedirect(route('portal.index'));
})->with(['reports.index', 'reports.pdf']);

test('the report covers the whole label, listed by release, until it is narrowed', function () {
    ['label' => $label, 'release' => $release] = reportedLabel();

    $this->actingAs(labelAdmin($label))->get(route('reports.index'))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('reports/index')
        ->where('filters', ['from' => null, 'to' => null, 'date' => null, 'artist' => null, 'release' => null, 'track' => null, 'platform' => null, 'kind' => null, 'region' => null, 'by' => 'release'])
        ->where('figures.income', 19)->where('figures.expense', -5)->where('figures.net', 14)
        ->where('figures.streams', 1000)->where('figures.downloads', 2)->where('figures.plays', 1200)
        ->where('report.total', 19)
        ->has('rows', 3)
        ->where('rows.0.label', 'Sample Release')->where('rows.0.income', 16)
        ->where('rows.1.id', $release->id)->where('rows.1.plays', 1200)->where('rows.1.streams', 1000)
        ->where('rows.2.label', 'No release')->where('rows.2.expense', -5)
        ->where('flow.received', '19.000000000000000')
        ->has('platformOptions', 2)->where('platformOptions.0', ['id' => 'bandcamp', 'name' => 'Bandcamp']));
});

test('the report is narrowed to what the address names, and lists the level below it', function (Closure $query, int $income, ?int $plays, string $by) {
    $records = reportedLabel();

    $this->actingAs(labelAdmin($records['label']))->get(route('reports.index', $query($records)))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('figures.income', $income)->where('figures.plays', $plays)->where('filters.by', $by));
})->with([
    'an artist' => [fn (array $records) => ['artist' => $records['artist']->id], 3, 1200, 'release'],
    'a release' => [fn (array $records) => ['release' => $records['release']->id], 3, 1200, 'track'],
    'a release without counts' => [fn (array $records) => ['release' => $records['other']->id], 16, 0, 'track'],
    'a track' => [fn (array $records) => ['track' => $records['track']->id], 3, 1200, 'month'],
    'a platform' => [fn (array $records) => ['platform' => 'bandcamp'], 16, 0, 'release'],
    // Counts are plays: they say nothing of downloads, and nothing by country.
    'a kind of use' => [fn (array $records) => ['kind' => 'downloads'], 16, null, 'release'],
    'a country' => [fn (array $records) => ['region' => 'DE'], 3, null, 'release'],
    'dates by sale date' => [fn (array $records) => ['from' => '2026-01-01', 'to' => '2026-01-31'], 3, 1200, 'release'],
    'dates by paid date' => [fn (array $records) => ['from' => '2026-03-01', 'to' => '2026-03-31', 'date' => 'paid'], 16, 0, 'release'],
    'the grouping asked for' => [fn (array $records) => ['release' => $records['release']->id, 'by' => 'year'], 3, 1200, 'year'],
]);

test('the report names what it is narrowed to', function () {
    ['label' => $label, 'artist' => $artist, 'release' => $release, 'track' => $track] = reportedLabel();

    $this->actingAs(labelAdmin($label))
        ->get(route('reports.index', ['artist' => $artist->id, 'release' => $release->id, 'track' => $track->id, 'platform' => 'spotify', 'kind' => 'streams', 'region' => 'DE']))
        ->assertInertia(fn (Assert $page) => $page->where('chosen', [
            'artist' => ['id' => $artist->id, 'name' => 'Example Artist'],
            'release' => ['id' => $release->id, 'name' => 'Example Release'],
            'track' => ['id' => $track->id, 'name' => 'Example Track'],
            'platform' => ['key' => 'spotify', 'name' => 'Spotify'],
            'kind' => ['key' => 'streams', 'label' => 'Streams'],
            'region' => 'DE',
        ])->where('figures.income', 3));
});

test('a record of another label, a kind there is none of and a grouping there is none of narrow nothing', function () {
    ['label' => $label] = reportedLabel();
    $foreign = Release::factory()->create(['name' => 'Foreign Release']);
    Transaction::factory()->create(['label_id' => $foreign->label_id, 'release_id' => $foreign->id, 'total' => '500']);

    $this->actingAs(labelAdmin($label))->get(route('reports.index', ['release' => $foreign->id, 'kind' => 'vinyl', 'by' => 'payee']))
        ->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('chosen.release', null)->where('filters.release', null)->where('filters.kind', null)->where('filters.by', 'release')
        ->where('figures.income', 19));
});

test('a date that is none is refused with the reason', function () {
    $this->actingAs(labelAdmin(Label::factory()->create()))->get(route('reports.index', ['from' => 'yesterday-ish']))
        ->assertSessionHasErrors(['from' => 'The from field must be a valid date.']);
});

test('the report prints as a PDF named after what it is of', function (Closure $query, string $name) {
    $records = reportedLabel();

    $response = $this->actingAs(labelAdmin($records['label']))->get(route('reports.pdf', $query($records)))->assertOk()
        ->assertHeader('Content-Type', 'application/pdf')
        ->assertHeader('Content-Disposition', "attachment; filename=\"{$name}.pdf\"");

    expect($response->getContent())->toStartWith('%PDF-');
})->with([
    'the label' => [fn (array $records) => [], 'label-report-example-records'],
    'an artist' => [fn (array $records) => ['artist' => $records['artist']->id], 'artist-report-example-artist'],
    'a release' => [fn (array $records) => ['release' => $records['release']->id, 'from' => '2026-01-01', 'to' => '2026-12-31'], 'release-report-example-release'],
    'a track' => [fn (array $records) => ['track' => $records['track']->id, 'by' => 'release'], 'track-report-example-track'],
]);

test('a release whose name is as long as a month prints under its name', function () {
    ['label' => $label, 'other' => $other] = reportedLabel();
    $other->update(['name' => 'Spirits']);

    $this->actingAs(labelAdmin($label))->get(route('reports.pdf'))->assertOk()->assertHeader('Content-Type', 'application/pdf');
});

test('the printed report says what it covers and holds only the selection', function () {
    ['label' => $label, 'release' => $release] = reportedLabel();
    app(CurrentLabel::class)->set($label, LabelRole::Admin);
    $selection = Selection::fromRequest(Request::create(route('reports.index'), 'GET', ['release' => $release->id, 'from' => '2026-01-01', 'to' => '2026-12-31']));
    $report = ReportController::report($selection, 'track');

    $html = view('report-pdf', [...$report, 'label' => $label, 'title' => 'Release report', 'name' => 'Example Release', 'grouping' => 'Tracks', 'more' => 0])->render();

    expect($html)->toContain('Example Records · Release report')
        ->toContain('1 Jan 2026 – 31 Dec 2026, by sale date · Release: Example Release')
        ->toContain('Example Track')
        ->toContain('3.00 EUR')
        ->toContain('Counted by the platforms')
        ->not->toContain('Sample Release');
});
