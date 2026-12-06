<?php

use App\Models\DataImport;
use App\Models\Invoice;
use App\Models\Label;
use App\Models\Payout;
use App\Models\Period;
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
    // A Rightz Audio statement, named for its period as in "Rightz.Audio - 2026_H1 - Master Right".
    $this->rightz = fn (float $total, string $period): DataImport => tap(
        DataImport::factory()->create(['label_id' => $this->label->id, 'importer' => 'rightz-audio', 'total' => $total]),
        fn (DataImport $import) => Transaction::factory()->create([
            'label_id' => $this->label->id, 'data_import_id' => $import->id, 'raw_data' => ['Statement Name' => "Rightz.Audio - {$period} - Master Right"],
        ]),
    );
    $this->page = fn (array $query = []) => $this->actingAs($this->admin)->get(route('invoices.index', $query));
});

test('the statements a distributor pays only against an invoice are listed until they are invoiced', function () {
    ($this->statement)(52.6001, ['2024-04', '2024-05', '2024-06']);
    ($this->statement)(30, importer: 'infinite-catalog', metadata: ['source' => 'Zebralution']);
    ($this->statement)(40, importer: 'infinite-catalog', metadata: ['source' => 'Zebralution (Legacy - pre-2024Q1)']);
    ($this->statement)(10, ['2024-04'], importer: 'bandcamp');
    ($this->statement)(8, importer: 'infinite-catalog', metadata: ['source' => 'bandcamp']);
    ($this->rightz)(70.7446, '2026_H1');

    ($this->page)()->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('invoices/index')
        ->has('open', 4)
        ->where('open.0.label', '2026/H1')
        ->where('open.0.service', 'Rightz Audio')
        ->where('open.0.from', '2026-01-01')
        ->where('open.0.until', '2026-06-30')
        ->where('open.1.label', '2024/Q2')
        ->where('open.1.service', 'Zebralution')
        ->where('open.1.until', '2024-06-30')
        ->where('open.1.remaining', '52.60')
        ->where('open.1.state', 'not_invoiced')
        ->where('open.2.total', '30.00')
        ->where('open.3.total', '40.00'));

    $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page->where('attention.uninvoiced', 4));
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
        ->where('invoices.data.0.net_total', '61.80'));

    $this->post(route('invoices.store'), [
        // Zebralution's split of 15.0283: 9.20 and 5.82, a cent short of the rounded total.
        'number' => 'RE-2', 'paid_on' => '2026-11-20',
        'statements' => [['id' => $q3->id, 'amount' => '5.82']],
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
        'service_from' => '2026-07-01', 'service_until' => '2026-08-31', 'note' => "AccountNr: 9000\nSupplier ID: 4200",
        'statements' => [['id' => $q3->id, 'amount' => '9.20']],
    ])->assertSessionHasNoErrors();

    Http::assertSent(fn (Request $request): bool => $request->url() === LEXWARE.'invoices'
        && $request->hasHeader('Authorization', 'Bearer example-key')
        && $request['address'] === ['contactId' => CONTACT_ID]
        && $request['lineItems'] === [[
            'type' => 'custom',
            'name' => 'Lizenzabrechnung 2026-Q3 (07+08/2026)',
            'description' => "Periode: 2026/Q3, Leistungszeitraum 07+08/2026\nAccountNr: 9000\nSupplier ID: 4200",
            'quantity' => 1, 'unitName' => 'Stück',
            'unitPrice' => ['currency' => 'EUR', 'netAmount' => 9.2, 'taxRatePercentage' => 7],
        ]]
        && $request['taxConditions'] === ['taxType' => 'net']
        && $request['shippingConditions'] === ['shippingType' => 'serviceperiod', 'shippingDate' => '2026-07-01T00:00:00.000+02:00', 'shippingEndDate' => '2026-08-31T00:00:00.000+02:00']
        && str_starts_with($request['remark'], '7% USt gem. § 12 Abs. 2 Nr. 7c UStG')
        && ! isset($request['introduction']));
    // The next draft offers the same text under its lines.
    ($this->page)()->assertInertia(fn (Assert $page) => $page->where('lexware.note', "AccountNr: 9000\nSupplier ID: 4200"));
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

