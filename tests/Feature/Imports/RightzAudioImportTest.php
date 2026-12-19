<?php

use App\Enums\AirplayOrigin;
use App\Models\Airplay;
use App\Models\DataImport;
use App\Models\Label;
use App\Models\Track;
use App\Models\Transaction;
use App\Services\Imports\ImporterRegistry;
use App\Services\Imports\ImportRunner;
use App\Services\Imports\Readers\ReaderFactory;
use Illuminate\Support\Facades\Storage;

const RIGHTZ_HEADER = 'Statement Name,Recording Display Artist,Recording Display Title,Recording Display Title Version,ISRC,Country Code,CMO,Total Client [€],Source Attributes,Allocation Period,Usage Period';

/**
 * One line of a Rightz Audio statement; GVL lines name the broadcaster.
 */
function rightzLine(string $total, ?string $station, string $usage = '[2025-01-01,2026-01-01)', string $allocation = '[2025-01-01,2026-01-01)'): string
{
    $attributes = $station === null ? '{}' : '"{""media_type"": ""Radioprogramm"", ""broadcaster"": ""'.$station.'""}"';

    return "Example Statement,Example Artist,Example Track,,ZZTST2600001,DE,Example Society,{$total},{$attributes},\"{$allocation}\",\"{$usage}\"";
}

/**
 * Import the given lines as a Rightz Audio statement.
 */
function importRightz(Label $label, string ...$lines): DataImport
{
    Storage::disk('local')->put('imports/rightz.csv', RIGHTZ_HEADER."\n".implode("\n", $lines)."\n");

    return app(ImportRunner::class)->run(DataImport::factory()->create([
        'label_id' => $label->id, 'importer' => 'rightz-audio', 'status' => 'pending', 'file_path' => 'imports/rightz.csv',
        'default_paid_timestamp' => '2026-11-30',
    ]), $label);
}

test('a rightz audio statement is recognised from its columns', function () {
    Storage::disk('local')->put('imports/rightz.csv', RIGHTZ_HEADER."\n".rightzLine('1.50', 'Example Radio')."\n");

    $importer = app(ImporterRegistry::class)->resolve('auto', app(ReaderFactory::class)->open(Storage::disk('local')->path('imports/rightz.csv')));

    expect($importer->key())->toBe('rightz-audio');
});

test('a statement line becomes rights income dated at the end of its allocation period', function () {
    // Without waiting for the invoice to be paid, so the statement keeps the paid date it was imported with.
    $label = currentLabel(['currency' => 'EUR', 'hold_until_invoice_paid' => false]);
    $track = Track::factory()->create(['label_id' => $label->id, 'isrc' => 'ZZTST2600001']);

    $import = importRightz($label, rightzLine('1.50', 'Example Radio', allocation: '[2026-01-01,2026-07-01)'));

    $transaction = Transaction::query()->sole();

    expect($import->errors_count)->toBe(0)
        ->and($transaction->track_id)->toBe($track->id)
        ->and($transaction->total)->toBe('1.500000000000000')
        ->and($transaction->timestamp->toDateString())->toBe('2026-06-30')
        ->and($transaction->paid_timestamp->toDateString())->toBe('2026-11-30')
        ->and($transaction->only(['category', 'format', 'provider', 'retailer', 'usage_type', 'region', 'currency']))->toBe([
            'category' => 'Rights', 'format' => 'Neighboring Rights', 'provider' => 'Example Society',
            'retailer' => 'Example Radio', 'usage_type' => 'Radioprogramm', 'region' => 'DE', 'currency' => 'EUR',
        ]);
});

test('a broadcaster named in a statement is kept as an airplay of the track', function () {
    $label = currentLabel(['currency' => 'EUR']);
    $track = Track::factory()->create(['label_id' => $label->id, 'isrc' => 'ZZTST2600001']);

    $import = importRightz($label, rightzLine('1.50', 'Example Radio'));

    $airplay = Airplay::query()->sole();

    expect($airplay->only(['label_id', 'track_id', 'data_import_id', 'track_name', 'artist_name', 'isrc', 'station', 'media_type', 'region', 'society', 'amount']))->toBe([
        'label_id' => $label->id, 'track_id' => $track->id, 'data_import_id' => $import->id, 'track_name' => 'Example Track',
        'artist_name' => 'Example Artist', 'isrc' => 'ZZTST2600001', 'station' => 'Example Radio', 'media_type' => 'Radioprogramm',
        'region' => 'DE', 'society' => 'Example Society', 'amount' => '1.500000000000000',
    ])
        ->and($airplay->origin)->toBe(AirplayOrigin::Statement)
        ->and($airplay->period_start->toDateString())->toBe('2025-01-01')
        ->and($airplay->period_end->toDateString())->toBe('2025-12-31');
});

