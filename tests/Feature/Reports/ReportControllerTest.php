<?php

use App\Enums\LabelRole;
use App\Http\Controllers\ReportController;
use App\Models\Artist;
use App\Models\DataImport;
use App\Models\Label;
use App\Models\Payee;
use App\Models\PlayCount;
use App\Models\Release;
use App\Models\Track;
use App\Models\Transaction;
use App\Models\User;
use App\Services\Reports\Selection;
use App\Support\CurrentLabel;
use App\Support\Pdf;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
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

test('the report, its shares, its PDF and its CSV send a guest to sign in and a payee to their own pages', function (string $route) {
    $label = Label::factory()->create();
    $payee = User::factory()->create(['current_label_id' => $label->id]);
    $label->users()->attach($payee, ['role' => LabelRole::Payee->value, 'payee_id' => Payee::factory()->create(['label_id' => $label->id])->id]);

    $this->get(route($route))->assertRedirect(route('login'));
    $this->actingAs($payee)->get(route($route))->assertRedirect(route('portal.index'));
})->with(['reports.index', 'reports.shares', 'reports.pdf', 'reports.csv']);

test('the report covers the whole label, listed by release, until it is narrowed', function () {
    ['label' => $label, 'release' => $release] = reportedLabel();

    $this->actingAs(labelAdmin($label))->get(route('reports.index'))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('reports/index')
        ->where('filters', ['from' => null, 'to' => null, 'date' => null, 'artist' => null, 'release' => null, 'track' => null, 'platform' => null, 'kind' => null, 'region' => null, 'import' => null, 'use' => null, 'by' => 'release'])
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
            'import' => null,
            'use' => null,
        ])->where('figures.income', 3));
});

test('the report of an import holds its lines alone, and no counts, which are of no statement', function () {
    ['label' => $label, 'release' => $release] = reportedLabel();
    $import = DataImport::factory()->create(['label_id' => $label->id, 'name' => 'Example Statement']);
    Transaction::factory()->create(['label_id' => $label->id, 'data_import_id' => $import->id, 'release_id' => $release->id, 'retailer' => 'Gramex Finland', 'format' => 'Neighboring Rights', 'quantity' => null, 'total' => '7']);

    $this->actingAs(labelAdmin($label))->get(route('reports.index', ['import' => $import->id]))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('chosen.import', ['id' => $import->id, 'name' => 'Example Statement'])->where('filters.import', $import->id)
        ->where('figures.income', 7)->where('figures.plays', null)->has('rows', 1));
});

test('narrowed to a platform the report says what it paid for, in the words of the statement and the most first', function () {
    ['label' => $label, 'release' => $release, 'track' => $track] = reportedLabel();

    foreach (['WEBCASTING' => '2', 'YLEISRADIO' => '5', '' => '1'] as $use => $total) {
        Transaction::factory()->create(['label_id' => $label->id, 'release_id' => $release->id, 'track_id' => $track->id, 'retailer' => 'Gramex Finland', 'format' => 'Neighboring Rights', 'quantity' => null, 'usage_type' => $use ?: null, 'total' => $total]);
    }

    $this->actingAs(labelAdmin($label))->get(route('reports.index', ['platform' => 'x-gramex-finland', 'track' => $track->id]))->assertInertia(fn (Assert $page) => $page
        ->where('uses', [
            ['label' => 'YLEISRADIO', 'meaning' => 'the Finnish public broadcaster', 'total' => 5, 'units' => 0],
            ['label' => 'WEBCASTING', 'meaning' => null, 'total' => 2, 'units' => 0],
            ['label' => null, 'meaning' => null, 'total' => 1, 'units' => 0],
        ]));
    // Each platform has words of its own, so nothing is told of all of them together, nor where no line names a use.
    $this->get(route('reports.index'))->assertInertia(fn (Assert $page) => $page->where('uses', []));
    $this->get(route('reports.index', ['platform' => 'bandcamp']))->assertInertia(fn (Assert $page) => $page->where('uses', []));
    $this->get(route('reports.pdf', ['platform' => 'x-gramex-finland']))->assertOk();
});

