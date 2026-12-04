<?php

use App\Ai\Agents\SiteCategoriser;
use App\Enums\AirplayOrigin;
use App\Enums\AirplaySiteCategory;
use App\Jobs\ResearchAirplayEntry;
use App\Jobs\ResearchTrackAirplay;
use App\Models\Airplay;
use App\Models\AirplayFinding;
use App\Models\AirplaySearch;
use App\Models\AirplaySite;
use App\Models\Artist;
use App\Models\Label;
use App\Models\Release;
use App\Models\Track;
use App\Services\Airplay\AirplayResearch;
use App\Services\Airplay\PageCheck;
use App\Support\PublicAddress;
use GuzzleHttp\Psr7\FnStream;
use GuzzleHttp\Psr7\Utils;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;

const RESEARCH_SERP_URL = 'https://api.dataforseo.com/v3/serp/google/organic/live/advanced';

beforeEach(function () {
    config(['services.dataforseo.login' => 'example-login', 'services.dataforseo.password' => 'example-password']);
});

/**
 * Answer every search with the given organic results.
 *
 * @param  list<array{url: string, title?: string, description?: string, domain?: string}>  $results
 */
function fakeSearchResults(array $results): void
{
    Http::preventStrayRequests();
    Http::fake([RESEARCH_SERP_URL => Http::response(['status_code' => 20000, 'tasks' => [['status_code' => 20000, 'result' => [[
        'items' => array_map(fn (array $result): array => ['type' => 'organic', 'title' => 'Example Artist – Example Track', ...$result], $results),
    ]]]]])]);
}

/**
 * A track by "Example Artist" called "Example Track".
 */
function researchTrack(Label $label, array $attributes = []): Track
{
    return Track::factory()->create([
        'label_id' => $label->id, 'name' => 'Example Track',
        'artist_id' => Artist::factory()->create(['label_id' => $label->id, 'name' => 'Example Artist']),
        ...$attributes,
    ]);
}

test('a research keeps pages that name artist and track, and leaves out overview pages, shops, the label\'s own website and sites the register ignores', function () {
    $label = Label::factory()->create(['airplay_markets' => ['DE'], 'name' => 'Example Records']);
    $track = researchTrack($label);
    AirplaySite::factory()->create(['label_id' => $label->id, 'domain' => 'radio.example.com', 'category' => AirplaySiteCategory::Radio]);
    AirplaySite::factory()->create(['label_id' => $label->id, 'domain' => 'press.example.net', 'category' => AirplaySiteCategory::Other]);
    SiteCategoriser::fake();
    fakeSearchResults([
        ['url' => 'https://radio.example.com/playlist', 'title' => 'Playlist of the morning show', 'description' => 'Example Artist with Example Track', 'domain' => 'radio.example.com'],
        ['url' => 'https://blog.example.org/review', 'title' => 'A review of Example Track by Example Artist', 'domain' => 'blog.example.org'],
        ['url' => 'https://radio.example.com/other', 'title' => 'A playlist with other music', 'domain' => 'radio.example.com'],
        ['url' => 'https://radio.example.com/artists/example-artist', 'domain' => 'radio.example.com'],
        ['url' => 'https://radio.example.com/de/label/example-label/', 'domain' => 'radio.example.com'],
        ['url' => 'https://radio.example.com/search?q=example', 'domain' => 'radio.example.com'],
        ['url' => 'https://example-artist.example.org/', 'domain' => 'example-artist.example.org'],
        ['url' => 'https://open.spotify.com/track/1', 'domain' => 'open.spotify.com'],
        ['url' => 'https://www.press.example.net/playlist-of-the-week', 'domain' => 'www.press.example.net'],
        ['url' => 'https://www.example-records.com/releases/example-release', 'domain' => 'www.example-records.com'],
        ['url' => 'https://exampleartist.example.org/music', 'domain' => 'exampleartist.example.org'],
    ]);

    $found = app(AirplayResearch::class)->research($track);

    expect($found)->toBe(2)
        ->and(AirplayFinding::query()->orderBy('id')->get()->map->only(['label_id', 'track_id', 'status', 'is_radio', 'url', 'query'])->all())->toBe([
            ['label_id' => $label->id, 'track_id' => $track->id, 'status' => 'new', 'is_radio' => true, 'url' => 'https://radio.example.com/playlist', 'query' => '"Example Artist" "Example Track" radio playlist'],
            ['label_id' => $label->id, 'track_id' => $track->id, 'status' => 'new', 'is_radio' => false, 'url' => 'https://blog.example.org/review', 'query' => '"Example Artist" "Example Track" radio playlist'],
        ])
        ->and($track->refresh()->researched_at)->not->toBeNull();
    SiteCategoriser::assertNeverPrompted();
});

test('a research also searches for each station a statement named and ties the findings to that play', function () {
    $label = Label::factory()->create(['airplay_markets' => ['DE']]);
    $track = researchTrack($label);
    $airplay = Airplay::factory()->create(['label_id' => $label->id, 'track_id' => $track->id, 'station' => 'Example Radio']);
    Http::preventStrayRequests();
    Http::fake([RESEARCH_SERP_URL => fn (Request $request) => Http::response(['status_code' => 20000, 'tasks' => [['status_code' => 20000, 'result' => [[
        'items' => str_ends_with($request[0]['keyword'], 'Example Radio')
            ? [['type' => 'organic', 'title' => 'Programme with Example Track by Example Artist', 'url' => 'https://example.com/programme', 'domain' => 'example.com']]
            : [],
    ]]]]])]);

    app(AirplayResearch::class)->research($track);

    expect(AirplayFinding::query()->sole()->only(['airplay_id', 'station', 'is_radio', 'query']))->toBe([
        'airplay_id' => $airplay->id, 'station' => 'Example Radio', 'is_radio' => false, 'query' => '"Example Artist" "Example Track" Example Radio',
    ]);
    Http::assertSentCount(3);
    Http::assertSent(fn (Request $request): bool => $request[0]['keyword'] === '"Example Artist" "Example Track" radio playlist' && $request[0]['depth'] === 30);
});

