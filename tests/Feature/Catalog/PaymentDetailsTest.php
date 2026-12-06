<?php

use App\Enums\ApiAccess;
use App\Enums\LabelRole;
use App\Models\Label;
use App\Models\Payee;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * A payee who changed where they are paid, which the label has not checked yet.
 */
function payeeWithChangedPaymentDetails(?Label $label = null): Payee
{
    return Payee::factory()->create([
        'label_id' => $label->id ?? Label::factory(), 'name' => 'Example Payee',
        'payment_details' => 'Other Bank, account 222', 'previous_payment_details' => 'Example Bank, account 111', 'payment_details_changed_at' => '2026-12-01 10:00:00',
    ]);
}

test('an admin reads where a payee is paid, with what was there before a change', function () {
    $label = Label::factory()->create();
    $payee = payeeWithChangedPaymentDetails($label);

    $response = $this->actingAs(labelAdmin($label))->getJson(route('payees.payment-details.show', $payee))->assertOk()
        ->assertExactJson(['payment_details' => 'Other Bank, account 222', 'previous_payment_details' => 'Example Bank, account 111']);

    expect($response->headers->get('Cache-Control'))->toContain('no-store');
});

test('where a payee is paid is shown to nobody but an admin of the label', function () {
    $label = Label::factory()->create();
    $payee = payeeWithChangedPaymentDetails($label);
    $linked = User::factory()->create(['current_label_id' => $label->id]);
    $label->users()->attach($linked, ['role' => LabelRole::Payee->value, 'payee_id' => $payee->id]);

    $this->getJson(route('payees.payment-details.show', $payee))->assertUnauthorized();
    $this->actingAs($linked)->getJson(route('payees.payment-details.show', $payee))->assertForbidden();
    $this->actingAs(labelAdmin(Label::factory()->create()))->getJson(route('payees.payment-details.show', $payee))->assertNotFound();
    $this->actingAs($linked)->put(route('payees.payment-details.update', $payee), ['payment_details' => 'Thief Bank'])->assertForbidden();
    $this->actingAs($linked)->post(route('payees.payment-details.keep', $payee))->assertForbidden();
    $this->actingAs($linked)->post(route('payees.payment-details.restore', $payee))->assertForbidden();

    expect($payee->refresh()->payment_details)->toBe('Other Bank, account 222')
        ->and($payee->payment_details_changed_at)->not->toBeNull();
});

test('the pages of a payee say that payment details are on file and not what they are', function () {
    $label = Label::factory()->create();
    $payee = payeeWithChangedPaymentDetails($label);
    $payee->update(['details_confirmed_at' => '2026-12-01 10:00:00']);
    $admin = labelAdmin($label);

    $this->actingAs($admin)->get(route('payees.show', $payee))->assertOk()
        ->assertDontSee('account 222')->assertDontSee('account 111')
        ->assertInertia(fn (Assert $page) => $page
            ->where('payee.has_payment_details', true)
            ->where('payee.payment_details_changed_on', '2026-12-01')
            ->where('payee.details_confirmed_on', '2026-12-01')
            ->missing('payee.payment_details')
            ->missing('payee.previous_payment_details'));

    $this->actingAs($admin)->get(route('payees.index'))->assertOk()
        ->assertDontSee('account 222')->assertDontSee('account 111')
        ->assertInertia(fn (Assert $page) => $page->where('payees.data.0.has_payment_details', true)->missing('payees.data.0.payment_details'));
});

test('the API offers nothing about where a payee is paid', function () {
    $label = Label::factory()->create();
    $payee = payeeWithChangedPaymentDetails($label);
    $token = apiToken($label, ApiAccess::Write);

    withApiToken($token)->getJson("/api/v1/payees/{$payee->id}/payment-details")->assertNotFound();
    withApiToken($token)->putJson("/api/v1/payees/{$payee->id}/payment-details", ['payment_details' => 'Thief Bank'])->assertNotFound();
    withApiToken($token)->postJson("/api/v1/payees/{$payee->id}/payment-details/keep")->assertNotFound();
    withApiToken($token)->putJson("/api/v1/payees/{$payee->id}", ['name' => 'Example Payee', 'payment_details' => 'Thief Bank'])->assertOk();
    withApiToken($token)->getJson("/api/v1/payees/{$payee->id}")->assertOk()
        ->assertDontSee('account 222')->assertDontSee('account 111')
        ->assertJsonPath('payee.has_payment_details', true)
        ->assertJsonMissingPath('payee.payment_details');

    expect($payee->refresh()->payment_details)->toBe('Other Bank, account 222')
        ->and($payee->payment_details_changed_at)->not->toBeNull();
});

