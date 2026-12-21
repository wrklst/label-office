<?php

use App\Enums\LabelRole;
use App\Models\Agreement;
use App\Models\AgreementDeliverable;
use App\Models\AgreementTemplate;
use App\Models\Label;
use App\Models\Payee;
use App\Models\Release;
use App\Models\Statement;
use App\Models\Track;
use App\Models\User;
use App\Notifications\LoginCodeNotification;
use App\Services\Royalties\PayoutService;
use App\Services\Royalties\StatementGenerator;
use Illuminate\Support\Facades\Notification;

test('a payee signs in with an emailed code and reads their overview, payouts and statement', function () {
    $scenario = royaltyScenario();
    app(StatementGenerator::class)->generate($scenario['period'])->sole()->update(['published_at' => now()]);
    $this->travel(1)->minutes();
    app(PayoutService::class)->record($scenario['period'], $scenario['payee'], '20', '2026-04-10', 'Bank transfer', $scenario['admin']);
    $user = User::factory()->create(['email' => 'artist@example.com']);
    $scenario['label']->users()->attach($user, ['role' => LabelRole::Payee->value, 'payee_id' => $scenario['payee']->id]);
    Notification::fake();

    $page = visit('/login')
        ->click('Email me a sign-in code')
        ->assertPathIs('/login/code')
        ->fill('email', 'artist@example.com')
        ->press('Email me a code')
        ->assertPathIs('/login/code/verify')
        ->assertSee('If an account exists for this address, we sent a code.')
        ->assertSee('artist@example.com');

    $code = Notification::sent($user, LoginCodeNotification::class)->sole()->code;

    $page->fill('code', '000000')
        ->press('Sign in')
        ->assertSee('This code is not valid or has expired.')
        ->fill('code', $code)
        ->press('Sign in')
        ->assertPathIs('/my-statements')
        ->assertSee('Owed to you')
        ->assertSee('As of 2026 Q1')
        ->assertSee('€50.00')
        ->assertSee('Balance per ledger')
        ->assertSee('Payouts')
        ->assertSee('Bank transfer')
        ->assertSee('€20.00')
        ->assertSee('My statements')
        ->assertDontSee('Transactions')
        ->click('a:has-text("2026 Q1")')
        ->assertSee('Example Payee – 2026 Q1')
        ->assertSee('Still to pay')
        ->assertNoJavaScriptErrors();

    $this->assertAuthenticatedAs($user);
});

test('a payee with nothing published is told what will appear', function () {
    $scenario = royaltyScenario();
    $user = User::factory()->create(['current_label_id' => $scenario['label']->id]);
    $scenario['label']->users()->attach($user, ['role' => LabelRole::Payee->value, 'payee_id' => $scenario['payee']->id]);
    $this->actingAs($user);

    visit('/my-statements')
        ->assertSee('Nothing published yet')
        ->assertSee('As soon as this label publishes your first statement')
        ->assertDontSee('€50.00')
        ->assertNoJavaScriptErrors();
});

test('someone who runs a label and is a payee elsewhere sees both sections on My statements, and a titled sidebar group for it', function () {
    $mine = Label::factory()->create(['name' => 'Example Own Label']);
    $payee = Payee::factory()->create(['label_id' => $mine->id, 'name' => 'Example Payee One']);
    Statement::factory()->create(['label_id' => $mine->id, 'payee_id' => $payee->id, 'published_at' => now()]);
    $other = Label::factory()->create(['name' => 'Example Other Label']);
    $otherPayee = Payee::factory()->create(['label_id' => $other->id]);
    Statement::factory()->create(['label_id' => $other->id, 'payee_id' => $otherPayee->id, 'published_at' => now()]);
    $user = labelAdmin($mine);
    $other->users()->attach($user, ['role' => LabelRole::Payee->value, 'payee_id' => $otherPayee->id]);
    $this->actingAs($user);

    visit('/my-statements')
        ->assertSee('Your statements as a payee')
        ->assertSee('Example Other Label')
        ->assertSee('What the payees of Example Own Label see')
        ->assertSee('Example Payee One')
        ->assertSee('As a payee')
        ->assertNoJavaScriptErrors();
});

