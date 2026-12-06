<?php

use App\Enums\LabelRole;
use App\Models\Artist;
use App\Models\Label;
use App\Models\LinkPage;
use App\Models\PlatformLink;
use App\Models\Release;
use App\Models\ReleaseFile;
use App\Models\User;
use App\Services\Releases\LinkPageCounts;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->label = Label::factory()->create(['name' => 'Example Records']);
    $artist = Artist::factory()->create(['label_id' => $this->label->id, 'name' => 'Example Artist']);
    $this->release = Release::factory()->create([
        'label_id' => $this->label->id, 'artist_id' => $artist->id, 'name' => 'Example Release', 'catalog_number' => 'EX001', 'released_on' => '2025-04-15',
    ]);
    $this->actingAs(labelAdmin($this->label));
});

/**
 * A cover of one colour, stored as the cover of the release.
 */
function plainCover(Release $release, int $red, int $green, int $blue, int $edge = 1400): ReleaseFile
{
    $image = imagecreatetruecolor($edge, $edge);
    imagefill($image, 0, 0, (int) imagecolorallocate($image, $red, $green, $blue));
    ob_start();
    imagejpeg($image, null, 95);
    $contents = (string) ob_get_clean();

    $file = ReleaseFile::factory()->create([
        'label_id' => $release->label_id, 'release_id' => $release->id, 'kind' => 'cover', 'mime_type' => 'image/jpeg',
        'original_name' => 'cover.jpg', 'path' => "releases/{$release->label_id}/{$release->id}/cover.jpg", 'checksum' => hash('sha256', $contents),
    ]);
    Storage::disk('local')->put($file->path, $contents);

    return $file;
}

function platformLink(Release $release, string $platform, string $url, array $attributes = []): PlatformLink
{
    return PlatformLink::factory()->create(['label_id' => $release->label_id, 'release_id' => $release->id, 'platform' => $platform, 'url' => $url, ...$attributes]);
}

test('a new link page starts with the links of the release, shops first, in the colour of the cover', function () {
    plainCover($this->release, 200, 30, 30);
    platformLink($this->release, 'spotify', 'https://open.spotify.com/album/example');
    platformLink($this->release, 'bandcamp', 'https://example.bandcamp.com/album/example-release');
    platformLink($this->release, 'discogs', 'https://www.discogs.com/release/1');
    platformLink($this->release, 'tidal', 'https://tidal.com/browse/album/1', ['dismissed_at' => now()]);
    platformLink($this->release, 'subvert', 'https://subvert.fm/example-artist/example-release');

    $response = $this->post(route('link-pages.store', $this->release));

    $page = LinkPage::query()->sole();
    $response->assertRedirect(route('link-pages.edit', $page));
    [$red, $green, $blue] = array_map(hexdec(...), str_split(substr($page->color, 1), 2));

    expect($page->release_id)->toBe($this->release->id)
        ->and($page->label_id)->toBe($this->label->id)
        ->and($page->code)->toMatch('/^[A-HJ-NP-Z2-9]{8}$/')
        ->and(array_column($page->entries, 'platform'))->toBe(['bandcamp', 'subvert', 'spotify'])
        ->and($page->entries[0])->toBe(['platform' => 'bandcamp', 'url' => 'https://example.bandcamp.com/album/example-release', 'label' => null])
        ->and($red)->toBeGreaterThan(180)
        ->and($green)->toBeLessThan(60)
        ->and($blue)->toBeLessThan(60);
});

test('a release without a cover or links gets an empty page in the default colour, and may have several', function () {
    $this->post(route('link-pages.store', $this->release));
    $this->post(route('link-pages.store', $this->release));

    $pages = LinkPage::query()->get();

    expect($pages)->toHaveCount(2)
        ->and($pages[0]->code)->not->toBe($pages[1]->code)
        ->and($pages[0]->entries)->toBe([])
        ->and($pages[0]->color)->toBe(LinkPage::DEFAULT_COLOR);

    $this->get(route('releases.show', $this->release))->assertInertia(fn (Assert $page) => $page
        ->has('linkPages', 2)
        ->where('linkPages.0.url', route('link-pages.show', [$pages[0]->code, 'example-release']))
        ->where('linkPages.0.links', 0)
        ->where('linkPages.0.visits', 0)
        ->where('linkPages.0.clicks', 0));
});

