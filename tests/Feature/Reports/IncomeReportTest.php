<?php

use App\Models\Artist;
use App\Models\Contract;
use App\Models\ContractSplit;
use App\Models\DataImport;
use App\Models\Label;
use App\Models\Payee;
use App\Models\Period;
use App\Models\PlayCount;
use App\Models\Release;
use App\Models\Track;
use App\Models\Transaction;
use App\Services\Reports\IncomeReport;
use App\Services\Royalties\PayoutService;
use App\Services\Royalties\ProfitabilityReport;
use App\Services\Royalties\RoyaltyCalculator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

test('a platform is one whatever statements call it, with what a stream and a download paid', function () {
    $label = Label::factory()->create();
    $shared = ['label_id' => $label->id];
    Transaction::factory()->create([...$shared, 'retailer' => 'Apple', 'format' => 'Subscription Audio Stream', 'quantity' => 100, 'total' => '0.50', 'timestamp' => '2026-01-31']);
    Transaction::factory()->create([...$shared, 'retailer' => 'Apple/iTunes', 'format' => 'Download Track', 'quantity' => 2, 'total' => '1.60', 'timestamp' => '2026-03-31']);
    Transaction::factory()->create([...$shared, 'retailer' => 'Example Shop', 'format' => 'LP', 'quantity' => 1, 'total' => '20', 'timestamp' => '2026-01-10', 'region' => 'DE']);
    Transaction::factory()->create([...$shared, 'type' => 'expense', 'retailer' => 'Apple', 'total' => '-5']);
    Transaction::factory()->create([...$shared, 'retailer' => 'Apple', 'total' => '7', 'converted_total' => null]);

    $report = IncomeReport::of(Transaction::query()->where('label_id', $label->id));

    expect($report['months'])->toBe(['2026-01', '2026-02', '2026-03'])
        ->and($report['total'])->toBe(22.1)
        ->and(array_column($report['platforms'], 'key'))->toBe(['x-example-shop', 'apple_music'])
        ->and($report['platforms'][0])->toMatchArray(['name' => 'Example Shop', 'total' => 20.0, 'streams' => 0.0, 'other_units' => 1.0])
        ->and($report['platforms'][1])->toMatchArray([
            'name' => 'Apple Music', 'total' => 2.1, 'streams' => 100.0, 'stream_total' => 0.5, 'downloads' => 2.0, 'download_total' => 1.6, 'plays' => null,
        ])
        // What was sold is the downloads and the records, month by month, and never a stream.
        ->and($report['platforms'][1]['series'])->toBe(['total' => [0.5, 0.0, 1.6], 'streams' => [100.0, 0.0, 0.0], 'stream_total' => [0.5, 0.0, 0.0], 'plays' => [0.0, 0.0, 0.0], 'sold' => [0.0, 0.0, 2.0]])
        ->and($report['platforms'][0]['series']['sold'])->toBe([1.0, 0.0, 0.0])
        ->and(array_column($report['kinds'], 'total', 'key'))->toBe(['streams' => 0.5, 'downloads' => 1.6, 'physical' => 20.0])
        ->and($report['regions'][0])->toBe(['label' => 'DE', 'total' => 20.0, 'units' => 1.0]);
});

test('a platform keeps its place, and so its colour, in every selection', function () {
    $label = Label::factory()->create();
    Transaction::factory()->create(['label_id' => $label->id, 'retailer' => 'Tidal', 'total' => '9']);
    Transaction::factory()->create(['label_id' => $label->id, 'retailer' => 'Spotify', 'total' => '1']);
    Transaction::factory()->create(['label_id' => $label->id, 'retailer' => 'Example Shop', 'total' => '5']);

    $all = collect(IncomeReport::of(Transaction::query()->where('label_id', $label->id))['platforms'])->pluck('position', 'key');
    $one = collect(IncomeReport::of(Transaction::query()->where('label_id', $label->id)->where('retailer', '!=', 'Tidal'))['platforms'])->pluck('position', 'key');

    expect($all['spotify'])->toBeLessThan($all['tidal'])
        ->and($one['spotify'])->toBe($all['spotify'])
        ->and($one['x-example-shop'])->toBe($all['x-example-shop']);
});

