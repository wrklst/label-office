<?php

namespace App\Http\Controllers;

use App\Models\DataImport;
use App\Models\Invoice;
use App\Models\Label;
use App\Services\Invoicing\Lexware;
use App\Services\Invoicing\LexwareException;
use App\Support\CurrentLabel;
use App\Support\Decimal;
use App\Support\PageSize;
use App\Support\Services;
use App\Support\Sorting;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The invoices for statements a distributor pays only against one, such
 * as Zebralution's: which statements still need one, and the invoices
 * recorded by hand, created as drafts in Lexware Office or linked from
 * there. One invoice may bill several statements, and one statement may
 * be split over several invoices.
 *
 * @phpstan-type Statement array{id: int, name: string, service: string|null, label: string, from: string|null, until: string|null, paid_on: string|null, total: string, state: 'not_invoiced'|'partly'|'invoiced'|'paid', invoiced: numeric-string, remaining: numeric-string}
 */
class InvoiceController extends Controller
{
    /** Royalties for rights of use are taxed at the reduced rate, § 12 (2) no. 7c UStG; Zebralution and Rightz Audio ask for 7 %. */
    private const int ROYALTY_VAT_PERCENT = 7;

    /** The closing text of a draft that carries VAT: why 7 %, then Lexware's own thanks, which a remark replaces. */
    private const string ROYALTY_REMARK = "7% USt gem. § 12 Abs. 2 Nr. 7c UStG – Übertragung urheberrechtlicher Nutzungsrechte.\n\nVielen Dank für die gute Zusammenarbeit.";

    public function index(Request $request, CurrentLabel $currentLabel, Lexware $lexware): Response
    {
        $label = $this->label($currentLabel);
        $statements = $this->statements();
        $open = array_values(array_filter($statements, fn (array $statement): bool => in_array($statement['state'], ['not_invoiced', 'partly'], true)));
        $lastLexware = Invoice::query()->whereNotNull('lexware_contact_id')->latest('id')->first();
        $sorting = Sorting::for($request, [
            'issued_on' => Sorting::nullsLast('issued_on'),
            'status' => 'status',
            'paid_on' => Sorting::nullsLast('paid_on'),
        ], fn (Builder $query) => $query->latest('issued_on')->latest('id'), 'invoices');

        return Inertia::render('invoices/index', [
            'open' => $open,
            'filters' => $sorting->toArray(),
            'invoices' => Invoice::query()->with('statements')->tap($sorting)->paginate(PageSize::MAIN, pageName: 'invoices_page')->withQueryString()
                ->through(fn (Invoice $invoice): array => [
                    ...$invoice->only(['id', 'number', 'recipient', 'net_total', 'status', 'error']),
                    'issued_on' => $invoice->issued_on?->toDateString(),
                    'paid_on' => $invoice->paid_on?->toDateString(),
                    'lexware_url' => $invoice->lexwareUrl(),
                    'statements' => $invoice->statements->map(fn (DataImport $statement): array => [
                        'id' => $statement->id,
                        'label' => $statements[$statement->id]['label'] ?? $statement->name,
                        'amount' => Decimal::round((string) $statement->getRelationValue('pivot')->getAttribute('amount'), 2),
                    ])->values(),
                ]),
            'currency' => $label->currency,
            'lexware' => [
                'connected' => filled($label->lexware_key),
                'contact' => $lastLexware === null ? null : ['id' => $lastLexware->lexware_contact_id, 'name' => $lastLexware->recipient],
                // What the last draft printed under its lines after the period, e.g. account number and supplier ID.
                'note' => Str::after((string) (Invoice::query()->whereNotNull('payload')->latest('id')->first()?->payload['lineItems'][0]['description'] ?? ''), "\n") ?: null,
                // The services whose customers can be searched for, one at a time.
                'services' => array_map(fn (string $service): array => ['key' => $service, 'name' => Services::ALL[$service]['name']], Services::PAID_ON_INVOICE),
            ],
            // Asked for with a service: its customers in Lexware, and their invoices not linked here.
            'found' => Inertia::optional(fn (): array => $this->found($label, $lexware, (string) $request->query('service', ''), $open)),
        ]);
    }

