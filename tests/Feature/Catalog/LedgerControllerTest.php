<?php

use App\Models\Contract;
use App\Models\ContractSplit;
use App\Models\Label;
use App\Models\Ledger;
use App\Models\Payee;
use App\Models\Period;
use App\Models\Transaction;
use Inertia\Testing\AssertableInertia as Assert;

test('the ledger list names the payees and contracts that book to each ledger once', function () {
    $label = Label::factory()->create();
    $ledger = Ledger::factory()->create(['label_id' => $label->id, 'name' => 'Example Ledger']);
    Ledger::factory()->create(['label_id' => $label->id, 'name' => 'Unused Ledger']);
    $payee = Payee::factory()->create(['label_id' => $label->id, 'name' => 'Example Payee']);
    $firstContract = Contract::factory()->create(['label_id' => $label->id, 'name' => 'Example Deal']);
    $secondContract = Contract::factory()->create(['label_id' => $label->id, 'name' => 'Sample Licence']);
    $first = ContractSplit::factory()->create(['contract_id' => $firstContract->id, 'payee_id' => $payee->id, 'ledger_id' => $ledger->id]);
    $second = ContractSplit::factory()->create(['contract_id' => $secondContract->id, 'payee_id' => $payee->id, 'ledger_id' => $ledger->id]);
    ContractSplit::factory()->create(['contract_id' => $secondContract->id, 'payee_id' => Payee::factory()->create(['label_id' => $label->id, 'name' => 'Second Payee'])]);
    ContractSplit::factory()->create();

    $this->actingAs(labelAdmin($label))
        ->get(route('ledgers.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('ledgers/index')
            ->has('ledgers', 2)
            ->where('ledgers.0', [
                'id' => $ledger->id,
                'name' => 'Example Ledger',
                'splits_count' => 2,
                'transfers_count' => 0,
                'payees' => [['id' => $payee->id, 'name' => 'Example Payee', 'balance' => null]],
                'contracts' => [['id' => $firstContract->id, 'name' => 'Example Deal'], ['id' => $secondContract->id, 'name' => 'Sample Licence']],
                'split_ids' => [$first->id, $second->id],
            ])
            // The label's splits to choose from, not another label's.
            ->has('splits', 3)
            ->where('splits.0.payee', 'Example Payee')
            ->where('splits.0.contract', 'Example Deal')
            ->where('splits.0.ledger_id', $ledger->id)
            ->where('ledgers.1.name', 'Unused Ledger')
            ->where('ledgers.1.splits_count', 0)
            ->where('ledgers.1.payees', [])
            ->where('ledgers.1.contracts', []));
});

test('a ledger with only an advance booked to it by hand shows the payee and what they owe on it', function () {
    $label = Label::factory()->create();
    $ledger = Ledger::factory()->create(['label_id' => $label->id, 'name' => 'Example Advance']);
    $payee = Payee::factory()->create(['label_id' => $label->id, 'name' => 'Example Artist']);
    Period::factory()->create(['label_id' => $label->id, 'name' => '2026 Q1', 'starts_on' => '2026-01-01', 'ends_on' => '2026-03-31']);
    Transaction::factory()->create(['label_id' => $label->id, 'type' => 'transfer', 'payee_id' => $payee->id, 'ledger_id' => $ledger->id, 'total' => '-500', 'converted_total' => '-500', 'paid_timestamp' => '2026-02-01']);

    $this->actingAs(labelAdmin($label))
        ->get(route('ledgers.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('balanceAt', '2026 Q1')
            ->where('ledgers.0.transfers_count', 1)
            ->where('ledgers.0.payees.0.name', 'Example Artist')
            ->where('ledgers.0.payees.0.balance', fn (string $balance) => (float) $balance === -500.0));
});

test('a ledger is created in the current label', function () {
    $label = Label::factory()->create();

    $this->actingAs(labelAdmin($label))
        ->from(route('ledgers.index'))
        ->post(route('ledgers.store'), ['name' => 'Example Ledger', 'label_id' => Label::factory()->create()->id])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('ledgers.index'));

    $this->assertDatabaseCount('ledgers', 1);
    $this->assertDatabaseHas('ledgers', ['label_id' => $label->id, 'name' => 'Example Ledger']);
});

test('a ledger cannot be created without a name', function () {
    $label = Label::factory()->create();

    $this->actingAs(labelAdmin($label))
        ->post(route('ledgers.store'), ['name' => ''])
        ->assertSessionHasErrors(['name' => 'The name field is required.']);

    $this->assertDatabaseCount('ledgers', 0);
});

test('a ledger is renamed', function () {
    $label = Label::factory()->create();
    $ledger = Ledger::factory()->create(['label_id' => $label->id, 'name' => 'Example Ledger']);

    $this->actingAs(labelAdmin($label))
        ->from(route('ledgers.index'))
        ->put(route('ledgers.update', $ledger->id), ['name' => 'Renamed Ledger'])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('ledgers.index'))
        ->assertInertiaFlash('toast.message', 'Ledger saved.');

    $this->assertDatabaseHas('ledgers', ['id' => $ledger->id, 'name' => 'Renamed Ledger']);
});