test('a new operator with no label yet is not headed as a payee', function () {
    $this->actingAs(User::factory()->create(['may_create_labels' => true]));

    visit('/labels/create')
        ->assertSee('Set up your label')
        ->assertSee('No label yet')
        ->assertDontSee('Payee')
        ->assertNoJavaScriptErrors();
});

test('someone removed from their last label is told so and can sign out', function () {
    $this->actingAs(User::factory()->create(['may_create_labels' => false]));

    visit('/labels/create')
        ->assertSee('You are not in a label')
        ->assertSee('Settings → Team')
        ->assertPresent('button:has-text("Log out")')
        ->assertNoJavaScriptErrors();
});

test('a payee changes where they are paid, and the label sees both accounts before it settles the change', function () {
    $label = Label::factory()->create(['name' => 'Example Records']);
    $payee = Payee::factory()->create(['label_id' => $label->id, 'name' => 'Example Payee', 'payment_details' => 'Example Bank, account 111']);
    $user = User::factory()->create(['current_label_id' => $label->id]);
    $label->users()->attach($user, ['role' => LabelRole::Payee->value, 'payee_id' => $payee->id]);

    $this->actingAs($user);

    visit('/my-statements')
        ->assertSee('Your details are not confirmed yet')
        ->click('Check and confirm them under My details')
        ->assertPathIs('/my-details')
        ->assertValue("#payment_details_{$label->id}", 'Example Bank, account 111')
        ->fill("#payment_details_{$label->id}", 'Other Bank, account 222')
        ->press('Confirm these details')
        ->assertSee('Details confirmed.')
        ->assertSee('You confirmed these details on')
        ->assertNoJavaScriptErrors();

    $this->actingAs(labelAdmin($label));

    visit('/payees')
        ->assertSee('Payment details changed')
        ->click('Example Payee')
        ->assertSee('The payee changed where they are paid on')
        ->assertDontSee('account 222')
        ->press('Show or edit')
        ->assertValue('#previous_payment_details', 'Example Bank, account 111')
        ->assertValue('#payment_details', 'Other Bank, account 222')
        ->press('Cancel')
        ->press('Put the previous details back')
        ->assertSee('The previous payment details are back.')
        ->assertDontSee('The payee changed where they are paid on')
        ->assertSee('On file, stored encrypted.')
        ->assertNoJavaScriptErrors();

    expect($payee->refresh()->payment_details)->toBe('Example Bank, account 111')
        ->and($payee->payment_details_changed_at)->toBeNull();
});

test('a payee fills in and confirms the metadata sheet of an agreement, and the label accepts it for the track', function () {
    $label = Label::factory()->create(['name' => 'Example Records']);
    $payee = Payee::factory()->create(['label_id' => $label->id, 'name' => 'Example Payee']);
    $user = User::factory()->create(['name' => 'Robin Example', 'current_label_id' => $label->id]);
    $label->users()->attach($user, ['role' => LabelRole::Payee->value, 'payee_id' => $payee->id]);
    $release = Release::factory()->create(['label_id' => $label->id]);
    $track = Track::factory()->create(['label_id' => $label->id, 'release_id' => $release->id, 'name' => 'Example Song', 'credits' => ['composers' => ['Robin Example']]]);
    $agreement = Agreement::factory()->create(['label_id' => $label->id, 'payee_id' => $payee->id, 'name' => 'Example deal', 'status' => Agreement::SIGNED, 'body' => 'Agreed.', 'body_hash' => hash('sha256', 'Agreed.')]);
    $agreement->cover([$release->id], []);
    $agreement->deliverables()->create(['title' => 'Metadata sheet', 'kind' => AgreementDeliverable::METADATA]);

    $this->actingAs($user);

    visit("/my-agreements/{$agreement->id}")
        ->assertSee('Not filled in')
        ->click('Fill in the sheet')
        ->assertSee('Who wrote it')
        ->assertValue('[aria-label="Writer"]', 'Robin Example')
        ->assertSee('The shares add up to 0 % of 100 %')
        ->press('Confirm the sheet')
        ->assertSee('Tick that the sheet is complete and correct.')
        ->assertSee('Say how AI was used.')
        ->fill('[aria-label="Share in percent"]', '100')
        ->assertSee('The shares add up to 100 % of 100 %')
        ->select('#ai_recording_0', 'none')
        ->select('#ai_composition_0', 'none')
        ->select('#ai_lyrics_0', 'partly')
        ->check('This sheet is complete and correct')
        ->assertDontSee('Say how AI was used.')
        ->click('Add a sample')
        ->assertPresent('[aria-label="What is sampled"]')
        ->click('[aria-label="Remove this sample"]')
        ->assertMissing('[aria-label="What is sampled"]')
        ->press('Confirm the sheet')
        ->assertSee('Metadata sheet confirmed.')
        ->assertSee('Confirmed by Robin Example')
        ->assertSee('Change the sheet')
        ->assertNoJavaScriptErrors();

    $this->actingAs(labelAdmin($label));

    visit("/agreements/{$agreement->id}")
        ->assertSee('Confirmed by Robin Example')
        ->click('details > summary')
        ->assertSee('SHA-256 of the sheet')
        ->press('Accept')
        ->assertSee('Accepted. The tracks now carry what the sheet says.')
        ->assertNoJavaScriptErrors();

    expect($track->refresh()->only(['credits', 'ai_lyrics']))->toBe(['credits' => ['composers' => ['Robin Example']], 'ai_lyrics' => 'partly']);
});

