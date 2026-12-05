<?php

use App\Enums\AirplaySiteCategory;
use App\Enums\LabelRole;
use App\Jobs\ReadAirplayList;
use App\Models\Airplay;
use App\Models\AirplayFinding;
use App\Models\AirplayList;
use App\Models\AirplaySite;
use App\Models\Artist;
use App\Models\Label;
use App\Models\Track;
use App\Models\User;
use App\Services\Airplay\ListScan;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Console\QueuedCommand;
use Illuminate\Http\Client\Request;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * A track by "Example Artist" called "Example Track".
 */
function listedTrack(Label $label, array $attributes = []): Track
{
    return Track::factory()->create([
        'label_id' => $label->id, 'name' => 'Example Track',
        'artist_id' => Artist::factory()->create(['label_id' => $label->id, 'name' => 'Example Artist']),
        ...$attributes,
    ]);
}

/**
 * A society's list as a PDF at the address, with the lines pdftotext makes of it.
 *
 * @param  list<string>  $lines
 */
function fakeListPdf(string $url, array $lines): void
{
    Http::preventStrayRequests();
    Http::fake([$url => fn () => Http::response('%PDF-1.4 example', 200, ['Content-Type' => 'application/pdf'])]);
    Process::fake(['*pdftotext*' => function (PendingProcess $process) use ($lines) {
        file_put_contents((string) Arr::last((array) $process->command), implode("\n", $lines));

        return Process::result();
    }]);
}

function findingOf(Track $track): AirplayFinding
{
    return AirplayFinding::query()->withoutGlobalScope('label')->where('track_id', $track->id)->latest('id')->firstOrFail();
}

test('the page of a society says which lists there are: what it links as a list is noted, other documents and files on other sites are not', function (string $society, string $page, string $html, array $lists) {
    Http::preventStrayRequests();
    Http::fake([$page => Http::response($html), '*' => Http::response('Maintenance', 503)]);

    $withoutList = app(ListScan::class)->discover();

    expect(AirplayList::query()->orderBy('id')->get()->map(fn (AirplayList $list): array => [$list->society, $list->title, $list->url])->all())->toBe(array_map(fn (array $list): array => [$society, ...$list], $lists))
        ->and($withoutList)->toBe(array_values(array_diff(['IMRO', 'GVL', 'Gramex', 'GEMA', 'SUISA'], [$society])));
})->with([
    'IMRO' => ['IMRO', 'imro.ie/music-creators/royalties*', '<a href="https://imro.ie/wp-content/uploads/2026/11/Unmatched-Performances.pdf" target="_blank" rel="noopener">Unmatched Performances</a> <a href="https://imro.ie/wp-content/uploads/2026/11/Unmatched-Commercials.pdf">Unmatched Commercials</a>', [
        ['Unmatched Performances', 'https://imro.ie/wp-content/uploads/2026/11/Unmatched-Performances.pdf'],
    ]],
    'GVL, with addresses relative to the page and two links to one file' => ['GVL', 'gvl.de/en/rights-holders/*', '<a href="/sites/default/files/2026-09/GVL_Unallocated_Usages_2024_SR_31082026.pdf" target="_blank">Unallocated usages sound
        recordings 2024 (as of 31/08/2026)</a> <a href="/sites/default/files/2026-09/GVL_Unallocated_Usages_2024_SR_31082026.pdf"><span>(PDF | 301.8 MB)</span></a>
        <a href="/sites/default/files/2026-09/GVL_Unallocated_Usages_2024_VC_31082026.pdf">Unallocated usages audiovisual recordings 2024</a>
        <a href="/sites/default/files/annual-report.pdf">Annual report</a> <a href="https://files.example.com/GVL_Unallocated_Usages_2023_SR_31082026.pdf">Elsewhere</a>', [
        ['Unallocated usages sound recordings 2024 (as of 31/08/2026)', 'https://gvl.de/sites/default/files/2026-09/GVL_Unallocated_Usages_2024_SR_31082026.pdf'],
        ['Unallocated usages audiovisual recordings 2024', 'https://gvl.de/sites/default/files/2026-09/GVL_Unallocated_Usages_2024_VC_31082026.pdf'],
    ]],
    'Gramex, with a link that has no text' => ['Gramex', 'www.gramex.fi/tunnistamattomat-soittotapahtumat*', '<a href="https://www.gramex.fi/wp-content/uploads/placeholderit_2023_radiosoitto_021026.xlsx"><img src="/excel.png"></a> <a href="https://www.gramex.fi/wp-content/uploads/cropped-favicon-32x32.png">Icon</a>', [
        ['placeholderit_2023_radiosoitto_021026.xlsx', 'https://www.gramex.fi/wp-content/uploads/placeholderit_2023_radiosoitto_021026.xlsx'],
    ]],
    'GEMA' => ['GEMA', 'www.gema.de/en/help/*', '<a href="https://www.gema.de/documents/d/guest/liste_gj-2023_vo-xlsx">Details on works</a> <a href="https://www.gema.de/documents/d/guest/update_rn_2025-xlsx">Deceased rightsholders</a> <a href="https://www.gema.de/documents/d/guest/update_unbk_2025-xlsx">Moved to an unknown address</a>', [
        ['Details on works', 'https://www.gema.de/documents/d/guest/liste_gj-2023_vo-xlsx'],
    ]],
    'SUISA' => ['SUISA', 'www.suisa.ch/de/Musikschaffende/*', '<a class="LinkListItem download " href="/dam/jcr:b78f795e/Inquiry%20List%20Music%202025.2026-03-31-10-45-09.xlsx" target="_blank"><span>Inquiry List Music 2025</span> <span>254 kB</span></a> <a href="/dam/jcr:9b980da8/2022-2025_Inquiry-List%20Films.2026-06-26-12-04-27.xlsx">Inquiry List Films 2025</a>', [
        ['Inquiry List Music 2025 254 kB', 'https://www.suisa.ch/dam/jcr:b78f795e/Inquiry%20List%20Music%202025.2026-03-31-10-45-09.xlsx'],
    ]],
]);