test('whoever has the address sees the cover, the release and the links in their order, without an account', function () {
    $cover = plainCover($this->release, 20, 20, 60);
    $this->release->update(['version' => 'Remixes', 'release_type' => 'ep']);
    $page = LinkPage::factory()->create([
        'label_id' => $this->label->id, 'release_id' => $this->release->id, 'color' => '#141440', 'description' => "Out now.\nSix tracks.",
        'entries' => [
            ['platform' => 'subvert', 'url' => 'https://subvert.fm/example-artist/example-release', 'label' => null],
            ['platform' => 'other', 'url' => 'https://www.shop.example.com/vinyl?a=1&b=2', 'label' => null],
            ['platform' => 'bandcamp', 'url' => 'https://example.bandcamp.com/album/example-release', 'label' => 'Vinyl and download'],
        ],
    ]);
    $address = route('link-pages.show', [$page->code, 'example-release']);
    $image = route('link-pages.cover', ['code' => $page->code, 'size' => 'medium', 'v' => $cover->id]);
    auth()->logout();

    $this->get($address)->assertOk()
        ->assertSeeInOrder(['EX001 · EP · 2025', 'Example Release (Remixes)', 'Example Artist', 'Out now.', 'Subvert', 'shop.example.com', 'Vinyl and download', 'Example Records'])
        ->assertSee('<title>Example Artist – Example Release (Remixes)</title>', false)
        ->assertSee('<meta property="og:title" content="Example Artist – Example Release (Remixes)">', false)
        ->assertSee('<meta property="og:description" content="Out now. Six tracks.">', false)
        ->assertSee('<meta property="og:image" content="'.e($image).'">', false)
        ->assertSee('<meta property="og:url" content="'.$address.'">', false)
        ->assertSee('<meta name="twitter:card" content="summary">', false)
        ->assertSee('href="https://www.shop.example.com/vinyl?a=1&amp;b=2"', false)
        // Subvert is drawn with its mark; a shop nobody has a mark for with its first letter.
        ->assertSee('<svg class="mark" viewBox="0 0 20 20"', false)
        ->assertSee('<span class="mark letter" aria-hidden="true">s</span>', false)
        ->assertSee('background: #141440', false)
        ->assertSee('color: #fff', false)
        ->assertDontSee('Bandcamp');
});

test('the code alone finds the page, in small letters too, whatever name follows it and whoever is signed in', function () {
    $page = LinkPage::factory()->create(['label_id' => $this->label->id, 'release_id' => $this->release->id, 'code' => 'SDG22HJJ']);

    $this->get('/lnk/SDG22HJJ')->assertOk()->assertSee('Example Release');
    $this->get('/lnk/sdg22hjj/an-older-name')->assertOk()->assertSee('<link rel="canonical" href="'.$page->url().'">', false);

    $this->actingAs(labelAdmin(Label::factory()->create()))->get('/lnk/SDG22HJJ')->assertOk()->assertSee('Example Artist');

    $this->get('/lnk/SDG22HJK')->assertNotFound();
});

test('a page without text says where the release is offered, and one of a release still to come says when it is out', function () {
    $this->travelTo('2026-12-04 12:00:00');
    $this->release->update(['released_on' => '2027-03-12', 'catalog_number' => null]);
    $page = LinkPage::factory()->create([
        'label_id' => $this->label->id, 'release_id' => $this->release->id, 'color' => '#f5f5f4',
        'entries' => array_map(fn (string $platform): array => ['platform' => $platform, 'url' => "https://example.com/{$platform}", 'label' => null], ['bandcamp', 'subvert', 'spotify', 'apple_music', 'tidal']),
    ]);

    $this->get(route('link-pages.show', $page->code))->assertOk()
        ->assertSee('Out on 12 March 2027')
        ->assertSee('<meta property="og:description" content="On Bandcamp, Subvert, Spotify, Apple Music and more.">', false)
        ->assertSee('color: #111', false)
        ->assertDontSee('og:image');
});

