<?php

use App\Models\ApiToken;
use App\Models\DownloadLink;
use App\Services\Releases\LinkPageCounts;
use App\Support\DirectUploads;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('royalties:sync-bandcamp')
    ->weeklyOn(1, '05:00')
    ->withoutOverlapping(180)
    ->onOneServer();

Schedule::command('royalties:book-recurring-expenses')->dailyAt('04:00')->withoutOverlapping(60)->onOneServer();

// Ten tracks a day keep a catalog of a few hundred tracks researched about once a month.
Schedule::command('royalties:research-airplay')->dailyAt('06:30')->withoutOverlapping(60)->onOneServer();

// The societies publish their lists of unpaid plays a few times a year; a file that has not changed is not fetched again.
Schedule::command('royalties:read-airplay-lists')->weeklyOn(1, '05:30')->withoutOverlapping(60)->onOneServer();

// Does nothing unless a backup is due at the hour set under Settings → Backups, or one was asked for there.
Schedule::command('royalties:backup --scheduled')->everyMinute()->withoutOverlapping(720)->onOneServer()->runInBackground();

// Horizon keeps its numbers in Redis: with the queue elsewhere there is nothing to record and no Redis to ask.
Schedule::command('horizon:snapshot')->everyFiveMinutes()->when(fn (): bool => config('queue.default') === 'redis');

Schedule::call(fn () => DirectUploads::prune())->name('prune-unreported-uploads')->dailyAt('03:30')->onOneServer();

// Expired download links go, and the ZIPs packed for them with them.
Schedule::command('model:prune', ['--model' => [DownloadLink::class]])->dailyAt('03:45')->onOneServer();

// The database cache keeps a row after it has expired until someone asks for it again. Among them are the counters
// that limit requests, named by a hash of the address a request came from: they are not to outlive their minute by long.
Schedule::call(fn () => DB::connection(config('cache.stores.database.connection'))->table(config('cache.stores.database.table'))
    ->where('expiration', '<=', now()->getTimestamp())->delete())->name('clear-expired-cache')->everyMinute();

// Link pages collect their visits and clicks outside the database; what gathered there is written to it in one go.
Schedule::call(fn () => LinkPageCounts::write())->name('write-link-page-counts')->everyMinute()->withoutOverlapping(5)->onOneServer();

// Tokens that were deleted or ran out a week ago go, and so do apps that registered themselves and were never connected.
Schedule::command('passport:purge')->dailyAt('03:50')->onOneServer();
Schedule::call(fn () => ApiToken::pruneUnusedApps())->name('prune-unconnected-apps')->dailyAt('03:55')->onOneServer();

// Does nothing unless an update was asked for under Settings → Updates, or automatic updates are due.
Schedule::command('royalties:update --scheduled')->everyMinute()->withoutOverlapping(120)->onOneServer();