test('what a platform counted itself is held against the streams on statements for the same months', function () {
    $label = Label::factory()->create();
    $streams = ['label_id' => $label->id, 'retailer' => 'Spotify', 'format' => 'Subscription Audio Stream', 'total' => '1'];
    Transaction::factory()->create([...$streams, 'quantity' => 300, 'timestamp' => '2026-01-31']);
    Transaction::factory()->create([...$streams, 'quantity' => 100, 'timestamp' => '2026-02-28']);
    Transaction::factory()->create([...$streams, 'quantity' => 50, 'timestamp' => '2026-04-30']);
    PlayCount::factory()->create(['label_id' => $label->id, 'platform' => 'spotify', 'plays' => 350, 'period_start' => '2026-01-01', 'period_end' => '2026-01-31']);
    PlayCount::factory()->create(['label_id' => $label->id, 'platform' => 'spotify', 'plays' => 150, 'period_start' => '2026-02-01', 'period_end' => '2026-02-28']);
    PlayCount::factory()->create(['label_id' => $label->id, 'platform' => 'tidal', 'plays' => 12]);

    $platforms = collect(IncomeReport::of(Transaction::query()->where('label_id', $label->id), PlayCount::query()->where('label_id', $label->id))['platforms'])->keyBy('key');

    expect($platforms['spotify'])->toMatchArray(['plays' => 500, 'plays_from' => '2026-01-01', 'plays_to' => '2026-02-28', 'reported_streams' => 400.0, 'streams' => 450.0])
        ->and($platforms['tidal'])->toMatchArray(['name' => 'Tidal', 'plays' => 12, 'reported_streams' => 0.0, 'total' => 0.0]);
});

test('a counted play is worth what the statements paid in the months they cover, and what was counted since is still to come', function () {
    $label = Label::factory()->create();
    $paid = Track::factory()->create(['label_id' => $label->id]);
    $unpaid = Track::factory()->create(['label_id' => $label->id]);
    $stream = ['label_id' => $label->id, 'track_id' => $paid->id, 'retailer' => 'Spotify', 'format' => 'Subscription Audio Stream'];
    Transaction::factory()->create([...$stream, 'quantity' => 800, 'total' => '3', 'timestamp' => '2026-01-31']);
    Transaction::factory()->create([...$stream, 'quantity' => 400, 'total' => '1', 'timestamp' => '2026-02-28']);

    foreach ([$paid->id => 1000, $unpaid->id => 200] as $track => $plays) {
        foreach (['2026-01-15', '2026-02-15', '2026-03-15'] as $day) {
            PlayCount::factory()->create(['label_id' => $label->id, 'track_id' => $track, 'platform' => 'spotify', 'plays' => $plays, 'period_start' => $day, 'period_end' => $day]);
        }
    }

    // An export without dates is one count on the day it was uploaded: no month to hold against a statement.
    PlayCount::factory()->create(['label_id' => $label->id, 'track_id' => $paid->id, 'platform' => 'spotify', 'plays' => 5000, 'period_start' => now()->toDateString(), 'period_end' => now()->toDateString()]);
    $of = fn (array $tracks) => collect(IncomeReport::of(Transaction::query()->whereIn('track_id', $tracks), PlayCount::query()->whereIn('track_id', $tracks)->where('period_end', '<', '2026-06-01'))['platforms'])->keyBy('key')['spotify'];

    expect($of([$paid->id, $unpaid->id]))->toMatchArray(['plays' => 3600, 'per_play' => 4 / 2400, 'pending_plays' => 1200.0, 'pending_total' => 2.0])
        ->and($of([$paid->id, $unpaid->id])['series']['plays'])->toBe([1200.0, 1200.0, 1200.0])
        // A track the statements paid nothing for in the months they cover has nothing to come either.
        ->and($of([$unpaid->id]))->toMatchArray(['plays' => 600, 'per_play' => 0.0, 'pending_plays' => 200.0, 'pending_total' => 0.0])
        ->and(collect(IncomeReport::of(Transaction::query()->where('label_id', $label->id), PlayCount::query()->where('label_id', $label->id))['platforms'])->keyBy('key')['spotify'])
        ->toMatchArray(['plays' => 8600, 'per_play' => 4 / 2400, 'pending_plays' => 1200.0]);

    // The statement for March arrives: what was waiting for it is on a statement now, at once.
    Transaction::factory()->create([...$stream, 'quantity' => 900, 'total' => '2', 'timestamp' => '2026-03-31']);

    expect($of([$paid->id, $unpaid->id]))->toMatchArray(['per_play' => 6 / 3600, 'pending_plays' => 0.0, 'pending_total' => 0.0]);
});