test('what a label writes on its page cannot become markup', function () {
    $this->release->update(['name' => '<script>alert(1)</script>']);
    $page = LinkPage::factory()->create([
        'label_id' => $this->label->id, 'release_id' => $this->release->id, 'description' => '<img src=x onerror=alert(2)>',
        'entries' => [['platform' => 'other', 'url' => 'https://example.com/"><script>alert(3)</script>', 'label' => '<b>Shop</b>']],
    ]);

    $this->get(route('link-pages.show', $page->code))->assertOk()
        ->assertDontSee('<script>alert', false)
        ->assertDontSee('<img src=x', false)
        ->assertDontSee('<b>Shop</b>', false)
        ->assertSee('&lt;b&gt;Shop&lt;/b&gt;', false);
});

test('the cover of a page is public, resized and may be kept', function () {
    $cover = plainCover($this->release, 200, 30, 30);
    $page = LinkPage::factory()->create(['label_id' => $this->label->id, 'release_id' => $this->release->id]);
    auth()->logout();

    foreach (['medium' => 600, 'share' => 1200] as $size => $edge) {
        $response = $this->get(route('link-pages.cover', ['code' => $page->code, 'size' => $size, 'v' => $cover->id]))->assertOk()
            ->assertHeader('Content-Type', 'image/jpeg');

        expect($response->headers->get('Cache-Control'))->toContain('public')->toContain('max-age=31536000')->toContain('immutable')
            ->and(getimagesizefromstring($response->streamedContent()))->toMatchArray([0 => $edge, 1 => $edge]);
    }

    // The size made for stores is not handed out: what follows the code is then only a name, and the page answers.
    $this->get("/lnk/{$page->code}/cover-large.jpg")->assertOk()->assertHeader('Content-Type', 'text/html; charset=utf-8');
});

test('the cover of a page is made from a cover kept in a bucket and sent from the server', function () {
    config(['filesystems.disks.s3.driver' => 's3']);
    $cover = ReleaseFile::factory()->create(['label_id' => $this->label->id, 'release_id' => $this->release->id, 'kind' => 'cover', 'mime_type' => 'image/jpeg', 'disk' => 's3', 'path' => 'releases/cover.jpg']);
    Storage::disk('s3')->put('releases/cover.jpg', UploadedFile::fake()->image('cover.jpg', 700, 700)->getContent());
    $page = LinkPage::factory()->create(['label_id' => $this->label->id, 'release_id' => $this->release->id]);
    auth()->logout();

    $response = $this->get(route('link-pages.cover', ['code' => $page->code, 'size' => 'medium', 'v' => $cover->id]));

    $response->assertOk();
    expect(getimagesizefromstring($response->streamedContent())[0])->toBe(600);
});

test('a page of a release without a cover has no cover', function () {
    $page = LinkPage::factory()->create(['label_id' => $this->label->id, 'release_id' => $this->release->id]);

    $this->get(route('link-pages.cover', ['code' => $page->code, 'size' => 'medium']))->assertNotFound();
    $this->get(route('link-pages.cover', ['code' => 'NOSUCHPG', 'size' => 'medium']))->assertNotFound();
});

test('saving a page keeps the order sent, finds the platform of an address and keeps a name', function () {
    $page = LinkPage::factory()->create(['label_id' => $this->label->id, 'release_id' => $this->release->id]);

    $this->put(route('link-pages.update', $page), [
        'name' => 'Instagram',
        'description' => 'Out now.',
        'color' => '#FFAA00',
        'entries' => [
            ['platform' => '', 'url' => ' https://tidal.com/browse/album/1 ', 'label' => ''],
            ['platform' => 'bandcamp', 'url' => 'https://shop.example.com/vinyl', 'label' => 'Vinyl'],
            ['platform' => null, 'url' => 'https://shop.example.com/tape', 'label' => null],
        ],
    ])->assertRedirect()->assertSessionHasNoErrors();

    expect($page->refresh()->only(['name', 'description', 'color', 'entries']))->toBe([
        'name' => 'Instagram',
        'description' => 'Out now.',
        'color' => '#ffaa00',
        'entries' => [
            ['platform' => 'tidal', 'url' => 'https://tidal.com/browse/album/1', 'label' => null],
            ['platform' => 'bandcamp', 'url' => 'https://shop.example.com/vinyl', 'label' => 'Vinyl'],
            ['platform' => 'other', 'url' => 'https://shop.example.com/tape', 'label' => null],
        ],
    ]);

    $this->put(route('link-pages.update', $page), ['name' => null, 'description' => null, 'color' => '#ffaa00', 'entries' => []])->assertSessionHasNoErrors();

    expect($page->refresh()->only(['name', 'description', 'entries']))->toBe(['name' => null, 'description' => null, 'entries' => []]);
});