test('a research looks in every configured country, asks for the national broadcaster, asks MixID from the first country and follows unidentified plays abroad', function () {
    $label = Label::factory()->create(['airplay_markets' => ['DE', 'GB']]);
    $track = researchTrack($label);
    Airplay::factory()->create(['label_id' => $label->id, 'track_id' => $track->id, 'station' => null, 'region' => 'FI']);
    fakeSearchResults([]);

    app(AirplayResearch::class)->research($track);

    $sent = Http::recorded()->map(fn (array $pair): array => [$pair[0][0]['keyword'], $pair[0][0]['location_name'], $pair[0][0]['language_code']])->all();

    expect($sent)->toBe([
        ['"Example Artist" "Example Track" radio playlist', 'Germany', 'de'],
        ['"Example Artist" "Example Track" radio playlist', 'United Kingdom', 'en'],
        ['"Example Artist" "Example Track" BBC', 'United Kingdom', 'en'],
        ['site:mixid.fm "Example Artist" "Example Track"', 'Germany', 'de'],
        ['"Example Artist" "Example Track" radio playlist', 'Finland', 'fi'],
    ]);
});

test('every search is logged with what it returned, and a failed one does not lose the others', function () {
    $label = Label::factory()->create(['airplay_markets' => ['DE', 'GB']]);
    $track = researchTrack($label);
    $failing = ['status_code' => 20000, 'tasks' => [['status_code' => 40101, 'status_message' => 'Internal SE Server Error.']]];
    Http::preventStrayRequests();
    Http::fake([RESEARCH_SERP_URL => fn (Request $request) => Http::response($request[0]['location_name'] === 'Germany' ? $failing : ['status_code' => 20000, 'tasks' => [['status_code' => 20000, 'result' => [[
        'items' => [['type' => 'organic', 'title' => 'Playlist with Example Track by Example Artist', 'url' => 'https://radio.example.com/playlist', 'domain' => 'radio.example.com']],
    ]]]]])]);

    app(AirplayResearch::class)->research($track);

    expect(AirplaySearch::query()->withoutGlobalScope('label')->orderBy('id')->get()->map->only(['track_id', 'region', 'succeeded', 'new_findings', 'error'])->all())->toBe([
        ['track_id' => $track->id, 'region' => 'DE', 'succeeded' => false, 'new_findings' => 0, 'error' => 'The search failed: Internal SE Server Error.'],
        ['track_id' => $track->id, 'region' => 'GB', 'succeeded' => true, 'new_findings' => 1, 'error' => null],
        ['track_id' => $track->id, 'region' => 'GB', 'succeeded' => true, 'new_findings' => 0, 'error' => null],
        ['track_id' => $track->id, 'region' => 'DE', 'succeeded' => false, 'new_findings' => 0, 'error' => 'The search failed: Internal SE Server Error.'],
    ])
        ->and(AirplaySearch::query()->withoutGlobalScope('label')->where('succeeded', true)->first()->results[0]['url'])->toBe('https://radio.example.com/playlist')
        ->and($track->refresh()->researched_at)->not->toBeNull();
});

test('a closer look at one play searches for it at its station and ties the findings to it', function () {
    $label = Label::factory()->create(['airplay_markets' => ['DE']]);
    $airplay = Airplay::factory()->create(['label_id' => $label->id, 'track_name' => 'Example Track', 'artist_name' => 'Example Artist', 'station' => 'Example Radio', 'region' => 'GB']);
    fakeSearchResults([['url' => 'https://example.com/show', 'title' => 'The evening show played Example Track by Example Artist', 'domain' => 'example.com']]);

    $found = app(AirplayResearch::class)->researchAirplay($airplay);

    expect($found)->toBe(1)
        ->and(AirplayFinding::query()->withoutGlobalScope('label')->sole()->only(['label_id', 'track_id', 'airplay_id', 'station']))->toBe([
            'label_id' => $label->id, 'track_id' => null, 'airplay_id' => $airplay->id, 'station' => 'Example Radio',
        ])
        ->and(Http::recorded()->map(fn (array $pair): string => $pair[0][0]['keyword'].' @'.$pair[0][0]['location_name'])->all())->toBe([
            '"Example Artist" "Example Track" Example Radio @United Kingdom',
            '"Example Artist" Example Radio playlist @United Kingdom',
            '"Example Track" Example Radio playlist @United Kingdom',
        ])
        ->and(AirplaySearch::query()->withoutGlobalScope('label')->where('airplay_id', $airplay->id)->count())->toBe(3);
});

test('a closer look at one play is queued from its row', function () {
    Queue::fake();
    $label = Label::factory()->create(['airplay_markets' => ['DE']]);
    $airplay = Airplay::factory()->create(['label_id' => $label->id]);
    $foreign = Airplay::factory()->create();
    $admin = labelAdmin($label);

    $this->actingAs($admin)->post(route('airplays.research.airplay', $airplay->id))->assertRedirect();
    $this->actingAs($admin)->post(route('airplays.research.airplay', $foreign->id))->assertNotFound();

    Queue::assertPushed(ResearchAirplayEntry::class, 1);
    Queue::assertPushed(ResearchAirplayEntry::class, fn (ResearchAirplayEntry $job): bool => $job->airplayId === $airplay->id);
});

test('a queued research shows as waiting, reports each search while it runs and clears when done', function () {
    Queue::fake();
    $label = Label::factory()->create(['airplay_markets' => ['DE']]);
    $airplay = Airplay::factory()->create(['label_id' => $label->id, 'track_name' => 'Example Track', 'artist_name' => 'Example Artist', 'station' => 'Example Radio', 'region' => 'GB']);
    $this->actingAs(labelAdmin($label))->post(route('airplays.research.airplay', $airplay->id));

    expect($airplay->refresh()->research_state)->toBe('queued');

    $steps = [];
    Http::preventStrayRequests();
    Http::fake([RESEARCH_SERP_URL => function () use (&$steps, $airplay) {
        $steps[] = $airplay->refresh()->only(['research_state', 'research_step']);

        return Http::response(['status_code' => 20000, 'tasks' => [['status_code' => 20000, 'result' => [['items' => []]]]]]);
    }]);

    (new ResearchAirplayEntry($airplay->id))->handle(app(AirplayResearch::class));

    expect($steps[0])->toBe(['research_state' => 'running', 'research_step' => 'Search 1 of 3 (GB): "Example Artist" "Example Track" Example Radio'])
        ->and($steps[2]['research_step'])->toStartWith('Search 3 of 3')
        ->and($airplay->refresh()->only(['research_state', 'research_step']))->toBe(['research_state' => null, 'research_step' => null]);
});