test('the catalogue lists what was counted, paid and spent side by side, by release, track, artist, month or year', function () {
    $label = Label::factory()->create();
    $artist = Artist::factory()->create(['label_id' => $label->id, 'name' => 'Example Artist']);
    $remixer = Artist::factory()->create(['label_id' => $label->id, 'name' => 'Example Remixer']);
    $album = Release::factory()->create(['label_id' => $label->id, 'artist_id' => $artist->id, 'name' => 'Example Album']);
    $single = Release::factory()->create(['label_id' => $label->id, 'artist_id' => $artist->id, 'name' => 'Example Single']);
    $track = Track::factory()->create(['label_id' => $label->id, 'release_id' => $album->id, 'artist_id' => $artist->id, 'name' => 'Example Track']);
    $remix = Track::factory()->create(['label_id' => $label->id, 'release_id' => $album->id, 'artist_id' => $artist->id, 'name' => 'Example Track (Example Remix)']);
    $track->putOn($single->id);
    $remix->artists()->attach($remixer->id, ['role' => 'remixer', 'position' => 1]);
    $shared = ['label_id' => $label->id, 'release_id' => $album->id];
    Transaction::factory()->create([...$shared, 'track_id' => $track->id, 'format' => 'Subscription Audio Stream', 'quantity' => 1000, 'total' => '3', 'timestamp' => '2025-12-31']);
    Transaction::factory()->create([...$shared, 'track_id' => $remix->id, 'format' => 'Download Track', 'quantity' => 2, 'total' => '2', 'timestamp' => '2026-01-31']);
    Transaction::factory()->create([...$shared, 'format' => 'LP', 'quantity' => 1, 'total' => '20', 'timestamp' => '2026-01-31']);
    Transaction::factory()->create([...$shared, 'type' => 'expense', 'total' => '-5', 'timestamp' => '2026-01-31']);
    Transaction::factory()->create([...$shared, 'type' => 'transfer', 'total' => '-100']);
    PlayCount::factory()->create(['label_id' => $label->id, 'track_id' => $track->id, 'plays' => 1500, 'period_start' => '2025-12-01', 'period_end' => '2025-12-31']);
    PlayCount::factory()->create(['label_id' => $label->id, 'track_id' => null, 'plays' => 7]);
    $by = fn (string $by) => collect(IncomeReport::catalogue(Transaction::query()->where('label_id', $label->id), PlayCount::query()->where('label_id', $label->id), $by))->keyBy('label');

    expect($by('release')['Example Album'])->toBe([
        'id' => $album->id, 'label' => 'Example Album', 'hint' => 'Example Artist', 'plays' => 1500.0, 'streams' => 1000.0, 'stream_total' => 3.0,
        'downloads' => 2.0, 'download_total' => 2.0, 'other_total' => 20.0, 'income' => 25.0, 'expense' => -5.0, 'net' => 20.0,
        'payee_share' => null, 'still_owed' => null, 'label_result' => null,
    ])
        // The plays of a track count for every release it is on; what no track of the catalog was matched to stays apart.
        ->and($by('release')['Example Single'])->toMatchArray(['plays' => 1500.0, 'income' => 0.0])
        ->and($by('release')['No release'])->toMatchArray(['id' => null, 'plays' => 7.0])
        ->and($by('track')['Example Track'])->toMatchArray(['id' => $track->id, 'hint' => 'Example Artist', 'plays' => 1500.0, 'streams' => 1000.0, 'income' => 3.0])
        ->and($by('track')['Not on a track'])->toMatchArray(['id' => null, 'plays' => 7.0, 'other_total' => 20.0, 'expense' => -5.0, 'net' => 15.0])
        // Everyone on a track or its release has it in their row.
        ->and($by('artist')['Example Artist'])->toMatchArray(['id' => $artist->id, 'plays' => 1500.0, 'income' => 25.0, 'net' => 20.0])
        ->and($by('artist')['Example Remixer'])->toMatchArray(['plays' => 0.0, 'downloads' => 2.0, 'income' => 2.0])
        ->and($by('month')->keys()->all())->toBe(['2026-01', '2025-12'])
        ->and($by('month')['2025-12'])->toMatchArray(['id' => '2025-12', 'plays' => 1500.0, 'streams' => 1000.0, 'income' => 3.0])
        ->and($by('year')['2026'])->toMatchArray(['plays' => 7.0, 'income' => 22.0, 'expense' => -5.0, 'net' => 17.0]);
});

