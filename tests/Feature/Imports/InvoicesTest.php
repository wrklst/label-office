<?php

use App\Models\DataImport;
use App\Models\Invoice;
use App\Models\Label;
use App\Models\Transaction;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Inertia\Testing\AssertableInertia as Assert;

const LEXWARE = 'https://api.lexware.io/v1/';
const CONTACT_ID = '11111111-1111-4111-8111-111111111111';
const LEXWARE_INVOICE_ID = '22222222-2222-4222-8222-222222222222';

beforeEach(function () {
    $this->label = Label::factory()->create(['currency' => 'EUR', 'lexware_key' => 'example-key', 'lexware_account' => ['company_name' => 'Example Records GmbH', 'small_business' => false]]);
    $this->admin = labelAdmin($this->label);

    // A statement of the label, with the months it accounts for as its file names them.
    $this->statement = fn (float $total, array $months = [], string $importer = 'zebralution', array $metadata = []): DataImport => tap(
        DataImport::factory()->create(['label_id' => $this->label->id, 'importer' => $importer, 'total' => $total, 'metadata' => $metadata ?: null]),
        fn (DataImport $import) => collect($months)->each(fn (string $month) => Transaction::factory()->create([
            'label_id' => $this->label->id, 'data_import_id' => $import->id, 'raw_data' => ['Accounting Period' => $month],
        ])),
    );
    $this->page = fn (array $query = []) => $this->actingAs($this->admin)->get(route('invoices.index', $query));
});

test('the statements a distributor pays only against an invoice are listed until they are invoiced', function () {
    ($this->statement)(52.6001, ['2024-04', '2024-05', '2024-06']);
    ($this->statement)(30, importer: 'infinite-catalog', metadata: ['source' => 'Zebralution']);
    ($this->statement)(40, importer: 'infinite-catalog', metadata: ['source' => 'Zebralution (Legacy - pre-2024Q1)']);
    ($this->statement)(10, ['2024-04'], importer: 'bandcamp');
    ($this->statement)(8, importer: 'infinite-catalog', metadata: ['source' => 'bandcamp']);

    ($this->page)()->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('invoices/index')
        ->has('open', 3)
        ->where('open.0.label', '2024/Q2')
        ->where('open.0.from', '2024-04-01')
        ->where('open.0.until', '2024-06-30')
        ->where('open.0.remaining', '52.60')
        ->where('open.0.state', 'not_invoiced')
        ->where('open.1.total', '30.00')
        ->where('open.2.total', '40.00'));

    $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page->where('attention.uninvoiced', 3));
});

test('one invoice may bill several statements, and one statement may be split over two invoices', function () {
    $q2 = ($this->statement)(52.6001, ['2024-04', '2024-06']);
    $q3 = ($this->statement)(15.0283, ['2026-07', '2026-09']);

    $this->actingAs($this->admin)->post(route('invoices.store'), [
        'number' => 'RE-1', 'issued_on' => '2026-11-02',
        'statements' => [['id' => $q2->id, 'amount' => '52.60'], ['id' => $q3->id, 'amount' => '9.20']],
    ])->assertSessionHasNoErrors();

    ($this->page)()->assertInertia(fn (Assert $page) => $page
        ->has('open', 1)
        ->where('open.0.id', $q3->id)
        ->where('open.0.state', 'partly')
        ->where('open.0.remaining', '5.83')
        ->where('invoices.0.net_total', '61.80'));

    $this->post(route('invoices.store'), [
        'number' => 'RE-2', 'paid_on' => '2026-11-20',
        'statements' => [['id' => $q3->id, 'amount' => '5.83']],
    ])->assertSessionHasNoErrors();
    ($this->page)()->assertInertia(fn (Assert $page) => $page->has('open', 0));
    $this->get(route('data-imports.show', $q3))->assertInertia(fn (Assert $page) => $page
        ->where('invoicing.state', 'invoiced')
        ->has('invoicing.invoices', 2));

    // Paid once the last invoice that bills it is.
    $this->put(route('invoices.update', Invoice::query()->where('number', 'RE-1')->sole()), ['number' => 'RE-1', 'issued_on' => '2026-11-02', 'paid_on' => '2026-11-25'])
        ->assertSessionHasNoErrors();
    $this->get(route('data-imports.show', $q3))->assertInertia(fn (Assert $page) => $page->where('invoicing.state', 'paid'));
});