test('a page is not saved with an address that is no web address, a colour that is none or too many links', function (array $changes, string $field, string $message) {
    $page = LinkPage::factory()->create(['label_id' => $this->label->id, 'release_id' => $this->release->id]);
    $before = $page->entries;

    $this->put(route('link-pages.update', $page), [
        'color' => '#ffaa00',
        'entries' => [['platform' => null, 'url' => 'https://example.com/a', 'label' => null]],
        ...$changes,
    ])->assertSessionHasErrors([$field => $message]);

    expect($page->refresh()->entries)->toBe($before);
})->with([
    'a script as address' => [['entries' => [['platform' => null, 'url' => 'javascript:alert(1)', 'label' => null]]], 'entries.0.url', 'The link field must be a valid URL.'],
    'no address' => [['entries' => [['platform' => null, 'url' => '', 'label' => 'Shop']]], 'entries.0.url', 'The link field is required.'],
    'an unknown platform' => [['entries' => [['platform' => 'myspace', 'url' => 'https://example.com/a', 'label' => null]]], 'entries.0.platform', 'The selected entries.0.platform is invalid.'],
    'a colour by name' => [['color' => 'red'], 'color', 'The colour has to be given as #rrggbb.'],
    'a colour that closes the style' => [['color' => '#fff;}</style>'], 'color', 'The colour has to be given as #rrggbb.'],
    'too many links' => [['entries' => array_fill(0, 41, ['platform' => null, 'url' => 'https://example.com/a', 'label' => null])], 'entries', 'A link page holds 40 links at most.'],
]);

test('the page to arrange a link page shows its address, what is shared and the links of the release', function () {
    platformLink($this->release, 'tidal', 'https://tidal.com/browse/album/1');
    $page = LinkPage::factory()->create(['label_id' => $this->label->id, 'release_id' => $this->release->id, 'name' => 'Newsletter']);

    $this->get(route('link-pages.edit', $page))->assertOk()->assertInertia(fn (Assert $inertia) => $inertia
        ->component('releases/link-page')
        ->where('linkPage.name', 'Newsletter')
        ->where('linkPage.url', route('link-pages.show', [$page->code, 'example-release']))
        ->where('linkPage.short_url', route('link-pages.show', $page->code))
        ->where('shared.title', 'Example Artist – Example Release')
        ->where('shared.summary', 'On Bandcamp.')
        ->where('shared.image', null)
        ->where('platformLinks.links.0.platform', 'tidal')
        ->where('counts', ['visits' => 0, 'visits_recent' => 0, 'clicks' => 0, 'clicks_recent' => 0, 'links' => [], 'plays' => 0, 'plays_recent' => 0, 'downloads' => 0, 'tracks' => []])
        ->where('hasPrivacyPolicy', false)
        ->where('hasImprint', false));
});

/**
 * A page with two links, as someone without an account opens it.
 */
function publicLinkPage(Release $release): LinkPage
{
    $page = LinkPage::factory()->create(['label_id' => $release->label_id, 'release_id' => $release->id, 'entries' => [
        ['platform' => 'subvert', 'url' => 'https://subvert.fm/example-artist/example-release', 'label' => null],
        ['platform' => 'bandcamp', 'url' => 'https://example.bandcamp.com/album/example-release', 'label' => 'Vinyl'],
    ]]);
    auth()->logout();

    return $page;
}

