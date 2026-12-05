<?php

use App\Enums\LabelRole;
use App\Models\Contract;
use App\Models\ContractSplit;
use App\Models\Label;
use App\Models\Payee;
use App\Models\Territory;
use App\Models\User;
use App\Notifications\LabelInvitation;
use App\Support\ImprintExample;
use App\Support\PrivacyPolicyExample;
use Inertia\Testing\AssertableInertia as Assert;

test('the label settings page shows the stored settings and territories', function () {
    $label = Label::factory()->create([
        'name' => 'Example Records', 'currency' => 'EUR', 'contact_email' => 'office@example.com',
        'accounts_mechanicals' => true, 'accounts_ppd' => false, 'accounts_reserves' => true,
    ]);
    $second = Territory::factory()->create(['label_id' => $label->id, 'name' => 'Nordics', 'countries' => ['SE', 'NO']]);
    $first = Territory::factory()->create(['label_id' => $label->id, 'name' => 'GSA', 'countries' => ['DE', 'AT', 'CH']]);
    Territory::factory()->create(['label_id' => Label::factory(), 'name' => 'Foreign']);

    $this->actingAs(labelAdmin($label))
        ->get(route('label-settings.edit'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('settings/label')
            ->where('settings', [
                'name' => 'Example Records', 'currency' => 'EUR', 'contact_email' => 'office@example.com',
                'accounts_mechanicals' => true, 'accounts_ppd' => false, 'accounts_reserves' => true, 'hold_until_invoice_paid' => true,
            ])
            ->where('territories', [
                ['id' => $first->id, 'name' => 'GSA', 'countries' => ['DE', 'AT', 'CH'], 'delete_block' => null],
                ['id' => $second->id, 'name' => 'Nordics', 'countries' => ['SE', 'NO'], 'delete_block' => null],
            ]));
});

test('the label settings can be saved', function () {
    $label = Label::factory()->create(['name' => 'Old name', 'currency' => 'EUR']);
    $other = Label::factory()->create(['name' => 'Other label', 'currency' => 'EUR']);

    $this->actingAs(labelAdmin($label))
        ->from(route('label-settings.edit'))
        ->put(route('label-settings.update'), [
            'name' => 'Example Records', 'currency' => 'usd', 'contact_email' => 'office@example.com',
            'accounts_mechanicals' => true, 'accounts_ppd' => true, 'accounts_reserves' => false,
        ])
        ->assertRedirect(route('label-settings.edit'))
        ->assertSessionHasNoErrors()
        ->assertInertiaFlash('toast.message', 'Label settings saved.');

    $label->refresh();

    expect($label->name)->toBe('Example Records')
        ->and($label->currency)->toBe('USD')
        ->and($label->contact_email)->toBe('office@example.com')
        ->and($label->accounts_mechanicals)->toBeTrue()
        ->and($label->accounts_ppd)->toBeTrue()
        ->and($label->accounts_reserves)->toBeFalse();
    $this->assertDatabaseHas('labels', ['id' => $other->id, 'name' => 'Other label', 'currency' => 'EUR']);
});

test('the label settings leave what lives on the connections page alone', function () {
    $label = Label::factory()->create([
        'name' => 'Example Records', 'currency' => 'EUR', 'airplay_markets' => ['FR'],
        'importer_settings' => ['bandcamp' => ['disable_fee' => true, 'exclude_physical' => true]],
        'delivery_settings' => ['distributors' => ['zebralution' => false], 'zebralution' => ['number' => '1100a1', 'origin_country' => 'DE', 'price_group' => 30, 'work_rights' => 'copyright expired']],
    ]);
    $before = [$label->importer_settings, $label->delivery_settings, $label->airplay_markets];

    $this->actingAs(labelAdmin($label))
        ->put(route('label-settings.update'), [
            'name' => 'Example Records', 'currency' => 'EUR',
            // What an old form or a forged request could still send.
            'bandcamp_disable_fee' => false, 'airplay_markets' => 'de', 'distributors' => ['zebralution' => '1'], 'zebralution_number' => 'other',
        ])
        ->assertSessionHasNoErrors();

    $label->refresh();

    expect([$label->importer_settings, $label->delivery_settings, $label->airplay_markets])->toBe($before);
});

test('the label settings page no longer carries the services', function () {
    $this->actingAs(labelAdmin(Label::factory()->create()))->get(route('label-settings.edit'))
        ->assertInertia(fn (Assert $page) => $page->missing('distributors')->missing('zebralutionWorkRights')->missing('settings.airplay_markets')->missing('settings.bandcamp_disable_fee'));
});

test('invalid label settings are rejected', function (string $field, mixed $value) {
    $label = Label::factory()->create(['name' => 'Example Records', 'currency' => 'EUR']);

    $this->actingAs(labelAdmin($label))
        ->put(route('label-settings.update'), ['name' => 'Changed', 'currency' => 'USD', $field => $value])
        ->assertSessionHasErrors($field);

    $this->assertDatabaseHas('labels', ['id' => $label->id, 'name' => 'Example Records', 'currency' => 'EUR']);
})->with([
    'empty name' => ['name', ''],
    'name above 255 characters' => ['name', str_repeat('a', 256)],
    'empty currency' => ['currency', ''],
    'currency with four letters' => ['currency', 'EURO'],
    'currency with digits' => ['currency', 'E1R'],
    'contact address that is no email' => ['contact_email', 'office'],
    'flag that is no boolean' => ['accounts_ppd', 'maybe'],
]);

test('the slug of a label cannot be changed through the settings', function () {
    $label = Label::factory()->create(['slug' => 'example-records']);

    $this->actingAs(labelAdmin($label))
        ->put(route('label-settings.update'), ['name' => 'Example Records', 'currency' => 'EUR', 'slug' => 'hijacked'])
        ->assertSessionHasNoErrors();

    $this->assertDatabaseHas('labels', ['id' => $label->id, 'slug' => 'example-records']);
});

test('a territory is stored with its country codes split, upper-cased and deduplicated', function () {
    $label = Label::factory()->create();

    $this->actingAs(labelAdmin($label))
        ->from(route('label-settings.edit'))
        ->post(route('territories.store'), ['name' => 'GSA', 'countries' => 'de, at ch;DE'])
        ->assertRedirect(route('label-settings.edit'))
        ->assertSessionHasNoErrors()
        ->assertInertiaFlash('toast.message', 'Territory created.');

    $territory = Territory::query()->withoutGlobalScopes()->sole();

    expect($territory->label_id)->toBe($label->id)
        ->and($territory->name)->toBe('GSA')
        ->and($territory->countries)->toBe(['DE', 'AT', 'CH']);
});

test('a territory is renamed and given other countries, but only one of the label', function () {
    $label = Label::factory()->create();
    $territory = Territory::factory()->create(['label_id' => $label->id, 'name' => 'GSA', 'countries' => ['DE', 'AT']]);
    $foreign = Territory::factory()->create(['name' => 'Elsewhere']);

    $this->actingAs(labelAdmin($label))
        ->put(route('territories.update', $territory->id), ['name' => 'DACH', 'countries' => 'de at ch li'])
        ->assertSessionHasNoErrors();

    expect($territory->refresh()->only(['name', 'countries']))->toBe(['name' => 'DACH', 'countries' => ['DE', 'AT', 'CH', 'LI']]);

    $this->put(route('territories.update', $foreign->id), ['name' => 'Taken', 'countries' => 'de'])->assertNotFound();
});

test('a territory with invalid input is rejected', function (array $input, string $error) {
    $label = Label::factory()->create();

    $this->actingAs(labelAdmin($label))
        ->post(route('territories.store'), ['name' => 'GSA', 'countries' => 'de, at', ...$input])
        ->assertSessionHasErrors($error);

    $this->assertDatabaseCount('territories', 0);
})->with([
    'code with three letters' => [['countries' => 'deu'], 'countries.0'],
    'code with a digit' => [['countries' => 'de, a1'], 'countries.1'],
    'no codes' => [['countries' => ''], 'countries'],
    'only separators' => [['countries' => ' , ; '], 'countries'],
    'no name' => [['name' => ''], 'name'],
]);

test('a territory can be deleted', function () {
    $label = Label::factory()->create();
    $territory = Territory::factory()->create(['label_id' => $label->id]);

    $this->actingAs(labelAdmin($label))
        ->from(route('label-settings.edit'))
        ->delete(route('territories.destroy', $territory->id))
        ->assertRedirect(route('label-settings.edit'))
        ->assertInertiaFlash('toast.message', 'Territory deleted.');

    $this->assertModelMissing($territory);
});

test('a territory that splits refer to is kept', function () {
    $label = Label::factory()->create();
    $territory = Territory::factory()->create(['label_id' => $label->id]);
    $split = ContractSplit::factory()->create([
        'contract_id' => Contract::factory()->create(['label_id' => $label->id]),
        'payee_id' => Payee::factory()->create(['label_id' => $label->id]),
        'territory_id' => $territory->id,
    ]);

    $this->actingAs(labelAdmin($label))
        ->from(route('label-settings.edit'))
        ->delete(route('territories.destroy', $territory->id))
        ->assertRedirect(route('label-settings.edit'))
        ->assertInertiaFlash('toast.message', 'This territory is used by contract splits. Change those splits first.');

    $this->assertModelExists($territory);
    expect($split->refresh()->territory_id)->toBe($territory->id);
});

test('a territory of another label cannot be deleted', function () {
    $label = Label::factory()->create();
    $foreign = Territory::factory()->create(['label_id' => Label::factory()]);

    $this->actingAs(labelAdmin($label))->delete(route('territories.destroy', $foreign->id))->assertNotFound();

    $this->assertModelExists($foreign);
});

test('a payee cannot reach the label settings', function () {
    $label = Label::factory()->create(['name' => 'Example Records']);
    $payee = Payee::factory()->create(['label_id' => $label->id]);
    $territory = Territory::factory()->create(['label_id' => $label->id]);
    $user = User::factory()->create(['current_label_id' => $label->id]);
    $label->users()->attach($user, ['role' => LabelRole::Payee->value, 'payee_id' => $payee->id]);

    $this->actingAs($user)->get(route('label-settings.edit'))->assertRedirect(route('portal.index'));
    $this->actingAs($user)->put(route('label-settings.update'), ['name' => 'Hijacked', 'currency' => 'USD'])->assertForbidden();
    $this->actingAs($user)->post(route('territories.store'), ['name' => 'Sneaky', 'countries' => 'de'])->assertForbidden();
    $this->actingAs($user)->delete(route('territories.destroy', $territory->id))->assertForbidden();

    $this->assertDatabaseHas('labels', ['id' => $label->id, 'name' => 'Example Records']);
    $this->assertDatabaseCount('territories', 1);
});

test('the legal details and the people who sign for the label can be saved', function () {
    $label = Label::factory()->create();
    $admin = labelAdmin($label);
    $partner = labelAdmin($label);
    $silent = labelAdmin($label);

    $this->actingAs($admin)
        ->put(route('label-settings.legal'), [
            'legal_name' => 'Example Records GbR', 'legal_form' => 'gbr', 'legal_address' => "Example Street 1\n10000 Berlin", 'legal_register' => '', 'signing_rule' => 'any',
            'signatories' => [$admin->id, $partner->id],
            // An exemption only counts for someone who signs.
            'self_dealing_exempt' => [$admin->id, $silent->id],
        ])
        ->assertSessionHasNoErrors()
        ->assertInertiaFlash('toast.message', 'Legal details saved.');

    $label->refresh();

    expect($label->only(['legal_name', 'legal_form', 'legal_register', 'signing_rule']))->toBe(['legal_name' => 'Example Records GbR', 'legal_form' => 'gbr', 'legal_register' => null, 'signing_rule' => 'any'])
        ->and($label->signatories()->pluck('users.id')->sort()->values()->all())->toBe([$admin->id, $partner->id])
        ->and($label->users()->wherePivot('self_dealing_exempt', true)->pluck('users.id')->all())->toBe([$admin->id]);

    $this->actingAs($admin)->put(route('label-settings.legal'), ['signing_rule' => 'all', 'signatories' => [$admin->id]])->assertSessionHasNoErrors();

    expect($label->signatories()->pluck('users.id')->all())->toBe([$admin->id]);

    $this->actingAs($admin)
        ->get(route('label-settings.edit'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('legal.legal_form', 'gbr')
            ->has('admins', 3)
            ->where('admins', fn ($admins) => collect($admins)->where('signs_for_label', true)->pluck('id')->all() === [$admin->id]));
});

test('only an admin of the label can be made to sign for it', function () {
    $label = Label::factory()->create();
    $admin = labelAdmin($label);
    $payeeUser = User::factory()->create();
    $label->users()->attach($payeeUser, ['role' => LabelRole::Payee->value, 'payee_id' => Payee::factory()->create(['label_id' => $label->id])->id]);
    $foreignAdmin = labelAdmin(Label::factory()->create());

    foreach ([$payeeUser, $foreignAdmin] as $user) {
        $this->actingAs($admin)
            ->put(route('label-settings.legal'), ['signing_rule' => 'all', 'signatories' => [$user->id]])
            ->assertSessionHasErrors('signatories.0');
    }

    expect($label->signatories()->count())->toBe(0);
});

test('a mail the label sends is answered to its contact email, when it has one', function (?string $email, array $replyTo) {
    $label = Label::factory()->create(['contact_email' => $email]);

    $mail = (new LabelInvitation($label))->toMail(User::factory()->create());

    expect(array_column($mail->replyTo, 0))->toBe($replyTo);
})->with([
    'with a contact email' => ['office@example.com', ['office@example.com']],
    'without one' => [null, []],
]);

test('the settings offer the example privacy policy with what the label said about itself, and say what it is', function () {
    $label = Label::factory()->create([
        'name' => 'Example Records', 'legal_name' => 'Example Records GmbH', 'legal_address' => "1 Example Street\n12345 Example Town", 'contact_email' => 'office@example.com',
    ]);

    $this->actingAs(labelAdmin($label))->get(route('label-settings.edit'))->assertInertia(fn (Assert $page) => $page
        ->where('privacy.policy', null)
        ->where('privacy.notice', PrivacyPolicyExample::NOTICE)
        ->where('privacy.example', fn (string $example): bool => str_starts_with($example, '# Privacy policy')
            && str_contains($example, "Example Records GmbH\n\n1 Example Street\n12345 Example Town\n\nEmail: office@example.com")
            && ! str_contains($example, '[[Name of the label]]')
            && str_contains($example, '[[Date]]')
            && ! str_contains($example, 'not legal advice')));
});

test('a label saves its privacy policy and takes it away again', function () {
    $label = Label::factory()->create();
    $other = Label::factory()->create(['privacy_policy' => 'Theirs.']);
    $this->actingAs(labelAdmin($label));

    $this->put(route('label-settings.privacy'), ['privacy_policy' => "# Privacy policy\n\nWe count visits."])
        ->assertSessionHasNoErrors()
        ->assertInertiaFlash('toast.message', 'Privacy policy saved. Your link pages link to it.');

    expect($label->refresh()->privacy_policy)->toBe("# Privacy policy\n\nWe count visits.")
        ->and($other->refresh()->privacy_policy)->toBe('Theirs.');

    $this->put(route('label-settings.privacy'), ['privacy_policy' => ''])->assertSessionHasNoErrors();

    expect($label->refresh()->privacy_policy)->toBeNull();
});

test('a request that names the text of the privacy policy or the imprint otherwise is refused and takes nothing away', function (string $route, string $field) {
    $label = Label::factory()->create([$field => 'Ours.']);
    $this->actingAs(labelAdmin($label));

    $this->put(route($route), ['text' => 'Other words'])->assertSessionHasErrors($field);

    expect($label->refresh()->{$field})->toBe('Ours.');
})->with([
    'privacy policy' => ['label-settings.privacy', 'privacy_policy'],
    'imprint' => ['label-settings.imprint', 'imprint'],
]);

test('a privacy policy that still has parts of the example nobody wrote is not published', function () {
    $label = Label::factory()->create(['privacy_policy' => 'Before.']);

    $this->actingAs(labelAdmin($label))->put(route('label-settings.privacy'), ['privacy_policy' => PrivacyPolicyExample::for($label)])
        ->assertSessionHasErrors(['privacy_policy' => 'The policy still has parts in [[double brackets]]. They are yours to write: a visitor would read them as they are.']);

    expect($label->refresh()->privacy_policy)->toBe('Before.');
});

test('someone who is no admin of the label cannot change its privacy policy', function () {
    $label = Label::factory()->create(['privacy_policy' => 'Before.']);
    $payee = User::factory()->create(['current_label_id' => $label->id]);
    $label->users()->attach($payee, ['role' => LabelRole::Payee->value]);

    $this->actingAs($payee)->put(route('label-settings.privacy'), ['privacy_policy' => 'Hijacked.'])->assertForbidden();

    expect($label->refresh()->privacy_policy)->toBe('Before.');
});

test('the settings offer the example imprint with what the label said about itself, and say what it is', function () {
    $label = Label::factory()->create([
        'name' => 'Example Records', 'legal_name' => 'Example Records GmbH', 'legal_address' => "1 Example Street\n12345 Example Town",
        'legal_register' => 'Amtsgericht Example Town, HRB 12345', 'contact_email' => 'office@example.com',
    ]);

    $this->actingAs(labelAdmin($label))->get(route('label-settings.edit'))->assertInertia(fn (Assert $page) => $page
        ->where('imprint.text', null)
        ->where('imprint.notice', ImprintExample::NOTICE)
        ->where('imprint.example', fn (string $example): bool => str_starts_with($example, "# Imprint\n\nExample Records GmbH\n\n1 Example Street\n12345 Example Town")
            && str_contains($example, 'Email: office@example.com')
            && str_contains($example, 'Amtsgericht Example Town, HRB 12345')
            && str_contains($example, '[[VAT identification number of the label]]')
            && ! str_contains($example, 'not legal advice')));
});

test('a label saves its imprint and takes it away again, and one that still has parts nobody wrote is not published', function () {
    $label = Label::factory()->create();
    $other = Label::factory()->create(['imprint' => 'Theirs.']);
    $this->actingAs(labelAdmin($label));

    $this->put(route('label-settings.imprint'), ['imprint' => "# Imprint\n\nExample Records GmbH"])
        ->assertSessionHasNoErrors()
        ->assertInertiaFlash('toast.message', 'Imprint saved. Your link pages link to it.');

    expect($label->refresh()->imprint)->toBe("# Imprint\n\nExample Records GmbH")
        ->and($other->refresh()->imprint)->toBe('Theirs.');

    $this->put(route('label-settings.imprint'), ['imprint' => ImprintExample::for($label)])
        ->assertSessionHasErrors(['imprint' => 'The imprint still has parts in [[double brackets]]. They are yours to write: a visitor would read them as they are.']);

    expect($label->refresh()->imprint)->toBe("# Imprint\n\nExample Records GmbH");

    $this->put(route('label-settings.imprint'), ['imprint' => ''])->assertSessionHasNoErrors();

    expect($label->refresh()->imprint)->toBeNull();
});

test('someone who is no admin of the label cannot change its imprint', function () {
    $label = Label::factory()->create(['imprint' => 'Before.']);
    $payee = User::factory()->create(['current_label_id' => $label->id]);
    $label->users()->attach($payee, ['role' => LabelRole::Payee->value]);

    $this->actingAs($payee)->put(route('label-settings.imprint'), ['imprint' => 'Hijacked.'])->assertForbidden();

    expect($label->refresh()->imprint)->toBe('Before.');
});