test('the label says what each item to deliver is, the release lists what is outstanding, and the payee is told why delivering waits', function () {
    $label = Label::factory()->create(['name' => 'Example Records']);
    $admin = labelAdmin($label);
    $payee = Payee::factory()->create(['label_id' => $label->id, 'name' => 'Example Payee']);
    $user = User::factory()->create(['name' => 'Robin Example', 'current_label_id' => $label->id]);
    $label->users()->attach($user, ['role' => LabelRole::Payee->value, 'payee_id' => $payee->id]);
    $release = Release::factory()->create(['label_id' => $label->id, 'name' => 'Example EP']);
    $template = AgreementTemplate::factory()->create(['label_id' => $label->id, 'body' => 'The payee delivers: {{ deliverables }}']);
    $draft = Agreement::factory()->create(['label_id' => $label->id, 'agreement_template_id' => $template->id, 'payee_id' => $payee->id, 'name' => 'Draft deal']);
    $sent = Agreement::factory()->create(['label_id' => $label->id, 'agreement_template_id' => $template->id, 'payee_id' => $payee->id, 'name' => 'Example deal']);
    $sent->forceFill(['status' => Agreement::SENT, 'body' => 'Agreed.', 'body_hash' => hash('sha256', 'Agreed.'), 'parties' => [
        'label' => ['legal_name' => 'Example Records GmbH', 'legal_address' => null, 'legal_register' => null],
        'rule' => 'all', 'signatories' => [['user_id' => $admin->id, 'name' => 'Dana Director', 'exempt' => false]],
        'payee' => ['name' => 'Example Payee', 'legal_name' => 'Robin Example', 'address' => null], 'artist' => null,
    ]])->save();
    $sent->cover([$release->id], []);
    $sent->deliverables()->create(['title' => 'Master as WAV', 'kind' => AgreementDeliverable::FILE]);

    $this->actingAs($admin);

    visit("/agreements/{$draft->id}/edit")
        ->click('Add an item')
        ->fill('[aria-label="Item 1"]', 'Master as WAV')
        ->click('Add an item')
        ->fill('[aria-label="Item 2"]', 'Credits of every track')
        ->select('[aria-label="What item 2 is"]', 'metadata')
        ->screenshot(filename: 'deliverables-form')
        ->press('Save')
        ->assertSee('To be delivered')
        ->assertSee('Credits of every track · metadata sheet')
        ->assertNoJavaScriptErrors();

    expect($draft->refresh()->deliverable_items)->toBe([['title' => 'Master as WAV', 'kind' => 'file'], ['title' => 'Credits of every track', 'kind' => 'metadata']]);

    visit("/releases/{$release->id}?tab=deliverables")
        ->assertSee('Example deal')
        ->assertSee('Master as WAV')
        ->assertSee('Not delivered')
        ->assertSee('Open the agreement')
        ->screenshot(filename: 'deliverables-release')
        ->assertNoJavaScriptErrors();

    $this->actingAs($user);

    visit("/my-agreements/{$sent->id}")
        ->assertSee('until everyone has signed it binds neither you nor the label')
        ->assertSee('Still to sign: Dana Director, Robin Example.')
        ->screenshot(filename: 'deliverables-payee-waiting')
        ->assertNoJavaScriptErrors();
});
