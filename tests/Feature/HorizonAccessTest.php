<?php

use App\Models\Label;
use App\Models\User;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;

test('the queue dashboard is closed to everyone who is not listed', function () {
    config(['royalties.horizon_emails' => ['operator@example.com']]);

    $this->get('/horizon')->assertForbidden();
    $this->actingAs(labelAdmin(Label::factory()->create()))->get('/horizon')->assertForbidden();
});

test('a listed user can open the queue dashboard', function () {
    config(['royalties.horizon_emails' => ['operator@example.com']]);

    $this->actingAs(User::factory()->create(['email' => 'Operator@example.com']))
        ->get('/horizon')
        ->assertOk();
});

test('nobody is listed for the queue dashboard unless configured', function () {
    expect(config('royalties.horizon_emails'))->toBe([]);
});

test('a listed address that was never verified does not open the queue dashboard', function () {
    config(['royalties.horizon_emails' => ['operator@example.com']]);

    $this->actingAs(User::factory()->unverified()->create(['email' => 'operator@example.com']))
        ->get('/horizon')
        ->assertForbidden();
});

test('the queue dashboard records its numbers only while the queue is on Redis', function (string $queue, bool $recorded) {
    config(['queue.default' => $queue]);
    $this->artisan('schedule:list')->assertSuccessful();

    $snapshot = collect(app(Schedule::class)->events())
        ->first(fn (Event $event): bool => str_contains((string) $event->command, 'horizon:snapshot'));

    expect($snapshot->filtersPass(app()))->toBe($recorded);
})->with([
    'Redis' => ['redis', true],
    'the database' => ['database', false],
]);