test('the report of one use holds what it was paid for, and another platform drops the use it has no word for', function () {
    ['label' => $label, 'release' => $release, 'track' => $track] = reportedLabel();
    $quiet = Track::factory()->create(['label_id' => $label->id, 'release_id' => $release->id]);

    foreach ([[$track, 'YLEISRADIO', '5'], [$quiet, 'YLEISRADIO', '9'], [$track, 'WEBCASTING', '2']] as [$of, $use, $total]) {
        Transaction::factory()->create(['label_id' => $label->id, 'release_id' => $release->id, 'track_id' => $of->id, 'retailer' => 'Gramex Finland', 'format' => 'Neighboring Rights', 'quantity' => null, 'usage_type' => $use, 'total' => $total]);
    }

    $this->actingAs(labelAdmin($label))->get(route('reports.index', ['platform' => 'x-gramex-finland', 'use' => 'YLEISRADIO', 'by' => 'track']))->assertInertia(fn (Assert $page) => $page
        ->where('chosen.use', 'YLEISRADIO')->where('figures.income', 14)->where('figures.plays', null)->where('uses', [])
        ->has('rows', 2)->where('rows.0.id', $quiet->id)->where('rows.0.income', 9)->where('rows.1.id', $track->id)->where('rows.1.income', 5));
    $this->get(route('reports.index', ['platform' => 'spotify', 'use' => 'YLEISRADIO']))->assertInertia(fn (Assert $page) => $page->where('filters.use', null)->where('figures.income', 3));
    $this->get(route('reports.index', ['use' => 'YLEISRADIO']))->assertInertia(fn (Assert $page) => $page->where('filters.use', null)->where('figures.income', 35));
    $this->get(route('reports.pdf', ['platform' => 'x-gramex-finland', 'use' => 'YLEISRADIO']))->assertOk();
});