test('the main figures of a selection leave out what is no income and no expense', function () {
    $label = Label::factory()->create();
    $shared = ['label_id' => $label->id];
    Transaction::factory()->create([...$shared, 'format' => 'Subscription Audio Stream', 'quantity' => 1000, 'total' => '3']);
    Transaction::factory()->create([...$shared, 'format' => 'Download Album', 'quantity' => 2, 'total' => '16']);
    Transaction::factory()->create([...$shared, 'format' => 'LP', 'quantity' => 1, 'total' => '20']);
    Transaction::factory()->create([...$shared, 'type' => 'expense', 'total' => '-5']);
    Transaction::factory()->create([...$shared, 'type' => 'transfer', 'total' => '-100']);
    PlayCount::factory()->create([...$shared, 'plays' => 1200]);

    expect(IncomeReport::figures(Transaction::query()->where('label_id', $label->id), PlayCount::query()->where('label_id', $label->id)))->toBe([
        'income' => 39.0, 'expense' => -5.0, 'net' => 34.0, 'transactions' => 5, 'streams' => 1000.0, 'stream_total' => 3.0, 'downloads' => 2.0, 'download_total' => 16.0, 'plays' => 1200,
        'payee_share' => null, 'still_owed' => null, 'label_result' => null,
    ])->and(IncomeReport::figures(Transaction::query()->where('label_id', $label->id))['plays'])->toBeNull();
});

test('what the payees get stands beside the net, and what the label keeps is what the profitability report says', function () {
    ['label' => $label, 'release' => $release, 'track' => $track] = royaltyScenario();
    $later = ['label_id' => $label->id, 'timestamp' => '2026-02-10'];
    // An expense set against the contract lowers the payees' share by their half, a cost of the label only what the label keeps.
    Transaction::factory()->create([...$later, 'release_id' => $release->id, 'track_id' => $track->id, 'type' => 'expense', 'total' => '-20']);
    Transaction::factory()->labelCost()->create([...$later, 'release_id' => $release->id, 'total' => '-8']);
    Transaction::factory()->create([...$later, 'total' => '30']);
    $transactions = fn () => Transaction::query()->where('label_id', $label->id);
    $shares = app(ProfitabilityReport::class)->shares($label, $transactions());
    $by = fn (string $by) => collect(IncomeReport::catalogue($transactions(), null, $by, 'timestamp', $shares))->keyBy('id');
    $profitability = app(ProfitabilityReport::class)->forLabel($label)['totals'];

    expect(IncomeReport::figures($transactions(), null, $shares))->toMatchArray(['net' => 102.0, 'payee_share' => 40.0, 'still_owed' => 40.0, 'label_result' => 62.0])
        ->and((float) $profitability['payee_share'])->toBe(40.0)
        ->and((float) $profitability['label_result'])->toBe(62.0)
        ->and($by('release')[$release->id])->toMatchArray(['net' => 72.0, 'payee_share' => 40.0, 'label_result' => 32.0])
        // What is under no contract is the label's in full.
        ->and($by('release')[''])->toMatchArray(['net' => 30.0, 'payee_share' => 0.0, 'label_result' => 30.0])
        ->and($by('track')[$track->id])->toMatchArray(['net' => 80.0, 'payee_share' => 40.0, 'label_result' => 40.0])
        ->and($by('track')[''])->toMatchArray(['net' => 22.0, 'payee_share' => 0.0, 'label_result' => 22.0])
        ->and($by('artist')[$release->artist_id])->toMatchArray(['net' => 72.0, 'payee_share' => 40.0, 'label_result' => 32.0])
        ->and($by('month')['2026-01'])->toMatchArray(['net' => 100.0, 'payee_share' => 50.0, 'label_result' => 50.0])
        ->and($by('month')['2026-02'])->toMatchArray(['net' => 2.0, 'payee_share' => -10.0, 'label_result' => 12.0])
        ->and($by('year')['2026'])->toMatchArray(['net' => 102.0, 'payee_share' => 40.0, 'label_result' => 62.0]);

    // The shares are those of the selection, not of the label.
    $february = app(ProfitabilityReport::class)->shares($label, $transactions()->where('timestamp', '>=', '2026-02-01'));

    expect(IncomeReport::figures($transactions()->where('timestamp', '>=', '2026-02-01'), null, $february))->toMatchArray(['net' => 2.0, 'payee_share' => -10.0, 'label_result' => 12.0]);
});