test('invoices in Lexware Office are found with the statements their service period and amount bill, and linked with the day they were paid', function () {
    Sleep::fake();
    $q1 = ($this->statement)(25.0186, ['2026-01', '2026-03']);
    $q2 = ($this->statement)(21.1699, ['2026-04', '2026-06']);
    $q3 = ($this->statement)(15.0283, ['2026-07', '2026-09']);
    // Same months as Q1 and Q2, but Rightz Audio's: not billed by an invoice to Zebralution.
    $h1 = ($this->rightz)(70.7446, '2026_H1');
    $rightz = '44444444-4444-4444-8444-444444444444';
    $both = '33333333-3333-4333-8333-333333333333';
    $invoice = fn (string $number, float $net, string $from, string $until, string $status = 'open', string $customer = 'Zebralution GmbH') => [
        'voucherNumber' => $number, 'voucherDate' => '2026-11-18T00:00:00.000+01:00', 'voucherStatus' => $status,
        'totalPrice' => ['totalNetAmount' => $net, 'totalGrossAmount' => round($net * 1.07, 2)], 'address' => ['contactId' => CONTACT_ID, 'name' => $customer],
        'shippingConditions' => ['shippingType' => 'serviceperiod', 'shippingDate' => "{$from}T00:00:00.000+01:00", 'shippingEndDate' => "{$until}T00:00:00.000+02:00"],
    ];
    Http::fake([
        LEXWARE.'contacts*' => Http::response(['content' => [['id' => CONTACT_ID, 'company' => ['name' => 'Zebralution GmbH']]]]),
        LEXWARE.'voucherlist*' => Http::response(['content' => [
            ['id' => $both, 'voucherNumber' => 'RE15401', 'voucherDate' => '2026-11-18T00:00:00.000+01:00', 'voucherStatus' => 'paid', 'totalAmount' => 49.42, 'contactName' => 'Zebralution GmbH'],
            ['id' => LEXWARE_INVOICE_ID, 'voucherNumber' => 'RE15402', 'voucherDate' => '2026-11-18T00:00:00.000+01:00', 'voucherStatus' => 'open', 'totalAmount' => 9.84, 'contactName' => 'Zebralution GmbH'],
            ['id' => $rightz, 'voucherNumber' => 'RE15214', 'voucherDate' => '2026-09-03T00:00:00.000+02:00', 'voucherStatus' => 'open', 'totalAmount' => 75.69, 'contactName' => 'rightz.audio GmbH'],
        ]]),
        LEXWARE.'invoices/'.$rightz => Http::response($invoice('RE15214', 70.74, '2026-01-01', '2026-06-30', customer: 'rightz.audio GmbH')),
        LEXWARE.'invoices/'.$both => Http::response($invoice('RE15401', 46.19, '2026-01-01', '2026-06-30', 'paid')),
        LEXWARE.'invoices/'.LEXWARE_INVOICE_ID => Http::response($invoice('RE15402', 9.20, '2026-07-01', '2026-08-31')),
        LEXWARE.'payments/'.$both => Http::response(['openAmount' => '0.00', 'paymentItems' => [['postingDate' => '2026-11-27T00:00:00.000+01:00', 'amount' => 49.42]]]),
    ]);

    ($this->page)(['service' => 'zebralution'])->assertInertia(fn (Assert $page) => $page
        ->missing('found')
        ->reloadOnly('found', fn (Assert $reload) => $reload
            ->where('found.contacts', [['id' => CONTACT_ID, 'name' => 'Zebralution GmbH']])
            // January to June bills Q1 and Q2 in full; July and August bill part of Q3.
            ->where('found.invoices.0.suggested', [['id' => $q1->id, 'amount' => '25.02'], ['id' => $q2->id, 'amount' => '21.17']])
            ->where('found.invoices.1.suggested', [['id' => $q3->id, 'amount' => '9.20']])
            // The same half year, to Rightz Audio under the name Lexware gives it.
            ->where('found.invoices.2.suggested', [['id' => $h1->id, 'amount' => '70.74']])));
    // Zebralution's customers are found by its name, Rightz Audio's by "Rightz", which also matches rightz.audio GmbH.
    ($this->page)(['service' => 'rightz-audio'])->assertInertia(fn (Assert $page) => $page->reloadOnly('found', fn (Assert $reload) => $reload->where('found.service', 'rightz-audio')));
    Http::assertSent(fn (Request $request): bool => str_starts_with($request->url(), LEXWARE.'contacts') && $request['name'] === 'Zebralution');
    Http::assertSent(fn (Request $request): bool => str_starts_with($request->url(), LEXWARE.'contacts') && $request['name'] === 'Rightz');

    $this->post(route('invoices.link'), [
        'lexware_id' => $both,
        'statements' => [['id' => $q1->id, 'amount' => '25.02'], ['id' => $q2->id, 'amount' => '21.17']],
    ])->assertSessionHasNoErrors();

    $linked = Invoice::query()->where('lexware_id', $both)->sole();
    expect($linked)->number->toBe('RE15401')->status->toBe('paid')->net_total->toBe('46.19')
        ->and($linked->paid_on->toDateString())->toBe('2026-11-27');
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

test('a statement counts from the day its invoice is paid and in no period before, unless the label turns that off', function () {
    $paidOn = fn (DataImport $import): ?string => Transaction::query()->withoutGlobalScopes()->where('data_import_id', $import->id)->sole()->paid_timestamp?->toDateString();
    // Paid out already: a payout on the period its paid date lies in, 2026 Q1.
    Payout::factory()->create(['label_id' => $this->label->id, 'period_id' => Period::factory()->create(['label_id' => $this->label->id])->id]);
    $paidOut = ($this->statement)(30, ['2025-10']);
    $q1 = ($this->statement)(25.02, ['2026-01']);
    Transaction::query()->withoutGlobalScopes()->where('data_import_id', $q1->id)->update(['paid_timestamp' => '2026-04-25']);

    $this->actingAs($this->admin)->post(route('invoices.store'), ['statements' => [['id' => $q1->id, 'amount' => '25.02']]])->assertSessionHasNoErrors();

    expect($paidOn($q1))->toBeNull()->and($paidOn($paidOut))->toBe('2026-01-15');
    $this->get(route('data-imports.show', $q1))->assertInertia(fn (Assert $page) => $page->where('invoicing.counts_from', null));

    $this->travel(5)->seconds();
    $this->put(route('invoices.update', Invoice::query()->sole()), ['paid_on' => '2026-12-03'])->assertSessionHasNoErrors();

    expect($paidOn($q1))->toBe('2026-12-03')
        // The line says that it changed: what is kept of the lines for the reports goes by that.
        ->and(Transaction::query()->withoutGlobalScopes()->where('data_import_id', $q1->id)->sole()->updated_at->toDateTimeString())->toBe(now()->toDateTimeString());

    $this->put(route('label-settings.update'), ['name' => $this->label->name, 'currency' => 'EUR', 'hold_until_invoice_paid' => false])->assertSessionHasNoErrors();

    expect($paidOn($q1))->toBe('2026-04-25')->and($paidOn($paidOut))->toBe('2026-01-15');
});

test('another label\'s invoice can neither be changed nor removed', function () {
    $other = Invoice::factory()->create();

    $this->actingAs($this->admin)->put(route('invoices.update', $other), ['paid_on' => '2026-11-25'])->assertNotFound();
    $this->delete(route('invoices.destroy', $other))->assertNotFound();

    expect($other->refresh()->paid_on)->toBeNull();
});

test('lines of a statement that lie in a settled period stay, and the other lines still follow its invoice', function () {
    Payout::factory()->create(['label_id' => $this->label->id, 'period_id' => Period::factory()->create(['label_id' => $this->label->id])->id]);
    $statement = ($this->statement)(25.02, ['2026-01', '2026-02']);
    [$settled, $held] = Transaction::query()->withoutGlobalScopes()->where('data_import_id', $statement->id)->orderBy('id')->get();
    $settled->update(['paid_timestamp' => '2026-01-15']);
    $held->update(['paid_timestamp' => null]);

    $this->actingAs($this->admin)->post(route('invoices.store'), ['paid_on' => '2026-12-03', 'statements' => [['id' => $statement->id, 'amount' => '25.02']]])->assertSessionHasNoErrors();

    expect($settled->refresh()->paid_timestamp->toDateString())->toBe('2026-01-15')
        ->and($held->refresh()->paid_timestamp->toDateString())->toBe('2026-12-03');
});

test('a deleted import is no statement to invoice and its invoices bill nothing of it any more', function () {
    $statement = ($this->statement)(25.02, ['2026-01']);
    $other = ($this->statement)(15.03, ['2026-04']);
    $this->actingAs($this->admin)->post(route('invoices.store'), ['statements' => [['id' => $statement->id, 'amount' => '25.02']]])->assertSessionHasNoErrors();

    $this->delete(route('data-imports.destroy', $statement))->assertRedirect();

    expect($statement->refresh())->status->value->toBe('deleted')->transactions_count->toBe(0)
        ->and((float) $statement->total)->toBe(0.0)
        ->and(Invoice::query()->sole()->statements()->count())->toBe(0);
    ($this->page)()->assertInertia(fn (Assert $page) => $page->has('open', 1)->where('open.0.id', $other->id));
    $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page->where('attention.uninvoiced', 1));
    $this->get(route('data-imports.show', $statement))->assertInertia(fn (Assert $page) => $page->where('invoicing', null)->where('import.status', 'deleted'));
});

test('Update from Lexware Office goes on past an invoice it cannot read and says how many it could not', function () {
    Sleep::fake();
    $gone = '55555555-5555-4555-8555-555555555555';
    $q2 = ($this->statement)(21.17, ['2026-04']);
    $q3 = ($this->statement)(15.03, ['2026-07']);
    $missing = Invoice::factory()->create(['label_id' => $this->label->id, 'lexware_id' => $gone, 'status' => 'open', 'net_total' => '21.17']);
    $missing->statements()->attach($q2->id, ['amount' => '21.17']);
    $found = Invoice::factory()->create(['label_id' => $this->label->id, 'lexware_id' => LEXWARE_INVOICE_ID, 'status' => 'open', 'net_total' => '15.03']);
    $found->statements()->attach($q3->id, ['amount' => '15.03']);
    Http::fake([
        LEXWARE.'invoices/'.$gone => Http::response(['message' => 'Not found'], 404),
        LEXWARE.'invoices/'.LEXWARE_INVOICE_ID => Http::response(['voucherNumber' => 'RE-2026-32', 'voucherDate' => '2026-11-03T00:00:00.000+01:00', 'voucherStatus' => 'paid', 'totalPrice' => ['totalNetAmount' => 15.03], 'address' => ['name' => 'Example Distribution GmbH']]),
        LEXWARE.'payments/'.LEXWARE_INVOICE_ID => Http::response(['openAmount' => '0.00', 'paymentItems' => [['postingDate' => '2026-11-24T00:00:00.000+01:00']]]),
    ]);

    $this->actingAs($this->admin)->post(route('invoices.refresh'))->assertSessionHasNoErrors()->assertInertiaFlash('toast.type', 'warning');

    expect($missing->refresh()->error)->not->toBeNull()
        ->and($found->refresh())->status->toBe('paid')->error->toBeNull()
        ->and(Transaction::query()->withoutGlobalScopes()->where('data_import_id', $q3->id)->sole()->paid_timestamp->toDateString())->toBe('2026-11-24');
});

test('an invoice from Lexware Office is edited by hand only without a connection or when it was paid without a day', function () {
    $paidOnly = Invoice::factory()->create(['label_id' => $this->label->id, 'lexware_id' => LEXWARE_INVOICE_ID, 'status' => 'open', 'number' => 'RE-1']);

    $this->actingAs($this->admin)->put(route('invoices.update', $paidOnly), ['paid_on' => '2026-11-25'])->assertForbidden();

    $paidOnly->update(['status' => 'paid', 'paid_on' => null]);
    $this->put(route('invoices.update', $paidOnly), ['number' => 'changed'])->assertSessionHasErrors('paid_on');
    $this->put(route('invoices.update', $paidOnly), ['number' => 'changed', 'paid_on' => '2026-11-25'])->assertSessionHasNoErrors();

    expect($paidOnly->refresh())->number->toBe('RE-1')->status->toBe('paid')->and($paidOnly->paid_on->toDateString())->toBe('2026-11-25');

    $this->label->update(['lexware_key' => null]);
    $open = Invoice::factory()->create(['label_id' => $this->label->id, 'lexware_id' => '66666666-6666-4666-8666-666666666666', 'status' => 'draft']);
    $this->put(route('invoices.update', $open), ['number' => 'RE-2'])->assertSessionHasNoErrors();

    expect($open->refresh())->number->toBe('RE-2')->status->toBe('draft');
});

test('editing a failed draft clears its error', function () {
    $failed = Invoice::factory()->create(['label_id' => $this->label->id, 'status' => 'failed', 'error' => 'Lexware Office did not answer; check your drafts there.']);

    $this->actingAs($this->admin)->put(route('invoices.update', $failed), ['number' => 'RE-3'])->assertSessionHasNoErrors();

    expect($failed->refresh())->status->toBe('open')->error->toBeNull();
});

test('an invoice is not linked to statements that add up to more than it bills', function () {
    Sleep::fake();
    $q2 = ($this->statement)(21.1699, ['2026-04']);
    Http::fake([
        LEXWARE.'invoices/'.LEXWARE_INVOICE_ID => Http::response(['voucherNumber' => 'RE15402', 'voucherDate' => '2026-11-18T00:00:00.000+01:00', 'voucherStatus' => 'open', 'totalPrice' => ['totalNetAmount' => 9.20], 'address' => ['contactId' => CONTACT_ID, 'name' => 'Zebralution GmbH']]),
    ]);

    $this->actingAs($this->admin)->post(route('invoices.link'), ['lexware_id' => LEXWARE_INVOICE_ID, 'statements' => [['id' => $q2->id, 'amount' => '21.17']]])
        ->assertSessionHasErrors('statements');
    expect(Invoice::query()->count())->toBe(0);

    $this->post(route('invoices.link'), ['lexware_id' => LEXWARE_INVOICE_ID, 'statements' => [['id' => $q2->id, 'amount' => '9.20']]])->assertSessionHasNoErrors();
    expect(Invoice::query()->count())->toBe(1);
});

test('the invoices are paged and sort by date, status and the day they were paid', function () {
    $dates = ['2026-01-10' => null, '2026-02-10' => '2026-12-01', '2026-03-10' => '2026-11-01'];

    foreach ($dates as $issued => $paid) {
        Invoice::factory()->create(['label_id' => $this->label->id, 'issued_on' => $issued, 'paid_on' => $paid, 'status' => $paid === null ? 'open' : 'paid']);
    }

    ($this->page)()->assertInertia(fn (Assert $page) => $page->where('invoices.total', 3)->where('invoices.data.0.issued_on', '2026-03-10'));
    ($this->page)(['invoices_sort' => 'paid_on', 'invoices_direction' => 'desc'])->assertInertia(fn (Assert $page) => $page
        ->where('invoices.data.0.paid_on', '2026-12-01')->where('invoices.data.2.paid_on', null)->where('filters.invoices_sort', 'paid_on'));
});