test('no more than is not invoiced of a statement is billed, and only statements paid against an invoice', function () {
    $q2 = ($this->statement)(52.6001, ['2024-04']);
    $sales = ($this->statement)(10, importer: 'bandcamp');

    $this->actingAs($this->admin)->post(route('invoices.store'), ['statements' => [['id' => $q2->id, 'amount' => '52.62']]])
        ->assertSessionHasErrors(['statements.0.amount' => '52.62 is more than is not invoiced of '.$q2->name.' yet (52.60).']);
    $this->post(route('invoices.store'), ['statements' => [['id' => $sales->id, 'amount' => '10']]])
        ->assertSessionHasErrors(['statements.0.id' => 'This statement is not one that is paid against an invoice.']);

    expect(Invoice::query()->count())->toBe(0);
});

test('a draft in Lexware Office gets a line per statement at 7 % VAT for the service period, and is recorded with its id', function () {
    Sleep::fake();
    $q3 = ($this->statement)(15.0283, ['2026-07', '2026-08', '2026-09']);
    Http::fake([LEXWARE.'invoices' => Http::response(['id' => LEXWARE_INVOICE_ID], 201)]);

    $this->actingAs($this->admin)->post(route('invoices.draft'), [
        'contact_id' => CONTACT_ID, 'contact_name' => 'Example Distribution GmbH',
        'service_from' => '2026-07-01', 'service_until' => '2026-08-31', 'introduction' => 'Supplier ID 4200',
        'statements' => [['id' => $q3->id, 'amount' => '9.20']],
    ])->assertSessionHasNoErrors();

    Http::assertSent(fn (Request $request): bool => $request->url() === LEXWARE.'invoices'
        && $request->hasHeader('Authorization', 'Bearer example-key')
        && $request['address'] === ['contactId' => CONTACT_ID]
        && $request['lineItems'] === [['type' => 'custom', 'name' => 'Royalty Statement 2026/Q3', 'quantity' => 1, 'unitName' => 'pauschal', 'unitPrice' => ['currency' => 'EUR', 'netAmount' => 9.2, 'taxRatePercentage' => 7]]]
        && $request['taxConditions'] === ['taxType' => 'net']
        && $request['shippingConditions'] === ['shippingType' => 'serviceperiod', 'shippingDate' => '2026-07-01T00:00:00.000+02:00', 'shippingEndDate' => '2026-08-31T00:00:00.000+02:00']
        && $request['introduction'] === 'Supplier ID 4200');
    expect(Invoice::query()->sole())->lexware_id->toBe(LEXWARE_INVOICE_ID)->status->toBe('draft')->lexware_contact_id->toBe(CONTACT_ID);
});

test('a draft Lexware may still have created is kept as failed, and a refused one is not kept', function () {
    Sleep::fake();
    $q3 = ($this->statement)(15.0283, ['2026-07', '2026-09']);
    $draft = fn () => $this->actingAs($this->admin)->post(route('invoices.draft'), [
        'contact_id' => CONTACT_ID, 'contact_name' => 'Example Distribution GmbH', 'service_from' => '2026-07-01', 'service_until' => '2026-09-30',
        'statements' => [['id' => $q3->id, 'amount' => '15.03']],
    ]);

    Http::fake([LEXWARE.'invoices' => Http::sequence()
        ->push(['message' => 'Validation failed for request', 'details' => [['field' => 'lineItems[0].unitName', 'message' => 'darf nicht leer sein']]], 406)
        ->push('Gateway Timeout', 504)]);
    $draft()->assertSessionHasErrors(['lexware' => 'Lexware Office rejected the draft (406): line 1, unit name: darf nicht leer sein']);
    expect(Invoice::query()->count())->toBe(0);

    $draft()->assertSessionHasErrors('lexware');
    // It keeps the statement billed, so no second draft is made for it before someone has looked in Lexware.
    expect(Invoice::query()->sole())->status->toBe('failed')->error->toContain('check your drafts there');
    ($this->page)()->assertInertia(fn (Assert $page) => $page->has('open', 0));
});