test('what is still owed is the share less advances, expenses and payouts, the earliest earnings first, as the statements have it', function () {
    ['label' => $label, 'payee' => $payee, 'release' => $release, 'track' => $track, 'period' => $period] = royaltyScenario();
    $line = ['label_id' => $label->id, 'release_id' => $release->id, 'track_id' => $track->id];
    // By the paid date the payee earned 50 in February; this makes it 30 more in March.
    Transaction::factory()->create([...$line, 'total' => '60', 'timestamp' => '2026-02-28', 'paid_timestamp' => '2026-03-15']);
    $shares = fn (Closure $narrowed) => app(ProfitabilityReport::class)->shares($label, $narrowed(Transaction::query()->where('label_id', $label->id)), 'paid_timestamp');
    $all = fn (Builder $transactions): Builder => $transactions;
    $owed = fn (string $by) => collect(IncomeReport::catalogue(Transaction::query()->where('label_id', $label->id), null, $by, 'paid_timestamp', $shares($all)))->pluck('still_owed', 'id')->all();

    expect($owed('month'))->toBe(['2026-03' => 30.0, '2026-02' => 50.0]);

    // An advance of 30 and the payee's half of an expense of 20 are set against February.
    Transaction::factory()->create(['label_id' => $label->id, 'release_id' => $release->id, 'payee_id' => $payee->id, 'type' => 'transfer', 'total' => '-30', 'paid_timestamp' => '2026-03-20']);
    Transaction::factory()->create([...$line, 'type' => 'expense', 'total' => '-20', 'paid_timestamp' => '2026-03-20']);

    expect($owed('month'))->toBe(['2026-03' => 30.0, '2026-02' => 10.0]);

    // A payout of 25 takes the rest of February and half of March.
    app(PayoutService::class)->record($period, $payee, '25', '2026-04-10');
    $march = fn (Builder $transactions): Builder => $transactions->where('paid_timestamp', '>=', '2026-03-01');
    $february = fn (Builder $transactions): Builder => $transactions->where('paid_timestamp', '<', '2026-03-01');

    expect($owed('month'))->toBe(['2026-03' => 15.0, '2026-02' => 0.0])
        ->and($owed('release'))->toBe([$release->id => 15.0])
        ->and($owed('track'))->toBe([$track->id => 15.0])
        ->and((float) app(RoyaltyCalculator::class)->forPeriod($period)['totals']['outstanding'])->toBe(15.0)
        // Of a part of the label's income, what is owed is what is owed of that part.
        ->and(IncomeReport::figures($march(Transaction::query()->where('label_id', $label->id)), null, $shares($march)))->toMatchArray(['payee_share' => 20.0, 'still_owed' => 15.0])
        ->and(IncomeReport::figures($february(Transaction::query()->where('label_id', $label->id)), null, $shares($february)))->toMatchArray(['payee_share' => 50.0, 'still_owed' => 0.0]);
});

test('a payee whose advance is not recouped is owed nothing and takes nothing from what another is owed', function () {
    ['label' => $label, 'payee' => $payee, 'contract' => $contract, 'release' => $release] = royaltyScenario();
    $other = Payee::factory()->create(['label_id' => $label->id]);
    ContractSplit::factory()->create(['contract_id' => $contract->id, 'payee_id' => $other->id, 'split_amount' => '0.25']);
    Transaction::factory()->create(['label_id' => $label->id, 'release_id' => $release->id, 'payee_id' => $payee->id, 'type' => 'transfer', 'total' => '-500']);
    $transactions = fn () => Transaction::query()->where('label_id', $label->id);
    $shares = app(ProfitabilityReport::class)->shares($label, $transactions());

    expect(IncomeReport::figures($transactions(), null, $shares))->toMatchArray(['payee_share' => 75.0, 'still_owed' => 25.0, 'label_result' => 25.0])
        ->and(IncomeReport::catalogue($transactions(), null, 'release', 'timestamp', $shares)[0])->toMatchArray(['id' => $release->id, 'payee_share' => 75.0, 'still_owed' => 25.0]);
});

test('what the label has not been paid yet is earned but not owed, and recoups no advance, as it is in no period', function () {
    ['label' => $label, 'payee' => $payee, 'release' => $release, 'track' => $track, 'period' => $period] = royaltyScenario();
    // A statement whose invoice is open: its line has no paid date.
    Transaction::factory()->create(['label_id' => $label->id, 'release_id' => $release->id, 'track_id' => $track->id, 'total' => '40', 'timestamp' => '2026-02-10', 'paid_timestamp' => null]);
    $transactions = fn () => Transaction::query()->where('label_id', $label->id);
    $figures = fn (): array => IncomeReport::figures($transactions(), null, app(ProfitabilityReport::class)->shares($label, $transactions()));

    expect($figures())->toMatchArray(['payee_share' => 70.0, 'still_owed' => 50.0]);

    // With the unpaid 20 the advance of 60 would be recouped; the statement counts the paid 50 only.
    Transaction::factory()->create(['label_id' => $label->id, 'release_id' => $release->id, 'payee_id' => $payee->id, 'type' => 'transfer', 'total' => '-60']);

    expect($figures())->toMatchArray(['payee_share' => 70.0, 'still_owed' => 0.0])
        ->and((float) app(RoyaltyCalculator::class)->forPeriod($period)['totals']['outstanding'])->toBe(0.0);
});

