<?php

namespace App\Http\Controllers;

use App\Models\DataImport;
use App\Models\Invoice;
use App\Models\Label;
use App\Services\Invoicing\Lexware;
use App\Services\Invoicing\LexwareException;
use App\Support\CurrentLabel;
use App\Support\Decimal;
use App\Support\Services;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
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
 * @phpstan-type Statement array{id: int, name: string, label: string, from: string|null, until: string|null, paid_on: string|null, total: string, state: 'not_invoiced'|'partly'|'invoiced'|'paid', invoiced: numeric-string, remaining: numeric-string}
 */
class InvoiceController extends Controller
{
    /** Royalties for rights of use are taxed at the reduced rate, § 12 (2) no. 7c UStG; Zebralution asks for 7 %. */
    private const int ROYALTY_VAT_PERCENT = 7;

    public function index(Request $request, CurrentLabel $currentLabel, Lexware $lexware): Response
    {
        $label = $this->label($currentLabel);
        $statements = $this->statements();
        $open = array_values(array_filter($statements, fn (array $statement): bool => in_array($statement['state'], ['not_invoiced', 'partly'], true)));
        $lastLexware = Invoice::query()->whereNotNull('lexware_contact_id')->latest('id')->first();

        return Inertia::render('invoices/index', [
            'open' => $open,
            'invoices' => Invoice::query()->with('statements')->latest('issued_on')->latest('id')->get()
                ->map(fn (Invoice $invoice): array => [
                    ...$invoice->only(['id', 'number', 'recipient', 'net_total', 'status', 'error']),
                    'issued_on' => $invoice->issued_on?->toDateString(),
                    'paid_on' => $invoice->paid_on?->toDateString(),
                    'lexware_url' => $invoice->lexwareUrl(),
                    'statements' => $invoice->statements->map(fn (DataImport $statement): array => [
                        'id' => $statement->id,
                        'label' => $statements[$statement->id]['label'] ?? $statement->name,
                        'amount' => Decimal::round((string) $statement->getRelationValue('pivot')->getAttribute('amount'), 2),
                    ])->values(),
                ])->values(),
            'currency' => $label->currency,
            'lexware' => [
                'connected' => filled($label->lexware_key),
                'contact' => $lastLexware === null ? null : ['id' => $lastLexware->lexware_contact_id, 'name' => $lastLexware->recipient],
                'introduction' => Invoice::query()->whereNotNull('payload')->latest('id')->first()?->payload['introduction'] ?? null,
                'search' => $lastLexware->recipient ?? Services::ALL[Services::PAID_ON_INVOICE[0]]['name'],
            ],
            // Asked for with a search: the customers in Lexware whose name holds it, and their invoices not linked here.
            'found' => Inertia::optional(fn (): array => $this->found($label, $lexware, (string) $request->query('search', ''), $open)),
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
            'introduction' => ['nullable', 'string', 'max:2000'],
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
                'name' => mb_substr(isset($periods[$id]) ? "Royalty Statement {$periods[$id]['label']}" : (string) $names[$id], 0, 255),
                'quantity' => 1,
                'unitName' => 'pauschal',
                'unitPrice' => ['currency' => 'EUR', 'netAmount' => (float) $amount, 'taxRatePercentage' => $vatFree ? 0 : self::ROYALTY_VAT_PERCENT],
            ], array_keys($amounts), $amounts),
            'totalPrice' => ['currency' => 'EUR'],
            'taxConditions' => ['taxType' => $vatFree ? 'vatfree' : 'net'],
            'shippingConditions' => ['shippingType' => 'serviceperiod', 'shippingDate' => Lexware::midnight($validated['service_from']), 'shippingEndDate' => Lexware::midnight($validated['service_until'])],
            ...(filled($validated['introduction'] ?? null) ? ['introduction' => $validated['introduction']] : []),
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

        try {
            foreach (Invoice::query()->whereNotNull('lexware_id')->whereIn('status', ['draft', 'open'])->get() as $invoice) {
                $found = $lexware->invoice($label, (string) $invoice->lexware_id);
                $invoice->fill([
                    'number' => $found['number'],
                    'issued_on' => $found['issued_on'] ?? $invoice->issued_on,
                    'recipient' => $found['recipient'] ?: $invoice->recipient,
                    'net_total' => $found['net_total'] ?? $invoice->net_total,
                    'status' => $found['status'],
                    'paid_on' => $found['status'] === 'paid' ? $lexware->paidOn($label, (string) $invoice->lexware_id) : null,
                ]);
                $changed += $invoice->isDirty() ? 1 : 0;
                $invoice->save();
            }
        } catch (LexwareException $exception) {
            throw ValidationException::withMessages(['lexware' => $exception->getMessage()]);
        }

        return $this->done(trans_choice('{0} Nothing changed in Lexware Office.|{1} One invoice updated from Lexware Office.|[2,*] :count invoices updated from Lexware Office.', $changed));
    }