test('a page counts how often it is opened and each link followed, and sets no cookie', function () {
    $this->travelTo('2026-12-04 12:00:00');
    $page = publicLinkPage($this->release);
    $address = route('link-pages.show', $page->code);

    $this->get($address)->assertOk()->assertHeaderMissing('Set-Cookie')
        ->assertSee('data-click="'.route('link-pages.click', [$page->code, 1], false).'"', false);
    $this->get($address)->assertOk();
    $this->post(route('link-pages.click', [$page->code, 1]))->assertNoContent()->assertHeaderMissing('Set-Cookie');
    $this->post(route('link-pages.click', [$page->code, 2]))->assertNotFound();

    // What the public page counted waits outside the table until it is written, and is written once.
    expect(DB::table('link_page_hits')->count())->toBe(0)
        ->and(LinkPageCounts::write())->toBe(2)
        ->and(LinkPageCounts::write())->toBe(0);

    // A later count of the same day adds to its number, and one of another day stands beside it.
    $this->get($address);
    LinkPageCounts::write();
    $this->travelTo('2027-01-20 12:00:00');
    $this->get($address);
    LinkPageCounts::write();

    expect(LinkPageCounts::of($page))->toBe([
        'visits' => 4, 'visits_recent' => 1, 'clicks' => 1, 'clicks_recent' => 0,
        'links' => [['name' => 'Vinyl', 'clicks' => 1, 'clicks_recent' => 0]],
        'plays' => 0, 'plays_recent' => 0, 'downloads' => 0, 'tracks' => [],
    ])->and(DB::table('link_page_hits')->count())->toBe(3);

    $this->actingAs(labelAdmin($this->label))->get(route('releases.show', $this->release))->assertInertia(fn (Assert $inertia) => $inertia
        ->where('linkPages.0.visits', 4)
        ->where('linkPages.0.clicks', 1));
});

test('a request that is no visit is not counted', function (array $headers, string $query) {
    $page = publicLinkPage($this->release);

    $this->withHeaders($headers)->get(route('link-pages.show', $page->code).$query)->assertOk();
    $this->withHeaders($headers)->post(route('link-pages.click', [$page->code, 0]))->assertNoContent();

    expect(LinkPageCounts::write())->toBe($query === '' ? 0 : 1);
})->with([
    'a service that shows a preview of the address' => [['User-Agent' => 'facebookexternalhit/1.1'], ''],
    'a search engine' => [['User-Agent' => 'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)'], ''],
    'a browser that loads the page ahead' => [['Sec-Purpose' => 'prefetch;prerender'], ''],
]);

test('the page as its maker previews it is not counted and counts no links', function () {
    $page = publicLinkPage($this->release);

    $this->get(route('link-pages.show', [$page->code, 'preview' => 1]))->assertOk()->assertSee('Vinyl')->assertDontSee('data-click', false);

    expect(LinkPageCounts::write())->toBe(0);
});

test('where the cache is the database itself a count is written at once', function () {
    config(['cache.default' => 'database']);
    $page = publicLinkPage($this->release);

    $this->get(route('link-pages.show', $page->code))->assertOk();

    expect(LinkPageCounts::of($page)['visits'])->toBe(1)
        ->and(LinkPageCounts::write())->toBe(0);
});

test('while Redis does not answer a page still opens and its count is written at once', function () {
    config(['queue.default' => 'redis', 'database.redis.cache.port' => 1, 'database.redis.cache.max_retries' => 0]);
    $page = publicLinkPage($this->release);

    $this->get(route('link-pages.show', $page->code))->assertOk();

    expect(LinkPageCounts::of($page)['visits'])->toBe(1);
});

test('the scheduler removes from the database cache what has expired, as the counters that limit requests do after their minute', function () {
    Cache::store('database')->put('counter-of-a-minute', 1, 60);
    Cache::store('database')->put('kept-for-an-hour', 1, 3600);
    $this->artisan('schedule:list')->assertSuccessful();

    $this->travel(2)->minutes();
    collect(app(Schedule::class)->events())->first(fn (Event $event): bool => $event->description === 'clear-expired-cache')->run(app());

    expect(DB::table('cache')->pluck('key')->all())->toBe([config('cache.prefix').'kept-for-an-hour']);
});