test('an invoice in Lexware Office is found with the statements its amount adds up to, and linked with the day it was paid', function () {
    Sleep::fake();
    $q4 = ($this->statement)(34.4596, ['2025-10', '2025-12']);
    $q1 = ($this->statement)(25.0186, ['2026-01', '2026-03']);
    ($this->statement)(21.1699, ['2026-04', '2026-06']);
    Http::fake([
        LEXWARE.'contacts*' => Http::response(['content' => [['id' => CONTACT_ID, 'company' => ['name' => 'Example Distribution GmbH']]]]),
        LEXWARE.'voucherlist*' => Http::response(['content' => [
            // 59.48 net for 2025 Q4 and 2026 Q1 together, plus 7 % VAT.
            ['id' => LEXWARE_INVOICE_ID, 'voucherNumber' => 'RE-2026-17', 'voucherDate' => '2026-05-04T00:00:00.000+02:00', 'voucherStatus' => 'paid', 'totalAmount' => 63.64, 'contactName' => 'Example Distribution GmbH'],
        ]]),
        LEXWARE.'invoices/'.LEXWARE_INVOICE_ID => Http::response([
            'voucherNumber' => 'RE-2026-17', 'voucherDate' => '2026-05-04T00:00:00.000+02:00', 'voucherStatus' => 'paid',
            'totalPrice' => ['totalNetAmount' => 59.48, 'totalGrossAmount' => 63.64], 'address' => ['contactId' => CONTACT_ID, 'name' => 'Example Distribution GmbH'],
        ]),
        LEXWARE.'payments/'.LEXWARE_INVOICE_ID => Http::response(['openAmount' => '0.00', 'paymentItems' => [['postingDate' => '2026-05-12T00:00:00.000+02:00', 'amount' => 63.64]]]),
    ]);

    ($this->page)(['search' => 'Example'])->assertInertia(fn (Assert $page) => $page
        ->missing('found')
        ->reloadOnly('found', fn (Assert $reload) => $reload
            ->where('found.contacts', [['id' => CONTACT_ID, 'name' => 'Example Distribution GmbH']])
            ->where('found.invoices.0.number', 'RE-2026-17')
            ->where('found.invoices.0.suggested', [$q4->id, $q1->id])));

    $this->post(route('invoices.link'), [
        'lexware_id' => LEXWARE_INVOICE_ID,
        'statements' => [['id' => $q4->id, 'amount' => '34.46'], ['id' => $q1->id, 'amount' => '25.02']],
    ])->assertSessionHasNoErrors();

    expect(Invoice::query()->sole())
        ->number->toBe('RE-2026-17')->status->toBe('paid')->net_total->toBe('59.48')
        ->and(Invoice::query()->sole()->paid_on->toDateString())->toBe('2026-05-12');
    $this->get(route('data-imports.show', $q1))->assertInertia(fn (Assert $page) => $page->where('invoicing.state', 'paid'));
});

test('Update from Lexware Office reads the number of a finalized draft and the day it was paid', function () {
    Sleep::fake();
    $q3 = ($this->statement)(15.0283, ['2026-07', '2026-09']);
    $invoice = Invoice::factory()->create(['label_id' => $this->label->id, 'lexware_id' => LEXWARE_INVOICE_ID, 'number' => null, 'status' => 'draft', 'net_total' => '15.03']);
    $invoice->statements()->attach($q3->id, ['amount' => '15.03']);
    Http::fake([
        LEXWARE.'invoices/'.LEXWARE_INVOICE_ID => Http::response(['voucherNumber' => 'RE-2026-31', 'voucherDate' => '2026-11-03T00:00:00.000+01:00', 'voucherStatus' => 'paid', 'totalPrice' => ['totalNetAmount' => 15.03], 'address' => ['name' => 'Example Distribution GmbH']]),
        LEXWARE.'payments/'.LEXWARE_INVOICE_ID => Http::response(['openAmount' => '0.00', 'paymentItems' => [['postingDate' => '2026-11-24T00:00:00.000+01:00']]]),
    ]);

    $this->actingAs($this->admin)->post(route('invoices.refresh'))->assertSessionHasNoErrors();

    expect($invoice->refresh())->number->toBe('RE-2026-31')->status->toBe('paid')
        ->and($invoice->issued_on->toDateString())->toBe('2026-11-03')
        ->and($invoice->paid_on->toDateString())->toBe('2026-11-24');
});

test('another label\'s invoice can neither be changed nor removed', function () {
    $other = Invoice::factory()->create();

    $this->actingAs($this->admin)->put(route('invoices.update', $other), ['paid_on' => '2026-11-25'])->assertNotFound();
    $this->delete(route('invoices.destroy', $other))->assertNotFound();

    expect($other->refresh()->paid_on)->toBeNull();
});