test('a list the page no longer links is forgotten, and the lists of a society whose page shows none stay', function () {
    Http::preventStrayRequests();
    Http::fake(['imro.ie/music-creators/royalties*' => Http::response('<a href="https://imro.ie/wp-content/uploads/2026/11/Unmatched-Performances.pdf">Unmatched Performances</a>'), '*' => Http::response('Maintenance', 503)]);
    AirplayList::factory()->create(['url' => 'https://imro.ie/wp-content/uploads/2026/08/Unmatched-Performances.pdf']);
    $current = AirplayList::factory()->create(['url' => 'https://imro.ie/wp-content/uploads/2026/11/Unmatched-Performances.pdf', 'rows_count' => 5]);
    $unreachable = AirplayList::factory()->create(['society' => 'GVL']);

    app(ListScan::class)->discover();

    expect(AirplayList::query()->orderBy('id')->pluck('rows_count', 'id')->all())->toBe([$current->id => 5, $unreachable->id => null]);
});

test('a list is read for every track of every label: a row is the finding of the track whose ISRC it carries or whose title and performer it names', function () {
    $label = Label::factory()->create();
    $named = listedTrack($label);
    $remix = listedTrack($label, ['name' => 'Example Track - Other Remix', 'artist_id' => $named->artist_id]);
    $coded = listedTrack(Label::factory()->create(), ['name' => 'Sample Track', 'isrc' => 'DEABC2600001']);
    $list = AirplayList::factory()->create(['society' => 'GVL', 'title' => 'Unallocated usages sound recordings 2024', 'url' => 'https://gvl.de/sites/default/files/GVL_Unallocated_Usages_2024_SR.pdf']);
    fakeListPdf($list->url, [
        'ID           Media Type         Main Artist       Title                          ISRC           First Usage Broadcaster (Channel)',
        '     7917180 Sound Recordings   example artist    example track                                 26.03.2024 hr-fernsehen',
        '     7917181 Sound Recordings   Other Artist      Example Track                                 27.03.2024 BR Fernsehen',
        '     7917182 Sound Recordings   Artist, Example   Example Track (Other Remix)                   28.03.2024 ARD alpha',
        '     7917183 Sound Recordings   Somebody          Another Spelling               DE-ABC-26-00001 29.03.2024 KiKA',
        '',
        '     7917184 Sound Recordings   Example Artist    Example Track                                 30.03.2024 hr4',
    ]);

    $found = app(ListScan::class)->read($list);

    expect($found)->toBe(3)
        ->and(findingOf($named)->only(['label_id', 'station', 'is_radio', 'verification', 'url', 'title', 'excerpt']))->toBe([
            'label_id' => $label->id, 'station' => 'hr-fernsehen', 'is_radio' => true, 'verification' => 'confirmed', 'url' => $list->url, 'title' => 'GVL: Unallocated usages sound recordings 2024',
            'excerpt' => "7917180 Sound Recordings example artist example track 26.03.2024 hr-fernsehen\n7917184 Sound Recordings Example Artist Example Track 30.03.2024 hr4",
        ])
        ->and(findingOf($remix)->excerpt)->toBe('7917182 Sound Recordings Artist, Example Example Track (Other Remix) 28.03.2024 ARD alpha')
        ->and(findingOf($coded)->only(['label_id', 'station', 'excerpt']))->toBe(['label_id' => $coded->label_id, 'station' => 'KiKA', 'excerpt' => '7917183 Sound Recordings Somebody Another Spelling DE-ABC-26-00001 29.03.2024 KiKA'])
        ->and($list->refresh()->only(['rows_count', 'error']))->toBe(['rows_count' => 6, 'error' => null])
        ->and($list->read_at)->not->toBeNull();
});