test('a record of another label, a kind there is none of and a grouping there is none of narrow nothing', function () {
    ['label' => $label] = reportedLabel();
    $foreign = Release::factory()->create(['name' => 'Foreign Release']);
    $import = DataImport::factory()->create(['label_id' => $foreign->label_id]);
    Transaction::factory()->create(['label_id' => $foreign->label_id, 'data_import_id' => $import->id, 'release_id' => $foreign->id, 'total' => '500']);

    $this->actingAs(labelAdmin($label))->get(route('reports.index', ['release' => $foreign->id, 'import' => $import->id, 'kind' => 'vinyl', 'by' => 'payee']))
        ->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('chosen.release', null)->where('filters.release', null)->where('chosen.import', null)->where('filters.kind', null)->where('filters.by', 'release')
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

test('the page is shown without the shares, which it asks for apart: what the payees get, what is still owed and what the label keeps', function () {
    ['label' => $label, 'admin' => $admin, 'payee' => $payee, 'release' => $release, 'track' => $track] = royaltyScenario();
    Transaction::factory()->create(['label_id' => $label->id, 'release_id' => $release->id, 'payee_id' => $payee->id, 'type' => 'transfer', 'total' => '-20']);

    $this->actingAs($admin)->get(route('reports.index'))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('figures.net', 100)->where('figures.payee_share', null)->where('figures.still_owed', null)->where('figures.label_result', null)
        ->where('rows.0.id', $release->id)->where('rows.0.payee_share', null)->where('rows.0.label_result', null));

    $shared = ['payee_share' => 50.0, 'still_owed' => 30.0];

    $this->getJson(route('reports.shares'))->assertOk()->assertExactJson(['figures' => $shared, 'rows' => [['id' => $release->id, 'label' => 'Example Release', 'hint' => 'Example Artist', ...$shared]]]);
    // The rows are those of the report asked for the same way.
    $this->getJson(route('reports.shares', ['release' => $release->id]))->assertExactJson(['figures' => $shared, 'rows' => [['id' => $track->id, 'label' => 'Example Track', 'hint' => 'Example Artist', ...$shared]]]);
    $this->getJson(route('reports.shares', ['by' => 'month', 'from' => '2026-02-01']))->assertExactJson(['figures' => ['payee_share' => 0.0, 'still_owed' => 0.0], 'rows' => []]);

    // What the payee is owed beyond their earnings is a row of its own where nothing was earned, named for the page to show.
    Transaction::factory()->create(['label_id' => $label->id, 'payee_id' => $payee->id, 'type' => 'transfer', 'total' => '15', 'paid_timestamp' => '2026-03-01']);

    $this->getJson(route('reports.shares'))->assertExactJson(['figures' => ['payee_share' => 50.0, 'still_owed' => 45.0], 'rows' => [
        ['id' => $release->id, 'label' => 'Example Release', 'hint' => 'Example Artist', 'payee_share' => 50.0, 'still_owed' => 30.0],
        ['id' => null, 'label' => 'No release', 'hint' => null, 'payee_share' => 0.0, 'still_owed' => 15.0],
    ]]);
});

test('the groups of columns a person switched off are remembered with their account', function () {
    $label = Label::factory()->create();
    $admin = labelAdmin($label);
    $other = labelAdmin($label);

    $this->put(route('reports.columns'), ['hidden' => ['shares']])->assertRedirect(route('login'));
    $this->actingAs($admin)->putJson(route('reports.columns'), ['hidden' => ['shares', 'downloads', 'shares']])->assertOk()->assertExactJson(['hidden' => ['shares', 'downloads']]);

    expect($admin->refresh()->hidden_report_columns)->toBe(['shares', 'downloads'])
        ->and($other->refresh()->hidden_report_columns)->toBeNull();

    $this->get(route('reports.index'))->assertInertia(fn (Assert $page) => $page->where('auth.user.hidden_report_columns', ['shares', 'downloads']));
    // A group there is none of is refused, and so is saying nothing.
    $this->putJson(route('reports.columns'), ['hidden' => ['passwords']])->assertJsonValidationErrors('hidden.0');
    $this->putJson(route('reports.columns'))->assertJsonValidationErrors('hidden');
    $this->putJson(route('reports.columns'), ['hidden' => []])->assertOk();

    expect($admin->refresh()->hidden_report_columns)->toBe([]);
});

test('the report downloads as a CSV with every row, the selection as a whole and the columns asked for', function () {
    ['admin' => $admin, 'release' => $release] = royaltyScenario();
    // A name that a spreadsheet would run as a formula.
    $release->update(['name' => '=Example Release']);
    $this->actingAs($admin);

    $response = $this->get(route('reports.csv'))->assertOk()
        ->assertHeader('Content-Type', 'text/csv; charset=utf-8')
        ->assertHeader('Content-Disposition', 'attachment; filename=label-report-example-records.csv');

    expect($response->streamedContent())->toBe(<<<'CSV'
        Release,Artist,"Streams on statements","Income from streams","Per stream",Downloads,"Income from downloads","Other income",Income,Expenses,Net,"Payee share","Still owed","Label keeps"
        "'=Example Release","Example Artist",250,100,0.4,0,0,0,100,0,100,50,50,50
        "Whole selection",,250,100,0.4,0,0,0,100,0,100,50,50,50

        CSV)
        ->and($this->get(route('reports.csv', ['columns' => 'costs,shares']))->streamedContent())->toStartWith("Release,Artist,Income,Expenses,Net,\"Payee share\",\"Still owed\",\"Label keeps\"\n")
        // What the page shows with every group switched off, and a grouping that has no artist.
        ->and($this->get(route('reports.csv', ['columns' => 'none', 'by' => 'month', 'release' => $release->id]))->assertHeader('Content-Disposition', 'attachment; filename=release-report-example-release.csv')->streamedContent())
        ->toBe("Month,Income\n2026-01,100\n\"Whole selection\",100\n");
});

test('the printed report holds the columns asked for, and what the payees get only with the shares', function () {
    ['label' => $label, 'admin' => $admin] = royaltyScenario();
    app(CurrentLabel::class)->set($label, LabelRole::Admin);
    $report = ReportController::report(Selection::fromRequest(Request::create(route('reports.index'))), 'release');
    $printed = fn (array $with): string => view('report-pdf', [...$report, 'label' => $label, 'title' => 'Label report', 'name' => $label->name, 'grouping' => 'Releases', 'more' => 0, ...$with])->render();

    $catalogue = fn (array $with): string => Str::between($printed($with), '<table class="fixed catalogue">', '</table>');

    expect($catalogue([]))->toContain('Per stream')->toContain('Downloads')->toContain('Other income')->toContain('Expenses')->toContain('Payee share')->toContain('Still owed')->toContain('Label keeps')
        ->and($catalogue(['columns' => ['costs']]))->toContain('Income')->toContain('Expenses')->not->toContain('Per stream')->not->toContain('Downloads')->not->toContain('Other income')
        // Without the shares nothing of the report says what the payees get.
        ->and($printed(['columns' => ['costs']]))->not->toContain('Payee share')->not->toContain('Still owed')->not->toContain('Label keeps')
        ->and($this->actingAs($admin)->get(route('reports.pdf', ['columns' => 'none']))->assertOk()->getContent())->toStartWith('%PDF-');
});

test('the printed report carries the logo of the label, made small enough to print', function () {
    ['label' => $label, 'admin' => $admin] = royaltyScenario();
    Storage::disk('local')->put('branding/logo.webp', UploadedFile::fake()->image('logo.webp', 1200, 400)->getContent());
    $label->update(['logo_path' => 'local:branding/logo.webp']);

    $logo = Pdf::logo($label);

    expect($logo)->toStartWith('data:image/png;base64,')
        ->and(getimagesizefromstring(base64_decode(substr((string) $logo, 22)))[0])->toBe(600)
        ->and(view('report-pdf', [...ReportController::report(Selection::fromRequest(Request::create(route('reports.index'))), 'release'), 'label' => $label, 'logo' => $logo, 'title' => 'Label report', 'name' => $label->name, 'grouping' => 'Releases', 'more' => 0])->render())
        ->toContain('<img class="logo" src="data:image/png;base64,')
        ->and($this->actingAs($admin)->get(route('reports.pdf'))->assertOk()->getContent())->toStartWith('%PDF-');
});

test('a logo that is gone or is no image leaves the report without one', function (?string $content) {
    ['label' => $label, 'admin' => $admin] = royaltyScenario();
    $label->update(['logo_path' => 'local:branding/logo.png']);

    if ($content !== null) {
        Storage::disk('local')->put('branding/logo.png', $content);
    }

    expect(Pdf::logo($label))->toBeNull()
        ->and($this->actingAs($admin)->get(route('reports.pdf'))->assertOk()->getContent())->toStartWith('%PDF-');
})->with(['gone' => [null], 'no image' => ['<svg xmlns="http://www.w3.org/2000/svg"/>']]);