    /**
     * Change an invoice recorded by hand: its number, date, and the day it was paid.
     */
    public function update(Request $request, Invoice $invoice): RedirectResponse
    {
        abort_if($invoice->lexware_id !== null, 403, __('An invoice from Lexware Office is updated from there.'));

        $validated = $request->validate([
            'number' => ['nullable', 'string', 'max:50'],
            'issued_on' => ['nullable', 'date_format:Y-m-d'],
            'paid_on' => ['nullable', 'date_format:Y-m-d'],
        ]);

        $invoice->update([...$validated, 'status' => filled($validated['paid_on'] ?? null) ? 'paid' : 'open']);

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
     * The customers in Lexware whose name holds the search, and their
     * invoices not linked here, each with the statements still open whose
     * amounts add up to it, oldest first, when there are such.
     *
     * @param  list<Statement>  $open
     * @return array{search: string, contacts: list<array{id: string, name: string}>, invoices: list<array<string, mixed>>, error: string|null}
     */
    private function found(Label $label, Lexware $lexware, string $search, array $open): array
    {
        $search = trim($search);

        if (mb_strlen($search) < 3) {
            return ['search' => $search, 'contacts' => [], 'invoices' => [], 'error' => __('Enter at least 3 letters of the customer\'s name.')];
        }

        try {
            $contacts = $lexware->contacts($label, $search);
            $linked = Invoice::query()->whereNotNull('lexware_id')->pluck('lexware_id')->flip();
            $invoices = [];

            foreach ($contacts as $contact) {
                foreach ($lexware->invoicesOf($label, $contact['id']) as $invoice) {
                    if (! $linked->has($invoice['id']) && $invoice['status'] !== 'voided') {
                        $invoices[] = [...$invoice, 'suggested' => $this->suggest($open, $invoice['gross_total'], (bool) ($label->lexware_account['small_business'] ?? false))];
                    }
                }
            }
        } catch (LexwareException $exception) {
            return ['search' => $search, 'contacts' => [], 'invoices' => [], 'error' => $exception->getMessage()];
        }

        return ['search' => $search, 'contacts' => $contacts, 'invoices' => $invoices, 'error' => null];
    }

    /**
     * The run of consecutive open statements, oldest first, whose remaining
     * amounts come to the invoice's net amount: its gross amount less 7 %
     * VAT, or all of it for an account without VAT. Cents may differ by
     * one per statement, as each is rounded on its own.
     *
     * @param  list<Statement>  $open
     * @return list<int>
     */
    private function suggest(array $open, string $gross, bool $vatFree): array
    {
        $net = $vatFree ? (float) $gross : (float) $gross / (1 + self::ROYALTY_VAT_PERCENT / 100);
        $statements = collect($open)->sortBy([['from', 'asc'], ['paid_on', 'asc']])->values();

        foreach ($statements->keys() as $start) {
            $sum = 0.0;

            foreach ($statements->slice($start)->values() as $count => $statement) {
                $sum += (float) $statement['remaining'];

                if (abs($sum - $net) <= 0.01 * ($count + 1) + 0.005) {
                    return array_values($statements->slice($start, $count + 1)->map(fn (array $statement): int => $statement['id'])->all());
                }

                if ($sum > $net + 0.05) {
                    break;
                }
            }
        }

        return [];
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

    private function done(string $message): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return back();
    }
}