test('a name with a capital inside a word is found on a list written in capitals, and on one that keeps its small letters', function () {
    $label = Label::factory()->create();
    $track = listedTrack($label, ['name' => 'LaExample Song', 'artist_id' => Artist::factory()->create(['label_id' => $label->id, 'name' => 'McExample'])]);
    $list = AirplayList::factory()->create(['society' => 'GVL', 'title' => 'Unallocated usages sound recordings 2024', 'url' => 'https://gvl.de/sites/default/files/GVL_Unallocated_Usages_2024_SR.pdf']);
    fakeListPdf($list->url, [
        '     7917180 Sound Recordings   MCEXAMPLE         LAEXAMPLE SONG                                26.03.2024 hr-fernsehen',
        '     7917181 Sound Recordings   McExample         LaExample Song                                27.03.2024 hr4',
    ]);

    app(ListScan::class)->read($list);

    expect(findingOf($track)->excerpt)->toBe("7917180 Sound Recordings MCEXAMPLE LAEXAMPLE SONG 26.03.2024 hr-fernsehen\n7917181 Sound Recordings McExample LaExample Song 27.03.2024 hr4");
});

test('a finding a search made of the list without reading it gets its rows, and one that has rows keeps them', function () {
    $label = Label::factory()->create();
    $track = listedTrack($label);
    $list = AirplayList::factory()->create(['society' => 'GVL', 'title' => 'Unallocated usages sound recordings 2024', 'url' => 'https://gvl.de/sites/default/files/GVL_Unallocated_Usages_2024_SR.pdf']);
    $found = AirplayFinding::factory()->create(['label_id' => $label->id, 'track_id' => $track->id, 'url' => $list->url, 'url_hash' => $list->url_hash, 'domain' => 'gvl.de', 'verification' => null, 'excerpt' => null]);
    fakeListPdf($list->url, ['     7917180 Sound Recordings   EXAMPLE ARTIST         EXAMPLE TRACK                                26.03.2024 hr-fernsehen']);

    expect(app(ListScan::class)->read($list))->toBe(0)
        ->and($found->refresh()->only(['verification', 'excerpt']))->toBe(['verification' => 'confirmed', 'excerpt' => '7917180 Sound Recordings EXAMPLE ARTIST EXAMPLE TRACK 26.03.2024 hr-fernsehen']);

    fakeListPdf($list->url, ['     7917999 Sound Recordings   EXAMPLE ARTIST         EXAMPLE TRACK                                27.03.2024 hr4']);
    app(ListScan::class)->read($list);

    expect($found->refresh()->excerpt)->toBe('7917180 Sound Recordings EXAMPLE ARTIST EXAMPLE TRACK 26.03.2024 hr-fernsehen')
        ->and(AirplayFinding::query()->withoutGlobalScope('label')->count())->toBe(1);
});