test('within a month what reached the label first is covered first, day by day', function () {
    ['label' => $label, 'payee' => $payee, 'release' => $release, 'track' => $track] = royaltyScenario();
    $later = Track::factory()->create(['label_id' => $label->id, 'release_id' => $release->id, 'contract_id' => $track->contract_id, 'name' => 'Example Later Track']);
    // Paid ten days after the 100 of the scenario, in the same month: a share of 30 after one of 50.
    Transaction::factory()->create(['label_id' => $label->id, 'release_id' => $release->id, 'track_id' => $later->id, 'total' => '60', 'timestamp' => '2026-01-31', 'paid_timestamp' => '2026-02-25']);
    Transaction::factory()->create(['label_id' => $label->id, 'release_id' => $release->id, 'payee_id' => $payee->id, 'type' => 'transfer', 'total' => '-60', 'paid_timestamp' => '2026-03-01']);
    $transactions = fn () => Transaction::query()->where('label_id', $label->id);
    $shares = app(ProfitabilityReport::class)->shares($label, $transactions(), 'paid_timestamp');
    $owed = fn (string $by) => collect(IncomeReport::catalogue($transactions(), null, $by, 'paid_timestamp', $shares))->pluck('still_owed', 'id')->all();

    // The advance of 60 takes the 50 of the 15th and 10 of the 30 of the 25th; by the month each would have lost three quarters.
    expect($owed('track'))->toBe([$track->id => 0.0, $later->id => 20.0])
        ->and($owed('month'))->toBe(['2026-02' => 20.0]);
});

test('what a payee is owed beyond their earnings is on the release and the month of its transfer, and is paid first when it came first', function () {
    ['label' => $label, 'payee' => $payee, 'release' => $release, 'period' => $period] = royaltyScenario();
    // An opening balance from another system, on no release, and money the payee paid back on the release.
    Transaction::factory()->create(['label_id' => $label->id, 'payee_id' => $payee->id, 'type' => 'transfer', 'category' => 'Previous Balance', 'total' => '40', 'timestamp' => '2026-01-10', 'paid_timestamp' => '2026-01-10']);
    Transaction::factory()->create(['label_id' => $label->id, 'release_id' => $release->id, 'payee_id' => $payee->id, 'type' => 'transfer', 'total' => '5', 'timestamp' => '2026-03-05', 'paid_timestamp' => '2026-03-05']);
    $transactions = fn () => Transaction::query()->where('label_id', $label->id);
    $shares = fn (?Closure $narrowed = null) => app(ProfitabilityReport::class)->shares($label, ($narrowed ?? fn (Builder $all): Builder => $all)($transactions()));
    $owed = fn (string $by) => collect(IncomeReport::catalogue($transactions(), null, $by, 'timestamp', $shares()))->pluck('still_owed', 'id')->all();
    $outstanding = fn (): float => (float) app(RoyaltyCalculator::class)->forPeriod($period)['totals']['outstanding'];

    // The release earned the payee 50; beside it stand the 5 paid back on it and, on no release, the 40 brought along.
    expect($owed('release'))->toBe([$release->id => 55.0, '' => 40.0])
        ->and($owed('month'))->toBe(['2026-03' => 5.0, '2026-01' => 90.0])
        ->and(IncomeReport::figures($transactions(), null, $shares()))->toMatchArray(['payee_share' => 50.0, 'still_owed' => 95.0, 'label_result' => 50.0])
        ->and($outstanding())->toBe(95.0)
        // Nothing but a share has the report of a selection the transfers are not in.
        ->and(IncomeReport::shared($shares(fn (Builder $all): Builder => $all->where('type', 'income'))))->toBe(['payee_share' => 50.0, 'still_owed' => 50.0]);

    // A payout of 60 takes the opening balance, which came first, and 20 of the earnings.
    app(PayoutService::class)->record($period, $payee, '60', '2026-04-10');

    expect($owed('release'))->toBe([$release->id => 35.0, '' => 0.0])
        ->and($outstanding())->toBe(35.0);
});

