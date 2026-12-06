<?php

use App\Models\Contract;
use App\Models\Release;
use App\Models\ReleaseFile;
use App\Models\Track;
use App\Services\Catalog\ReleaseReadiness;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    Storage::fake('local');
    $this->travelTo('2026-12-06 09:00:00');
});

/**
 * A release with one track that lacks nothing: identifiers, cover, audio, contract and AI declarations.
 */
function readyRelease(int $labelId, array $attributes = []): Release
{
    $release = Release::factory()->create(['label_id' => $labelId, 'released_on' => '2027-01-15', 'ai_artwork' => 'none', ...$attributes]);
    $track = Track::factory()->create([
        'label_id' => $labelId, 'release_id' => $release->id, 'contract_id' => Contract::factory()->create(['label_id' => $labelId])->id,
        'ai_recording' => 'none', 'ai_composition' => 'none', 'ai_lyrics' => 'none',
    ]);
    ReleaseFile::factory()->create(['label_id' => $labelId, 'release_id' => $release->id, 'kind' => 'cover']);
    ReleaseFile::factory()->create(['label_id' => $labelId, 'release_id' => $release->id, 'track_id' => $track->id, 'kind' => 'audio']);

    return $release;
}

test('a release that is still to come out is named with everything it lacks, and one that lacks nothing is not', function () {
    $label = currentLabel();
    readyRelease($label->id, ['name' => 'Ready Release']);
    $bare = Release::factory()->create(['label_id' => $label->id, 'name' => 'Example Release', 'catalog_number' => null, 'upc' => null, 'released_on' => '2026-12-20']);
    Track::factory()->count(2)->create(['label_id' => $label->id, 'release_id' => $bare->id, 'isrc' => null]);
    Track::factory()->create(['label_id' => $label->id, 'release_id' => $bare->id]);

    expect(ReleaseReadiness::upcoming())->toBe([[
        'id' => $bare->id,
        'name' => 'Example Release',
        'catalog_number' => null,
        'released_on' => '2026-12-20',
        'missing' => ['no catalog number', 'no UPC', 'no cover', '2 tracks without an ISRC', '3 tracks without audio', '3 tracks without a contract', 'use of AI not declared'],
    ]]);
});

test('a release without tracks is told so, and a single track is counted as one', function () {
    $label = currentLabel();
    $empty = Release::factory()->create(['label_id' => $label->id, 'released_on' => '2026-12-20', 'ai_artwork' => 'none']);
    $single = readyRelease($label->id);
    $single->tracks()->first()->update(['isrc' => null]);

    expect(ReleaseReadiness::missing(Release::query()->get()))->toEqual([
        $empty->id => ['no cover', 'no tracks'],
        $single->id => ['1 track without an ISRC'],
    ]);
});

test('a track counts as having audio when the master is on another release of its recording', function () {
    $label = currentLabel();
    $single = readyRelease($label->id);
    $album = readyRelease($label->id, ['released_on' => '2027-03-01']);
    $album->files()->where('kind', 'audio')->delete();
    $album->tracks()->first()->update(['isrc' => $single->tracks()->first()->isrc]);

    expect(ReleaseReadiness::missing(Release::query()->get()))->toBe([]);
});

test('only releases with a date from today on are held against the list', function () {
    $label = currentLabel();
    Release::factory()->create(['label_id' => $label->id, 'upc' => null, 'released_on' => '2026-12-05']);
    Release::factory()->create(['label_id' => $label->id, 'upc' => null, 'released_on' => null]);
    $today = Release::factory()->create(['label_id' => $label->id, 'upc' => null, 'released_on' => '2026-12-06']);

    expect(array_column(ReleaseReadiness::upcoming(), 'id'))->toBe([$today->id]);
});

test('the dashboard names the releases that are not ready, soonest first, also before a first import', function () {
    $label = currentLabel();
    $later = Release::factory()->create(['label_id' => $label->id, 'upc' => null, 'released_on' => '2027-02-01']);
    $sooner = Release::factory()->create(['label_id' => $label->id, 'upc' => null, 'released_on' => '2026-12-20']);

    $this->actingAs(labelAdmin($label))
        ->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('hasData', false)
            ->has('upcoming', 2)
            ->where('upcoming.0.id', $sooner->id)
            ->where('upcoming.1.id', $later->id)
            ->where('upcoming.0.missing.0', 'no UPC'));
});

test('the release list marks the releases that are not ready and can be narrowed to them', function () {
    $label = currentLabel();
    readyRelease($label->id);
    $bare = Release::factory()->create(['label_id' => $label->id, 'upc' => null, 'released_on' => '2026-12-20', 'ai_artwork' => 'none']);
    Release::factory()->create(['label_id' => $label->id, 'upc' => null, 'released_on' => '2026-01-01']);

    $this->actingAs(labelAdmin($label))
        ->get(route('releases.index', ['not_ready' => 1]))
        ->assertInertia(fn (Assert $page) => $page
            ->has('releases.data', 1)
            ->where('releases.data.0.id', $bare->id)
            ->where('releases.data.0.missing', ['no UPC', 'no cover', 'no tracks'])
            ->where('filters.not_ready', true));
});

test('the release page says what is missing while the release is still to come out, and nothing once it is out', function (string $releasedOn, array $missing) {
    $label = currentLabel();
    $release = Release::factory()->create(['label_id' => $label->id, 'upc' => null, 'released_on' => $releasedOn, 'ai_artwork' => 'none']);

    $this->actingAs(labelAdmin($label))
        ->get(route('releases.show', $release))
        ->assertInertia(fn (Assert $page) => $page->where('release.missing', $missing));
})->with([
    'out in two weeks' => ['2026-12-20', ['no UPC', 'no cover', 'no tracks']],
    'out today' => ['2026-12-06', ['no UPC', 'no cover', 'no tracks']],
    'out since yesterday' => ['2026-12-05', []],
]);