test('a row with the ISRC of one recording is not the finding of another track of the label with the same title, and tracks that share an ISRC are one recording', function () {
    $label = Label::factory()->create();
    $single = listedTrack($label, ['isrc' => 'DEABC2600001']);
    $onAlbum = listedTrack($label, ['isrc' => 'DEABC2600001', 'artist_id' => $single->artist_id]);
    $remaster = listedTrack($label, ['isrc' => 'DEABC2600002', 'artist_id' => $single->artist_id]);
    $list = AirplayList::factory()->create(['society' => 'GVL', 'url' => 'https://gvl.de/sites/default/files/GVL_Unallocated_Usages_2024_SR.pdf']);
    fakeListPdf($list->url, [
        '7917180 Sound Recordings   Example Artist   Example Track   DEABC2600002   26.03.2024 hr4',
        '7917181 Sound Recordings   Example Artist   Example Track   DEABC2600001   27.03.2024 hr4',
    ]);

    app(ListScan::class)->read($list);

    expect(AirplayFinding::query()->withoutGlobalScope('label')->orderBy('track_id')->pluck('excerpt', 'track_id')->all())->toBe([
        $single->id => '7917181 Sound Recordings Example Artist Example Track DEABC2600001 27.03.2024 hr4',
        $remaster->id => '7917180 Sound Recordings Example Artist Example Track DEABC2600002 26.03.2024 hr4',
    ])->and($onAlbum->isrc)->toBe($single->isrc);
});

test('what is kept from a society\'s list is a play in the country of the society that says it was not paid out', function () {
    $label = Label::factory()->create();
    $track = listedTrack($label);
    $list = AirplayList::factory()->create(['url' => 'https://imro.ie/wp-content/uploads/2026/11/Unmatched-Performances.pdf']);
    fakeListPdf($list->url, ['148637586 EXAMPLE TRACK           EXAMPLE ARTIST / EXAMPLE ARTIST   EXAMPLE ARTIST       D25003      RNAG RADIO GENERAL']);
    app(ListScan::class)->read($list);

    $this->actingAs(labelAdmin($label))->post(route('airplay-findings.keep', findingOf($track)->id))->assertRedirect();

    $airplay = Airplay::query()->withoutGlobalScope('label')->sole();
    expect($airplay->only(['track_id', 'station', 'region']))->toBe(['track_id' => $track->id, 'station' => 'RTÉ Raidió na Gaeltachta', 'region' => 'IE'])
        ->and($airplay->notes)->toStartWith('On IMRO\'s list of unmatched performances: IMRO could not match this play to a registered work and did not distribute its royalties.');
});

test('a list of works is searched by title and composer, whichever way round the society writes the name, and not by performer', function () {
    $label = Label::factory()->create();
    $track = listedTrack($label, ['credits' => ['composers' => ['Sample Writer']]]);
    listedTrack($label, ['name' => 'Other Track']);
    $list = AirplayList::factory()->create(['society' => 'GEMA', 'url' => 'https://www.gema.de/documents/d/guest/liste_gj-2023_vo-xlsx']);
    $workbook = xlsxFile([
        ['Werkfassungsnummer', 'Werktitel', 'Rolle', 'Name', 'Vorname'],
        ['34469961001', 'EXAMPLE TRACK', 'K', 'Writer', 'Sample'],
        ['34469961002', 'EXAMPLE TRACK', 'K', 'Somebody', 'Else'],
        ['34469961003', 'OTHER TRACK', 'K', 'Artist', 'Example'],
    ]);
    Http::preventStrayRequests();
    Http::fake([$list->url => Http::response((string) file_get_contents($workbook))]);

    $found = app(ListScan::class)->read($list);

    expect($found)->toBe(1)
        ->and(findingOf($track)->only(['station', 'excerpt']))->toBe(['station' => 'GEMA', 'excerpt' => 'Werkfassungsnummer: 34469961001 | Werktitel: EXAMPLE TRACK | Rolle: K | Name: Writer | Vorname: Sample'])
        ->and($list->refresh()->rows_count)->toBe(3);
});