test('the paid lines the ledgers are read from are kept until a line, or what a line takes its contract from, changes', function () {
    // As on a real store: what is kept is written out and read back, and no object comes back from it.
    config(['cache.stores.array.serialize' => true]);
    ['label' => $label, 'payee' => $payee, 'contract' => $contract, 'release' => $release, 'track' => $track] = royaltyScenario();
    Transaction::factory()->create(['label_id' => $label->id, 'release_id' => $release->id, 'payee_id' => $payee->id, 'type' => 'transfer', 'total' => '-30']);
    $scans = 0;
    // The ledgers are read from the lines of the whole label; a selection is read as a table of its own.
    DB::listen(function ($query) use (&$scans): void {
        $scans += preg_match('/as paid_on from .transactions. as .t./', $query->sql);
    });
    $owed = fn (): float => IncomeReport::shared(app(ProfitabilityReport::class)->shares($label, Transaction::query()->where('label_id', $label->id)))['still_owed'];

    expect([$owed(), $owed(), $scans])->toBe([20.0, 20.0, 1]);

    // A new line, a changed one, and a track under another contract are each read at once.
    $line = Transaction::factory()->create(['label_id' => $label->id, 'release_id' => $release->id, 'track_id' => $track->id, 'total' => '20']);

    expect([$owed(), $scans])->toBe([30.0, 2]);

    $this->travel(5)->seconds();
    $line->update(['total' => '40', 'converted_total' => '40']);

    expect([$owed(), $scans])->toBe([40.0, 3]);

    $this->travel(5)->seconds();
    $quarter = Contract::factory()->create(['label_id' => $label->id]);
    ContractSplit::factory()->create(['contract_id' => $quarter->id, 'payee_id' => $payee->id, 'split_amount' => '0.25']);
    $track->update(['contract_id' => $quarter->id]);

    expect([$owed(), $scans])->toBe([5.0, 4])
        // What is read fresh every time needs no new reading of the lines: a split.
        ->and($contract->id)->not->toBe($quarter->id);

    ContractSplit::query()->where('contract_id', $quarter->id)->update(['split_amount' => '0.5']);

    expect([$owed(), $scans])->toBe([40.0, 4]);
});

test('entries of one recording are one row under the first the label has of it, whatever the selection holds, and the shares alone name the same row', function () {
    ['label' => $label, 'release' => $release, 'track' => $track] = royaltyScenario();
    $again = Track::factory()->create(['label_id' => $label->id, 'release_id' => $release->id, 'contract_id' => $track->contract_id, 'name' => 'Example Track (again)', 'isrc' => $track->isrc]);
    Transaction::factory()->create(['label_id' => $label->id, 'release_id' => $release->id, 'track_id' => $again->id, 'total' => '20', 'timestamp' => '2026-03-10']);
    $march = fn () => Transaction::query()->where('label_id', $label->id)->where('timestamp', '>=', '2026-03-01');
    $shares = app(ProfitabilityReport::class)->shares($label, $march());

    // Only the later entry has lines in March: the row is still the first entry's.
    expect(array_column(IncomeReport::catalogue($march(), null, 'track', 'timestamp'), 'income', 'id'))->toBe([$track->id => 20.0])
        ->and(IncomeReport::catalogue(null, null, 'track', 'timestamp', $shares))->toHaveCount(1)
        ->and(IncomeReport::catalogue(null, null, 'track', 'timestamp', $shares)[0])->toMatchArray(['id' => $track->id, 'label' => 'Example Track', 'payee_share' => 10.0, 'still_owed' => 10.0, 'income' => 0.0]);
});

test('what earned most comes with its last twelve months and whether it still moves', function () {
    $label = Label::factory()->create();
    $moving = Release::factory()->create(['label_id' => $label->id, 'name' => 'Example Release']);
    $quiet = Release::factory()->create(['label_id' => $label->id, 'name' => 'Example Back Catalogue']);
    $stream = ['label_id' => $label->id, 'release_id' => $moving->id, 'format' => 'Subscription Audio Stream'];
    Transaction::factory()->create([...$stream, 'quantity' => 1000, 'total' => '4', 'timestamp' => '2026-06-30']);
    Transaction::factory()->create([...$stream, 'quantity' => 500, 'total' => '2', 'timestamp' => '2026-02-28']);
    Transaction::factory()->create(['label_id' => $label->id, 'release_id' => $quiet->id, 'format' => 'LP', 'quantity' => 3, 'total' => '30', 'timestamp' => '2025-08-15']);
    Transaction::factory()->create(['label_id' => $label->id, 'total' => '99', 'timestamp' => '2026-06-01']);

    $movers = IncomeReport::movers(Transaction::query()->where('label_id', $label->id), 'release_id');

    expect($movers['months'])->toHaveCount(12)->and($movers['months'][0])->toBe('2025-07')->and($movers['months'][11])->toBe('2026-06')
        ->and(array_column($movers['rows'], 'label'))->toBe(['Example Back Catalogue', 'Example Release'])
        // Records and downloads are what a release sold; its streams are not.
        ->and($movers['rows'][0])->toMatchArray(['id' => $quiet->id, 'total' => 30.0, 'recent' => 0.0, 'before' => 0.0, 'streams' => 0.0, 'sold' => 3.0])
        ->and($movers['rows'][0]['series'][1])->toBe(30.0)
        ->and($movers['rows'][1])->toMatchArray(['total' => 6.0, 'recent' => 4.0, 'before' => 2.0, 'streams' => 1500.0, 'stream_total' => 6.0, 'sold' => 0.0]);
});