test('what the label enters itself is not held for a check and ends one that was waiting', function () {
    $label = Label::factory()->create();
    $payee = payeeWithChangedPaymentDetails($label);

    $this->actingAs(labelAdmin($label))->put(route('payees.payment-details.update', $payee), ['payment_details' => "Example Bank\r\naccount 333"])->assertSessionHasNoErrors();

    expect($payee->refresh()->payment_details)->toBe("Example Bank\naccount 333")
        ->and($payee->previous_payment_details)->toBeNull()
        ->and($payee->payment_details_changed_at)->toBeNull();
});

test('saving what the payee entered as it is leaves the change waiting for the check', function () {
    $label = Label::factory()->create();
    $payee = payeeWithChangedPaymentDetails($label);

    $this->actingAs(labelAdmin($label))->put(route('payees.payment-details.update', $payee), ['payment_details' => 'Other Bank, account 222'])->assertSessionHasNoErrors();

    expect($payee->refresh()->previous_payment_details)->toBe('Example Bank, account 111')
        ->and($payee->payment_details_changed_at)->not->toBeNull();
});

test('a change is settled by keeping the new details or putting the previous back', function (string $action, string $left) {
    $label = Label::factory()->create();
    $payee = payeeWithChangedPaymentDetails($label);

    $this->actingAs(labelAdmin($label))->post(route("payees.payment-details.{$action}", $payee))->assertSessionHasNoErrors();

    expect($payee->refresh()->payment_details)->toBe($left)
        ->and($payee->previous_payment_details)->toBeNull()
        ->and($payee->payment_details_changed_at)->toBeNull();
})->with([
    'keep' => ['keep', 'Other Bank, account 222'],
    'restore' => ['restore', 'Example Bank, account 111'],
]);

test('payment details longer than the field takes are refused', function () {
    $label = Label::factory()->create();
    $payee = Payee::factory()->create(['label_id' => $label->id]);

    $this->actingAs(labelAdmin($label))->put(route('payees.payment-details.update', $payee), ['payment_details' => str_repeat('1', 2001)])->assertSessionHasErrors('payment_details');

    expect($payee->refresh()->payment_details)->toBeNull();
});

test('a change waiting for a check is on the dashboard, in the payee list and on the period it is paid in', function () {
    $scenario = royaltyScenario();
    $scenario['payee']->update(['payment_details' => 'Other Bank, account 222', 'previous_payment_details' => 'Example Bank, account 111', 'payment_details_changed_at' => '2026-12-01 10:00:00']);
    Payee::factory()->create(['label_id' => $scenario['label']->id, 'payment_details' => 'Example Bank, account 444']);
    payeeWithChangedPaymentDetails();

    $this->actingAs($scenario['admin'])->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page->where('attention.payment_details_changed', 1));
    $this->actingAs($scenario['admin'])->get(route('payees.index', ['details_changed' => 1]))
        ->assertInertia(fn (Assert $page) => $page->has('payees.data', 1)->where('payees.data.0.id', $scenario['payee']->id)->where('filters.details_changed', true));
    $this->actingAs($scenario['admin'])->get(route('periods.show', $scenario['period']))
        ->assertInertia(fn (Assert $page) => $page->where('payees.0.payee_id', $scenario['payee']->id)->where('payees.0.payment_details_changed', true));

    $scenario['payee']->settlePaymentDetails(restore: false);

    $this->actingAs($scenario['admin'])->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page->where('attention.payment_details_changed', 0));
    $this->actingAs($scenario['admin'])->get(route('periods.show', $scenario['period']))
        ->assertInertia(fn (Assert $page) => $page->where('payees.0.payment_details_changed', false));
});
