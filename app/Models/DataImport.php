<?php

namespace App\Models;

use App\Enums\ImportStatus;
use App\Enums\TransactionType;
use App\Models\Concerns\BelongsToLabel;
use App\Services\Imports\ImporterRegistry;
use App\Services\Imports\Importers\Importer;
use App\Support\Decimal;
use App\Support\Services;
use Carbon\CarbonImmutable;
use Database\Factories\DataImportFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\Pivot;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;

/**
 * @property int $id
 * @property int $label_id
 * @property int|null $user_id
 * @property string $importer
 * @property string $name
 * @property ImportStatus $status
 * @property string|null $original_filename
 * @property string|null $file_path
 * @property string|null $file_hash
 * @property CarbonImmutable|null $default_timestamp
 * @property bool $replace_timestamp
 * @property CarbonImmutable|null $default_paid_timestamp
 * @property bool $replace_paid_timestamp
 * @property bool $needs_cleanup
 * @property list<string>|null $tags
 * @property array<string, mixed>|null $options
 * @property int $rows_count
 * @property int $transactions_count
 * @property int $duplicates_count
 * @property int $errors_count
 * @property int $created_releases_count
 * @property int $created_tracks_count
 * @property numeric-string $total
 * @property list<array{line: int|null, message: string}>|null $errors
 * @property array<string, mixed>|null $metadata
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['label_id', 'user_id', 'importer', 'name', 'status', 'original_filename', 'file_path', 'file_hash', 'default_timestamp', 'replace_timestamp', 'default_paid_timestamp', 'replace_paid_timestamp', 'needs_cleanup', 'tags', 'options', 'rows_count', 'transactions_count', 'duplicates_count', 'errors_count', 'created_releases_count', 'created_tracks_count', 'total', 'errors', 'metadata'])]
class DataImport extends Model
{
    /** @use HasFactory<DataImportFactory> */
    use BelongsToLabel, HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => ImportStatus::class,
            'default_timestamp' => 'date:Y-m-d',
            'default_paid_timestamp' => 'date:Y-m-d',
            'replace_timestamp' => 'boolean',
            'replace_paid_timestamp' => 'boolean',
            'needs_cleanup' => 'boolean',
            'tags' => 'array',
            'options' => 'array',
            'errors' => 'array',
            'metadata' => 'array',
            'total' => 'decimal:15',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return HasMany<Transaction, $this>
     */
    public function transactions(): HasMany
    {
        return $this->hasMany(Transaction::class);
    }

    /**
     * The invoices that bill this statement, each with the part billed there.
     *
     * @return BelongsToMany<Invoice, $this, Pivot, 'pivot'>
     */
    public function invoices(): BelongsToMany
    {
        return $this->belongsToMany(Invoice::class)->withPivot('amount');
    }

    /**
     * Statements of a service that pays only against the label's invoice:
     * those imported with its layouts, and those migrated from Infinite
     * Catalog under a source named after it. A deleted statement is no
     * statement to invoice.
     *
     * @param  Builder<DataImport>  $query
     */
    public function scopePaidOnInvoice(Builder $query): void
    {
        $query->where('data_imports.status', ImportStatus::Imported);

        $importers = collect(app(ImporterRegistry::class)->all())
            ->filter(fn (Importer $importer): bool => in_array($importer->source(), Services::PAID_ON_INVOICE, true))
            ->map(fn (Importer $importer): string => $importer->key())->values()->all();
        $names = array_map(fn (string $service): string => Services::ALL[$service]['name'], Services::PAID_ON_INVOICE);

        // Infinite Catalog names a service's older layouts after it too, e.g. "Zebralution (Legacy - pre-2024Q1)".
        $query->where(fn (Builder $query) => $query->whereIn('importer', $importers)
            ->orWhere(fn (Builder $query) => $query->where('importer', 'infinite-catalog')
                ->where(fn (Builder $query) => collect($names)->each(fn (string $name) => $query->orWhere('metadata->source', 'like', "{$name}%")))));
    }

    /**
     * Statements with a line still to clean up: not assigned to a release
     * (a transfer needs none) or not converted to the label's currency.
     *
     * @param  Builder<DataImport>  $query
     */
    public function scopeNeedingCleanup(Builder $query): void
    {
        $query->whereExists(fn ($lines) => self::unfinishedLines($lines->from('transactions')->whereColumn('transactions.data_import_id', 'data_imports.id')));
    }

    /**
     * Add has_cleanup, whether the statement needs cleanup as it stands now.
     *
     * @param  Builder<DataImport>  $query
     */
    public function scopeWithCleanup(Builder $query): void
    {
        $query->withExists(['transactions as has_cleanup' => fn (Builder $lines) => self::unfinishedLines($lines->getQuery())]);
    }

    /**
     * How many lines of a statement are not assigned to a release, and how many are not converted.
     *
     * @return array{unassigned: int, unconverted: int}
     */
    public function cleanup(): array
    {
        $lines = DB::table('transactions')->where('data_import_id', $this->id);

        return [
            'unassigned' => $lines->clone()->whereNull('release_id')->where('type', '!=', TransactionType::Transfer->value)->count(),
            'unconverted' => $lines->clone()->whereNull('converted_total')->count(),
        ];
    }

    private static function unfinishedLines(QueryBuilder $lines): void
    {
        $lines->where(fn ($lines) => $lines->whereNull('converted_total')
            ->orWhere(fn ($lines) => $lines->whereNull('release_id')->where('type', '!=', TransactionType::Transfer->value)));
    }

    /**
     * The service a statement paid against an invoice comes from, e.g.
     * "zebralution", or null for any other statement.
     */
    public function invoicedService(): ?string
    {
        $source = $this->importer === 'infinite-catalog'
            ? collect(Services::PAID_ON_INVOICE)->first(fn (string $service): bool => str_starts_with((string) ($this->metadata['source'] ?? ''), Services::ALL[$service]['name']))
            : app(ImporterRegistry::class)->find($this->importer)?->source();

        return in_array($source, Services::PAID_ON_INVOICE, true) ? $source : null;
    }

    /**
     * Add how much of each statement is invoiced, by invoices that are not
     * voided, and how many of those are not paid yet; see invoicing().
     *
     * @param  Builder<DataImport>  $query
     */
    public function scopeWithInvoicing(Builder $query): void
    {
        $links = fn () => DB::table('data_import_invoice')
            ->join('invoices', 'invoices.id', '=', 'data_import_invoice.invoice_id')
            ->whereColumn('data_import_invoice.data_import_id', 'data_imports.id')
            ->where('invoices.status', '!=', 'voided');

        if ($query->getQuery()->columns === null) {
            $query->select('data_imports.*');
        }

        $query->addSelect([
            'invoiced_amount' => $links()->selectRaw('COALESCE(SUM(data_import_invoice.amount), 0)'),
            'unpaid_invoices' => $links()->where('invoices.status', '!=', 'paid')->selectRaw('COUNT(*)'),
            'invoice_count' => $links()->selectRaw('COUNT(*)'),
            'last_paid_on' => $links()->selectRaw('MAX(invoices.paid_on)'),
        ]);
    }

    /**
     * Date the income of a label's statements paid against an invoice by
     * the day their money came. With hold_until_invoice_paid, a statement
     * counts from the day its last invoice was paid and has no paid date
     * before, so it is in no period and none of it is paid out; without,
     * it counts from the paid date it was imported with. Lines dated up
     * to the end of the last period with payouts stay: they were paid out.
     * The statement just imported has nothing paid out yet, whatever date
     * its file carried.
     */
    public static function syncPaidDates(Label $label, ?DataImport $imported = null): void
    {
        $settledUntil = self::day(DB::table('payouts')->join('periods', 'periods.id', '=', 'payouts.period_id')
            ->where('payouts.label_id', $label->id)->max('periods.ends_on'));
        $imports = self::query()->withoutGlobalScopes()->where('label_id', $label->id)
            ->where('status', ImportStatus::Imported)->paidOnInvoice()->withInvoicing()->get();

        foreach ($imports as $import) {
            $transactions = DB::table('transactions')->where('data_import_id', $import->id);

            if ($settledUntil !== null && $import->id !== $imported?->id) {
                $transactions->where(fn ($lines) => $lines->whereNull('paid_timestamp')->orWhereDate('paid_timestamp', '>', $settledUntil));
            }

            $current = self::day($transactions->clone()->max('paid_timestamp'));

            // Kept on the import, so the date it was imported with comes back when the label stops holding.
            if ($import->default_paid_timestamp === null && $current !== null) {
                $import->update(['default_paid_timestamp' => $current]);
            }

            $paidOn = match (true) {
                // A label made in this request has no value until it is read again: holding is the default.
                $label->hold_until_invoice_paid === false => $import->default_paid_timestamp?->toDateString(),
                $import->invoicing()['state'] === 'paid' => self::day($import->getAttribute('last_paid_on')),
                default => null,
            };

            $transactions->where(fn ($lines) => $paidOn === null
                ? $lines->whereNotNull('paid_timestamp')
                : $lines->whereNull('paid_timestamp')->orWhereDate('paid_timestamp', '!=', $paidOn))
                // The lines changed: what is kept of them elsewhere goes by when they last did.
                ->update(['paid_timestamp' => $paidOn, 'updated_at' => now()]);
        }
    }

    /**
     * A date column as Y-m-d, which SQLite stores with a time.
     */
    private static function day(mixed $value): ?string
    {
        return is_string($value) ? substr($value, 0, 10) : null;
    }

    /**
     * Where the statement stands: not invoiced, partly invoiced, invoiced,
     * or paid once every invoice that bills it is. Needs withInvoicing().
     *
     * Each invoice bills a rounded amount, so a statement split over two
     * may come up to a cent short: Zebralution's 15.0283 for 2026/Q3 is
     * invoiced as 9.20 and 5.82. Half a cent per invoice, and half for the
     * statement, counts as invoiced in full.
     *
     * @return array{state: 'not_invoiced'|'partly'|'invoiced'|'paid', invoiced: numeric-string, remaining: numeric-string}
     */
    public function invoicing(): array
    {
        $invoiced = Decimal::round((string) ($this->getAttribute('invoiced_amount') ?? '0'), 2);
        $short = (float) Decimal::sub($this->total, $invoiced);
        $whole = $short < 0.005 * ((int) $this->getAttribute('invoice_count') + 1);

        return [
            'state' => match (true) {
                (float) $invoiced < 0.005 => 'not_invoiced',
                ! $whole => 'partly',
                (int) $this->getAttribute('unpaid_invoices') > 0 => 'invoiced',
                default => 'paid',
            },
            'invoiced' => $invoiced,
            'remaining' => $whole ? '0.00' : Decimal::round((string) $short, 2),
        ];
    }

    /**
     * The months a statement accounts for, as its distributor names them,
     * per statement: from, until and a label such as "2026/Q3". Zebralution
     * gives each line's "Accounting Period" month, Rightz Audio names the
     * statement, e.g. "Rightz.Audio - 2026_H1 - Master Right". Statements
     * without either are missing from the result.
     *
     * @param  list<int>  $ids
     * @return array<int, array{from: string, until: string, label: string}>
     */
    public static function accountingPeriods(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $months = Transaction::query()->withoutGlobalScopes()->whereIn('data_import_id', $ids)
            ->select('data_import_id', 'raw_data->Accounting Period as month', 'raw_data->Statement Name as statement');
        $rows = DB::query()->fromSub($months, 'months')->groupBy('data_import_id')
            ->select('data_import_id')->selectRaw('MIN(month) as first_month, MAX(month) as last_month, MIN(statement) as statement')->get();
        $periods = [];

        foreach ($rows as $row) {
            // A half or quarter year in the statement's name: 2026_H1 is January to June.
            if (preg_match('/(\d{4})_([QH])([1-4])/', (string) $row->statement, $named) === 1) {
                $months = $named[2] === 'H' ? 6 : 3;
                $start = CarbonImmutable::create((int) $named[1], ((int) $named[3] - 1) * $months + 1, 1);
                $row->first_month = $start->format('Y-m');
                $row->last_month = $start->addMonths($months - 1)->format('Y-m');
            }

            if (! is_string($row->first_month) || preg_match('/^\d{4}-\d{2}$/', $row->first_month) !== 1 || preg_match('/^\d{4}-\d{2}$/', (string) $row->last_month) !== 1) {
                continue;
            }

            $from = CarbonImmutable::parse("{$row->first_month}-01");
            $until = CarbonImmutable::parse("{$row->last_month}-01")->endOfMonth();
            $quarter = $from->month % 3 === 1 && $from->addMonths(2)->format('Y-m') === $row->last_month;

            $periods[(int) $row->data_import_id] = [
                'from' => $from->toDateString(),
                'until' => $until->toDateString(),
                'label' => match (true) {
                    $quarter => $from->year.'/Q'.$from->quarter,
                    $from->month % 6 === 1 && $from->addMonths(5)->format('Y-m') === $row->last_month => $from->year.'/H'.intdiv($from->month + 5, 6),
                    $row->first_month === $row->last_month => $row->first_month,
                    default => "{$row->first_month} – {$row->last_month}",
                },
            ];
        }

        return $periods;
    }
}
