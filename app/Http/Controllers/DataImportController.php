<?php

namespace App\Http\Controllers;

use App\Enums\ImportStatus;
use App\Enums\RoyaltyTool;
use App\Http\Requests\DataImportRequest;
use App\Models\DataImport;
use App\Models\Invoice;
use App\Models\Item;
use App\Models\Label;
use App\Models\Transaction;
use App\Services\Imports\DuplicateFinder;
use App\Services\Imports\ImporterRegistry;
use App\Services\Imports\Importers\TemplateImporter;
use App\Services\Imports\ImportException;
use App\Services\Imports\ImportRunner;
use App\Services\Imports\PlayCountImport;
use App\Services\Imports\Readers\ReaderFactory;
use App\Services\Reports\IncomeReport;
use App\Services\Royalties\MoneyFlow;
use App\Support\CurrentLabel;
use App\Support\Decimal;
use App\Support\Filters;
use App\Support\IncomingFile;
use App\Support\PageSize;
use App\Support\Services;
use App\Support\Sorting;
use App\Support\WorkingCopy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DataImportController extends Controller
{
    /** The Status filter's choice for imported statements with lines still to clean up. */
    private const string NEEDS_CLEANUP = 'needs_cleanup';

    public function index(Request $request, ImporterRegistry $importers): Response
    {
        $sorting = Sorting::for($request, [
            'name' => 'name',
            'importer' => 'importer',
            'status' => 'status',
            'default_paid_timestamp' => Sorting::nullsLast('default_paid_timestamp'),
            'rows_count' => 'rows_count',
            'transactions_count' => 'transactions_count',
            'duplicates_count' => 'duplicates_count',
            'total' => 'total',
            'created_at' => 'created_at',
        ], fn (Builder $query) => $query->latest('id'));

        $status = Filters::text($request, 'status');
        $names = collect($importers->describe())->pluck('name', 'key');
        $paidOnInvoice = DataImport::query()->paidOnInvoice()->pluck('id')->flip();

        return Inertia::render('data-imports/index', [
            'imports' => DataImport::query()
                ->withInvoicing()
                ->withCleanup()
                ->with('user:id,name')
                ->when(trim(Filters::text($request, 'search')), fn ($query, string $search) => $query->where(fn ($query) => $query
                    ->where('name', 'like', "%{$search}%")->orWhere('original_filename', 'like', "%{$search}%")->orWhere('tags', 'like', "%{$search}%")))
                ->when(Filters::text($request, 'source'), fn ($query, string $source) => $query->where('importer', $source))
                ->when(ImportStatus::tryFrom($status), fn ($query, ImportStatus $status) => $query->where('status', $status))
                ->when($status === self::NEEDS_CLEANUP, fn ($query) => $query->where('status', ImportStatus::Imported)->needingCleanup())
                ->tap($sorting)
                ->paginate(PageSize::MAIN)
                ->withQueryString()
                ->through(fn (DataImport $import): array => [
                    ...$import->only(['id', 'name', 'importer', 'original_filename', 'rows_count', 'transactions_count', 'duplicates_count', 'errors_count', 'total', 'tags']),
                    'needs_cleanup' => (bool) $import->getAttribute('has_cleanup'),
                    'importer_name' => $names[$import->importer] ?? RoyaltyTool::importerName($import->importer) ?? $import->importer,
                    'status' => $import->status->value,
                    'default_paid_timestamp' => $import->default_paid_timestamp?->toDateString(),
                    'created_at' => $import->created_at->toIso8601String(),
                    'user' => $import->user?->name,
                    'invoicing' => $paidOnInvoice->has($import->id) && (float) $import->total >= 0.005 ? $import->invoicing()['state'] : null,
                ]),
            'filters' => [
                'search' => Filters::text($request, 'search'),
                'source' => Filters::text($request, 'source'),
                'status' => $status === self::NEEDS_CLEANUP ? $status : ImportStatus::tryFrom($status)?->value,
                ...$sorting->toArray(),
            ],
            'sourceOptions' => DataImport::query()->distinct()->orderBy('importer')->pluck('importer')
                ->map(fn (string $importer): array => ['id' => $importer, 'name' => $names[$importer] ?? RoyaltyTool::importerName($importer) ?? $importer])
                ->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)->values(),
        ]);
    }

    public function create(ImporterRegistry $importers, CurrentLabel $currentLabel): Response
    {
        return Inertia::render('data-imports/create', [
            // The layouts of a service the label does not work with are not offered; a file in one is still recognised.
            'sources' => array_values(array_filter($importers->sources(), fn (array $source): bool => ! Services::has($source['key']) || $currentLabel->get()->usesService($source['key']))),
            'currency' => $currentLabel->get()->currency,
            // Sources whose statements the label holds until their invoice is paid: they need no paid date.
            'heldSources' => $currentLabel->get()->hold_until_invoice_paid ? Services::PAID_ON_INVOICE : [],
        ]);
    }

    public function store(DataImportRequest $request, ImportRunner $runner, ImporterRegistry $importers, ReaderFactory $readers, PlayCountImport $playCounts, CurrentLabel $currentLabel): RedirectResponse
    {
        $label = $currentLabel->get();
        $file = $request->statement($label->id);
        $hash = hash_file('sha256', $file->path());

        $detect = $request->validated('importer') === ImporterRegistry::AUTO;

        try {
            $importer = $importers->resolve($request->validated('importer'), $readers->open($file->path()));
        } catch (ImportException $exception) {
            if ($detect) {
                return $this->playCounts($label, $file, $exception, $playCounts);
            }

            throw ValidationException::withMessages(['file' => $exception->getMessage()]);
        }

        // The template takes any table with a "total" anywhere, even a play count export's totals line.
        if ($detect && $importer instanceof TemplateImporter && $playCounts->recognises($file->path())) {
            return $this->playCounts($label, $file, null, $playCounts);
        }

        // A statement the label holds until its invoice is paid has no paid date to enter: it is in no period yet.
        $held = $label->hold_until_invoice_paid && in_array($importer->source(), Services::PAID_ON_INVOICE, true);

        if ($importer->requiresPaidDate() && ! $held && $request->validated('default_paid_timestamp') === null) {
            throw ValidationException::withMessages([
                'default_paid_timestamp' => "{$importer->sourceName()} statements have no payment date. Enter the day the money arrived so it lands in the right period.",
            ]);
        }

        $import = DataImport::query()->create([
            'user_id' => $request->user()->id,
            'importer' => $importer->key(),
            'name' => $request->validated('name') ?? pathinfo($file->name, PATHINFO_FILENAME),
            'status' => ImportStatus::Pending,
            'original_filename' => $file->name,
            'file_path' => $file->storeAs("imports/{$label->id}", Str::random(40).'.'.$file->extension(), WorkingCopy::disk()),
            'file_hash' => $hash,
            'default_timestamp' => $request->validated('default_timestamp'),
            'replace_timestamp' => $request->boolean('replace_timestamp'),
            'default_paid_timestamp' => $request->validated('default_paid_timestamp'),
            'replace_paid_timestamp' => $request->boolean('replace_paid_timestamp'),
            'tags' => $this->tags($request->validated('tags')),
            'options' => [
                'conversion_rate' => $request->validated('conversion_rate'),
                'skip_duplicates' => $request->boolean('skip_duplicates', true),
            ],
        ]);

        $import = $runner->run($import, $label);

        Inertia::flash('toast', $this->outcome($import));

        return to_route('data-imports.show', $import);
    }

    /**
     * Import a file that was held for possible duplicates, with a decision for each of them.
     */
    public function resolve(Request $request, DataImport $dataImport, ImportRunner $runner, CurrentLabel $currentLabel): RedirectResponse
    {
        abort_unless($dataImport->status === ImportStatus::Review, 404);

        $keys = array_column($dataImport->metadata['duplicates'] ?? [], 'key');
        $decisions = $request->validate([
            'decisions' => ['required', 'array:'.implode(',', $keys)],
            'decisions.*' => ['required', Rule::in([DuplicateFinder::REPLACE, DuplicateFinder::SKIP, DuplicateFinder::BOTH])],
        ])['decisions'];

        if (array_diff($keys, array_keys($decisions)) !== []) {
            throw ValidationException::withMessages(['decisions' => __('Decide for every possible duplicate.')]);
        }

        $dataImport->update([
            'status' => ImportStatus::Pending,
            'options' => [...($dataImport->options ?? []), 'duplicates' => [...($dataImport->options['duplicates'] ?? []), ...$decisions]],
        ]);

        Inertia::flash('toast', $this->outcome($runner->run($dataImport, $currentLabel->get())));

        return to_route('data-imports.show', $dataImport);
    }

    /**
     * A file that is a portal's play counts rather than a statement goes
     * to Play counts, so one upload takes every kind of file. The layouts
     * of the sources are tried first, then play counts, then the template.
     *
     * ponytail: a sheet in the template layout that also has a "plays" or "streams" column and a track is taken as play counts; ask which it is if such a file turns up.
     */
    private function playCounts(Label $label, IncomingFile $file, ?ImportException $notStatement, PlayCountImport $playCounts): RedirectResponse
    {
        try {
            $result = $playCounts->import($label, $file->path(), $file->name);
        } catch (ImportException $exception) {
            throw ValidationException::withMessages(['file' => ($notStatement === null ? '' : $notStatement->getMessage().' '.__('Nor is it play counts:').' ').$exception->getMessage()]);
        } finally {
            $file->discard();
        }

        $missing = $result['counts'] - $result['matched'];

        Inertia::flash('toast', [
            'type' => $missing === 0 ? 'success' : 'warning',
            'message' => $missing === 0
                ? __(':count play counts imported.', ['count' => $result['counts']])
                : __(':count play counts imported, :missing of them for tracks the catalog does not have under that name.', ['count' => $result['counts'], 'missing' => $missing]),
        ]);

        return to_route('play-counts.index');
    }

    /**
     * @return array{type: string, message: string}
     */
    private function outcome(DataImport $import): array
    {
        return match ($import->status) {
            ImportStatus::Imported => ['type' => 'success', 'message' => __(':count transactions imported.', ['count' => $import->transactions_count])],
            ImportStatus::Review => ['type' => 'warning', 'message' => __('Possible duplicates found. Nothing was imported yet: decide below.')],
            default => ['type' => 'error', 'message' => __('The import failed. Nothing was saved.')],
        };
    }

    public function show(DataImport $dataImport, ImporterRegistry $importers): Response
    {
        $transactions = Transaction::query()->where('data_import_id', $dataImport->id);
        $billed = DataImport::query()->paidOnInvoice()->withInvoicing()->with('invoices')->find($dataImport->id);
        $cleanup = $dataImport->cleanup();

        return Inertia::render('data-imports/show', [
            'import' => [
                ...$dataImport->only(['id', 'name', 'importer', 'original_filename', 'rows_count', 'transactions_count', 'duplicates_count', 'errors_count', 'created_releases_count', 'created_tracks_count', 'total', 'errors', 'tags', 'replace_timestamp', 'replace_paid_timestamp']),
                'metadata' => [...($dataImport->metadata ?? []), ...$cleanup],
                'importer_name' => $importers->find($dataImport->importer)?->name() ?? RoyaltyTool::importerName($dataImport->importer) ?? $dataImport->importer,
                'status' => $dataImport->status->value,
                'stalled' => $dataImport->status === ImportStatus::Pending && $dataImport->created_at->lt(now()->subMinutes(10)),
                // What is left to clean up now, not what was left at import.
                'needs_cleanup' => $dataImport->status === ImportStatus::Imported && $cleanup['unassigned'] + $cleanup['unconverted'] > 0,
                'default_timestamp' => $dataImport->default_timestamp?->toDateString(),
                'default_paid_timestamp' => $dataImport->default_paid_timestamp?->toDateString(),
                'created_at' => $dataImport->created_at->toIso8601String(),
                'user' => $dataImport->user?->name,
            ],
            // For a statement the distributor pays only against an invoice: how far it is invoiced, and by which.
            'invoicing' => $billed === null ? null : [
                ...$billed->invoicing(),
                // The day its income counts from; null while it waits for its invoices to be paid.
                'counts_from' => substr((string) $transactions->clone()->max('paid_timestamp'), 0, 10) ?: null,
                'invoices' => $billed->invoices->map(fn (Invoice $invoice): array => [
                    ...$invoice->only(['id', 'number', 'recipient', 'status']),
                    'issued_on' => $invoice->issued_on?->toDateString(),
                    'paid_on' => $invoice->paid_on?->toDateString(),
                    'amount' => Decimal::round((string) $invoice->getRelationValue('pivot')->getAttribute('amount'), 2),
                    'lexware_url' => $invoice->lexwareUrl(),
                ])->values(),
            ],
            'flow' => MoneyFlow::of(clone $transactions),
            'unassignedItems' => Item::query()->where('data_import_id', $dataImport->id)->whereNull('release_id')->count(),
            'report' => IncomeReport::of(clone $transactions),
        ]);
    }

    /**
     * Rename an import or change its tags.
     */
    public function update(Request $request, DataImport $dataImport): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'tags' => ['nullable', 'string', 'max:255'],
        ]);

        $dataImport->update(['name' => $validated['name'], 'tags' => $this->tags($validated['tags'] ?? null)]);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Import saved.')]);

        return back();
    }

    /**
     * @return list<string>
     */
    private function tags(?string $tags): array
    {
        return array_values(array_filter(array_map('trim', explode(',', (string) $tags))));
    }

    public function destroy(DataImport $dataImport, ImportRunner $runner): RedirectResponse
    {
        $runner->delete($dataImport);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Import and its transactions deleted.')]);

        return to_route('data-imports.index');
    }

    /**
     * Download the empty spreadsheet template.
     */
    public function template(): StreamedResponse
    {
        return response()->streamDownload(function (): void {
            $stream = fopen('php://output', 'w');

            if ($stream === false) {
                throw new RuntimeException('The download stream could not be opened.');
            }

            fputcsv($stream, TemplateImporter::COLUMNS, ',', '"', '');
            fputcsv($stream, ['2026-03-31', '2026-04-15', 'income', '125.50', 'EUR', '', 'Artist name', 'Release name', 'Track name', 'CAT001', 'DEXXX2600001', '4000000000000', '', '', 'Sync fee', 'Publisher', 'Master Use License', 'Sync', '1', '', 'Publisher', '', 'DE'], ',', '"', '');
            fclose($stream);
        }, 'transaction-template.csv', ['Content-Type' => 'text/csv']);
    }
}
