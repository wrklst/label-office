<?php

use App\Models\Transaction;
use App\Services\Imports\ImportRunner;

beforeEach(function () {
    $label = currentLabel();
    $this->import = app(ImportRunner::class)->run(pendingImport($label, 'zebralution', 'zebralution_2026q3_sample.csv', ['default_paid_timestamp' => '2026-10-15']), $label);
    $this->imported = Transaction::query()->orderBy('id')->get();

    // What a migration from Infinite Catalog leaves: the bookings, without what the statement says about them.
    Transaction::query()->update(['gross_total' => null, 'distribution_fee' => null, 'usage_type' => null, 'raw_data' => '{}', 'fingerprint' => sha1('migrated'), 'recoupable' => true]);
    Transaction::query()->where('format', 'like', '%Audio Stream')->update(['format' => 'Streaming/Other']);
    // Infinite Catalog dated some months on the 7th instead of the last day.
    Transaction::query()->orderBy('id')->first()->update(['published' => false, 'timestamp' => '2026-02-07']);
});

test('a migrated import gets what its statement file says about each line, and keeps its bookings', function () {
    $this->artisan('royalties:complete-import', ['import' => $this->import->id, 'file' => base_path('tests/Fixtures/zebralution_2026q3_sample.csv')])
        ->assertSuccessful();

    $completed = Transaction::query()->orderBy('id')->get();
    $fields = ['id', 'release_id', 'track_id', 'item_id', 'total', 'gross_total', 'distribution_fee', 'usage_type', 'format', 'raw_data', 'fingerprint'];

    expect($completed->map->only($fields)->all())->toBe($this->imported->map->only($fields)->all())
        ->and($completed->every->recoupable)->toBeTrue()
        ->and($completed->first()->published)->toBeFalse();
});

test('nothing is completed from a file whose lines differ from the import', function () {
    Transaction::query()->orderBy('id')->first()->update(['total' => '1.5']);

    $this->artisan('royalties:complete-import', ['import' => $this->import->id, 'file' => base_path('tests/Fixtures/zebralution_2026q3_sample.csv')])
        ->assertFailed();

    expect(Transaction::query()->whereNotNull('gross_total')->exists())->toBeFalse();
});