test('a research that fails says so on the track, and one that died without a word is not shown as running', function () {
    $label = Label::factory()->create(['airplay_markets' => ['DE']]);
    $failed = researchTrack($label);
    $died = Track::factory()->create(['label_id' => $label->id, 'research_state' => 'running', 'research_state_at' => now()->subMinutes(20)]);
    $waiting = Track::factory()->create(['label_id' => $label->id, 'name' => 'Sample Track', 'research_state' => 'queued', 'research_state_at' => now()->subHours(3)]);

    (new ResearchTrackAirplay($failed->id))->failed(new RuntimeException('The search failed: Internal SE Server Error.'));

    $this->actingAs(labelAdmin($label))
        ->get(route('airplays.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->has('trackResearch', 2)
            ->where('trackResearch.0', ['id' => $waiting->id, 'name' => 'Sample Track', 'state' => 'queued', 'step' => null])
            ->where('trackResearch.1', ['id' => $failed->id, 'name' => 'Example Track', 'state' => 'failed', 'step' => 'The search failed: Internal SE Server Error.']));

    expect($died->refresh()->research_state)->toBe('running');
});

test('a found page is opened: it confirms the track and the station driver reads the show from it', function () {
    $label = Label::factory()->create(['airplay_markets' => ['DE']]);
    $track = researchTrack($label);
    Http::preventStrayRequests();
    Http::fake([
        RESEARCH_SERP_URL => Http::response(['status_code' => 20000, 'tasks' => [['status_code' => 20000, 'result' => [['items' => [
            ['type' => 'organic', 'title' => 'Playlist with Example Track', 'url' => 'https://www.br.de/radio/bayern2/playlist-1.html', 'domain' => 'www.br.de'],
            ['type' => 'organic', 'title' => 'Example Artist with Example Track on air', 'url' => 'https://www.bbc.co.uk/programmes/example', 'domain' => 'www.bbc.co.uk'],
            ['type' => 'organic', 'title' => 'Example Artist: Example Track mentioned', 'url' => 'https://blog.example.org/gone', 'domain' => 'blog.example.org'],
        ]]]]]]),
        'https://www.br.de/*' => Http::response('<html><head><title>Playlist: Example Host | Playlisten | Example Show | Bayern 2 | Radio</title><script>var a = "Example Track";</script></head><body><p>Other Artist Other Song.</p><p>Example Artist Example Track Album: Example Album.</p></body></html>'),
        'https://www.bbc.co.uk/*' => Http::response('<html><head><title>BBC Radio 6 Music - Example Programme, Example Episode</title></head><body>Music played: Example Artist with another song.</body></html>'),
        'https://blog.example.org/*' => Http::response('', 404),
    ]);

    app(AirplayResearch::class)->research($track);

    expect(AirplayFinding::query()->withoutGlobalScope('label')->orderBy('id')->get()->map->only(['station', 'verification', 'show', 'page_title', 'excerpt'])->all())->toBe([
        [
            'station' => 'Bayern 2', 'verification' => 'confirmed', 'show' => 'Example Show (Example Host)',
            'page_title' => 'Playlist: Example Host | Playlisten | Example Show | Bayern 2 | Radio',
            'excerpt' => 'Example Artist Example Track Album: Example Album.',
        ],
        [
            'station' => 'BBC Radio 6 Music', 'verification' => 'partial', 'show' => 'Example Programme, Example Episode',
            'page_title' => 'BBC Radio 6 Music - Example Programme, Example Episode',
            'excerpt' => 'Music played: Example Artist with another song.',
        ],
        ['station' => null, 'verification' => 'unreachable', 'show' => null, 'page_title' => null, 'excerpt' => null],
    ]);
});

test('a result that names only the artist or only the title is a finding when its page names both', function () {
    $label = Label::factory()->create(['airplay_markets' => ['DE']]);
    $track = researchTrack($label);
    Http::preventStrayRequests();
    Http::fake([
        RESEARCH_SERP_URL => Http::response(['status_code' => 20000, 'tasks' => [['status_code' => 20000, 'result' => [['items' => [
            ['type' => 'organic', 'title' => 'Playlist with Example Track', 'url' => 'https://radio.example.com/both', 'domain' => 'radio.example.com'],
            ['type' => 'organic', 'title' => 'Example Artist on air', 'url' => 'https://radio.example.com/artist-only', 'domain' => 'radio.example.com'],
            ['type' => 'organic', 'title' => 'Example Track mentioned', 'url' => 'https://radio.example.com/gone', 'domain' => 'radio.example.com'],
        ]]]]]]),
        'https://radio.example.com/both' => Http::response('<html><body>Played: Example Artist, Example Track.</body></html>'),
        'https://radio.example.com/artist-only' => Http::response('<html><body>Played: Example Artist with another song.</body></html>'),
        'https://radio.example.com/gone' => Http::response('', 404),
    ]);

    app(AirplayResearch::class)->research($track);

    expect(AirplayFinding::query()->withoutGlobalScope('label')->get()->map->only(['url', 'verification'])->all())->toBe([
        ['url' => 'https://radio.example.com/both', 'verification' => 'confirmed'],
    ]);
});

test('a result names the track whatever its punctuation, with one of its artists, and in a tracklist run together', function (string $description, int $found) {
    $label = Label::factory()->create(['airplay_markets' => ['DE']]);
    $track = researchTrack($label, ['name' => 'Example Track - Example Remix']);
    $track->artists()->attach(Artist::factory()->create(['label_id' => $label->id, 'name' => 'Second Artist']), ['role' => 'primary', 'position' => 0]);
    fakeSearchResults([['url' => 'https://radio.example.com/playlist', 'title' => 'Playlist of the morning show', 'description' => $description, 'domain' => 'radio.example.com']]);

    expect(app(AirplayResearch::class)->research($track))->toBe($found);
})->with([
    'other punctuation' => ['EXAMPLE ARTIST: Example Track (Example Remix)', 1],
    'one of two artists' => ['Example Track [Example Remix] by Second Artist', 1],
    'entries run together' => ['Other ArtistOther LabelOther Track. Example ArtistExample LabelExample Track (Example Remix)Open in', 1],
    'another artist' => ['Other Artist: Example Track (Example Remix)', 0],
    'artist and title in different entries of a tracklist' => ['Example Artist, Other ArtistOther LabelOther Track. Open in… Preview. Third ArtistThird LabelExample Track (Example Remix). Open in…', 0],
    'artist and title in different pieces of the snippet' => ['Example Artist played a set ... Example Track (Example Remix) by someone else', 0],
    'another version' => ['Example Artist: Example Track (Other Remix)', 0],
    'inside another word' => ['Example Artist: Counterexample Track (Example Remix)', 0],
]);

test('a result is recognised by every other spelling of the track\'s title', function () {
    $label = Label::factory()->create(['airplay_markets' => ['DE']]);
    $track = researchTrack($label, ['aliases' => ['Exampel Track']]);
    fakeSearchResults([['url' => 'https://radio.example.com/playlist', 'title' => 'Playlist of the morning show', 'description' => 'Example Artist: Exampel Track', 'domain' => 'radio.example.com']]);

    expect(app(AirplayResearch::class)->research($track))->toBe(1);
});

test('a closer look at a play recognises results by the spelling it was entered with and by those of its track', function (string $description) {
    $label = Label::factory()->create(['airplay_markets' => ['DE']]);
    $track = researchTrack($label, ['aliases' => ['Exampel Track']]);
    $airplay = Airplay::factory()->create(['label_id' => $label->id, 'track_id' => $track->id, 'track_name' => 'Sample Track', 'artist_name' => 'Example Artist', 'station' => null, 'region' => null]);
    fakeSearchResults([['url' => 'https://radio.example.com/playlist', 'title' => 'Playlist of the morning show', 'description' => $description, 'domain' => 'radio.example.com']]);

    expect(app(AirplayResearch::class)->researchAirplay($airplay))->toBe(1);
})->with(['as the play was entered' => ['Example Artist: Sample Track'], 'the name of its track' => ['Example Artist: Example Track'], 'another spelling of its track' => ['Example Artist: Exampel Track']]);

test('on MixID a set and the page of the track itself are findings, not its pages of artists, DJs, labels, festivals and other tracks', function () {
    $label = Label::factory()->create(['airplay_markets' => ['DE']]);
    $track = researchTrack($label, ['aliases' => ['Exampel Track']]);
    $paths = [
        '/tracks/example-artist-example-track', '/tracks/example-artist-exampel-track', '/mixes/2026-11-01-example-dj-example-radio', '/tracks/example-artist-another-track', '/tracks',
        '/artists/example-artist', '/djs/example-dj', '/labels/example-label', '/festivals/example-festival/2026', '/mixes/latest', '/',
    ];
    Http::preventStrayRequests();
    Http::fake([
        RESEARCH_SERP_URL => fn (Request $request) => Http::response(['status_code' => 20000, 'tasks' => [['status_code' => 20000, 'result' => [[
            'items' => str_starts_with($request[0]['keyword'], 'site:mixid.fm')
                ? array_map(fn (string $path): array => ['type' => 'organic', 'title' => 'Example page — MixID', 'description' => 'Example ArtistExample LabelExample Track', 'url' => "https://www.mixid.fm{$path}", 'domain' => 'www.mixid.fm'], $paths)
                : [],
        ]]]]]),
        'https://www.mixid.fm/*' => Http::response('Just a moment...', 403),
    ]);

    app(AirplayResearch::class)->research($track);

    expect(AirplayFinding::query()->withoutGlobalScope('label')->orderBy('id')->get()->map->only(['url', 'station', 'verification'])->all())->toBe([
        ['url' => 'https://www.mixid.fm/tracks/example-artist-example-track', 'station' => 'MixID', 'verification' => 'unreachable'],
        ['url' => 'https://www.mixid.fm/tracks/example-artist-exampel-track', 'station' => 'MixID', 'verification' => 'unreachable'],
        ['url' => 'https://www.mixid.fm/mixes/2026-11-01-example-dj-example-radio', 'station' => 'MixID', 'verification' => 'unreachable'],
    ]);
});

test('a play at a station that is searched for every track is searched once, tied to that play', function () {
    $label = Label::factory()->create(['airplay_markets' => ['DE']]);
    $track = researchTrack($label);
    $airplay = Airplay::factory()->create(['label_id' => $label->id, 'track_id' => $track->id, 'station' => 'MixID', 'region' => null]);
    fakeSearchResults([]);

    app(AirplayResearch::class)->research($track);

    expect(AirplaySearch::query()->withoutGlobalScope('label')->orderBy('id')->get()->map->only(['query', 'airplay_id'])->all())->toBe([
        ['query' => '"Example Artist" "Example Track" radio playlist', 'airplay_id' => null],
        ['query' => 'site:mixid.fm "Example Artist" "Example Track"', 'airplay_id' => $airplay->id],
    ]);
});

/**
 * Answer every search with one page on a site nobody has categorised.
 */
function fakeUnknownSite(): void
{
    fakeSearchResults([['url' => 'https://unknown.example.net/page', 'title' => 'A page of the site', 'description' => 'Example Artist – Example Track', 'domain' => 'unknown.example.net']]);
}

test('the AI service says what kind of site a finding is on when the label turned that on, and its answer is entered in the register', function (string $answer, int $found) {
    $label = Label::factory()->create(['airplay_markets' => ['DE'], 'airplay_site_ai' => true, 'ai_provider' => 'anthropic', 'ai_key' => 'example-key']);
    $track = researchTrack($label);
    SiteCategoriser::fake([['category' => $answer]]);
    fakeUnknownSite();

    expect(app(AirplayResearch::class)->research($track))->toBe($found)
        ->and(AirplaySite::query()->withoutGlobalScope('label')->sole()->only(['label_id', 'domain', 'category', 'decided_by']))->toBe([
            'label_id' => $label->id, 'domain' => 'unknown.example.net', 'category' => AirplaySiteCategory::from($answer), 'decided_by' => 'ai',
        ])
        ->and(AirplayFinding::query()->withoutGlobalScope('label')->pluck('is_radio')->all())->toBe($found === 1 ? [true] : []);
    SiteCategoriser::assertPrompted(fn ($prompt): bool => $prompt->contains('Site: unknown.example.net') && $prompt->contains('Example Artist – Example Track'));
})->with([
    'a mix site is listed' => ['mixes', 1],
    'a shop is ignored' => ['shop', 0],
]);

test('a site the label kept a finding from is listed without asking the AI service, until a person says otherwise', function () {
    $label = Label::factory()->create(['airplay_markets' => ['DE'], 'airplay_site_ai' => true, 'ai_provider' => 'anthropic', 'ai_key' => 'example-key']);
    AirplayFinding::factory()->create(['label_id' => $label->id, 'domain' => 'www.unknown.example.net', 'status' => AirplayFinding::KEPT]);
    AirplaySite::factory()->create(['label_id' => $label->id, 'domain' => 'unknown.example.net', 'category' => AirplaySiteCategory::Other, 'decided_by' => AirplaySite::BY_AI]);
    $track = researchTrack($label);
    SiteCategoriser::fake();
    fakeUnknownSite();

    $found = app(AirplayResearch::class)->research($track);
    $this->actingAs(labelAdmin($label))->put(route('airplay-sites.update'), ['domain' => 'unknown.example.net', 'category' => 'other'])->assertRedirect();
    $foundAfter = app(AirplayResearch::class)->research(researchTrack($label));

    expect([$found, $foundAfter])->toBe([1, 0])
        ->and(AirplayFinding::query()->withoutGlobalScope('label')->where('status', AirplayFinding::NEW)->count())->toBe(0);
    SiteCategoriser::assertNeverPrompted();
});

test('a site stays uncategorised and its finding listed when the AI service is not allowed or fails', function (array $attributes) {
    $label = Label::factory()->create(['airplay_markets' => ['DE'], ...$attributes]);
    $track = researchTrack($label);
    SiteCategoriser::fake(fn () => throw new RuntimeException('The service is down.'));
    fakeUnknownSite();

    expect(app(AirplayResearch::class)->research($track))->toBe(1)
        ->and(AirplayFinding::query()->withoutGlobalScope('label')->sole()->is_radio)->toBeFalse()
        ->and(AirplaySite::query()->withoutGlobalScope('label')->count())->toBe(0);
})->with([
    'the label did not turn it on' => [['airplay_site_ai' => false, 'ai_provider' => 'anthropic', 'ai_key' => 'example-key']],
    'no AI service is connected' => [['airplay_site_ai' => true]],
    'the AI service fails' => [['airplay_site_ai' => true, 'ai_provider' => 'anthropic', 'ai_key' => 'example-key']],
]);

test('saying what kind of site a domain is removes its waiting findings when it is no radio or mix site, for this label only', function () {
    $label = Label::factory()->create(['airplay_markets' => ['DE']]);
    $waiting = AirplayFinding::factory()->create(['label_id' => $label->id, 'domain' => 'www.shop.example.net']);
    $kept = AirplayFinding::factory()->create(['label_id' => $label->id, 'domain' => 'shop.example.net', 'status' => AirplayFinding::KEPT]);
    $elsewhere = AirplayFinding::factory()->create(['label_id' => $label->id, 'domain' => 'radio.example.com', 'is_radio' => false]);
    $foreign = AirplayFinding::factory()->create(['domain' => 'shop.example.net']);
    $admin = labelAdmin($label);

    $this->actingAs($admin)->put(route('airplay-sites.update'), ['domain' => 'www.shop.example.net', 'category' => 'shop'])->assertRedirect();
    $this->actingAs($admin)->put(route('airplay-sites.update'), ['domain' => 'radio.example.com', 'category' => 'radio'])->assertRedirect();

    expect(AirplayFinding::query()->withoutGlobalScope('label')->orderBy('id')->pluck('is_radio', 'id')->all())->toBe([$kept->id => false, $elsewhere->id => true, $foreign->id => false])
        ->and(AirplayFinding::query()->withoutGlobalScope('label')->whereKey($waiting->id)->exists())->toBeFalse()
        ->and(AirplaySite::query()->withoutGlobalScope('label')->orderBy('domain')->get()->map->only(['label_id', 'domain', 'category', 'decided_by'])->all())->toBe([
            ['label_id' => $label->id, 'domain' => 'radio.example.com', 'category' => AirplaySiteCategory::Radio, 'decided_by' => 'user'],
            ['label_id' => $label->id, 'domain' => 'shop.example.net', 'category' => AirplaySiteCategory::Shop, 'decided_by' => 'user'],
        ]);
});

test('a site is not categorised with a kind that does not exist or an address that is none', function (array $input, string $field) {
    $this->actingAs(labelAdmin(Label::factory()->create()))->put(route('airplay-sites.update'), $input)->assertSessionHasErrors($field);

    expect(AirplaySite::query()->withoutGlobalScope('label')->count())->toBe(0);
})->with([
    'an unknown kind' => [['domain' => 'radio.example.com', 'category' => 'television'], 'category'],
    'an address with a path' => [['domain' => 'radio.example.com/playlist', 'category' => 'radio'], 'domain'],
]);

/**
 * A society's list of plays as a PDF: the search finds it, and its text is what pdftotext makes of it.
 */
function fakePlayList(string $url, array $searchResults, array $moreRows = []): void
{
    Http::preventStrayRequests();
    Http::fake([
        RESEARCH_SERP_URL => Http::response(['status_code' => 20000, 'tasks' => [['status_code' => 20000, 'result' => [['items' => $searchResults]]]]]),
        // A fresh response for each request: the body of one is read to its end.
        $url => fn () => Http::response('%PDF-1.4 example', 200, ['Content-Type' => 'application/pdf']),
    ]);
    Process::fake(['*pdftotext*' => Process::result(implode("\n", [
        ' Identifier Title                 Composer                          Performer            Dist Code   Performance Description',
        '148637585 EXAMPLE TRACK           OTHER ARTIST / OTHER ARTIST       OTHER ARTIST         D25003      2FM RADIO GENERAL',
        '148637586 EXAMPLE TRACK           EXAMPLE ARTIST / EXAMPLE ARTIST   EXAMPLE ARTIST       D25003      RNAG RADIO GENERAL',
        '148637587 OTHER TRACK             EXAMPLE ARTIST / EXAMPLE ARTIST   EXAMPLE ARTIST       D25003      RTE RADIO 1 RADIO GENERAL',
        '135730252 EXAMPLE TRACK           EXAMPLE ARTIST / EXAMPLE ARTIST   EXAMPLE ARTIST       D25002      TODAY FM GENERAL',
        ...$moreRows,
    ]))]);
}

test('a list of plays is read when it is found: its rows for the track and the station are kept with the finding', function () {
    $label = Label::factory()->create(['airplay_markets' => ['DE']]);
    $track = researchTrack($label);
    fakePlayList('https://imro.ie/uploads/Unmatched-Performances.pdf', [
        ['type' => 'organic', 'title' => 'UP Members All - IMRO', 'description' => '2FM RADIO GENERAL. 148637586 EXAMPLE TRACK. EXAMPLE ARTIST / EXAMPLE ARTIST.', 'url' => 'https://imro.ie/uploads/Unmatched-Performances.pdf', 'domain' => 'imro.ie'],
    ]);

    app(AirplayResearch::class)->research($track);

    expect(AirplayFinding::query()->withoutGlobalScope('label')->sole()->only(['station', 'is_radio', 'verification', 'excerpt']))->toBe([
        'station' => 'RTÉ Raidió na Gaeltachta', 'is_radio' => true, 'verification' => 'confirmed',
        'excerpt' => "148637586 EXAMPLE TRACK EXAMPLE ARTIST / EXAMPLE ARTIST EXAMPLE ARTIST D25003 RNAG RADIO GENERAL\n135730252 EXAMPLE TRACK EXAMPLE ARTIST / EXAMPLE ARTIST EXAMPLE ARTIST D25002 TODAY FM GENERAL",
    ]);
});

test('a list of plays found for one track is read for every other track of the label, and kept as a play in the country of the list', function () {
    $label = Label::factory()->create(['airplay_markets' => ['DE']]);
    AirplayFinding::factory()->create(['label_id' => $label->id, 'track_id' => Track::factory()->create(['label_id' => $label->id]), 'url' => 'https://imro.ie/uploads/Unmatched-Performances.pdf', 'title' => 'UP Members All - IMRO', 'domain' => 'imro.ie', 'status' => AirplayFinding::DISMISSED]);
    AirplayFinding::factory()->create(['url' => 'https://imro.ie/uploads/Another-Label.pdf', 'domain' => 'imro.ie']);
    $track = researchTrack($label);
    fakePlayList('https://imro.ie/uploads/Unmatched-Performances.pdf', []);

    $found = app(AirplayResearch::class)->research($track);
    $finding = AirplayFinding::query()->withoutGlobalScope('label')->where('track_id', $track->id)->sole();
    $this->actingAs(labelAdmin($label))->post(route('airplay-findings.keep', $finding->id))->assertRedirect();

    expect($found)->toBe(1)
        ->and($finding->only(['url', 'station', 'verification', 'query']))->toBe([
            'url' => 'https://imro.ie/uploads/Unmatched-Performances.pdf', 'station' => 'RTÉ Raidió na Gaeltachta', 'verification' => 'confirmed', 'query' => 'The list itself, found for another track',
        ])
        ->and(Airplay::query()->withoutGlobalScope('label')->sole()->only(['station', 'region']))->toBe(['station' => 'RTÉ Raidió na Gaeltachta', 'region' => 'IE'])
        ->and(Airplay::query()->withoutGlobalScope('label')->sole()->notes)->toStartWith('On IMRO\'s list of unmatched performances: IMRO could not match this play to a registered work and did not distribute its royalties.');
});

test('the row of a remix is the remix\'s, though it names the title and artist of the original too', function () {
    $label = Label::factory()->create(['airplay_markets' => ['DE']]);
    $original = researchTrack($label);
    $remix = researchTrack($label, ['name' => 'Example Track - Other Remix', 'artist_id' => $original->artist_id]);
    fakePlayList('https://imro.ie/uploads/Unmatched-Performances.pdf', [
        ['type' => 'organic', 'title' => 'UP Members All - IMRO', 'description' => '148637586 EXAMPLE TRACK. EXAMPLE ARTIST / EXAMPLE ARTIST.', 'url' => 'https://imro.ie/uploads/Unmatched-Performances.pdf', 'domain' => 'imro.ie'],
    ], ['64918229 EXAMPLE TRACK OTHER REMIX EXAMPLE ARTIST / EXAMPLE ARTIST   EXAMPLE ARTIST       D23003      LYRIC RADIO GENERAL']);

    app(AirplayResearch::class)->research($original);
    app(AirplayResearch::class)->research($remix);
    $excerpt = fn (Track $track): ?string => AirplayFinding::query()->withoutGlobalScope('label')->where('track_id', $track->id)->sole()->excerpt;

    expect($excerpt($original))->not->toContain('64918229')
        ->and($excerpt($remix))->toBe('64918229 EXAMPLE TRACK OTHER REMIX EXAMPLE ARTIST / EXAMPLE ARTIST EXAMPLE ARTIST D23003 LYRIC RADIO GENERAL');
});

test('a page that arrives in pieces is read to its end', function () {
    Http::preventStrayRequests();
    $page = Utils::streamFor('<html><body>'.str_repeat('<p>Other Artist with another song.</p>', 50).'<p>Example Artist: Example Track</p></body></html>');
    Http::fake(['https://radio.example.com/playlist' => Http::response(FnStream::decorate($page, ['read' => fn (int $length): string => $page->read(min($length, 64))]))]);

    expect(app(PageCheck::class)->check('https://radio.example.com/playlist', 'Example Artist', 'Example Track')['verification'])->toBe(PageCheck::CONFIRMED);
});

test('a page names the track only where artist and title stand together', function () {
    Http::preventStrayRequests();
    Http::fake(['https://radio.example.com/*' => Http::response('<html><body><p>Example Artist with another song.</p>'.str_repeat('<p>Other Artist: Other Song</p>', 5).'<p>Other Artist: Example Track</p></body></html>')]);

    expect(app(PageCheck::class)->check('https://radio.example.com/playlist', 'Example Artist', 'Example Track')['verification'])->toBe(PageCheck::PARTIAL);
});

test('the daily command removes waiting findings that are no radio or mix pages by today\'s rules and leaves decided ones alone', function () {
    Queue::fake([ResearchTrackAirplay::class]);
    $label = Label::factory()->create(['airplay_markets' => ['DE']]);
    $track = researchTrack($label, ['researched_at' => now()]);
    AirplaySite::factory()->create(['label_id' => $label->id, 'domain' => 'radio.example.com', 'category' => AirplaySiteCategory::Radio]);
    $waiting = fn (array $attributes): AirplayFinding => AirplayFinding::factory()->create(['label_id' => $label->id, 'track_id' => $track->id, 'title' => 'Playlist of the morning show', 'description' => 'Example Artist – Example Track', ...$attributes]);
    $onRadio = $waiting(['domain' => 'radio.example.com', 'url' => 'https://radio.example.com/playlist']);
    $uncategorised = $waiting(['domain' => 'unknown.example.net', 'url' => 'https://unknown.example.net/playlist']);
    $fromList = $waiting(['domain' => 'imro.ie', 'url' => 'https://imro.ie/list.pdf', 'title' => 'UP Members All', 'description' => null, 'verification' => 'confirmed']);
    $inShop = $waiting(['domain' => 'www.musicme.com', 'url' => 'https://www.musicme.com/example-artist/example-track.html']);
    $keptInShop = $waiting(['domain' => 'www.musicme.com', 'url' => 'https://www.musicme.com/example-artist/kept.html', 'status' => AirplayFinding::KEPT]);
    $overview = $waiting(['domain' => 'radio.example.com', 'url' => 'https://radio.example.com/artists/example-artist']);
    $titleOnly = $waiting(['domain' => 'radio.example.com', 'url' => 'https://radio.example.com/other', 'description' => 'Other Artist – Example Track']);

    $this->artisan('royalties:research-airplay')->expectsOutputToContain('3 waiting findings are no radio or mix pages and were removed.')->assertSuccessful();

    expect(AirplayFinding::query()->withoutGlobalScope('label')->orderBy('id')->pluck('is_radio', 'id')->all())->toBe([
        $onRadio->id => true, $uncategorised->id => false, $fromList->id => true, $keptInShop->id => false,
    ])
        ->and(AirplayFinding::query()->withoutGlobalScope('label')->whereKey([$inShop->id, $overview->id, $titleOnly->id])->count())->toBe(0);
});

test('a closer look at a play uses the searches of its station driver', function () {
    $label = Label::factory()->create(['airplay_markets' => ['DE']]);
    $airplay = Airplay::factory()->create(['label_id' => $label->id, 'track_name' => 'Example Track', 'artist_name' => 'Example Artist', 'station' => 'BR Bayern 2', 'region' => null]);
    fakeSearchResults([]);

    app(AirplayResearch::class)->researchAirplay($airplay);

    expect(Http::recorded()->map(fn (array $pair): string => $pair[0][0]['keyword'].' @'.$pair[0][0]['location_name'])->all())->toBe([
        '"Example Artist" "Example Track" Bayern 2 @Germany',
        '"Example Artist" Bayern 2 playlist @Germany',
        '"Example Track" Bayern 2 playlist @Germany',
    ]);
});

test('a page that was found before is not listed again, even after it was dismissed', function () {
    $label = Label::factory()->create(['airplay_markets' => ['DE']]);
    $track = researchTrack($label);
    fakeSearchResults([['url' => 'https://radio.example.com/playlist', 'domain' => 'radio.example.com']]);

    app(AirplayResearch::class)->research($track);
    AirplayFinding::query()->sole()->update(['status' => AirplayFinding::DISMISSED]);
    $found = app(AirplayResearch::class)->research($track);

    expect($found)->toBe(0)
        ->and(AirplayFinding::query()->sole()->status)->toBe('dismissed');
});

test('a track stays due when the search fails', function () {
    $track = researchTrack(Label::factory()->create());
    Http::preventStrayRequests();
    Http::fake([RESEARCH_SERP_URL => Http::response(['status_code' => 40100, 'status_message' => 'You are not authorized.'], 401)]);

    expect(fn () => (new ResearchTrackAirplay($track->id))->handle(app(AirplayResearch::class)))->toThrow(RuntimeException::class)
        ->and($track->refresh()->researched_at)->toBeNull();
});

test('a research is queued for the chosen group of tracks', function (string $scope, array $expected) {
    Queue::fake();
    $label = Label::factory()->create(['airplay_markets' => ['DE']]);
    $release = Release::factory()->create(['label_id' => $label->id]);
    $tracks = [
        'never' => Track::factory()->create(['label_id' => $label->id, 'release_id' => $release->id]),
        'old' => Track::factory()->create(['label_id' => $label->id, 'researched_at' => now()->subDays(32)]),
        'recent' => Track::factory()->create(['label_id' => $label->id, 'researched_at' => now()->subDays(30)]),
    ];
    $foreign = Track::factory()->create();

    $this->actingAs(labelAdmin($label))
        ->post(route('airplays.research.store'), ['scope' => $scope, 'release_id' => $release->id, 'track_ids' => [$tracks['recent']->id, $foreign->id]])
        ->assertSessionHasNoErrors();

    Queue::assertPushed(ResearchTrackAirplay::class, count($expected));
    expect(Track::query()->withoutGlobalScope('label')->where('research_state', 'queued')->count())->toBe(count($expected));

    foreach ($expected as $key) {
        Queue::assertPushed(ResearchTrackAirplay::class, fn (ResearchTrackAirplay $job): bool => $job->trackId === $tracks[$key]->id);
    }
})->with([
    'not researched in the last 31 days' => ['stale', ['never', 'old']],
    'one release' => ['release', ['never']],
    'selected tracks' => ['tracks', ['recent']],
    'every track' => ['all', ['never', 'old', 'recent']],
]);

test('a research is not queued', function (Closure $arrange, array $input, string $message) {
    Queue::fake();
    $label = Label::factory()->create(['airplay_markets' => ['DE']]);
    Track::factory()->create(['label_id' => $label->id, 'researched_at' => now()]);
    $input = $arrange($input);

    $this->actingAs(labelAdmin($label))
        ->post(route('airplays.research.store'), $input)
        ->assertSessionHasErrors(['scope' => $message]);

    Queue::assertNothingPushed();
})->with([
    'when no track is due' => [fn (array $input) => $input, ['scope' => 'stale'], 'There are no tracks to research in this selection.'],
    'when web search is not set up' => [
        function (array $input) {
            config(['services.dataforseo.password' => null]);

            return $input;
        },
        ['scope' => 'all'],
        'Web search is not set up. Enter the DataForSEO login under Settings → Connections.',
    ],
]);

test('the release of another label cannot be researched', function () {
    Queue::fake();
    $release = Release::factory()->create();
    Track::factory()->create(['label_id' => $release->label_id, 'release_id' => $release->id]);

    $this->actingAs(labelAdmin(Label::factory()->create()))
        ->post(route('airplays.research.store'), ['scope' => 'release', 'release_id' => $release->id])
        ->assertNotFound();

    Queue::assertNothingPushed();
});

test('the airplay page lists new findings and how many tracks are due', function () {
    $label = Label::factory()->create(['airplay_markets' => ['DE']]);
    $track = Track::factory()->create(['label_id' => $label->id, 'name' => 'Example Track']);
    $finding = AirplayFinding::factory()->create(['label_id' => $label->id, 'track_id' => $track->id]);
    AirplayFinding::factory()->create(['label_id' => $label->id, 'track_id' => $track->id, 'status' => AirplayFinding::DISMISSED]);
    AirplayFinding::factory()->create();

    $this->actingAs(labelAdmin($label))
        ->get(route('airplays.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('findings.total', 1)
            ->where('findings.data.0.id', $finding->id)
            ->where('findings.data.0.track', 'Example Track')
            ->where('searches.total', 0)
            ->where('staleCount', 1)
            ->where('staleDays', 31));
});

test('keeping a finding of a known play adds it to that play as a link found by search', function () {
    $label = Label::factory()->create(['airplay_markets' => ['DE']]);
    $track = Track::factory()->create(['label_id' => $label->id]);
    $airplay = Airplay::factory()->create(['label_id' => $label->id, 'track_id' => $track->id, 'origin' => AirplayOrigin::Statement]);
    $finding = AirplayFinding::factory()->create([
        'label_id' => $label->id, 'track_id' => $track->id, 'airplay_id' => $airplay->id, 'url' => 'https://example.com/programme', 'title' => 'Programme',
        'page_title' => 'Example Show playlist', 'show' => 'Example Show', 'excerpt' => 'Example Artist Example Track',
    ]);

    $this->actingAs(labelAdmin($label))->post(route('airplay-findings.keep', $finding->id))->assertRedirect();

    expect($airplay->refresh()->links)->toBe([['url' => 'https://example.com/programme', 'title' => 'Example Show playlist', 'description' => 'Show: Example Show. Example Artist Example Track', 'source' => 'search']])
        ->and($airplay->origin)->toBe(AirplayOrigin::Statement)
        ->and($finding->refresh()->status)->toBe('kept')
        ->and(Airplay::query()->withoutGlobalScope('label')->count())->toBe(1);
});

test('keeping a finding of an unknown play creates an airplay that came from the search', function () {
    $label = Label::factory()->create(['airplay_markets' => ['DE']]);
    $track = researchTrack($label, ['isrc' => 'ZZTST2600001']);
    $finding = AirplayFinding::factory()->create([
        'label_id' => $label->id, 'track_id' => $track->id, 'url' => 'https://radio.example.com/playlist', 'title' => 'Playlist', 'domain' => 'radio.example.com',
    ]);

    $this->actingAs(labelAdmin($label))->post(route('airplay-findings.keep', $finding->id))->assertRedirect();

    $airplay = Airplay::query()->withoutGlobalScope('label')->sole();

    expect($airplay->only(['label_id', 'track_id', 'track_name', 'artist_name', 'isrc', 'station']))->toBe([
        'label_id' => $label->id, 'track_id' => $track->id, 'track_name' => 'Example Track', 'artist_name' => 'Example Artist',
        'isrc' => 'ZZTST2600001', 'station' => 'radio.example.com',
    ])
        ->and($airplay->origin)->toBe(AirplayOrigin::Search)
        ->and($airplay->links[0]['url'])->toBe('https://radio.example.com/playlist')
        ->and($finding->refresh()->only(['status', 'airplay_id']))->toBe(['status' => 'kept', 'airplay_id' => $airplay->id]);
});

test('a finding is dismissed, and the finding of another label cannot be reached', function () {
    $label = Label::factory()->create(['airplay_markets' => ['DE']]);
    $finding = AirplayFinding::factory()->create(['label_id' => $label->id, 'track_id' => Track::factory()->create(['label_id' => $label->id])]);
    $foreign = AirplayFinding::factory()->create();
    $admin = labelAdmin($label);

    $this->actingAs($admin)->post(route('airplay-findings.dismiss', $finding->id))->assertRedirect();
    $this->actingAs($admin)->post(route('airplay-findings.dismiss', $foreign->id))->assertNotFound();
    $this->actingAs($admin)->post(route('airplay-findings.keep', $foreign->id))->assertNotFound();

    expect($finding->refresh()->status)->toBe('dismissed')
        ->and($foreign->refresh()->status)->toBe('new');
});

test('the command queues the tracks that are due longest, up to the limit per label', function () {
    Queue::fake();
    $label = Label::factory()->create(['airplay_markets' => ['DE']]);
    $never = Track::factory()->create(['label_id' => $label->id]);
    $oldest = Track::factory()->create(['label_id' => $label->id, 'researched_at' => now()->subDays(90)]);
    Track::factory()->create(['label_id' => $label->id, 'researched_at' => now()->subDays(40)]);
    Track::factory()->create(['label_id' => $label->id, 'researched_at' => now()->subDays(5)]);

    $this->artisan('royalties:research-airplay', ['--limit' => 2])->assertSuccessful();

    Queue::assertPushed(ResearchTrackAirplay::class, 2);
    Queue::assertPushed(ResearchTrackAirplay::class, fn (ResearchTrackAirplay $job): bool => $job->trackId === $never->id);
    Queue::assertPushed(ResearchTrackAirplay::class, fn (ResearchTrackAirplay $job): bool => $job->trackId === $oldest->id);
});

test('the command queues nothing when web search is not set up', function () {
    Queue::fake();
    config(['services.dataforseo.login' => null]);
    Track::factory()->create();

    $this->artisan('royalties:research-airplay')->assertSuccessful();

    Queue::assertNothingPushed();
});

test('a page is not fetched when its address or a redirect leads into the server or its network', function () {
    Http::fake(['*' => Http::response('<title>Example Track</title>Example Artist')]);
    PublicAddress::resolveUsing(fn (string $host): array => $host === 'radio.example.com' ? ['203.0.114.10'] : ['10.0.0.5']);
    $check = app(PageCheck::class);

    expect($check->check('https://radio.example.com/playlist', 'Example Artist', 'Example Track')['verification'])->not->toBe(PageCheck::UNREACHABLE)
        ->and($check->check('https://intranet.example.com/playlist', 'Example Artist', 'Example Track')['verification'])->toBe(PageCheck::UNREACHABLE)
        ->and($check->check('http://127.0.0.1:8080/', 'Example Artist', 'Example Track')['verification'])->toBe(PageCheck::UNREACHABLE)
        ->and($check->check('http://[::1]/', 'Example Artist', 'Example Track')['verification'])->toBe(PageCheck::UNREACHABLE);

    Http::assertSentCount(1);
});
