<?php

use App\Enums\LabelRole;
use App\Models\Label;
use App\Models\Payee;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * An account with the payee role in the label of the payee, linked to it.
 */
function accountOfPayee(Payee $payee): User
{
    $user = User::factory()->create(['current_label_id' => $payee->label_id]);
    Label::query()->findOrFail($payee->label_id)->users()->attach($user, ['role' => LabelRole::Payee->value, 'payee_id' => $payee->id]);

    return $user;
}

beforeEach(function () {
    $this->travelTo('2026-12-06 09:00:00');
});

test('a payee sees what each of their labels has on file about them, and of nobody else', function () {
    $label = Label::factory()->create(['name' => 'Example Records']);
    $payee = Payee::factory()->create(['label_id' => $label->id, 'name' => 'Example Artist', 'legal_name' => 'Example Artist Ltd', 'payment_details' => 'Example Bank, account 111']);
    Payee::factory()->create(['label_id' => $label->id, 'legal_name' => 'Someone Else Ltd', 'payment_details' => 'Example Bank, account 999']);

    $this->actingAs(accountOfPayee($payee))->get(route('my-details.index'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('my-details/index')
            ->has('groups', 1)
            ->where('groups.0.label', ['id' => $label->id, 'name' => 'Example Records'])
            ->where('groups.0.details.name', 'Example Artist')
            ->where('groups.0.details.legal_name', 'Example Artist Ltd')
            ->where('groups.0.details.payment_details', 'Example Bank, account 111')
            ->where('groups.0.confirmed_on', null));
});

test('confirming saves the details, encrypts where the payee is paid, and a first entry is not held for a check', function () {
    $payee = Payee::factory()->create();

    $this->actingAs(accountOfPayee($payee))
        ->put(route('my-details.update', $payee->label_id), [
            'legal_name' => 'Example Artist Ltd', 'address' => "1 Example Street\n10115 Berlin", 'country' => 'de', 'vat_id' => 'DE000000000',
            'payment_details' => 'Example Bank, account 111',
        ])
        ->assertSessionHasNoErrors();

    $payee->refresh();

    expect($payee->only(['legal_name', 'address', 'country', 'vat_id', 'payment_details']))->toBe([
        'legal_name' => 'Example Artist Ltd', 'address' => "1 Example Street\n10115 Berlin", 'country' => 'DE', 'vat_id' => 'DE000000000',
        'payment_details' => 'Example Bank, account 111',
    ])
        ->and($payee->details_confirmed_at?->toDateString())->toBe('2026-12-06')
        ->and($payee->payment_details_changed_at)->toBeNull()
        ->and($payee->previous_payment_details)->toBeNull()
        ->and(DB::table('payees')->where('id', $payee->id)->value('payment_details'))->not->toContain('Example Bank');

    $this->actingAs(accountOfPayee($payee))->get(route('my-details.index'))
        ->assertInertia(fn (Assert $page) => $page->where('groups.0.confirmed_on', '2026-12-06'));
});

test('a change of where a payee is paid is held for the label with what was there before the first change', function () {
    $payee = Payee::factory()->create(['payment_details' => 'Example Bank, account 111']);
    $account = accountOfPayee($payee);

    $this->actingAs($account)->put(route('my-details.update', $payee->label_id), ['payment_details' => 'Other Bank, account 222'])->assertSessionHasNoErrors();
    $this->travelTo('2026-12-08 09:00:00');
    $this->actingAs($account)->put(route('my-details.update', $payee->label_id), ['payment_details' => 'Third Bank, account 333'])->assertSessionHasNoErrors();

    $payee->refresh();

    expect($payee->payment_details)->toBe('Third Bank, account 333')
        ->and($payee->previous_payment_details)->toBe('Example Bank, account 111')
        ->and($payee->payment_details_changed_at?->toDateString())->toBe('2026-12-08')
        ->and(DB::table('payees')->where('id', $payee->id)->value('previous_payment_details'))->not->toContain('Example Bank');
});

test('confirming again what is waiting for a check keeps the day of the change', function () {
    $payee = Payee::factory()->create(['payment_details' => 'Other Bank, account 222', 'previous_payment_details' => 'Example Bank, account 111', 'payment_details_changed_at' => '2026-11-01 10:00:00']);

    $this->actingAs(accountOfPayee($payee))->put(route('my-details.update', $payee->label_id), ['payment_details' => 'Other Bank, account 222'])->assertSessionHasNoErrors();

    expect($payee->refresh()->payment_details_changed_at?->toDateString())->toBe('2026-11-01')
        ->and($payee->previous_payment_details)->toBe('Example Bank, account 111');
});

test('nothing is held for a check when where the payee is paid stays the same', function (array $before, string $sent) {
    $payee = Payee::factory()->create($before);

    $this->actingAs(accountOfPayee($payee))->put(route('my-details.update', $payee->label_id), ['payment_details' => $sent])->assertSessionHasNoErrors();

    expect($payee->refresh()->payment_details_changed_at)->toBeNull()
        ->and($payee->previous_payment_details)->toBeNull()
        ->and($payee->payment_details)->toBe("Example Bank\naccount 111");
})->with([
    'confirmed as it is' => [['payment_details' => "Example Bank\naccount 111"], "Example Bank\naccount 111"],
    'with the line ends of another browser' => [['payment_details' => "Example Bank\naccount 111"], "Example Bank\r\naccount 111"],
    'put back to what was there before a change' => [
        ['payment_details' => 'Other Bank, account 222', 'previous_payment_details' => "Example Bank\naccount 111", 'payment_details_changed_at' => '2026-11-01 10:00:00'],
        "Example Bank\naccount 111",
    ],
]);

test('taking away where a payee is paid is a change too', function () {
    $payee = Payee::factory()->create(['payment_details' => 'Example Bank, account 111']);

    $this->actingAs(accountOfPayee($payee))->put(route('my-details.update', $payee->label_id), ['payment_details' => ''])->assertSessionHasNoErrors();

    expect($payee->refresh()->payment_details)->toBeNull()
        ->and($payee->previous_payment_details)->toBe('Example Bank, account 111')
        ->and($payee->payment_details_changed_at)->not->toBeNull();
});

test('nobody confirms details in a label they are not a linked payee of', function (Closure $who) {
    $payee = Payee::factory()->create(['legal_name' => 'Before']);

    $this->actingAs($who($payee))->put(route('my-details.update', $payee->label_id), ['legal_name' => 'After'])->assertNotFound();

    expect($payee->refresh()->legal_name)->toBe('Before')
        ->and($payee->details_confirmed_at)->toBeNull();
})->with([
    'an admin of the label' => [fn (Payee $payee): User => labelAdmin(Label::query()->findOrFail($payee->label_id))],
    'a payee account that is not linked' => [function (Payee $payee): User {
        $user = User::factory()->create(['current_label_id' => $payee->label_id]);
        Label::query()->findOrFail($payee->label_id)->users()->attach($user, ['role' => LabelRole::Payee->value, 'payee_id' => null]);

        return $user;
    }],
    'the payee of another label' => [fn (): User => accountOfPayee(Payee::factory()->create())],
]);

test('a payee of two payees in one label changes only their own', function () {
    $label = Label::factory()->create();
    $own = Payee::factory()->create(['label_id' => $label->id]);
    $other = Payee::factory()->create(['label_id' => $label->id, 'legal_name' => 'Someone Else Ltd']);

    $this->actingAs(accountOfPayee($own))->put(route('my-details.update', $label->id), ['legal_name' => 'Example Artist Ltd'])->assertSessionHasNoErrors();

    expect($own->refresh()->legal_name)->toBe('Example Artist Ltd')
        ->and($other->refresh()->legal_name)->toBe('Someone Else Ltd')
        ->and($other->details_confirmed_at)->toBeNull();
});

test('details that cannot be right are refused and nothing is confirmed', function (array $input, string $field) {
    $payee = Payee::factory()->create();

    $this->actingAs(accountOfPayee($payee))->put(route('my-details.update', $payee->label_id), $input)->assertSessionHasErrors($field);

    expect($payee->refresh()->details_confirmed_at)->toBeNull();
})->with([
    'a country that is no two-letter code' => [['country' => 'DEU'], 'country'],
    'payment details longer than a field takes' => [['payment_details' => str_repeat('1', 2001)], 'payment_details'],
]);

test('My statements says so until the details are confirmed', function () {
    $payee = Payee::factory()->create();
    $account = accountOfPayee($payee);

    $this->actingAs($account)->get(route('portal.index'))->assertInertia(fn (Assert $page) => $page->where('groups.0.details_confirmed', false));

    $payee->update(['details_confirmed_at' => now()]);

    $this->actingAs($account)->get(route('portal.index'))->assertInertia(fn (Assert $page) => $page->where('groups.0.details_confirmed', true));
});

test('a guest is sent to the login page instead of the details', function () {
    $this->get(route('my-details.index'))->assertRedirect(route('login'));
    $this->put(route('my-details.update', Label::factory()->create()->id), ['legal_name' => 'After'])->assertRedirect(route('login'));
});