test('rows a label already has from an earlier publication of a list are not listed again', function () {
    $label = Label::factory()->create();
    $track = listedTrack($label);
    AirplayFinding::factory()->create([
        'label_id' => $label->id, 'track_id' => $track->id, 'status' => AirplayFinding::KEPT, 'domain' => 'imro.ie',
        'excerpt' => "148637586 EXAMPLE TRACK EXAMPLE ARTIST D25003 RNAG RADIO GENERAL\n148637587 EXAMPLE TRACK EXAMPLE ARTIST D25003 LYRIC RADIO GENERAL",
    ]);
    $list = AirplayList::factory()->create(['url' => 'https://imro.ie/wp-content/uploads/2026/11/Unmatched-Performances.pdf']);
    fakeListPdf($list->url, [
        '148637586 EXAMPLE TRACK     EXAMPLE ARTIST     D25003     RNAG RADIO GENERAL',
        '148999999 EXAMPLE TRACK     EXAMPLE ARTIST     D26001     2FM RADIO GENERAL',
    ]);

    $first = app(ListScan::class)->read($list);
    $again = app(ListScan::class)->read($list, force: true);

    expect([$first, $again])->toBe([1, 0])
        ->and(findingOf($track)->only(['station', 'excerpt']))->toBe(['station' => 'RTÉ 2FM', 'excerpt' => '148999999 EXAMPLE TRACK EXAMPLE ARTIST D26001 2FM RADIO GENERAL']);
});

test('a label that ignores the site of a society gets no findings from its lists, another label does', function () {
    $ignoring = Label::factory()->create();
    AirplaySite::factory()->create(['label_id' => $ignoring->id, 'domain' => 'imro.ie', 'category' => AirplaySiteCategory::Other]);
    listedTrack($ignoring);
    $track = listedTrack(Label::factory()->create());
    $list = AirplayList::factory()->create();
    fakeListPdf($list->url, ['148637586 EXAMPLE TRACK     EXAMPLE ARTIST     D25003     RNAG RADIO GENERAL']);

    app(ListScan::class)->read($list);

    expect(AirplayFinding::query()->withoutGlobalScope('label')->pluck('track_id')->all())->toBe([$track->id]);
});

test('a list that has not changed since it was read is not fetched again, until the catalog changes', function () {
    $label = Label::factory()->create();
    listedTrack($label);
    $list = AirplayList::factory()->create();
    Http::preventStrayRequests();
    Http::fake([$list->url => fn (Request $request) => $request->hasHeader('If-Modified-Since') ? Http::response('', 304) : Http::response('%PDF-1.4 example')]);
    Process::fake(['*pdftotext*' => function (PendingProcess $process) {
        file_put_contents((string) Arr::last((array) $process->command), "148637586 EXAMPLE TRACK EXAMPLE ARTIST D25003 RNAG RADIO GENERAL\n148637587 SAMPLE TRACK EXAMPLE ARTIST D25003 RNAG RADIO GENERAL");

        return Process::result();
    }]);
    $scan = app(ListScan::class);

    $this->travelTo('2026-12-01 05:30:00');
    $first = $scan->read($list);
    $this->travelTo('2026-12-08 05:30:00');
    $unchanged = $scan->read($list->refresh());
    $added = listedTrack($label, ['name' => 'Sample Track']);
    $changed = $scan->read($list->refresh());

    expect([$first, $unchanged, $changed])->toBe([1, 0, 1])
        ->and(findingOf($added)->excerpt)->toBe('148637587 SAMPLE TRACK EXAMPLE ARTIST D25003 RNAG RADIO GENERAL')
        ->and($list->refresh()->read_at?->toDateString())->toBe('2026-12-08')
        ->and(Http::recorded()->map(fn (array $exchange): array => $exchange[0]->header('If-Modified-Since'))->all())->toBe([[], ['Tue, 01 Dec 2026 05:30:00 GMT'], []]);
});

test('a list that cannot be read says why, and keeps what it gave before', function (string $url, Closure $arrange, string $error) {
    Http::preventStrayRequests();
    $list = AirplayList::factory()->create(['url' => $url, 'rows_count' => 5]);
    $arrange($url);

    expect(fn () => ReadAirplayList::dispatch($list->id))->toThrow(Exception::class)
        ->and($list->refresh()->only(['rows_count', 'read_at']))->toBe(['rows_count' => 5, 'read_at' => null])
        ->and($list->error)->toStartWith($error);
})->with([
    'the server of the society fails' => ['https://imro.ie/Unmatched-Performances.pdf', fn (string $url) => Http::fake([$url => Http::response('Maintenance', 503)]), 'HTTP request returned status code 503'],
    'the file is neither a PDF nor a workbook' => ['https://imro.ie/Unmatched-Performances.pdf', fn (string $url) => Http::fake([$url => Http::response('<html>Not here any more</html>')]), 'The list is neither a PDF nor an Excel workbook.'],
    'the PDF cannot be turned into text' => ['https://imro.ie/Unmatched-Performances.pdf', function (string $url) {
        Http::fake([$url => Http::response('%PDF-1.4 example')]);
        Process::fake(['*pdftotext*' => Process::result(exitCode: 127)]);
    }, 'The PDF could not be turned into text.'],
    'the address is not one of a society' => ['https://files.example.com/Unmatched-Performances.pdf', fn (string $url) => Http::fake(), 'The list is not at a public address of a society the research knows.'],
]);

