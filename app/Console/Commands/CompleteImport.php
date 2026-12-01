<?php

namespace App\Console\Commands;

use App\Models\DataImport;
use App\Models\Label;
use App\Models\Transaction;
use App\Services\Imports\ImporterRegistry;
use App\Services\Imports\ImportException;
use App\Services\Imports\ImportRow;
use App\Services\Imports\Readers\ReaderFactory;
use App\Support\CurrentLabel;
use App\Support\Formats;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

#[Signature('royalties:complete-import
    {import : Id of an import that holds the statement\'s lines without their details, such as one migrated from Infinite Catalog}
    {file : The statement file the lines came from}
    {--importer=auto : Source or importer key of the file. Detected from the file by default}')]
#[Description('Add what a statement file says about each line to the import made from it, keeping every booking as it is')]
class CompleteImport extends Command
{
    /**
     * The file's lines are paired with the import's in order. Only when
     * every pair has the same amount, month, country and ISRC is anything
     * written: what was deducted before, the usage type, the finer format,
     * the line as the file has it, and the fingerprint an import of the
     * file would give it, so uploading the file later finds it imported.
     * Amounts, dates, assignments and flags stay as they are.
     */
    public function handle(ImporterRegistry $importers, ReaderFactory $readers, CurrentLabel $currentLabel): int
    {
        $import = DataImport::query()->withoutGlobalScopes()->find($this->argument('import'));
        $path = (string) $this->argument('file');

        if ($import === null || ! is_file($path)) {
            $this->error('Pass the id of an import and the path of a statement file.');

            return self::FAILURE;
        }

        $label = Label::query()->findOrFail($import->label_id);
        $currentLabel->set($label);

        try {
            $importer = $importers->resolve((string) $this->option('importer'), $readers->open($path));
            $rows = collect($importer->rows($readers->open($path), $label))->filter(fn (mixed $row): bool => $row instanceof ImportRow)->values();
        } catch (ImportException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $lines = Transaction::query()->where('data_import_id', $import->id)->with('track:id,isrc')->orderBy('id')->get();

        if ($rows->count() !== $lines->count()) {
            $this->error("The file has {$rows->count()} lines, the import {$lines->count()}. Nothing was changed.");

            return self::FAILURE;
        }

        // A migration keeps the file's order; an import made here stores the lines naming their release first.
        foreach ([$rows, $rows->sortBy(fn (ImportRow $row): int => $row->upc || $row->catalogNumber || $row->releaseName ? 0 : 1)->values()] as $order) {
            $differing = $lines->keys()->reject(fn (int $index): bool => $this->same($lines[$index], $order[$index]));

            if ($differing->isEmpty()) {
                $rows = $order;

                break;
            }
        }

        if ($differing->isNotEmpty()) {
            $this->error("{$differing->count()} lines differ from the file, so it is not the file of this import. Nothing was changed.");
            $differing->take(10)->each(fn (int $index) => $this->line("Line {$lines[$index]->id}: {$lines[$index]->total} on {$lines[$index]->timestamp->toDateString()}, the file has {$rows[$index]->total} on {$rows[$index]->timestamp}."));

            return self::FAILURE;
        }

        DB::transaction(function () use ($lines, $rows, $importer): void {
            $seen = [];

            foreach ($lines as $index => $line) {
                /** @var ImportRow $row */
                $row = $rows[$index];
                // As ImportRunner fingerprints a line: identical lines are counted.
                $hash = sha1($importer->key().'|'.json_encode($row->raw));
                $seen[$hash] = ($seen[$hash] ?? 0) + 1;
                $format = Formats::canonical($row->format);

                DB::table('transactions')->where('id', $line->id)->update([
                    'gross_total' => $row->gross,
                    'distribution_fee' => $row->distributionFee,
                    'payment_fee' => $row->paymentFee,
                    'usage_type' => $row->usageType ? mb_substr($row->usageType, 0, 255) : null,
                    // Only a format of the same group: the line's item depends on it.
                    'format' => Formats::group($format) === Formats::group($line->format) ? $format : $line->format,
                    'raw_data' => json_encode($row->raw, JSON_UNESCAPED_UNICODE),
                    'fingerprint' => sha1($hash.'|'.$seen[$hash]),
                    'updated_at' => now(),
                ]);
            }
        });

        $this->info("{$lines->count()} lines of {$import->name} completed from ".basename($path).'.');

        return self::SUCCESS;
    }

    private function same(Transaction $line, ImportRow $row): bool
    {
        return abs((float) $line->total - (float) $row->total) < 1e-9
            // A statement names the month; Infinite Catalog dated some lines the 7th, imports date them the last day.
            && $line->timestamp->format('Y-m') === substr((string) $row->timestamp, 0, 7)
            && (string) $line->region === (string) $row->region
            && ($row->isrc === null || $line->track === null || $line->track->isrc === $row->isrc);
    }
}