test('a ledger cannot be renamed to nothing', function () {
    $label = Label::factory()->create();
    $ledger = Ledger::factory()->create(['label_id' => $label->id, 'name' => 'Example Ledger']);

    $this->actingAs(labelAdmin($label))
        ->put(route('ledgers.update', $ledger->id), ['name' => ''])
        ->assertSessionHasErrors('name');

    $this->assertDatabaseHas('ledgers', ['id' => $ledger->id, 'name' => 'Example Ledger']);
});

test('deleting a ledger keeps its splits without a ledger', function () {
    $label = Label::factory()->create();
    $ledger = Ledger::factory()->create(['label_id' => $label->id]);
    $split = ContractSplit::factory()->create([
        'contract_id' => Contract::factory()->create(['label_id' => $label->id]),
        'payee_id' => Payee::factory()->create(['label_id' => $label->id]),
        'ledger_id' => $ledger->id,
    ]);

    $this->actingAs(labelAdmin($label))
        ->from(route('ledgers.index'))
        ->delete(route('ledgers.destroy', $ledger->id))
        ->assertRedirect(route('ledgers.index'));

    $this->assertModelMissing($ledger);
    $this->assertDatabaseHas('contract_splits', ['id' => $split->id, 'ledger_id' => null]);
});

test('a ledger takes the splits ticked for it, gives back those no longer ticked, and leaves another label\'s alone', function () {
    $label = Label::factory()->create();
    $contract = Contract::factory()->create(['label_id' => $label->id]);
    [$first, $second] = ContractSplit::factory()->count(2)->create(['contract_id' => $contract->id, 'payee_id' => Payee::factory()->create(['label_id' => $label->id])]);
    $foreign = ContractSplit::factory()->create();

    $this->actingAs(labelAdmin($label))->post(route('ledgers.store'), ['name' => 'Album A advance', 'splits' => ['', $first->id, $foreign->id]])->assertSessionHasNoErrors();
    $ledger = Ledger::query()->sole();

    expect($first->refresh()->ledger_id)->toBe($ledger->id)
        ->and($second->refresh()->ledger_id)->toBeNull()
        ->and($foreign->refresh()->ledger_id)->toBeNull();

    // Renamed without a choice sent, the splits stay; with the empty one only, none is left.
    $this->put(route('ledgers.update', $ledger), ['name' => 'Album A'])->assertSessionHasNoErrors();
    expect($first->refresh()->ledger_id)->toBe($ledger->id);

    $this->put(route('ledgers.update', $ledger), ['name' => 'Album A', 'splits' => ['', $second->id]])->assertSessionHasNoErrors();
    expect($first->refresh()->ledger_id)->toBeNull()->and($second->refresh()->ledger_id)->toBe($ledger->id);
});