test('every page with income carries the same report', function (Closure $page) {
    $label = Label::factory()->create();
    $artist = Artist::factory()->create(['label_id' => $label->id]);
    $release = Release::factory()->create(['label_id' => $label->id, 'artist_id' => $artist->id]);
    $track = Track::factory()->create(['label_id' => $label->id, 'release_id' => $release->id, 'artist_id' => $artist->id]);
    $import = DataImport::factory()->create(['label_id' => $label->id]);
    $period = Period::factory()->create(['label_id' => $label->id, 'starts_on' => now()->startOfMonth(), 'ends_on' => now()->endOfMonth()]);
    Transaction::factory()->create([
        'label_id' => $label->id, 'release_id' => $release->id, 'track_id' => $track->id, 'data_import_id' => $import->id,
        'retailer' => 'Spotify', 'format' => 'Subscription Audio Stream', 'quantity' => 200, 'total' => '1',
        'timestamp' => now()->toDateString(), 'paid_timestamp' => now()->toDateString(),
    ]);

    $this->actingAs(labelAdmin($label))->get($page(compact('artist', 'release', 'track', 'import', 'period')))
        ->assertOk()
        ->assertInertia(fn (Assert $inertia) => $inertia
            ->has('report.months', 1)
            ->where('report.platforms.0.key', 'spotify')
            ->where('report.platforms.0.streams', 200)
            ->where('report.platforms.0.stream_total', 1)
            ->where('report.kinds.0.key', 'streams'));
})->with([
    'dashboard' => [fn (array $records) => route('dashboard')],
    'release' => [fn (array $records) => route('releases.show', $records['release'])],
    'track' => [fn (array $records) => route('tracks.show', $records['track'])],
    'artist' => [fn (array $records) => route('artists.show', $records['artist'])],
    'import' => [fn (array $records) => route('data-imports.show', $records['import'])],
    'period' => [fn (array $records) => route('periods.show', $records['period'])],
]);

test('the release page holds the counted plays of its tracks against its income, and no other release\'s', function () {
    $label = Label::factory()->create();
    $release = Release::factory()->create(['label_id' => $label->id]);
    $track = Track::factory()->create(['label_id' => $label->id, 'release_id' => $release->id]);
    $other = Track::factory()->create(['label_id' => $label->id, 'release_id' => Release::factory()->create(['label_id' => $label->id])->id]);
    PlayCount::factory()->create(['label_id' => $label->id, 'track_id' => $track->id, 'platform' => 'spotify', 'plays' => 350]);
    PlayCount::factory()->create(['label_id' => $label->id, 'track_id' => $other->id, 'platform' => 'spotify', 'plays' => 9000]);

    $this->actingAs(labelAdmin($label))->get(route('releases.show', $release))
        ->assertInertia(fn (Assert $page) => $page->where('report.platforms.0.key', 'spotify')->where('report.platforms.0.plays', 350));
});

test('the play counts page shows what was played most on the platform chosen, and on all of them when it counted nothing', function () {
    $label = Label::factory()->create();
    $streamed = Track::factory()->create(['label_id' => $label->id, 'name' => 'Example Track']);
    $watched = Track::factory()->create(['label_id' => $label->id, 'name' => 'Sample Song']);
    PlayCount::factory()->create(['label_id' => $label->id, 'track_id' => $streamed->id, 'platform' => 'spotify', 'plays' => 900]);
    PlayCount::factory()->create(['label_id' => $label->id, 'track_id' => $streamed->id, 'platform' => 'youtube', 'plays' => 10]);
    PlayCount::factory()->create(['label_id' => $label->id, 'track_id' => $watched->id, 'platform' => 'youtube', 'plays' => 400]);
    $admin = labelAdmin($label);

    $this->actingAs($admin)->get(route('play-counts.index', ['platform' => 'youtube']))->assertInertia(fn (Assert $page) => $page
        ->where('filters.platform', 'youtube')
        ->where('tracks.rows.0.label', 'Sample Song')->where('tracks.rows.0.total', 400)
        ->where('tracks.rows.1.label', 'Example Track')->where('tracks.rows.1.total', 10)
        ->has('report.platforms', 2));
    $this->actingAs($admin)->get(route('play-counts.index', ['platform' => 'tidal']))->assertInertia(fn (Assert $page) => $page
        ->where('filters.platform', null)
        ->where('tracks.rows.0.label', 'Example Track')->where('tracks.rows.0.total', 910));
});