test('a page links to the privacy policy of its label once the label has written one', function () {
    $page = publicLinkPage($this->release);
    $address = route('link-pages.show', $page->code);
    $policy = route('link-pages.privacy', $page->code);

    $this->get($address)->assertOk()->assertDontSee('Privacy');
    $this->get($policy)->assertNotFound();

    $this->label->update(['privacy_policy' => "# Privacy policy\n\nWe count visits.\n\n<script>alert(1)</script>\n\n[more](javascript:alert(1))"]);

    $this->get($address)->assertOk()->assertSee('<a href="'.$policy.'">Privacy</a>', false);
    $this->get($policy)->assertOk()->assertHeaderMissing('Set-Cookie')
        ->assertSee('<title>Privacy policy – Example Records</title>', false)
        ->assertSee('<h1>Privacy policy</h1>', false)
        ->assertSee('We count visits.')
        ->assertSee('href="'.$page->url().'"', false)
        ->assertDontSee('<script>alert(1)</script>', false)
        ->assertSee('more')
        ->assertDontSee('href="javascript:', false)
        // A picture named by an address of another site is never asked for.
        ->assertHeader('Content-Security-Policy', "default-src 'none'; img-src 'self'; style-src 'unsafe-inline'; frame-ancestors 'self'");
    $this->get(route('link-pages.privacy', 'SDG22HJK'))->assertNotFound();
});

test('a page links to the imprint of its label once the label has written one, and an address in it stays one line below the other', function () {
    $page = publicLinkPage($this->release);
    $address = route('link-pages.show', $page->code);
    $imprint = route('link-pages.imprint', $page->code);

    $this->get($address)->assertOk()->assertDontSee('Imprint');
    $this->get($imprint)->assertNotFound();

    $this->label->update(['imprint' => "# Imprint\n\nExample Records GmbH\n1 Example Street\n12345 Example Town\n\n<script>alert(1)</script>"]);

    $this->get($address)->assertOk()->assertSee('<a href="'.$imprint.'">Imprint</a>', false)->assertDontSee('Privacy');
    $this->get($imprint)->assertOk()->assertHeaderMissing('Set-Cookie')
        ->assertSee('<title>Imprint – Example Records</title>', false)
        ->assertSee("Example Records GmbH<br>\n1 Example Street<br>\n12345 Example Town", false)
        ->assertSee('href="'.$page->url().'"', false)
        ->assertDontSee('<script>alert(1)</script>', false);
});

test('deleting a page ends its address', function () {
    $page = LinkPage::factory()->create(['label_id' => $this->label->id, 'release_id' => $this->release->id]);

    $this->delete(route('link-pages.destroy', $page))->assertRedirect(route('releases.show', [$this->release, 'tab' => 'links']));

    expect(LinkPage::query()->exists())->toBeFalse();
    $this->get(route('link-pages.show', $page->code))->assertNotFound();
});

test('a page goes with its release', function () {
    LinkPage::factory()->create(['label_id' => $this->label->id, 'release_id' => $this->release->id]);

    $this->release->delete();

    expect(LinkPage::query()->exists())->toBeFalse();
});

test('only admins of its label make, arrange and delete a link page', function () {
    $page = LinkPage::factory()->create(['label_id' => $this->label->id, 'release_id' => $this->release->id]);
    $changes = ['color' => '#000000', 'entries' => []];

    $this->actingAs(labelAdmin(Label::factory()->create()));
    $this->post(route('link-pages.store', $this->release))->assertNotFound();
    $this->get(route('link-pages.edit', $page))->assertNotFound();
    $this->put(route('link-pages.update', $page), $changes)->assertNotFound();
    $this->delete(route('link-pages.destroy', $page))->assertNotFound();

    $payee = User::factory()->create(['current_label_id' => $this->label->id]);
    $this->label->users()->attach($payee, ['role' => LabelRole::Payee->value]);
    $this->actingAs($payee)->put(route('link-pages.update', $page), $changes)->assertForbidden();

    auth()->logout();
    $this->put(route('link-pages.update', $page), $changes)->assertRedirect(route('login'));

    expect(LinkPage::query()->withoutGlobalScopes()->sole()->color)->toBe($page->color);
});