test('lines that name no broadcaster become one unidentified airplay per track and society', function () {
    $label = currentLabel(['currency' => 'EUR']);

    importRightz(
        $label,
        rightzLine('0.25', null, usage: '[2025-01-01,2025-07-01)'),
        rightzLine('0.50', null, usage: '[2025-07-01,2026-01-01)'),
        rightzLine('1.50', 'Example Radio'),
    );

    $airplay = Airplay::query()->whereNull('station')->sole();

    expect(Airplay::query()->count())->toBe(2)
        ->and($airplay->only(['track_name', 'society', 'region', 'amount']))->toBe([
            'track_name' => 'Example Track', 'society' => 'Example Society', 'region' => 'DE', 'amount' => '0.750000000000000',
        ])
        ->and($airplay->period_start->toDateString())->toBe('2025-01-01')
        ->and($airplay->period_end->toDateString())->toBe('2025-12-31');
});

test('the use a society names is kept on the line, under the word it has for it, and not on the one airplay its lines make', function (string $attributes, string $use) {
    $label = currentLabel(['currency' => 'EUR']);
    $line = fn (string $total, string $named): string => "Example Statement,Example Artist,Example Track,,ZZTST2600001,FI,Example Society,{$total},\"".str_replace('"', '""', $named).'","[2026-04-01,2026-07-01)","[2023-01-01,2027-01-01)"';

    importRightz($label, $line('2.00', $attributes), $line('0.50', '{}'));

    expect(Transaction::query()->orderByDesc('total')->pluck('usage_type')->all())->toBe([$use, null])
        ->and(Airplay::query()->sole()->media_type)->toBeNull();
})->with([
    'Gramex' => ['{"accounting_text": "YLEISRADIO"}', 'YLEISRADIO'],
    'PPL' => ['{"revenue_type": "New Media", "revenue_source_level_1": "Broadcast", "revenue_source_level_4": "Example Webcast"}', 'Example Webcast'],
]);

test('lines imported before are given the use their statement names', function () {
    $label = currentLabel(['currency' => 'EUR']);
    $line = fn (?string $use, array $attributes, string $source = 'Rightz Audio'): Transaction => Transaction::factory()->create([
        'label_id' => $label->id, 'source' => $source, 'usage_type' => $use, 'raw_data' => ['Source Attributes' => json_encode($attributes)],
    ]);
    $gramex = $line(null, ['accounting_text' => 'WEBCASTING']);
    $ppl = $line(null, ['revenue_source_level_4' => 'Example Webcast']);
    $unnamed = $line(null, []);
    $named = $line('Radioprogramm', ['media_type' => 'Radioprogramm']);
    $other = $line(null, ['accounting_text' => 'WEBCASTING'], 'Another Source');

    (require collect(glob(database_path('migrations/*_name_the_use_of_rights_lines.php')))->sole())->up();

    expect(collect([$gramex, $ppl, $unnamed, $named, $other])->map(fn (Transaction $line): ?string => $line->refresh()->usage_type)->all())
        ->toBe(['WEBCASTING', 'Example Webcast', null, 'Radioprogramm', null]);
});

test('a later payment for the same play adds to its amount instead of listing it twice', function () {
    $label = currentLabel(['currency' => 'EUR']);

    importRightz($label, rightzLine('1.50', 'Example Radio'));
    importRightz($label, rightzLine('1.50', 'Example Radio'));
    importRightz($label, rightzLine('0.50', 'Example Radio'), rightzLine('2.00', 'Sample FM'));

    expect(Airplay::query()->orderBy('station')->get()->map->only(['station', 'amount'])->all())->toBe([
        ['station' => 'Example Radio', 'amount' => '2.000000000000000'],
        ['station' => 'Sample FM', 'amount' => '2.000000000000000'],
    ]);
});

test('deleting an import removes its airplays but keeps the ones with links or notes', function () {
    $label = currentLabel(['currency' => 'EUR']);
    $import = importRightz($label, rightzLine('1.50', 'Example Radio'), rightzLine('2.00', 'Sample FM'), rightzLine('3.00', 'Test Radio'));
    Airplay::query()->where('station', 'Sample FM')->update(['notes' => 'Played in the morning show.']);
    Airplay::query()->where('station', 'Test Radio')->sole()->update(['links' => [['url' => 'https://example.com/playlist', 'title' => null, 'description' => null]]]);

    app(ImportRunner::class)->delete($import);

    expect(Airplay::query()->orderBy('station')->pluck('station')->all())->toBe(['Sample FM', 'Test Radio']);
});