    /**
     * Record an invoice made outside this app, for the chosen statements.
     */
    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'number' => ['nullable', 'string', 'max:50'],
            'issued_on' => ['nullable', 'date_format:Y-m-d'],
            'paid_on' => ['nullable', 'date_format:Y-m-d'],
            ...$this->statementRules(),
        ]);
        $amounts = $this->amounts($validated['statements']);

        DB::transaction(function () use ($validated, $amounts): void {
            $invoice = Invoice::query()->create([
                'number' => $validated['number'] ?? null,
                'issued_on' => $validated['issued_on'] ?? null,
                'paid_on' => $validated['paid_on'] ?? null,
                'status' => filled($validated['paid_on'] ?? null) ? 'paid' : 'open',
                'net_total' => array_reduce($amounts, Decimal::add(...), '0'),
            ]);
            $invoice->statements()->attach(array_map(fn (string $amount): array => ['amount' => $amount], $amounts));
        });

        return $this->done(__('Invoice recorded.'));
    }

    /**
     * Create an invoice draft in Lexware Office for the chosen statements,
     * one line each. It is recorded before the request: when Lexware may
     * still have created it, the record stays as failed and keeps its
     * statements off other invoices; a definite refusal removes it.
     */
    public function draft(Request $request, CurrentLabel $currentLabel, Lexware $lexware): RedirectResponse
    {
        $label = $this->label($currentLabel);
        $validated = $request->validate([
            'contact_id' => ['required', 'uuid'],
            'contact_name' => ['required', 'string', 'max:255'],
            'service_from' => ['required', 'date_format:Y-m-d'],
            'service_until' => ['required', 'date_format:Y-m-d', 'after_or_equal:service_from'],
            'note' => ['nullable', 'string', 'max:1000'],
            ...$this->statementRules(),
        ]);

        if ($label->currency !== 'EUR') {
            throw ValidationException::withMessages(['statements' => __('Lexware Office invoices in euros only, and this label accounts in :currency.', ['currency' => $label->currency])]);
        }

        $amounts = $this->amounts($validated['statements']);
        $periods = DataImport::accountingPeriods(array_keys($amounts));
        $names = DataImport::query()->whereIn('id', array_keys($amounts))->pluck('name', 'id');
        $vatFree = (bool) ($label->lexware_account['small_business'] ?? false);
        $payload = [
            'voucherDate' => Lexware::midnight(now('Europe/Berlin')->toDateString()),
            'address' => ['contactId' => $validated['contact_id']],
            'language' => 'de',
            'lineItems' => array_map(fn (int $id, string $amount): array => [
                'type' => 'custom',
                ...$this->line($periods[$id] ?? null, (string) $names[$id], $validated['service_from'], $validated['service_until'], $validated['note'] ?? null),
                'quantity' => 1,
                'unitName' => 'Stück',
                'unitPrice' => ['currency' => 'EUR', 'netAmount' => (float) $amount, 'taxRatePercentage' => $vatFree ? 0 : self::ROYALTY_VAT_PERCENT],
            ], array_keys($amounts), $amounts),
            'totalPrice' => ['currency' => 'EUR'],
            'taxConditions' => ['taxType' => $vatFree ? 'vatfree' : 'net'],
            'shippingConditions' => ['shippingType' => 'serviceperiod', 'shippingDate' => Lexware::midnight($validated['service_from']), 'shippingEndDate' => Lexware::midnight($validated['service_until'])],
            ...($vatFree ? [] : ['remark' => self::ROYALTY_REMARK]),
        ];

        $invoice = DB::transaction(function () use ($validated, $amounts, $payload): Invoice {
            $invoice = Invoice::query()->create([
                'lexware_contact_id' => $validated['contact_id'],
                'recipient' => $validated['contact_name'],
                'issued_on' => now('Europe/Berlin')->toDateString(),
                'net_total' => array_reduce($amounts, Decimal::add(...), '0'),
                'status' => 'pending',
                'payload' => $payload,
            ]);
            $invoice->statements()->attach(array_map(fn (string $amount): array => ['amount' => $amount], $amounts));

            return $invoice;
        });

        try {
            $id = $lexware->createDraft($label, $payload);
        } catch (LexwareException $exception) {
            if ($exception->mayHaveSucceeded) {
                $invoice->update(['status' => 'failed', 'error' => $exception->getMessage()]);
            } else {
                $invoice->delete();
            }

            throw ValidationException::withMessages(['lexware' => $exception->getMessage()]);
        }

        $invoice->update(['lexware_id' => $id, 'status' => 'draft']);

        return $this->done(__('Draft created in Lexware Office. Check and finalize it there, then choose Update from Lexware Office.'));
    }

    /**
     * Link an invoice that exists in Lexware Office to the chosen statements.
     */
    public function link(Request $request, CurrentLabel $currentLabel, Lexware $lexware): RedirectResponse
    {
        $label = $this->label($currentLabel);
        $validated = $request->validate(['lexware_id' => ['required', 'uuid'], ...$this->statementRules()]);

        if (Invoice::query()->where('lexware_id', $validated['lexware_id'])->exists()) {
            throw ValidationException::withMessages(['lexware_id' => __('This invoice is linked already.')]);
        }

        $amounts = $this->amounts($validated['statements']);

        try {
            $found = $lexware->invoice($label, $validated['lexware_id']);
            $paidOn = $found['status'] === 'paid' ? $lexware->paidOn($label, $found['id']) : null;
        } catch (LexwareException $exception) {
            throw ValidationException::withMessages(['lexware' => $exception->getMessage()]);
        }

        // Each statement's amount is rounded on its own, so a cent each may be off.
        $billed = array_reduce($amounts, Decimal::add(...), '0');

        if ($found['net_total'] !== null && (float) $billed > (float) $found['net_total'] + 0.01 * count($amounts)) {
            throw ValidationException::withMessages(['statements' => __('The chosen statements add up to :billed, more than this invoice\'s :net net.', ['billed' => $billed, 'net' => $found['net_total']])]);
        }

        DB::transaction(function () use ($found, $paidOn, $amounts): void {
            $invoice = Invoice::query()->create([
                'lexware_id' => $found['id'],
                'lexware_contact_id' => $found['contact_id'],
                'number' => $found['number'],
                'issued_on' => $found['issued_on'],
                'recipient' => $found['recipient'],
                'net_total' => $found['net_total'] ?? array_reduce($amounts, Decimal::add(...), '0'),
                'status' => $found['status'],
                'paid_on' => $paidOn,
            ]);
            $invoice->statements()->attach(array_map(fn (string $amount): array => ['amount' => $amount], $amounts));
        });

        return $this->done(__('Invoice :number linked.', ['number' => $found['number'] ?? __('draft')]));
    }

    /**
     * Read the invoices that are not settled yet from Lexware Office again:
     * number and date once finalized, whether paid and on which day.
     */
    public function refresh(CurrentLabel $currentLabel, Lexware $lexware): RedirectResponse
    {
        $label = $this->label($currentLabel);
        $changed = 0;
        $unread = 0;

        foreach (Invoice::query()->whereNotNull('lexware_id')->whereIn('status', ['draft', 'open'])->get() as $invoice) {
            // One invoice Lexware cannot give, e.g. deleted there, does not stop the others.
            try {
                $found = $lexware->invoice($label, (string) $invoice->lexware_id);
                $invoice->fill([
                    'number' => $found['number'],
                    'issued_on' => $found['issued_on'] ?? $invoice->issued_on,
                    'recipient' => $found['recipient'] ?: $invoice->recipient,
                    'net_total' => $found['net_total'] ?? $invoice->net_total,
                    'status' => $found['status'],
                    'paid_on' => $found['status'] === 'paid' ? $lexware->paidOn($label, (string) $invoice->lexware_id) : null,
                    'error' => null,
                ]);
            } catch (LexwareException $exception) {
                $invoice->update(['error' => $exception->getMessage()]);
                $unread++;

                continue;
            }

            $changed += $invoice->isDirty() ? 1 : 0;
            $invoice->save();
        }

        $message = trans_choice('{0} Nothing changed in Lexware Office.|{1} One invoice updated from Lexware Office.|[2,*] :count invoices updated from Lexware Office.', $changed);

        return $unread === 0
            ? $this->done($message)
            : $this->done($message.' '.trans_choice('{1} One invoice could not be read, see the red text under it.|[2,*] :count invoices could not be read, see the red text under them.', $unread), 'warning');
    }

    /**
     * Change an invoice recorded by hand: its number, date, and the day it
     * was paid. One from Lexware Office is updated from there, unless
     * Lexware is not connected or reported it paid without the day, which
     * only the day can fix.
     */
    public function update(Request $request, Invoice $invoice, CurrentLabel $currentLabel): RedirectResponse
    {
        $fromLexware = $invoice->lexware_id !== null;
        $undated = $invoice->status === 'paid' && $invoice->paid_on === null;
        $connected = filled($this->label($currentLabel)->lexware_key);

        abort_if($fromLexware && $connected && ! $undated, 403, __('An invoice from Lexware Office is updated from there.'));

        $validated = $request->validate([
            'number' => ['nullable', 'string', 'max:50'],
            'issued_on' => ['nullable', 'date_format:Y-m-d'],
            'paid_on' => [$fromLexware && $connected ? 'required' : 'nullable', 'date_format:Y-m-d'],
        ]);

        $invoice->update([
            ...($fromLexware && $connected ? ['paid_on' => $validated['paid_on']] : $validated),
            'status' => filled($validated['paid_on'] ?? null) ? 'paid' : ($fromLexware && ! in_array($invoice->status, ['paid', 'failed'], true) ? $invoice->status : 'open'),
            'error' => null,
        ]);

        return $this->done(__('Invoice saved.'));
    }

    /**
     * Forget an invoice here; its statements count as not invoiced by it any more. Lexware Office keeps its own.
     */
    public function destroy(Invoice $invoice): RedirectResponse
    {
        $invoice->delete();

        return $this->done($invoice->lexware_id === null
            ? __('Invoice removed.')
            : __('Invoice removed here. Lexware Office keeps it; delete or void it there if it should not exist.'));
    }

    /**
     * Every statement paid against an invoice, by id, newest first, with how far it is invoiced.
     *
     * @return array<int, Statement>
     */
    private function statements(): array
    {
        /** @var Collection<int, DataImport> $imports */
        $imports = DataImport::query()->paidOnInvoice()->withInvoicing()->get();
        $periods = DataImport::accountingPeriods(array_values($imports->map(fn (DataImport $import): int => $import->id)->all()));
        $statements = [];

        foreach ($imports as $import) {
            if ((float) $import->total < 0.005) {
                continue;
            }

            $statements[$import->id] = [
                'id' => $import->id,
                'name' => $import->name,
                'service' => Services::ALL[$import->invoicedService() ?? '']['name'] ?? null,
                'label' => $periods[$import->id]['label'] ?? $import->name,
                'from' => $periods[$import->id]['from'] ?? null,
                'until' => $periods[$import->id]['until'] ?? null,
                'paid_on' => $import->default_paid_timestamp?->toDateString(),
                'total' => Decimal::round($import->total, 2),
                ...$import->invoicing(),
            ];
        }

        uasort($statements, fn (array $a, array $b): int => [$b['from'], $b['paid_on']] <=> [$a['from'], $a['paid_on']]);

        return $statements;
    }

    /**
     * A service's customers in Lexware, found by the first word of its
     * name, so "Zebralution" finds Zebralution GmbH and Zebralution Music
     * GmbH, and "Rightz" finds rightz.audio GmbH; and their invoices not
     * linked here, each with the statements still open it bills when they
     * can be told; see suggest().
     *
     * @param  list<Statement>  $open
     * @return array{service: string, contacts: list<array{id: string, name: string}>, invoices: list<array<string, mixed>>, error: string|null}
     */
    private function found(Label $label, Lexware $lexware, string $service, array $open): array
    {
        if (! in_array($service, Services::PAID_ON_INVOICE, true)) {
            return ['service' => $service, 'contacts' => [], 'invoices' => [], 'error' => __('Choose whose invoices to look for.')];
        }

        $search = strtok(Services::ALL[$service]['name'], ' ');

        try {
            $contacts = $lexware->contacts($label, (string) $search);
            $linked = Invoice::query()->whereNotNull('lexware_id')->pluck('lexware_id')->flip();
            $invoices = [];

            foreach ($contacts as $contact) {
                foreach ($lexware->invoicesOf($label, $contact['id']) as $listed) {
                    if ($linked->has($listed['id']) || $listed['status'] === 'voided') {
                        continue;
                    }

                    // The list has no net amount and no service period; the invoice itself has both.
                    $invoice = $lexware->invoice($label, $listed['id']);
                    $invoices[] = [...$listed, 'net_total' => $invoice['net_total'], 'service_from' => $invoice['service_from'], 'service_until' => $invoice['service_until'], 'suggested' => $this->suggest($open, $invoice)];
                }
            }
        } catch (LexwareException $exception) {
            return ['service' => $service, 'contacts' => [], 'invoices' => [], 'error' => $exception->getMessage()];
        }

        return ['service' => $service, 'contacts' => $contacts, 'invoices' => $invoices, 'error' => null];
    }

    /**
     * The open statements an invoice bills, each with the amount it bills,
     * among those of the service named in its customer, e.g. Zebralution's
     * for "Zebralution Music GmbH". By its service period first: the
     * statements that lie within it when their amounts make up its net
     * amount, as 2026/Q1 and Q2 do for January to June; or the one
     * statement it lies within, for part of it, as July and August of
     * 2026/Q3. Without a service period, the run of consecutive statements,
     * oldest first, whose amounts make it up. Cents may differ by one per
     * statement, as each is rounded on its own.
     *
     * @param  list<Statement>  $open
     * @param  array{net_total: string|null, recipient: string, service_from: string|null, service_until: string|null}  $invoice
     * @return list<array{id: int, amount: string}>
     */
    private function suggest(array $open, array $invoice): array
    {
        if ($invoice['net_total'] === null) {
            return [];
        }

        $net = (float) $invoice['net_total'];
        $close = fn (float $sum, int $count): bool => abs($sum - $net) <= 0.01 * $count + 0.005;
        // Letters and digits only: Lexware's customer "rightz.audio GmbH" is Rightz Audio.
        $letters = fn (string $text): string => (string) preg_replace('/[^a-z0-9]/', '', mb_strtolower($text));
        $ofCustomer = array_filter($open, fn (array $statement): bool => $statement['service'] !== null && str_contains($letters($invoice['recipient']), $letters($statement['service'])));
        $statements = collect($ofCustomer ?: $open)->sortBy([['from', 'asc'], ['paid_on', 'asc']])->values();
        $whole = fn (iterable $statements): array => array_values(array_map(fn (array $statement): array => ['id' => $statement['id'], 'amount' => $statement['remaining']], [...$statements]));
        [$from, $until] = [$invoice['service_from'], $invoice['service_until']];

        if ($from !== null && $until !== null) {
            $within = $statements->filter(fn (array $statement): bool => $statement['from'] !== null && $statement['from'] >= $from && $statement['until'] <= $until);

            if ($within->isNotEmpty() && $close((float) $within->sum(fn (array $statement): float => (float) $statement['remaining']), $within->count())) {
                return $whole($within);
            }

            $around = $statements->first(fn (array $statement): bool => $statement['from'] !== null && $statement['from'] <= $from && $statement['until'] >= $until
                && $net <= (float) $statement['remaining'] + 0.005);

            if ($around !== null) {
                return [['id' => $around['id'], 'amount' => number_format($net, 2, '.', '')]];
            }
        }

        foreach ($statements->keys() as $start) {
            $sum = 0.0;

            foreach ($statements->slice($start)->values() as $count => $statement) {
                $sum += (float) $statement['remaining'];

                if ($close($sum, $count + 1)) {
                    return $whole($statements->slice($start, $count + 1));
                }

                if ($sum > $net + 0.05) {
                    break;
                }
            }
        }

        return [];
    }

    /**
     * A draft line's name and description in the form the label writes them:
     * "Lizenzabrechnung 2026-Q3" and "Periode: 2026/Q3", and for a service
     * period that covers only part of the statement its months, as in
     * "Lizenzabrechnung 2026-Q3 (07+08/2026)" with ", Leistungszeitraum
     * 07+08/2026". The note follows on its own lines.
     *
     * @param  array{from: string, until: string, label: string}|null  $period
     * @return array{name: string, description?: string}
     */
    private function line(?array $period, string $name, string $serviceFrom, string $serviceUntil, ?string $note): array
    {
        $months = null;

        if ($period !== null && ($serviceFrom > $period['from'] || $serviceUntil < $period['until'])) {
            $first = CarbonImmutable::parse(max($serviceFrom, $period['from']))->startOfMonth();
            $last = CarbonImmutable::parse(min($serviceUntil, $period['until']))->startOfMonth();
            $list = [];

            for ($month = $first; $month <= $last; $month = $month->addMonth()) {
                $list[] = $first->year === $last->year ? $month->format('m') : $month->format('m/Y');
            }

            $months = implode('+', $list).($first->year === $last->year ? '/'.$first->year : '');
        }

        $description = implode("\n", array_filter([
            $period === null ? null : "Periode: {$period['label']}".($months === null ? '' : ", Leistungszeitraum {$months}"),
            filled($note) ? trim((string) $note) : null,
        ]));

        return [
            'name' => mb_substr('Lizenzabrechnung '.($period === null ? $name : str_replace('/', '-', $period['label'])).($months === null ? '' : " ({$months})"), 0, 255),
            ...($description === '' ? [] : ['description' => $description]),
        ];
    }

    /**
     * @return array<string, list<mixed>>
     */
    private function statementRules(): array
    {
        return [
            'statements' => ['required', 'array', 'min:1', 'max:100'],
            'statements.*.id' => ['required', 'integer', 'distinct'],
            'statements.*.amount' => ['required', 'numeric', 'gt:0', 'decimal:0,2', 'max:10000000'],
        ];
    }

    /**
     * The amount to bill per statement, by id. Each has to be a statement
     * paid against an invoice, and no more than is not invoiced of it yet.
     *
     * @param  list<array{id: int|string, amount: int|float|string}>  $statements
     * @return array<int, string>
     */
    private function amounts(array $statements): array
    {
        $open = DataImport::query()->paidOnInvoice()->withInvoicing()
            ->whereIn('id', array_column($statements, 'id'))->get()->keyBy('id');
        $amounts = [];

        foreach ($statements as $index => $statement) {
            $import = $open->get((int) $statement['id']) ?? throw ValidationException::withMessages(["statements.{$index}.id" => __('This statement is not one that is paid against an invoice.')]);
            $amount = Decimal::round((string) $statement['amount'], 2);

            if ((float) $amount > (float) $import->invoicing()['remaining'] + 0.005) {
                throw ValidationException::withMessages(["statements.{$index}.amount" => __(':amount is more than is not invoiced of :statement yet (:remaining).', [
                    'amount' => $amount, 'statement' => $import->name, 'remaining' => $import->invoicing()['remaining'],
                ])]);
            }

            $amounts[$import->id] = $amount;
        }

        return $amounts;
    }

    private function label(CurrentLabel $currentLabel): Label
    {
        return $currentLabel->get() ?? abort(404);
    }

    private function done(string $message, string $type = 'success'): RedirectResponse
    {
        DataImport::syncPaidDates($this->label(app(CurrentLabel::class)));
        Inertia::flash('toast', ['type' => $type, 'message' => $message]);

        return back();
    }
}
