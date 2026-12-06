<?php

use App\Enums\LabelRole;
use App\Models\Artist;
use App\Models\Label;
use App\Models\Release;
use App\Models\User;
use App\Services\Api\ApiRoutes;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->travelTo('2026-12-06 12:00:00');
    $this->label = Label::factory()->create(['name' => 'Example Records']);
    $this->admin = labelAdmin($this->label);
    $artist = Artist::factory()->create(['label_id' => $this->label->id, 'name' => 'Example Artist']);
    $this->release = Release::factory()->create([
        'label_id' => $this->label->id, 'artist_id' => $artist->id, 'name' => 'Example; Release, One', 'catalog_number' => 'EX001',
        'released_on' => '2027-01-15', 'preorder_on' => '2026-12-18',
    ]);
    Release::factory()->create(['name' => 'Of another label', 'released_on' => '2027-01-15']);
});

test('the calendar shows the release dates and pre-order dates of a month with the days of its first and last week', function () {
    $out = Release::factory()->create(['label_id' => $this->label->id, 'name' => 'Out already', 'released_on' => '2026-11-30']);
    Release::factory()->create(['label_id' => $this->label->id, 'name' => 'Undated']);

    // December 2026 begins on a Tuesday and ends on a Thursday: the grid runs from Monday 30 November to Sunday 3 January.
    $this->actingAs($this->admin)->get(route('calendar.index', ['month' => '2026-12']))
        ->assertInertia(fn (Assert $page) => $page->component('calendar/index')
            ->where('month', '2026-12')
            ->where('previous', '2026-11')
            ->where('next', '2027-01')
            ->where('from', '2026-11-30')
            ->where('to', '2027-01-03')
            ->where('today', '2026-12-06')
            ->has('entries', 2)
            ->where('entries.0', ['date' => '2026-11-30', 'kind' => 'release', 'id' => $out->id, 'name' => 'Out already', 'catalog_number' => $out->catalog_number, 'artist' => null, 'missing' => []])
            ->where('entries.1.date', '2026-12-18')
            ->where('entries.1.kind', 'preorder')
            ->where('entries.1.artist', 'Example Artist')
            // A release that is still to come out says what it lacks.
            ->where('entries.1.missing', ['no cover', 'no tracks', 'use of AI not declared']));

    $this->actingAs($this->admin)->get(route('calendar.index', ['month' => '2027-01']))
        ->assertInertia(fn (Assert $page) => $page->has('entries', 1)->where('entries.0.kind', 'release')->where('entries.0.date', '2027-01-15'));

    // Without a month it is the current one, and anything but a month is refused.
    $this->actingAs($this->admin)->get(route('calendar.index'))->assertInertia(fn (Assert $page) => $page->where('month', '2026-12'));
    $this->actingAs($this->admin)->get(route('calendar.index', ['month' => 'next']))->assertSessionHasErrors('month');
});

test('the feed has an address only once the label makes one, and gives a calendar application every day from a year ago on', function () {
    Release::factory()->create(['label_id' => $this->label->id, 'name' => 'Long ago', 'released_on' => '2025-01-01']);
    $recent = Release::factory()->create(['label_id' => $this->label->id, 'name' => 'Recently', 'catalog_number' => null, 'released_on' => '2026-06-01']);

    $this->actingAs($this->admin)->getJson(route('calendar.feed.address'))->assertOk()->assertExactJson(['url' => null]);

    $url = $this->actingAs($this->admin)->postJson(route('calendar.feed.make'))->assertOk()->json('url');
    $token = $this->label->refresh()->calendar_token;

    expect($token)->toHaveLength(40)
        ->and($url)->toBe(route('calendar.feed', $token));
    $this->actingAs($this->admin)->getJson(route('calendar.feed.address'))->assertExactJson(['url' => $url])->assertHeader('Cache-Control', 'no-store, private');

    auth()->logout();
    $feed = $this->get($url)->assertOk()->assertHeader('Content-Type', 'text/calendar; charset=utf-8')->assertHeaderMissing('Set-Cookie')->getContent();
    $lines = explode("\r\n", str_replace("\r\n ", '', $feed));

    expect($lines[0])->toBe('BEGIN:VCALENDAR')
        ->and($lines)->toContain('X-WR-CALNAME:Example Records releases')
        ->and(array_values(array_filter($lines, fn (string $line): bool => str_starts_with($line, 'SUMMARY:'))))->toBe([
            'SUMMARY:Recently',
            'SUMMARY:Pre-order: Example Artist – Example\; Release\, One (EX001)',
            'SUMMARY:Example Artist – Example\; Release\, One (EX001)',
        ])
        ->and($lines)->toContain('DTSTART;VALUE=DATE:20261218', 'DTEND;VALUE=DATE:20261219', 'DTSTART;VALUE=DATE:20270115', "UID:release-{$recent->id}@".parse_url(config('app.url'), PHP_URL_HOST), 'URL:'.route('releases.show', $this->release->id))
        ->and($feed)->not->toContain('Long ago')->not->toContain('Of another label')
        // No line is longer than the format allows.
        ->and(max(array_map(strlen(...), explode("\r\n", $feed))))->toBeLessThanOrEqual(75);
});

test('a new address stops the one before, and a feed that is switched off answers nobody', function () {
    $first = $this->actingAs($this->admin)->postJson(route('calendar.feed.make'))->json('url');
    $second = $this->actingAs($this->admin)->postJson(route('calendar.feed.make'))->json('url');

    expect($second)->not->toBe($first);
    $this->get($first)->assertNotFound();
    $this->get($second)->assertOk();

    $this->actingAs($this->admin)->deleteJson(route('calendar.feed.close'))->assertExactJson(['url' => null]);
    $this->get($second)->assertNotFound();
    $this->get(route('calendar.feed', 'nothing'))->assertNotFound();
});

test('only who runs the label reaches its calendar and the address of its feed, and the API does not offer the address', function () {
    $payee = User::factory()->create(['current_label_id' => $this->label->id]);
    $this->label->users()->attach($payee, ['role' => LabelRole::Payee->value]);

    $this->actingAs($payee)->get(route('calendar.index'))->assertRedirect();
    $this->actingAs($payee)->postJson(route('calendar.feed.make'))->assertForbidden();

    expect($this->label->refresh()->calendar_token)->toBeNull()
        ->and(ApiRoutes::offers(Route::getRoutes()->getByName('calendar.index')))->toBeTrue()
        ->and(ApiRoutes::offers(Route::getRoutes()->getByName('calendar.feed.address')))->toBeFalse()
        ->and(ApiRoutes::offers(Route::getRoutes()->getByName('calendar.feed.make')))->toBeFalse();
});