test('a reading the database stopped does not show the statement with the records of a label to the admins of every label', function () {
    $list = AirplayList::factory()->create();

    (new ReadAirplayList($list->id))->failed(new QueryException('mysql', 'insert into `airplay_findings` (`label_id`, `title`) values (?, ?)', [7, 'Unreleased Track'], new PDOException('Duplicate entry')));

    expect($list->refresh()->error)->toBe('Reading the list stopped unexpectedly.');
});

test('an admin of a label starts the reading of the lists from the airplay page, a payee and a guest do not', function () {
    Queue::fake();
    $label = Label::factory()->create();
    $payee = User::factory()->create(['current_label_id' => $label->id]);
    $label->users()->attach($payee, ['role' => LabelRole::Payee->value]);

    $this->post(route('airplay-lists.read'))->assertRedirect(route('login'));
    $this->actingAs($payee)->post(route('airplay-lists.read'))->assertForbidden();
    Queue::assertNothingPushed();

    $this->actingAs(labelAdmin($label))->post(route('airplay-lists.read'))->assertRedirect();
    Queue::assertPushed(QueuedCommand::class, 1);
});

test('the command looks at the pages of the societies and queues every list that is known then', function () {
    Queue::fake();
    Http::preventStrayRequests();
    Http::fake(['imro.ie/music-creators/royalties*' => Http::response('<a href="https://imro.ie/wp-content/uploads/2026/11/Unmatched-Performances.pdf">Unmatched Performances</a>'), '*' => Http::response('Maintenance', 503)]);
    $known = AirplayList::factory()->create(['society' => 'GVL']);

    $this->artisan('royalties:read-airplay-lists', ['--force' => true])
        ->expectsOutputToContain('GVL: no list was found on its page.')
        ->expectsOutputToContain('2 lists queued.')
        ->assertSuccessful();

    $linked = AirplayList::query()->where('url', 'https://imro.ie/wp-content/uploads/2026/11/Unmatched-Performances.pdf')->sole();
    Queue::assertPushed(ReadAirplayList::class, 2);
    Queue::assertPushed(ReadAirplayList::class, fn (ReadAirplayList $job): bool => $job->listId === $known->id && $job->force);
    Queue::assertPushed(ReadAirplayList::class, fn (ReadAirplayList $job): bool => $job->listId === $linked->id);
});

test('the airplay page shows each list with when it was read and how many findings the label has from it', function () {
    $label = Label::factory()->create();
    $list = AirplayList::factory()->create(['society' => 'GVL', 'title' => 'Unallocated usages sound recordings 2024', 'rows_count' => 198114, 'read_at' => '2026-12-01 05:30:00']);
    $failed = AirplayList::factory()->create(['error' => 'HTTP request returned status code 503']);
    AirplayFinding::factory()->create(['label_id' => $label->id, 'track_id' => Track::factory()->create(['label_id' => $label->id]), 'url' => $list->url, 'url_hash' => $list->url_hash, 'status' => AirplayFinding::KEPT]);
    AirplayFinding::factory()->create(['url' => $list->url, 'url_hash' => $list->url_hash]);

    $this->actingAs(labelAdmin($label))
        ->get(route('airplays.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('lists', [
                ['id' => $list->id, 'society' => 'GVL', 'title' => 'Unallocated usages sound recordings 2024', 'url' => $list->url, 'rows_count' => 198114, 'error' => null, 'read_at' => '2026-12-01T05:30:00+00:00', 'findings' => 1],
                ['id' => $failed->id, 'society' => 'IMRO', 'title' => 'Unmatched Performances', 'url' => $failed->url, 'rows_count' => null, 'error' => 'HTTP request returned status code 503', 'read_at' => null, 'findings' => 0],
            ]));
});
