<?php

use App\Enums\LabelRole;
use App\Enums\ReleaseFileKind;
use App\Models\Agreement;
use App\Models\AgreementDeliverable;
use App\Models\AgreementTemplate;
use App\Models\Contract;
use App\Models\Label;
use App\Models\LoginCode;
use App\Models\Payee;
use App\Models\Release;
use App\Models\ReleaseFile;
use App\Models\Statement;
use App\Models\Track;
use App\Models\User;
use App\Notifications\AgreementSigned;
use App\Notifications\AgreementSigningCode;
use App\Notifications\AgreementToSign;
use App\Notifications\DeliverableReturned;
use App\Support\PayeeAccess;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * A label with a legal entity, one admin who signs for it, a payee with
 * an account, and a draft agreement between them.
 *
 * @return array{label: Label, signatory: User, payee: Payee, payeeUser: User, agreement: Agreement}
 */
function agreementBetweenLabelAndPayee(array $signatory = [], array $agreement = []): array
{
    $label = Label::factory()->create(['name' => 'Example Records', 'legal_name' => 'Example Records GmbH', 'legal_form' => 'gmbh', 'legal_address' => 'Example Street 1, 10000 Berlin', 'legal_register' => 'AG Example, HRB 1']);
    $admin = User::factory()->create(['name' => 'Dana Director', 'current_label_id' => $label->id]);
    $label->users()->attach($admin, ['role' => LabelRole::Admin->value, 'signs_for_label' => true, ...$signatory]);
    $payee = Payee::factory()->create(['label_id' => $label->id, 'name' => 'Example Remixer', 'legal_name' => 'Robin Example', 'address' => 'Example Road 2, London']);
    $payeeUser = User::factory()->create(['name' => 'Robin Example']);
    $label->users()->attach($payeeUser, ['role' => LabelRole::Payee->value, 'payee_id' => $payee->id]);
    $template = AgreementTemplate::factory()->create([
        'label_id' => $label->id,
        'body' => "{{ label.legal_name }} ({{ label.signatories }}) and {{ payee.legal_name }} aka {{payee.name}}\nagree on {{ share }} % of \"{{ work.title }}\".",
    ]);

    return [
        'label' => $label, 'signatory' => $admin, 'payee' => $payee, 'payeeUser' => $payeeUser,
        'agreement' => Agreement::factory()->create(['label_id' => $label->id, 'agreement_template_id' => $template->id, 'payee_id' => $payee->id, 'name' => 'Example remix deal', ...$agreement]),
    ];
}

/**
 * Sign as the user, with a fresh emailed code.
 */
function signAgreement(Agreement $agreement, User $user, string $capacity, array $input = [])
{
    return test()->actingAs($user)->post(route('my-agreements.sign', $agreement->id), [
        'capacity' => $capacity, 'name' => $user->name, 'consent' => '1',
        'body_hash' => $agreement->refresh()->body_hash, 'code' => LoginCode::issueFor($user), ...$input,
    ]);
}

test('a draft is made from a template and shows its text with what is still open', function () {
    ['label' => $label, 'signatory' => $admin, 'payee' => $payee, 'agreement' => $existing] = agreementBetweenLabelAndPayee();

    $this->actingAs($admin)
        ->post(route('agreements.store'), [
            'name' => 'Second deal', 'agreement_template_id' => $existing->agreement_template_id, 'licensor' => 'label', 'payee_id' => $payee->id,
            'terms' => ['work_title' => 'Example Song (Remix)', 'share' => ''],
        ])
        ->assertSessionHasNoErrors();

    $agreement = Agreement::query()->where('name', 'Second deal')->sole();

    expect($agreement->status)->toBe(Agreement::DRAFT)
        ->and($agreement->label_id)->toBe($label->id);

    $this->actingAs($admin)
        ->get(route('agreements.show', $agreement->id))
        ->assertInertia(fn (Assert $page) => $page
            ->component('agreements/show')
            ->where('agreement.text', "Example Records GmbH (Dana Director) and Robin Example aka Example Remixer\nagree on [share] % of \"Example Song (Remix)\".")
            ->where('agreement.send_block', 'These fields are still empty: share.'));
});

test('a draft refuses records of another label and an artist who is the payee', function () {
    ['signatory' => $admin, 'payee' => $payee, 'agreement' => $existing] = agreementBetweenLabelAndPayee();
    $foreign = Payee::factory()->create();
    $input = ['name' => 'Deal', 'agreement_template_id' => $existing->agreement_template_id, 'licensor' => 'label', 'payee_id' => $payee->id];

    $this->actingAs($admin)->post(route('agreements.store'), [...$input, 'payee_id' => $foreign->id])->assertSessionHasErrors('payee_id');
    $this->actingAs($admin)->post(route('agreements.store'), [...$input, 'agreement_template_id' => AgreementTemplate::factory()->create()->id])->assertSessionHasErrors('agreement_template_id');
    $this->actingAs($admin)->post(route('agreements.store'), [...$input, 'licensor' => 'artist'])->assertSessionHasErrors('artist_payee_id');
    $this->actingAs($admin)->post(route('agreements.store'), [...$input, 'licensor' => 'artist', 'artist_payee_id' => $payee->id])->assertSessionHasErrors('artist_payee_id');
    $this->actingAs($admin)->post(route('agreements.store'), [...$input, 'terms' => ['share' => '120']])->assertSessionHasErrors('terms.share');
    $this->actingAs($admin)->post(route('agreements.store'), [...$input, 'terms' => ['status' => 'signed']])->assertSessionHasErrors('terms');
});

test('an agreement is not sent while nobody signs for the label', function () {
    ['signatory' => $admin, 'agreement' => $agreement] = agreementBetweenLabelAndPayee(['signs_for_label' => false]);

    $this->actingAs($admin)->post(route('agreements.send', $agreement->id))
        ->assertInertiaFlash('toast.message', 'Nobody signs for the label yet. Choose who does under Settings → Label.');

    expect($agreement->refresh()->status)->toBe(Agreement::DRAFT);
});

test('sending freezes the text and the parties and asks everyone to sign', function () {
    Notification::fake();
    ['label' => $label, 'signatory' => $admin, 'payee' => $payee, 'payeeUser' => $payeeUser, 'agreement' => $agreement] = agreementBetweenLabelAndPayee();

    $this->actingAs($admin)->post(route('agreements.send', $agreement->id))->assertSessionHasNoErrors();

    $agreement->refresh();
    $text = "Example Records GmbH (Dana Director) and Robin Example aka Example Remixer\nagree on 50 % of \"Example Song (Example Remix)\".";

    expect($agreement->status)->toBe(Agreement::SENT)
        ->and($agreement->body)->toBe($text)
        ->and($agreement->body_hash)->toBe(hash('sha256', $text));
    Notification::assertSentTo([$admin, $payeeUser], AgreementToSign::class);

    // What changes afterwards does not reach the agreement.
    $agreement->template->update(['body' => 'Something else.']);
    $payee->update(['legal_name' => 'Renamed']);
    $label->update(['legal_name' => 'Other GmbH']);
    $label->users()->updateExistingPivot($admin->id, ['signs_for_label' => false]);

    expect($agreement->refresh()->text())->toBe($text)
        ->and($agreement->capacitiesOf($admin))->toBe(['label']);

    $this->actingAs($admin)->put(route('agreements.update', $agreement->id), ['name' => 'Changed', 'agreement_template_id' => $agreement->agreement_template_id, 'licensor' => 'label', 'payee_id' => $payee->id])->assertStatus(409);
    $this->actingAs($admin)->delete(route('agreements.destroy', $agreement->id))->assertStatus(409);
});

test('an agreement is signed by the payee and the label with an emailed code and then sent to everyone', function () {
    Notification::fake();
    ['signatory' => $admin, 'payeeUser' => $payeeUser, 'agreement' => $agreement] = agreementBetweenLabelAndPayee();
    $agreement->send();

    $this->actingAs($payeeUser)->post(route('my-agreements.code', $agreement->id))->assertSessionHasNoErrors();
    Notification::assertSentTo($payeeUser, AgreementSigningCode::class);

    signAgreement($agreement, $payeeUser, 'payee')->assertSessionHasNoErrors();

    $signature = $agreement->signatures()->sole();

    expect($agreement->refresh()->status)->toBe(Agreement::SENT)
        ->and($signature->only(['capacity', 'name', 'email', 'body_hash', 'ip']))->toBe(['capacity' => 'payee', 'name' => 'Robin Example', 'email' => $payeeUser->email, 'body_hash' => $agreement->body_hash, 'ip' => '127.0.0.1']);
    Notification::assertNothingSentTo($admin);

    signAgreement($agreement, $admin, 'label')->assertSessionHasNoErrors();

    expect($agreement->refresh()->status)->toBe(Agreement::SIGNED)
        ->and($agreement->signed_at)->not->toBeNull()
        ->and($agreement->record())->toContain($agreement->body, 'Robin Example (payee)', 'Dana Director (label)', "SHA-256 of the text above the line: {$agreement->body_hash}");
    Notification::assertSentTo([$admin, $payeeUser], AgreementSigned::class);
});

test('a signature needs the name, the consent, the right code and the text that was read', function (array $input, string $field) {
    ['payeeUser' => $payeeUser, 'agreement' => $agreement] = agreementBetweenLabelAndPayee();
    $agreement->send();

    signAgreement($agreement, $payeeUser, 'payee', $input)->assertSessionHasErrors($field);

    expect($agreement->signatures()->count())->toBe(0);
})->with([
    'no name' => [['name' => ''], 'name'],
    'no consent' => [['consent' => '0'], 'consent'],
    'a wrong code' => [['code' => 'wrong!'], 'code'],
    'another text' => [['body_hash' => 'something else'], 'body_hash'],
    'a role they do not have' => [['capacity' => 'label'], 'capacity'],
]);

test('a code works for one signature only and the same role is not signed twice', function () {
    ['payeeUser' => $payeeUser, 'label' => $label, 'payee' => $payee, 'agreement' => $agreement] = agreementBetweenLabelAndPayee();
    $agreement->send();
    $code = LoginCode::issueFor($payeeUser);
    $input = ['capacity' => 'payee', 'name' => 'Robin Example', 'consent' => '1', 'body_hash' => $agreement->body_hash, 'code' => $code];

    // A wrong code first: it must not use up the right one's single use.
    $this->actingAs($payeeUser)->post(route('my-agreements.sign', $agreement->id), [...$input, 'code' => $code === '000000' ? '111111' : '000000'])->assertSessionHasErrors('code');
    $this->actingAs($payeeUser)->post(route('my-agreements.sign', $agreement->id), $input)->assertSessionHasNoErrors();
    expect(LoginCode::query()->count())->toBe(0);
    signAgreement($agreement, $payeeUser, 'payee')->assertSessionHasErrors('capacity');

    $second = User::factory()->create();
    $label->users()->attach($second, ['role' => LabelRole::Payee->value, 'payee_id' => $payee->id]);

    signAgreement($agreement, $second, 'payee')->assertSessionHasErrors('capacity');

    expect($agreement->signatures()->count())->toBe(1);
});

test('the label needs every one of its signatories', function () {
    ['label' => $label, 'signatory' => $admin, 'payeeUser' => $payeeUser, 'agreement' => $agreement] = agreementBetweenLabelAndPayee();
    $partner = User::factory()->create(['name' => 'Pat Partner']);
    $label->users()->attach($partner, ['role' => LabelRole::Admin->value, 'signs_for_label' => true]);
    $agreement->send();

    signAgreement($agreement, $payeeUser, 'payee')->assertSessionHasNoErrors();
    signAgreement($agreement, $admin, 'label')->assertSessionHasNoErrors();

    expect($agreement->refresh()->status)->toBe(Agreement::SENT);

    signAgreement($agreement, $partner, 'label')->assertSessionHasNoErrors();

    expect($agreement->refresh()->status)->toBe(Agreement::SIGNED);
});

test('someone who signs for the label does not also sign the other side unless they are exempt', function (bool $exempt) {
    ['label' => $label, 'signatory' => $admin, 'payee' => $payee, 'agreement' => $agreement] = agreementBetweenLabelAndPayee(['self_dealing_exempt' => $exempt]);
    $label->users()->updateExistingPivot($admin->id, ['payee_id' => $payee->id]);
    $agreement->send();

    signAgreement($agreement, $admin, 'payee')->assertSessionHasNoErrors();
    $second = signAgreement($agreement, $admin, 'label');

    if ($exempt) {
        $second->assertSessionHasNoErrors();
        expect($agreement->refresh()->status)->toBe(Agreement::SIGNED);
    } else {
        $second->assertSessionHasErrors('capacity');
        expect($agreement->refresh()->status)->toBe(Agreement::SENT);
    }
})->with([true, false]);

test('an agreement granted by an artist needs the artist as a third party', function () {
    ['label' => $label, 'signatory' => $admin, 'payeeUser' => $payeeUser, 'agreement' => $agreement] = agreementBetweenLabelAndPayee();
    $artist = Payee::factory()->create(['label_id' => $label->id, 'name' => 'Example Artist']);
    $artistUser = User::factory()->create();
    $label->users()->attach($artistUser, ['role' => LabelRole::Payee->value, 'payee_id' => $artist->id]);
    $agreement->update(['licensor' => 'artist', 'artist_payee_id' => $artist->id]);
    $agreement->send();

    signAgreement($agreement, $payeeUser, 'payee')->assertSessionHasNoErrors();
    signAgreement($agreement, $payeeUser, 'artist')->assertSessionHasErrors('capacity');
    signAgreement($agreement, $admin, 'label')->assertSessionHasNoErrors();

    expect($agreement->refresh()->status)->toBe(Agreement::SENT);

    signAgreement($agreement, $artistUser, 'artist')->assertSessionHasNoErrors();

    expect($agreement->refresh()->status)->toBe(Agreement::SIGNED);
});

test('a payee reads their own agreements, in whichever label, and nobody else\'s', function () {
    ['payeeUser' => $payeeUser, 'agreement' => $agreement] = agreementBetweenLabelAndPayee();
    ['payeeUser' => $stranger, 'agreement' => $other] = agreementBetweenLabelAndPayee();
    $draft = Agreement::factory()->create(['label_id' => $agreement->label_id, 'payee_id' => $agreement->payee_id]);
    $agreement->send();
    $other->send();

    $this->actingAs($payeeUser)
        ->get(route('my-agreements.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('my-agreements/index')
            ->has('agreements', 1)
            ->where('agreements.0.id', $agreement->id)
            ->where('agreements.0.label', 'Example Records')
            ->where('agreements.0.to_sign', true));

    $this->actingAs($payeeUser)
        ->get(route('my-agreements.show', $agreement->id))
        ->assertInertia(fn (Assert $page) => $page
            ->component('my-agreements/show')
            ->where('agreement.text', $agreement->body)
            ->where('agreement.capacities', ['payee'])
            ->where('agreement.is_admin', false));

    $this->actingAs($payeeUser)->get(route('my-agreements.show', $other->id))->assertNotFound();
    $this->actingAs($payeeUser)->get(route('my-agreements.show', $draft->id))->assertNotFound();
    $this->actingAs($stranger)->post(route('my-agreements.code', $agreement->id))->assertNotFound();
    signAgreement($agreement, $stranger, 'payee')->assertNotFound();
    $this->actingAs($payeeUser)->get(route('agreements.show', $agreement->id))->assertRedirect(route('portal.index'));
});

test('an agreement that is out for signature can be withdrawn, a signed one cannot', function () {
    ['signatory' => $admin, 'payeeUser' => $payeeUser, 'agreement' => $agreement] = agreementBetweenLabelAndPayee();
    $agreement->send();

    $this->actingAs($admin)->post(route('agreements.void', $agreement->id))->assertSessionHasNoErrors();

    expect($agreement->refresh()->status)->toBe(Agreement::VOID);
    signAgreement($agreement, $payeeUser, 'payee')->assertSessionHasErrors('capacity');

    ['signatory' => $admin, 'payeeUser' => $payeeUser, 'agreement' => $signed] = agreementBetweenLabelAndPayee();
    $signed->send();
    signAgreement($signed, $payeeUser, 'payee');
    signAgreement($signed, $admin, 'label');

    $this->actingAs($admin)->post(route('agreements.void', $signed->id))->assertStatus(409);
});

test('one signatory is enough for a label that is bound by any one of them', function () {
    ['label' => $label, 'signatory' => $admin, 'payeeUser' => $payeeUser, 'agreement' => $agreement] = agreementBetweenLabelAndPayee();
    $second = User::factory()->create(['name' => 'Sam Second']);
    $label->users()->attach($second, ['role' => LabelRole::Admin->value, 'signs_for_label' => true]);
    $label->update(['signing_rule' => 'any']);
    $agreement->send();

    expect($agreement->text())->toContain('(Dana Director or Sam Second)')
        ->and(array_column($agreement->signatureLines(), 'name'))->toBe(['One of: Dana Director, Sam Second', 'Robin Example']);

    // The rule is the one the agreement was sent under.
    $label->update(['signing_rule' => 'all']);

    signAgreement($agreement, $payeeUser, 'payee')->assertSessionHasNoErrors();
    signAgreement($agreement, $second, 'label')->assertSessionHasNoErrors();

    expect($agreement->refresh()->status)->toBe(Agreement::SIGNED)
        ->and(array_column($agreement->signatureLines(), 'name'))->toBe(['Sam Second', 'Robin Example']);
});

test('an admin without the right to sign cannot sign for the label', function () {
    ['label' => $label, 'agreement' => $agreement] = agreementBetweenLabelAndPayee();
    $plainAdmin = labelAdmin($label);
    $agreement->send();

    $this->actingAs($plainAdmin)->get(route('agreements.show', $agreement->id))->assertOk();
    $this->actingAs($plainAdmin)->get(route('my-agreements.show', $agreement->id))->assertNotFound();
    signAgreement($agreement, $plainAdmin, 'label')->assertNotFound();
});

test('an admin who is also a payee of the label reads their own statements and agreements as that payee', function () {
    ['label' => $label, 'signatory' => $admin, 'payee' => $payee, 'agreement' => $agreement] = agreementBetweenLabelAndPayee();
    $other = Payee::factory()->create(['label_id' => $label->id]);
    $own = Statement::factory()->create(['label_id' => $label->id, 'payee_id' => $payee->id, 'published_at' => now(), 'archived' => false]);
    Statement::factory()->create(['label_id' => $label->id, 'payee_id' => $other->id, 'published_at' => now(), 'archived' => false]);
    $agreement->send();

    expect((new PayeeAccess($admin))->isPayeeAnywhere())->toBeFalse();

    $label->users()->updateExistingPivot($admin->id, ['payee_id' => $payee->id]);
    $access = new PayeeAccess($admin->fresh());

    expect($access->isPayeeAnywhere())->toBeTrue()
        ->and($access->statements()->pluck('id')->all())->toBe([$own->id])
        ->and(Agreement::query()->forPayeeUser($admin)->pluck('id')->all())->toBe([$agreement->id]);

    $this->actingAs($admin)
        ->get(route('portal.index'))
        ->assertInertia(fn (Assert $page) => $page->where('view', 'payee')->has('groups', 1)->has('groups.0.statements.data', 1));
});

test('a signed agreement makes the contract that pays its share, once, and leaves an existing contract alone', function () {
    ['label' => $label, 'signatory' => $admin, 'payee' => $payee, 'payeeUser' => $payeeUser, 'agreement' => $agreement] = agreementBetweenLabelAndPayee();
    $track = Track::factory()->create(['label_id' => $label->id, 'release_id' => Release::factory()->create(['label_id' => $label->id])->id, 'isrc' => null, 'contract_id' => null]);
    $agreement->update(['terms' => [...$agreement->terms, 'share' => '37.5']]);
    $agreement->cover([$track->release_id], [$track->id]);
    $agreement->send();

    $this->actingAs($admin)->post(route('agreements.contract', $agreement->id))->assertStatus(409);

    signAgreement($agreement, $payeeUser, 'payee');
    signAgreement($agreement, $admin, 'label');

    $this->actingAs($admin)->post(route('agreements.contract', $agreement->id))->assertSessionHasNoErrors();

    $contract = Contract::query()->sole();
    $split = $contract->splits()->sole();

    expect($agreement->refresh()->contract_id)->toBe($contract->id)
        ->and($split->payee_id)->toBe($payee->id)
        ->and($split->split_amount)->toBe('0.375000000')
        ->and($track->refresh()->contract_id)->toBe($contract->id);

    $this->actingAs($admin)->post(route('agreements.contract', $agreement->id))->assertStatus(409);

    // A track that is already accounted for keeps its contract.
    ['label' => $label, 'signatory' => $admin, 'payeeUser' => $payeeUser, 'agreement' => $second] = agreementBetweenLabelAndPayee();
    $existing = Contract::factory()->create(['label_id' => $label->id]);
    $taken = Track::factory()->create(['label_id' => $label->id, 'release_id' => Release::factory()->create(['label_id' => $label->id])->id, 'isrc' => null, 'contract_id' => $existing->id]);
    $second->cover([$taken->release_id], [$taken->id]);
    $second->send();
    signAgreement($second, $payeeUser, 'payee');
    signAgreement($second, $admin, 'label');

    $this->actingAs($admin)->post(route('agreements.contract', $second->id))
        ->assertInertiaFlash('toast.message', "Contract created. Left as they are, because they have a contract: {$taken->name}.");

    expect($taken->refresh()->contract_id)->toBe($existing->id)
        ->and($second->refresh()->contract_id)->not->toBeNull();
});

test('a sent agreement is downloaded as a PDF by its parties and admins, and mailed as one once all have signed', function () {
    ['signatory' => $admin, 'payeeUser' => $payeeUser, 'agreement' => $agreement] = agreementBetweenLabelAndPayee();
    ['payeeUser' => $stranger] = agreementBetweenLabelAndPayee();

    $this->actingAs($admin)->get(route('agreements.pdf', $agreement->id))->assertNotFound();

    $agreement->send();
    signAgreement($agreement, $payeeUser, 'payee');
    signAgreement($agreement, $admin, 'label');

    foreach ([[$admin, 'agreements.pdf'], [$payeeUser, 'my-agreements.pdf']] as [$user, $route]) {
        $response = $this->actingAs($user)->get(route($route, $agreement->id))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('Content-Disposition', "attachment; filename=\"example-remix-deal-{$agreement->id}.pdf\"");

        expect($response->getContent())->toStartWith('%PDF-');
    }

    $this->actingAs($stranger)->get(route('my-agreements.pdf', $agreement->id))->assertNotFound();

    $attachments = collect((new AgreementSigned($agreement->refresh()->load('signatures'), 'Example Records'))->toMail($admin)->rawAttachments);

    expect($attachments->pluck('name')->all())->toBe(["agreement-{$agreement->id}.pdf", "agreement-{$agreement->id}.txt"])
        ->and($attachments[0]['data'])->toStartWith('%PDF-');
});

/**
 * A signed agreement with two things to deliver, filed with a release.
 *
 * @return array{label: Label, signatory: User, payee: Payee, payeeUser: User, agreement: Agreement, release: Release}
 */
function signedAgreementWithDeliverables(): array
{
    $setup = agreementBetweenLabelAndPayee();
    $release = Release::factory()->create(['label_id' => $setup['label']->id]);
    $setup['agreement']->cover([$release->id], []);
    $setup['agreement']->update(['deliverable_items' => [['title' => 'Master as WAV', 'kind' => 'file'], ['title' => 'Artwork 3000 px', 'kind' => 'file']]]);
    $setup['agreement']->send();
    signAgreement($setup['agreement'], $setup['payeeUser'], 'payee');
    signAgreement($setup['agreement'], $setup['signatory'], 'label');

    return [...$setup, 'agreement' => $setup['agreement']->refresh(), 'release' => $release];
}

test('what is to be delivered needs a release, and sending makes one item of every line', function () {
    ['label' => $label, 'signatory' => $admin, 'agreement' => $agreement] = agreementBetweenLabelAndPayee();
    $agreement->update(['deliverable_items' => [['title' => 'Master as WAV', 'kind' => 'file'], ['title' => 'Artwork 3000 px', 'kind' => 'file']]]);

    expect($agreement->sendBlock())->toBe('Choose the release this agreement belongs to: what is delivered is filed with it.');

    $agreement->cover([Release::factory()->create(['label_id' => $label->id])->id], []);
    $this->actingAs($admin)->post(route('agreements.send', $agreement->id))->assertSessionHasNoErrors();

    expect($agreement->deliverables()->pluck('status', 'title')->all())->toBe(['Master as WAV' => 'open', 'Artwork 3000 px' => 'open']);
});

test('the label says what each item to deliver is, and the title has no say in it', function () {
    ['label' => $label, 'signatory' => $admin, 'payee' => $payee] = agreementBetweenLabelAndPayee();
    $template = AgreementTemplate::factory()->create(['label_id' => $label->id, 'body' => 'The payee delivers: {{ deliverables }}']);
    $release = Release::factory()->create(['label_id' => $label->id]);
    $input = ['name' => 'Release deal', 'agreement_template_id' => $template->id, 'licensor' => 'label', 'payee_id' => $payee->id, 'release_ids' => [$release->id]];

    $this->actingAs($admin)->post(route('agreements.store'), [...$input, 'deliverable_items' => [
        ['title' => 'Metadata as a PDF', 'kind' => 'file'],
        ['title' => '', 'kind' => 'file'],
        ['title' => 'Credits of every track', 'kind' => 'metadata'],
    ]])->assertSessionHasNoErrors();

    $agreement = Agreement::query()->where('name', 'Release deal')->sole();

    expect($agreement->text())->toBe("The payee delivers: Metadata as a PDF\nCredits of every track");

    $this->actingAs($admin)->post(route('agreements.send', $agreement->id))->assertSessionHasNoErrors();

    expect($agreement->deliverables()->pluck('kind', 'title')->all())->toBe(['Metadata as a PDF' => 'file', 'Credits of every track' => 'metadata']);

    // One sheet covers every track; the list replaced the term of lines; a kind is one of the two.
    $two = [['title' => 'Sheet', 'kind' => 'metadata'], ['title' => 'Another sheet', 'kind' => 'metadata']];
    $this->actingAs($admin)->post(route('agreements.store'), [...$input, 'deliverable_items' => $two])->assertSessionHasErrors('deliverable_items');
    $this->actingAs($admin)->post(route('agreements.store'), [...$input, 'terms' => ['deliverables' => 'Master']])->assertSessionHasErrors('terms');
    $this->actingAs($admin)->post(route('agreements.store'), [...$input, 'deliverable_items' => [['title' => 'Master', 'kind' => 'video']]])->assertSessionHasErrors('deliverable_items.0.kind');
});

test('a draft saved without items has nothing left to deliver', function () {
    ['signatory' => $admin, 'payee' => $payee, 'agreement' => $agreement] = agreementBetweenLabelAndPayee([], ['deliverable_items' => [['title' => 'Master', 'kind' => 'file']]]);

    $this->actingAs($admin)->put(route('agreements.update', $agreement->id), [
        'name' => $agreement->name, 'agreement_template_id' => $agreement->agreement_template_id, 'licensor' => 'label', 'payee_id' => $payee->id,
    ])->assertSessionHasNoErrors();

    expect($agreement->refresh()->deliverable_items)->toBe([]);
});

test('the release page lists what its agreements still wait for', function () {
    ['label' => $label, 'signatory' => $admin, 'agreement' => $agreement, 'release' => $release] = signedAgreementWithDeliverables();
    $agreement->deliverables()->where('title', 'Master as WAV')->sole()->markAccepted();
    // A voided agreement about it waits for nothing, nor does an agreement about another release.
    $void = Agreement::factory()->create(['label_id' => $label->id, 'payee_id' => $agreement->payee_id]);
    $void->cover([$release->id], []);
    $void->forceFill(['status' => Agreement::VOID])->save();
    $void->deliverables()->create(['title' => 'Bio', 'kind' => 'file']);
    signedAgreementWithDeliverables();

    $this->actingAs($admin)->get(route('releases.show', $release->id))
        ->assertInertia(fn (Assert $page) => $page
            ->has('deliverables', 1)
            ->where('deliverables.0.id', $agreement->id)
            ->where('deliverables.0.payee', 'Example Remixer')
            ->has('deliverables.0.deliverables', 1)
            ->where('deliverables.0.deliverables.0.title', 'Artwork 3000 px'));
});

test('the payee delivers a file for an item once everyone has signed, and it is filed with the release', function () {
    ['label' => $label, 'signatory' => $admin, 'payeeUser' => $payeeUser, 'agreement' => $agreement, 'release' => $release] = signedAgreementWithDeliverables();
    $item = $agreement->deliverables()->where('title', 'Artwork 3000 px')->sole();
    $cover = ReleaseFile::factory()->create(['label_id' => $label->id, 'release_id' => $release->id, 'kind' => ReleaseFileKind::Cover]);

    $this->actingAs($payeeUser)
        ->post(route('my-agreements.deliver', [$agreement->id, $item->id]), ['file' => UploadedFile::fake()->image('artwork.png', 100, 100)])
        ->assertSessionHasNoErrors();

    $file = $item->refresh()->file;

    expect($item->status)->toBe('delivered')
        ->and($file->only(['label_id', 'release_id', 'user_id', 'original_name']))->toBe(['label_id' => $label->id, 'release_id' => $release->id, 'user_id' => $payeeUser->id, 'original_name' => 'artwork.png'])
        ->and($file->kind)->toBe(ReleaseFileKind::Artwork)
        ->and($cover->refresh()->kind)->toBe(ReleaseFileKind::Cover);
    Storage::disk($file->disk)->assertExists($file->path);

    $this->actingAs($payeeUser)
        ->get(route('my-agreements.show', $agreement->id))
        ->assertInertia(fn (Assert $page) => $page
            ->where('agreement.can_deliver', true)
            ->where('agreement.deliverables.1.status', 'delivered')
            ->where('agreement.deliverables.1.file', 'artwork.png'));
    $this->actingAs($admin)
        ->get(route('agreements.show', $agreement->id))
        ->assertInertia(fn (Assert $page) => $page->where('agreement.deliverables.1.file_id', $file->id));
});

test('nobody but the payee delivers, nothing is delivered before all have signed, and a program is refused', function () {
    ['signatory' => $admin, 'payeeUser' => $payeeUser, 'agreement' => $agreement] = signedAgreementWithDeliverables();
    ['payeeUser' => $stranger] = agreementBetweenLabelAndPayee();
    $item = $agreement->deliverables()->firstOrFail();
    $file = ['file' => UploadedFile::fake()->create('master.wav', 10, 'audio/wav')];

    $this->actingAs($admin)->post(route('my-agreements.deliver', [$agreement->id, $item->id]), $file)->assertForbidden();
    $this->actingAs($stranger)->post(route('my-agreements.deliver', [$agreement->id, $item->id]), $file)->assertNotFound();
    $this->actingAs($payeeUser)->post(route('my-agreements.deliver', [$agreement->id, $item->id]), ['file' => UploadedFile::fake()->create('run.php', 1)])->assertSessionHasErrors('file');
    $this->actingAs($admin)->postJson(route('my-agreements.uploads.sign', $agreement->id), ['name' => 'master.wav'])->assertForbidden();
    $this->actingAs($payeeUser)->postJson(route('my-agreements.uploads.sign', $agreement->id), ['name' => 'master.wav'])->assertOk()->assertExactJson(['url' => null]);

    // An item of another agreement is not reached through this one.
    ['agreement' => $other] = signedAgreementWithDeliverables();
    $this->actingAs($payeeUser)->post(route('my-agreements.deliver', [$agreement->id, $other->deliverables()->firstOrFail()->id]), $file)->assertNotFound();

    ['label' => $label, 'payeeUser' => $early, 'agreement' => $unsigned] = agreementBetweenLabelAndPayee();
    $unsigned->cover([Release::factory()->create(['label_id' => $label->id])->id], []);
    $unsigned->update(['deliverable_items' => [['title' => 'Master', 'kind' => 'file']]]);
    $unsigned->send();
    $this->actingAs($early)->post(route('my-agreements.deliver', [$unsigned->id, $unsigned->deliverables()->firstOrFail()->id]), $file)->assertForbidden();

    expect(ReleaseFile::query()->withoutGlobalScope('label')->count())->toBe(0);
});

test('the label accepts what was delivered or hands it back with a note, and the payee delivers again', function () {
    Notification::fake();
    ['signatory' => $admin, 'payeeUser' => $payeeUser, 'agreement' => $agreement] = signedAgreementWithDeliverables();
    $item = $agreement->deliverables()->firstOrFail();
    $deliver = fn (string $name) => $this->actingAs($payeeUser)->post(route('my-agreements.deliver', [$agreement->id, $item->id]), ['file' => UploadedFile::fake()->create($name, 10, 'audio/wav')]);

    $deliver('first.wav')->assertSessionHasNoErrors();
    $first = $item->refresh()->release_file_id;

    $this->actingAs($admin)->post(route('agreements.deliverables.return', [$agreement->id, $item->id]), ['returned_note' => ''])->assertSessionHasErrors('returned_note');
    $this->actingAs($admin)->post(route('agreements.deliverables.return', [$agreement->id, $item->id]), ['returned_note' => 'Clipping at 2:10.'])->assertSessionHasNoErrors();

    expect($item->refresh()->only(['status', 'returned_note']))->toBe(['status' => 'returned', 'returned_note' => 'Clipping at 2:10.']);
    Notification::assertSentTo($payeeUser, DeliverableReturned::class);
    Notification::assertNotSentTo($admin, DeliverableReturned::class);

    $deliver('second.wav')->assertSessionHasNoErrors();

    // The earlier file stays with the release; the item points at the new one.
    expect($item->refresh()->only(['status', 'returned_note']))->toBe(['status' => 'delivered', 'returned_note' => null])
        ->and($item->release_file_id)->not->toBe($first)
        ->and(ReleaseFile::query()->withoutGlobalScope('label')->whereKey($first)->exists())->toBeTrue();

    $this->actingAs($admin)->post(route('agreements.deliverables.accept', [$agreement->id, $item->id]))->assertSessionHasNoErrors();

    expect($item->refresh()->status)->toBe('accepted');
    $deliver('third.wav')->assertStatus(409);
});

test('a signed copy is filed by dropping it, named after its file and matched to the payee it names', function () {
    ['label' => $label, 'signatory' => $admin, 'payee' => $payee, 'payeeUser' => $payeeUser] = agreementBetweenLabelAndPayee();
    ['payeeUser' => $stranger] = agreementBetweenLabelAndPayee();

    $this->actingAs($admin)->post(route('agreements.filed'), ['file' => UploadedFile::fake()->create('signed.exe', 10)])->assertSessionHasErrors('file');
    $this->actingAs($admin)->post(route('agreements.filed'), ['file' => UploadedFile::fake()->create('Remix_deal - Example Remixer signed.pdf', 100, 'application/pdf')])->assertSessionHasNoErrors();
    $this->actingAs($admin)->post(route('agreements.filed'), ['file' => UploadedFile::fake()->create('scan 0042.pdf', 100, 'application/pdf')])->assertSessionHasNoErrors();

    $agreement = Agreement::query()->where('name', 'Remix deal Example Remixer signed')->sole();
    $unmatched = Agreement::query()->where('name', 'scan 0042')->sole();
    [$disk, $path] = explode(':', $agreement->signed_copy_path, 2);

    expect($agreement->only(['status', 'label_id', 'payee_id', 'body', 'signed_copy_name']))->toBe(['status' => 'signed', 'label_id' => $label->id, 'payee_id' => $payee->id, 'body' => null, 'signed_copy_name' => 'Remix_deal - Example Remixer signed.pdf'])
        ->and($unmatched->payee_id)->toBeNull()
        ->and($path)->toStartWith("agreements/{$label->id}/");
    Storage::disk($disk)->assertExists($path);

    $this->actingAs($admin)->get(route('agreements.index'))
        ->assertInertia(fn (Assert $page) => $page->where('agreements.data', fn ($rows) => collect($rows)->pluck('unmatched', 'name')->all() === ['scan 0042' => true, 'Remix deal Example Remixer signed' => false, 'Example remix deal' => false]));
    $this->actingAs($admin)->get(route('agreements.signed-copy', $agreement->id))->assertOk()->assertDownload('Remix_deal - Example Remixer signed.pdf');
    $this->actingAs($payeeUser)->get(route('my-agreements.signed-copy', $agreement->id))->assertOk();
    $this->actingAs($stranger)->get(route('my-agreements.signed-copy', $agreement->id))->assertNotFound();
    $this->actingAs($payeeUser)->get(route('my-agreements.show', $unmatched->id))->assertNotFound();
    $this->actingAs($admin)->get(route('agreements.pdf', $agreement->id))->assertNotFound();
    $this->actingAs($admin)->get(route('agreements.show', $unmatched->id))
        ->assertInertia(fn (Assert $page) => $page->where('agreement.has_text', false)->where('agreement.lines', [])->where('agreement.filed.payee_id', null));
});

test('a filed copy is matched to what exists or to a payee and a contract made on the spot', function () {
    ['label' => $label, 'signatory' => $admin, 'payee' => $payee, 'agreement' => $made] = agreementBetweenLabelAndPayee();
    $this->actingAs($admin)->post(route('agreements.filed'), ['file' => UploadedFile::fake()->create('scan.pdf', 100, 'application/pdf')]);
    $agreement = Agreement::query()->where('name', 'scan')->sole();
    $contract = Contract::factory()->create(['label_id' => $label->id]);
    $track = Track::factory()->create(['label_id' => $label->id, 'release_id' => Release::factory()->create(['label_id' => $label->id])->id]);

    $this->actingAs($admin)->put(route('agreements.match', $agreement->id), ['name' => 'Old remix deal', 'payee_id' => Payee::factory()->create()->id])->assertSessionHasErrors('payee_id');
    $this->actingAs($admin)->put(route('agreements.match', $made->id), ['name' => 'Taken over'])->assertStatus(409);

    $this->actingAs($admin)
        ->put(route('agreements.match', $agreement->id), ['name' => 'Old remix deal', 'signed_on' => '2023-11-07', 'payee_id' => $payee->id, 'contract_id' => $contract->id, 'release_ids' => [$track->release_id], 'track_ids' => [$track->id]])
        ->assertSessionHasNoErrors();

    expect($agreement->refresh()->only(['name', 'payee_id', 'contract_id']))->toBe(['name' => 'Old remix deal', 'payee_id' => $payee->id, 'contract_id' => $contract->id])
        ->and($agreement->tracks()->pluck('tracks.id')->all())->toBe([$track->id])
        ->and($agreement->signed_at->toDateString())->toBe('2023-11-07');

    $this->actingAs($admin)
        ->put(route('agreements.match', $agreement->id), ['name' => 'Old remix deal', 'payee_id' => $payee->id, 'new_payee' => 'New Remixer', 'contract_id' => $contract->id, 'new_contract' => '1'])
        ->assertSessionHasNoErrors();

    $newPayee = Payee::query()->where('name', 'New Remixer')->sole();
    $newContract = Contract::query()->where('name', 'Old remix deal')->sole();

    expect($agreement->refresh()->only(['payee_id', 'contract_id']))->toBe(['payee_id' => $newPayee->id, 'contract_id' => $newContract->id])
        ->and($agreement->releases()->count())->toBe(0)
        ->and($newPayee->label_id)->toBe($label->id)
        ->and($newContract->splits()->count())->toBe(0);
});

test('a signed copy under a name that is no PDF or picture is refused, and one kept under such a name is only ever a download', function () {
    ['signatory' => $admin, 'agreement' => $agreement] = agreementBetweenLabelAndPayee();
    $agreement->send();
    signAgreement($agreement, $admin, 'label');

    // A PDF by its content, under a name a bucket would serve as a web page.
    $this->actingAs($admin)->post(route('agreements.signed-copy.store', $agreement->id), ['file' => UploadedFile::fake()->create('scan.shtml', 100, 'application/pdf'), 'confirmed' => '1'])
        ->assertSessionHasErrors('file');

    Storage::disk('local')->put('agreements/example/copy.shtml', '%PDF-1.4 <script></script>');
    $agreement->forceFill(['signed_copy_path' => 'local:agreements/example/copy.shtml', 'signed_copy_name' => 'copy.shtml'])->save();

    $this->actingAs($admin)->get(route('agreements.signed-copy', [$agreement->id, 'inline' => 1]))->assertOk()->assertDownload('copy.shtml');
});

test('a copy signed elsewhere closes an agreement that is out for signature', function () {
    ['signatory' => $admin, 'payeeUser' => $payeeUser, 'agreement' => $agreement] = agreementBetweenLabelAndPayee();
    $copy = fn () => UploadedFile::fake()->create('scan.pdf', 100, 'application/pdf');

    $this->actingAs($admin)->post(route('agreements.signed-copy.store', $agreement->id), ['file' => $copy(), 'confirmed' => '1'])->assertStatus(409);

    $agreement->send();
    signAgreement($agreement, $admin, 'label');

    $this->actingAs($admin)->post(route('agreements.signed-copy.store', $agreement->id), ['file' => $copy()])->assertSessionHasErrors('confirmed');
    $this->actingAs($admin)->post(route('agreements.signed-copy.store', $agreement->id), ['file' => $copy(), 'confirmed' => '1'])->assertSessionHasNoErrors();

    expect($agreement->refresh()->status)->toBe(Agreement::SIGNED)
        // Who signed here is shown; who signed on the copy is not listed as missing.
        ->and(array_column($agreement->shownLines(), 'capacity'))->toBe(['label']);
    signAgreement($agreement, $payeeUser, 'payee')->assertSessionHasErrors('capacity');
});

test('the contract of a signed agreement is also set on the same recording on another release', function () {
    ['label' => $label, 'signatory' => $admin, 'payeeUser' => $payeeUser, 'agreement' => $agreement] = agreementBetweenLabelAndPayee();
    $single = Release::factory()->create(['label_id' => $label->id, 'name' => 'Example Single']);
    $onAlbum = Track::factory()->create(['label_id' => $label->id, 'release_id' => Release::factory()->create(['label_id' => $label->id])->id, 'isrc' => 'DEEX12600001', 'contract_id' => null]);
    $onSingle = Track::factory()->create(['label_id' => $label->id, 'release_id' => $single->id, 'isrc' => 'DEEX12600001', 'contract_id' => null]);
    $taken = Track::factory()->create(['label_id' => $label->id, 'release_id' => Release::factory()->create(['label_id' => $label->id])->id, 'isrc' => 'DEEX12600001', 'contract_id' => Contract::factory()->create(['label_id' => $label->id])->id]);
    $otherRecording = Track::factory()->create(['label_id' => $label->id, 'release_id' => Release::factory()->create(['label_id' => $label->id])->id, 'isrc' => 'DEEX12600002', 'contract_id' => null]);
    $otherLabel = Track::factory()->create(['isrc' => 'DEEX12600001', 'contract_id' => null]);
    $agreement->cover([$onAlbum->release_id], [$onAlbum->id]);
    $agreement->send();
    signAgreement($agreement, $payeeUser, 'payee');
    signAgreement($agreement, $admin, 'label');
    $before = $taken->contract_id;

    $this->actingAs($admin)->post(route('agreements.contract', $agreement->id))
        ->assertInertiaFlash('toast.message', "Contract created. Set on: {$onAlbum->name}, {$onSingle->name} (Example Single). Left as they are, because they have a contract: {$taken->name} ({$taken->release->name}).");

    $contractId = $agreement->refresh()->contract_id;

    expect($onAlbum->refresh()->contract_id)->toBe($contractId)
        ->and($onSingle->refresh()->contract_id)->toBe($contractId)
        ->and($taken->refresh()->contract_id)->toBe($before)
        ->and($otherRecording->refresh()->contract_id)->toBeNull()
        ->and(Track::query()->withoutGlobalScope('label')->find($otherLabel->id)->contract_id)->toBeNull();
});

test('an agreement covers several releases, a whole release or only some of its tracks, and the contract goes on exactly that', function () {
    ['label' => $label, 'signatory' => $admin, 'payee' => $payee, 'payeeUser' => $payeeUser, 'agreement' => $draft] = agreementBetweenLabelAndPayee();
    $whole = Release::factory()->create(['label_id' => $label->id, 'name' => 'Whole Release']);
    $wholeTrack = Track::factory()->create(['label_id' => $label->id, 'release_id' => $whole->id, 'name' => 'Whole Track', 'isrc' => null, 'contract_id' => null]);
    $partly = Release::factory()->create(['label_id' => $label->id, 'name' => 'Remix EP']);
    $remixOne = Track::factory()->create(['label_id' => $label->id, 'release_id' => $partly->id, 'name' => 'Remix One', 'track_number' => 1, 'isrc' => null, 'contract_id' => null]);
    $remixTwo = Track::factory()->create(['label_id' => $label->id, 'release_id' => $partly->id, 'name' => 'Remix Two', 'track_number' => 2, 'isrc' => null, 'contract_id' => null]);
    $elsewhere = Track::factory()->create(['label_id' => $label->id, 'name' => 'Elsewhere', 'contract_id' => null]);
    $input = ['name' => 'Two releases', 'agreement_template_id' => $draft->agreement_template_id, 'licensor' => 'label', 'payee_id' => $payee->id, 'terms' => ['work_title' => 'Remixes', 'share' => '50']];

    // A track is only on offer with its release, and nothing of another label is.
    $this->actingAs($admin)->post(route('agreements.store'), [...$input, 'release_ids' => [$whole->id], 'track_ids' => [$remixOne->id]])->assertSessionHasErrors('track_ids.0');
    $this->actingAs($admin)->post(route('agreements.store'), [...$input, 'release_ids' => [Release::factory()->create()->id]])->assertSessionHasErrors('release_ids.0');
    $this->actingAs($admin)->post(route('agreements.store'), [...$input, 'release_ids' => [$whole->id, $partly->id], 'track_ids' => [$remixOne->id]])->assertSessionHasNoErrors();

    $agreement = Agreement::query()->where('name', 'Two releases')->sole();

    expect($agreement->coverage())->toBe([
        ['id' => $whole->id, 'name' => 'Whole Release', 'catalog_number' => $whole->catalog_number, 'tracks' => [
            ['id' => $wholeTrack->id, 'name' => 'Whole Track', 'chosen' => false],
        ]],
        ['id' => $partly->id, 'name' => 'Remix EP', 'catalog_number' => $partly->catalog_number, 'tracks' => [
            ['id' => $remixOne->id, 'name' => 'Remix One', 'chosen' => true],
            ['id' => $remixTwo->id, 'name' => 'Remix Two', 'chosen' => false],
        ]],
    ]);

    $this->actingAs($admin)->getJson(route('agreements.release', $partly->id))->assertOk()->assertJsonPath('tracks.1.name', 'Remix Two')->assertJsonPath('tracks.0.chosen', false);
    $this->actingAs($admin)->getJson(route('agreements.release', Release::factory()->create()->id))->assertNotFound();

    // Taking a release away takes its tracks with it.
    $this->actingAs($admin)->put(route('agreements.update', $agreement->id), [...$input, 'release_ids' => [$whole->id], 'track_ids' => []])->assertSessionHasNoErrors();
    expect($agreement->tracks()->count())->toBe(0);
    $this->actingAs($admin)->put(route('agreements.update', $agreement->id), [...$input, 'release_ids' => [$whole->id, $partly->id], 'track_ids' => [$remixOne->id]])->assertSessionHasNoErrors();

    $this->actingAs($admin)->get(route('agreements.index'))
        ->assertInertia(fn (Assert $page) => $page->where('agreements.data.0.covers', [
            ['release' => ['id' => $whole->id, 'name' => 'Whole Release'], 'tracks' => []],
            ['release' => ['id' => $partly->id, 'name' => 'Remix EP'], 'tracks' => [['id' => $remixOne->id, 'name' => 'Remix One']]],
        ]));

    $agreement->send();
    signAgreement($agreement, $payeeUser, 'payee');
    signAgreement($agreement, $admin, 'label');

    $this->actingAs($admin)->post(route('agreements.contract', $agreement->id))
        ->assertInertiaFlash('toast.message', 'Contract created. Set on: Whole Track, Remix One.');

    $contractId = $agreement->refresh()->contract_id;

    // A release ticked without tracks puts the contract on all its tracks.
    expect($wholeTrack->refresh()->contract_id)->toBe($contractId)
        ->and($remixOne->refresh()->contract_id)->toBe($contractId)
        ->and($partly->refresh()->contract_id)->toBeNull()
        ->and($remixTwo->refresh()->contract_id)->toBeNull()
        ->and($elsewhere->refresh()->contract_id)->toBeNull();
});

test('a draft, a withdrawn agreement and a filed copy can be deleted, an agreement signed here cannot', function () {
    ['signatory' => $admin, 'payeeUser' => $payeeUser, 'agreement' => $signed] = agreementBetweenLabelAndPayee();
    $signed->send();
    $this->actingAs($admin)->delete(route('agreements.destroy', $signed->id))->assertStatus(409);
    signAgreement($signed, $payeeUser, 'payee');
    signAgreement($signed, $admin, 'label');
    $this->actingAs($admin)->delete(route('agreements.destroy', $signed->id))->assertStatus(409);

    $withdrawn = Agreement::factory()->create(['label_id' => $signed->label_id, 'agreement_template_id' => $signed->agreement_template_id, 'payee_id' => $signed->payee_id]);
    $withdrawn->send();
    $this->actingAs($admin)->post(route('agreements.void', $withdrawn->id));
    $this->actingAs($admin)->delete(route('agreements.destroy', $withdrawn->id))->assertRedirect(route('agreements.index'));

    $this->actingAs($admin)->post(route('agreements.filed'), ['file' => UploadedFile::fake()->create('duplicate.pdf', 100, 'application/pdf')]);
    $this->actingAs($admin)->post(route('agreements.filed'), ['file' => UploadedFile::fake()->create('kept.pdf', 100, 'application/pdf')]);
    $duplicate = Agreement::query()->where('name', 'duplicate')->sole();
    $kept = Agreement::query()->where('name', 'kept')->sole();
    [$disk, $path] = explode(':', $duplicate->signed_copy_path, 2);
    [, $keptPath] = explode(':', $kept->signed_copy_path, 2);

    $this->actingAs($admin)->get(route('agreements.show', $duplicate->id))->assertInertia(fn (Assert $page) => $page->where('agreement.delete_block', null));
    $this->actingAs($admin)->get(route('agreements.show', $signed->id))->assertInertia(fn (Assert $page) => $page->where('agreement.delete_block', 'This agreement was signed here and is kept as the record of it.'));
    $this->actingAs($admin)->delete(route('agreements.destroy', $duplicate->id))->assertInertiaFlash('toast.message', 'Agreement deleted.');

    expect(Agreement::query()->pluck('id')->all())->toEqualCanonicalizing([$signed->id, $kept->id]);
    Storage::disk($disk)->assertMissing($path);
    Storage::disk($disk)->assertExists($keptPath);
});

test('a remix agreement between label, artist and remixer needs all three signatures and makes one contract with both shares', function () {
    ['label' => $label, 'signatory' => $admin, 'payee' => $remixer, 'payeeUser' => $remixerUser, 'agreement' => $agreement] = agreementBetweenLabelAndPayee();
    $artist = Payee::factory()->create(['label_id' => $label->id, 'name' => 'Example Artist']);
    $artistUser = User::factory()->create();
    $label->users()->attach($artistUser, ['role' => LabelRole::Payee->value, 'payee_id' => $artist->id]);

    // The label grants the rights; the artist is a party all the same.
    $this->actingAs($admin)->put(route('agreements.update', $agreement->id), [
        'name' => $agreement->name, 'agreement_template_id' => $agreement->agreement_template_id, 'licensor' => 'label',
        'payee_id' => $remixer->id, 'artist_payee_id' => $artist->id, 'terms' => ['share' => '25', 'artist_share' => '25', 'work_title' => 'Example Remix'],
    ])->assertSessionHasNoErrors();
    $agreement->refresh()->send();

    signAgreement($agreement, $remixerUser, 'payee');
    signAgreement($agreement, $admin, 'label');

    expect($agreement->refresh()->status)->toBe(Agreement::SENT);

    signAgreement($agreement, $artistUser, 'artist')->assertSessionHasNoErrors();
    $this->actingAs($admin)->post(route('agreements.contract', $agreement->id))->assertSessionHasNoErrors();

    expect($agreement->refresh()->status)->toBe(Agreement::SIGNED)
        ->and(Contract::query()->sole()->splits()->orderBy('id')->get()->map(fn ($split): array => [$split->payee_id, (float) $split->split_amount])->all())
        ->toBe([[$remixer->id, 0.25], [$artist->id, 0.25]]);
});

test('the shares of an agreement cannot hand out more than everything', function () {
    ['signatory' => $admin, 'payee' => $remixer, 'agreement' => $agreement] = agreementBetweenLabelAndPayee();

    $this->actingAs($admin)->put(route('agreements.update', $agreement->id), [
        'name' => $agreement->name, 'agreement_template_id' => $agreement->agreement_template_id, 'licensor' => 'label',
        'payee_id' => $remixer->id, 'terms' => ['share' => '60', 'artist_share' => '50'],
    ])->assertSessionHasErrors('terms.artist_share');
});

test('a track that is on two covered releases is ticked under both and saved once', function () {
    ['label' => $label, 'signatory' => $admin, 'payee' => $payee, 'agreement' => $agreement] = agreementBetweenLabelAndPayee();
    $single = Release::factory()->create(['label_id' => $label->id]);
    $album = Release::factory()->create(['label_id' => $label->id]);
    $track = Track::factory()->create(['label_id' => $label->id, 'release_id' => $single->id]);
    $track->putOn($album->id, 3);

    $this->actingAs($admin)->put(route('agreements.update', $agreement->id), [
        'name' => $agreement->name, 'agreement_template_id' => $agreement->agreement_template_id, 'licensor' => 'label', 'payee_id' => $payee->id,
        'release_ids' => [$single->id, $album->id], 'track_ids' => [$track->id, $track->id],
    ])->assertSessionHasNoErrors();

    expect($agreement->tracks()->pluck('tracks.id')->all())->toBe([$track->id])
        ->and($agreement->releases()->count())->toBe(2);
});

test('an item that came another way is marked as received, an accepted one is not accepted twice', function () {
    ['signatory' => $admin, 'agreement' => $agreement] = signedAgreementWithDeliverables();
    $item = $agreement->deliverables()->firstOrFail();
    $accept = fn () => $this->actingAs($admin)->post(route('agreements.deliverables.accept', [$agreement->id, $item->id]));

    $item->update(['status' => 'returned', 'returned_note' => 'Again.']);
    $accept()->assertSessionHasNoErrors();

    expect($item->refresh()->only(['status', 'returned_note']))->toBe(['status' => 'accepted', 'returned_note' => null]);
    $accept()->assertStatus(409);
});

test('a sent agreement warns about a payee nobody can sign for and asks again only those who have not signed', function () {
    Notification::fake();
    ['label' => $label, 'signatory' => $admin, 'payee' => $payee, 'payeeUser' => $payeeUser, 'agreement' => $agreement] = agreementBetweenLabelAndPayee();
    $label->users()->updateExistingPivot($payeeUser->id, ['payee_id' => null]);
    $agreement->send();

    $this->actingAs($admin)->get(route('agreements.show', $agreement->id))
        ->assertInertia(fn (Assert $page) => $page->where('agreement.unlinked', ['Example Remixer']));

    $label->users()->updateExistingPivot($payeeUser->id, ['payee_id' => $payee->id]);
    $this->actingAs($admin)->get(route('agreements.show', $agreement->id))
        ->assertInertia(fn (Assert $page) => $page->where('agreement.unlinked', []));

    signAgreement($agreement, $admin, 'label');
    Notification::fake();
    $this->actingAs($admin)->post(route('agreements.resend', $agreement->id))->assertSessionHasNoErrors();

    Notification::assertSentTo($payeeUser, AgreementToSign::class);
    Notification::assertNotSentTo($admin, AgreementToSign::class);

    ['signatory' => $other, 'agreement' => $draft] = agreementBetweenLabelAndPayee();
    $this->actingAs($other)->post(route('agreements.resend', $draft->id))->assertStatus(409);
});

test('a withdrawn agreement is drafted again with its template, parties, terms and coverage', function () {
    ['signatory' => $admin, 'agreement' => $agreement] = agreementBetweenLabelAndPayee();
    $release = Release::factory()->create(['label_id' => $agreement->label_id]);
    $agreement->cover([$release->id], []);
    $agreement->send();

    $this->actingAs($admin)->post(route('agreements.redraft', $agreement->id))->assertStatus(409);

    $this->actingAs($admin)->post(route('agreements.void', $agreement->id));
    $response = $this->actingAs($admin)->post(route('agreements.redraft', $agreement->id));

    $draft = Agreement::query()->where('status', Agreement::DRAFT)->sole();
    $response->assertRedirect(route('agreements.show', $draft->id));
    expect($draft->only(['name', 'agreement_template_id', 'payee_id', 'terms']))->toBe($agreement->only(['name', 'agreement_template_id', 'payee_id', 'terms']))
        ->and($draft->releases()->pluck('releases.id')->all())->toBe([$release->id])
        ->and($agreement->refresh()->status)->toBe(Agreement::VOID);
});

test('the agreements list is searched by agreement and payee, sorted, and narrowed to those to match or out for signature', function () {
    ['label' => $label, 'signatory' => $admin, 'agreement' => $sent] = agreementBetweenLabelAndPayee();
    $sent->send();
    $other = Payee::factory()->create(['label_id' => $label->id, 'name' => 'Example Artist']);
    $draft = Agreement::factory()->create(['label_id' => $label->id, 'payee_id' => $other->id, 'name' => 'Album deal']);
    $filed = Agreement::factory()->create(['label_id' => $label->id, 'payee_id' => null, 'name' => 'Old scan', 'status' => Agreement::SIGNED, 'signed_copy_path' => 'local:x.pdf']);
    $names = fn (array $query) => collect($this->actingAs($admin)->get(route('agreements.index', $query))->viewData('page')['props']['agreements']['data'])->pluck('name')->all();

    expect($names(['search' => 'Remixer']))->toBe(['Example remix deal'])
        ->and($names(['search' => 'Album']))->toBe(['Album deal'])
        ->and($names(['out' => 1]))->toBe(['Example remix deal'])
        ->and($names(['unmatched' => 1]))->toBe(['Old scan'])
        ->and($names(['sort' => 'name']))->toBe(['Album deal', 'Example remix deal', 'Old scan'])
        ->and($names(['sort' => 'payee', 'direction' => 'asc']))->toBe(['Album deal', 'Example remix deal', 'Old scan']);
});

test('a template names how many drafts lose their text when it is deleted', function () {
    ['label' => $label, 'signatory' => $admin, 'agreement' => $draft] = agreementBetweenLabelAndPayee();
    Agreement::factory()->create(['label_id' => $label->id, 'agreement_template_id' => $draft->agreement_template_id, 'status' => Agreement::SIGNED]);

    $this->actingAs($admin)->get(route('agreement-templates.index'))
        ->assertInertia(fn (Assert $page) => $page->where('templates.0.drafts_count', 1));
});

test('the page of a three-party agreement names the original artist', function () {
    ['label' => $label, 'signatory' => $admin, 'agreement' => $agreement] = agreementBetweenLabelAndPayee();
    $artist = Payee::factory()->create(['label_id' => $label->id, 'name' => 'Example Artist']);
    $agreement->update(['artist_payee_id' => $artist->id]);

    $this->actingAs($admin)->get(route('agreements.show', $agreement->id))
        ->assertInertia(fn (Assert $page) => $page->where('agreement.artist', ['id' => $artist->id, 'name' => 'Example Artist'])
            ->where('agreement.unlinked', ['Example Artist']));
});

/**
 * A signed agreement about a release of two tracks that asks for a file
 * and for the metadata sheet.
 *
 * @return array{label: Label, signatory: User, payee: Payee, payeeUser: User, agreement: Agreement, release: Release, tracks: list<Track>, sheet: AgreementDeliverable}
 */
function signedAgreementWithSheet(): array
{
    $setup = agreementBetweenLabelAndPayee();
    $release = Release::factory()->create(['label_id' => $setup['label']->id]);
    $tracks = [
        Track::factory()->create(['label_id' => $setup['label']->id, 'release_id' => $release->id, 'name' => 'First', 'track_number' => 1, 'credits' => ['composers' => ['Robin Example'], 'producers' => ['Pat Producer']]]),
        Track::factory()->create(['label_id' => $setup['label']->id, 'release_id' => $release->id, 'name' => 'Second', 'version' => 'Dub', 'track_number' => 2]),
    ];
    $setup['agreement']->cover([$release->id], []);
    $setup['agreement']->update(['deliverable_items' => [['title' => 'Master as WAV', 'kind' => 'file'], ['title' => 'Metadata sheet for every track', 'kind' => 'metadata']]]);
    $setup['agreement']->send();
    signAgreement($setup['agreement'], $setup['payeeUser'], 'payee');
    signAgreement($setup['agreement'], $setup['signatory'], 'label');

    return [
        ...$setup, 'agreement' => $setup['agreement']->refresh(), 'release' => $release, 'tracks' => $tracks,
        'sheet' => $setup['agreement']->deliverables()->where('kind', AgreementDeliverable::METADATA)->sole(),
    ];
}

/**
 * What a payee enters on the sheet for one track.
 *
 * @param  array<string, mixed>  $changes
 * @return array<string, mixed>
 */
function sheetEntry(Track $track, array $changes = []): array
{
    return [
        'track_id' => $track->id,
        'writers' => [['name' => 'Robin Example', 'role' => 'both', 'share' => '100', 'ipi' => '00123456789', 'society' => 'PRS', 'publisher' => null]],
        'samples' => [],
        'cover' => false,
        'ai_recording' => 'none',
        'ai_composition' => 'none',
        'ai_lyrics' => 'none',
        'explicit' => null,
        'language' => 'en',
        'lyrics' => null,
        ...$changes,
    ];
}

test('a line of the deliverables that names the metadata becomes a sheet the payee fills in, and takes no file', function () {
    ['payeeUser' => $payeeUser, 'agreement' => $agreement, 'release' => $release, 'tracks' => $tracks, 'sheet' => $sheet] = signedAgreementWithSheet();

    expect($agreement->deliverables()->pluck('kind', 'title')->all())->toBe(['Master as WAV' => 'file', 'Metadata sheet for every track' => 'metadata']);

    // It opens with what the label has on the tracks, for the payee to correct.
    $this->actingAs($payeeUser)->get(route('my-agreements.sheet', [$agreement->id, $sheet->id]))
        ->assertInertia(fn (Assert $page) => $page->component('my-agreements/sheet')
            ->where('agreement.label', 'Example Records')
            ->has('tracks', 2)
            ->where('tracks.0.title', 'First')
            ->where('tracks.0.writers', [['name' => 'Robin Example', 'role' => 'music', 'share' => '', 'ipi' => '', 'society' => '', 'publisher' => '']])
            ->where('tracks.1.title', 'Second (Dub)')
            ->where('tracks.1.writers', [])
            ->where('tracks.1.ai_recording', ''));

    $this->actingAs($payeeUser)->post(route('my-agreements.deliver', [$agreement->id, $sheet->id]), ['file' => UploadedFile::fake()->create('sheet.pdf', 10, 'application/pdf')])->assertNotFound();

    // An agreement about chosen tracks asks about those only.
    $agreement->cover([$release->id], [$tracks[1]->id]);

    $this->actingAs($payeeUser)->get(route('my-agreements.sheet', [$agreement->id, $sheet->id]))
        ->assertInertia(fn (Assert $page) => $page->has('tracks', 1)->where('tracks.0.track_id', $tracks[1]->id));
});

test('the payee confirms the sheet, which is kept as the text its hash is taken of and opens again as confirmed', function () {
    ['payeeUser' => $payeeUser, 'agreement' => $agreement, 'tracks' => $tracks, 'sheet' => $sheet] = signedAgreementWithSheet();
    $second = sheetEntry($tracks[1], [
        'writers' => [['name' => 'Robin Example', 'role' => 'music', 'share' => '66.67'], ['name' => 'Sam Sample', 'role' => 'words', 'share' => '33.33']],
        'samples' => [['what' => 'Drum break of an example record', 'link' => 'https://example.com/break', 'cleared' => true]],
        'cover' => true, 'cover_title' => 'An Example Song', 'cover_writers' => 'Olivia Original',
    ]);

    $this->actingAs($payeeUser)->post(route('my-agreements.sheet.confirm', [$agreement->id, $sheet->id]), ['confirmed' => true, 'tracks' => [sheetEntry($tracks[0]), $second]])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('my-agreements.show', $agreement->id));

    $sheet->refresh();
    $kept = json_decode((string) $sheet->sheet, true);

    expect($sheet->status)->toBe('delivered')
        ->and($sheet->sheet_hash)->toBe(hash('sha256', (string) $sheet->sheet))
        ->and($kept['confirmed_by'])->toBe('Robin Example')
        ->and($kept['agreement'])->toBe('Example remix deal')
        ->and(array_column($kept['tracks'], 'title'))->toBe(['First', 'Second (Dub)'])
        ->and($kept['tracks'][1]['writers'][1])->toBe(['name' => 'Sam Sample', 'role' => 'words', 'share' => '33.33', 'ipi' => null, 'society' => null, 'publisher' => null])
        ->and($kept['tracks'][1]['samples'])->toBe([['what' => 'Drum break of an example record', 'link' => 'https://example.com/break', 'cleared' => true]])
        ->and($kept['tracks'][1]['cover_title'])->toBe('An Example Song')
        // Nothing is written to a track before the label accepts the sheet.
        ->and($tracks[0]->refresh()->only(['credits', 'ai_recording', 'language']))->toBe(['credits' => ['composers' => ['Robin Example'], 'producers' => ['Pat Producer']], 'ai_recording' => null, 'language' => null]);

    $this->actingAs($payeeUser)->get(route('my-agreements.show', $agreement->id))
        ->assertInertia(fn (Assert $page) => $page->where('agreement.deliverables.1.kind', 'metadata')
            ->where('agreement.deliverables.1.status', 'delivered')
            ->where('agreement.deliverables.1.sheet.confirmed_by', 'Robin Example')
            ->where('agreement.deliverables.1.sheet_hash', $sheet->sheet_hash));

    $this->actingAs($payeeUser)->get(route('my-agreements.sheet', [$agreement->id, $sheet->id]))
        ->assertInertia(fn (Assert $page) => $page->where('tracks.0.writers.0.ipi', '00123456789')
            ->where('tracks.0.ai_lyrics', 'none')
            ->where('tracks.1.cover', true)
            ->where('tracks.1.cover_writers', 'Olivia Original')
            ->where('tracks.1.samples.0.cleared', true));
});

test('a sheet is not confirmed while something is missing, the shares are not everything or it names other tracks', function () {
    ['label' => $label, 'payeeUser' => $payeeUser, 'agreement' => $agreement, 'tracks' => $tracks, 'sheet' => $sheet] = signedAgreementWithSheet();
    $foreign = Track::factory()->create();
    $confirm = fn (array $first, array $more = ['confirmed' => true], ?array $second = null) => $this->actingAs($payeeUser)
        ->post(route('my-agreements.sheet.confirm', [$agreement->id, $sheet->id]), [...$more, 'tracks' => array_values(array_filter([sheetEntry($tracks[0], $first), $second ?? sheetEntry($tracks[1])]))]);

    $confirm([], [])->assertSessionHasErrors('confirmed');
    $confirm(['writers' => []])->assertSessionHasErrors('tracks.0.writers');
    $confirm(['writers' => [['name' => 'Robin Example', 'role' => 'music', 'share' => '60'], ['name' => 'Sam Sample', 'role' => 'words', 'share' => '30']]])
        ->assertSessionHasErrors(['tracks.0.writers' => 'The shares of the writers have to add up to 100 %; they add up to 90 %.']);
    $confirm(['writers' => [['name' => '', 'role' => 'singer', 'share' => '100']]])->assertSessionHasErrors(['tracks.0.writers.0.name', 'tracks.0.writers.0.role']);
    $confirm(['ai_lyrics' => null])->assertSessionHasErrors(['tracks.0.ai_lyrics' => 'Say how AI was used.']);
    $confirm(['cover' => true])->assertSessionHasErrors(['tracks.0.cover_title' => 'Name the original song.', 'tracks.0.cover_writers']);
    $confirm(['samples' => [['what' => '', 'link' => 'not a link', 'cleared' => false]]])->assertSessionHasErrors(['tracks.0.samples.0.what', 'tracks.0.samples.0.link']);
    // Every track of the agreement, and no track of anyone else.
    $confirm([], ['confirmed' => true], [])->assertSessionHasErrors('tracks');
    $confirm([], ['confirmed' => true], sheetEntry($foreign))->assertSessionHasErrors('tracks');
    $confirm([], ['confirmed' => true], sheetEntry($tracks[0]))->assertSessionHasErrors('tracks.0.track_id');

    expect($sheet->refresh()->only(['status', 'sheet', 'sheet_hash']))->toBe(['status' => 'open', 'sheet' => null, 'sheet_hash' => null])
        ->and($label->id)->not->toBe($foreign->label_id);
});

test('nobody but the payee of a signed agreement fills in its sheet', function () {
    ['signatory' => $admin, 'payeeUser' => $payeeUser, 'agreement' => $agreement, 'tracks' => $tracks, 'sheet' => $sheet] = signedAgreementWithSheet();
    ['payeeUser' => $stranger] = agreementBetweenLabelAndPayee();
    ['agreement' => $other, 'sheet' => $otherSheet] = signedAgreementWithSheet();
    $input = ['confirmed' => true, 'tracks' => [sheetEntry($tracks[0]), sheetEntry($tracks[1])]];

    $this->actingAs($admin)->get(route('my-agreements.sheet', [$agreement->id, $sheet->id]))->assertForbidden();
    $this->actingAs($admin)->post(route('my-agreements.sheet.confirm', [$agreement->id, $sheet->id]), $input)->assertForbidden();
    $this->actingAs($stranger)->get(route('my-agreements.sheet', [$agreement->id, $sheet->id]))->assertNotFound();
    $this->actingAs($stranger)->post(route('my-agreements.sheet.confirm', [$agreement->id, $sheet->id]), $input)->assertNotFound();
    // Neither the sheet of another agreement nor an item that is a file is reached through this one.
    $this->actingAs($payeeUser)->post(route('my-agreements.sheet.confirm', [$agreement->id, $otherSheet->id]), $input)->assertNotFound();
    $this->actingAs($payeeUser)->get(route('my-agreements.sheet', [$agreement->id, $agreement->deliverables()->where('kind', 'file')->sole()->id]))->assertNotFound();

    // Not before everyone has signed.
    ['label' => $label, 'payeeUser' => $early, 'agreement' => $unsigned] = agreementBetweenLabelAndPayee();
    $unsigned->cover([Release::factory()->create(['label_id' => $label->id])->id], []);
    $unsigned->update(['deliverable_items' => [['title' => 'Metadata', 'kind' => 'metadata']]]);
    $unsigned->send();
    $this->actingAs($early)->get(route('my-agreements.sheet', [$unsigned->id, $unsigned->deliverables()->sole()->id]))->assertForbidden();

    expect($sheet->refresh()->sheet)->toBeNull()
        ->and($otherSheet->refresh()->sheet)->toBeNull()
        ->and($other->id)->not->toBe($agreement->id);
});

test('accepting a confirmed sheet writes what the tracks have fields for, and a sheet handed back is confirmed again', function () {
    Notification::fake();
    ['signatory' => $admin, 'payeeUser' => $payeeUser, 'agreement' => $agreement, 'tracks' => $tracks, 'sheet' => $sheet] = signedAgreementWithSheet();
    $accept = fn () => $this->actingAs($admin)->post(route('agreements.deliverables.accept', [$agreement->id, $sheet->id]));
    $confirm = fn (array $second = []) => $this->actingAs($payeeUser)->post(route('my-agreements.sheet.confirm', [$agreement->id, $sheet->id]), ['confirmed' => true, 'tracks' => [
        sheetEntry($tracks[0], [
            'writers' => [['name' => 'Robin Example', 'role' => 'music', 'share' => '50', 'publisher' => 'Example Songs'], ['name' => 'Sam Sample', 'role' => 'words', 'share' => '50', 'publisher' => 'Example Songs']],
            'ai_recording' => 'partly', 'explicit' => 'explicit', 'language' => 'de', 'lyrics' => "La la\nla",
        ]),
        sheetEntry($tracks[1], $second),
    ]]);

    // There is nothing to accept before the payee confirmed, and a sheet does not come another way.
    $accept()->assertStatus(409);

    $confirm()->assertSessionHasNoErrors();
    $accept()->assertSessionHasNoErrors();

    expect($sheet->refresh()->status)->toBe('accepted')
        ->and($tracks[0]->refresh()->credits)->toBe(['composers' => ['Robin Example'], 'producers' => ['Pat Producer'], 'lyricists' => ['Sam Sample'], 'publishers' => ['Example Songs']])
        ->and($tracks[0]->only(['ai_recording', 'ai_composition', 'ai_lyrics', 'explicit', 'language', 'lyrics']))->toBe(['ai_recording' => 'partly', 'ai_composition' => 'none', 'ai_lyrics' => 'none', 'explicit' => 'explicit', 'language' => 'de', 'lyrics' => "La la\nla"])
        ->and($tracks[1]->refresh()->credits)->toBe(['composers' => ['Robin Example'], 'lyricists' => ['Robin Example']]);

    $confirm()->assertStatus(409);
    $this->actingAs($payeeUser)->get(route('my-agreements.sheet', [$agreement->id, $sheet->id]))->assertStatus(409);

    $this->actingAs($admin)->post(route('agreements.deliverables.return', [$agreement->id, $sheet->id]), ['returned_note' => 'The second track has a co-writer.'])->assertSessionHasNoErrors();
    Notification::assertSentTo($payeeUser, DeliverableReturned::class);

    // It opens with what was confirmed, and the note of the label.
    $this->actingAs($payeeUser)->get(route('my-agreements.sheet', [$agreement->id, $sheet->id]))
        ->assertInertia(fn (Assert $page) => $page->where('deliverable.returned_note', 'The second track has a co-writer.')
            ->where('tracks.0.writers.1.name', 'Sam Sample'));

    $confirm(['writers' => [['name' => 'Robin Example', 'role' => 'both', 'share' => '50'], ['name' => 'Chris Cowriter', 'role' => 'music', 'share' => '50']]])->assertSessionHasNoErrors();

    expect($sheet->refresh()->only(['status', 'returned_note']))->toBe(['status' => 'delivered', 'returned_note' => null])
        ->and($sheet->sheet_hash)->toBe(hash('sha256', (string) $sheet->sheet));

    $accept()->assertSessionHasNoErrors();

    expect($tracks[1]->refresh()->credits)->toBe(['composers' => ['Robin Example', 'Chris Cowriter'], 'lyricists' => ['Robin Example']]);
});

test('the label asks for the sheet of an agreement that was sent without one, once', function () {
    ['signatory' => $admin, 'agreement' => $agreement] = signedAgreementWithDeliverables();
    ['signatory' => $otherAdmin, 'agreement' => $draft] = agreementBetweenLabelAndPayee();
    $ask = fn (Agreement $of, ?User $as = null) => $this->actingAs($as ?? $admin)->post(route('agreements.deliverables.sheet', $of->id));

    $this->actingAs($admin)->get(route('agreements.show', $agreement->id))
        ->assertInertia(fn (Assert $page) => $page->where('agreement.can_ask_for_sheet', true));

    $ask($agreement, $otherAdmin)->assertNotFound();
    $ask($agreement)->assertSessionHasNoErrors();

    expect($agreement->deliverables()->where('kind', 'metadata')->sole()->only(['title', 'status']))->toBe(['title' => 'Metadata sheet', 'status' => 'open']);

    $ask($agreement)->assertStatus(409);
    $this->actingAs($admin)->get(route('agreements.show', $agreement->id))
        ->assertInertia(fn (Assert $page) => $page->where('agreement.can_ask_for_sheet', false)->where('agreement.deliverables.2.kind', 'metadata'));

    // Not of a draft, and not without a release whose tracks it would list.
    $ask($draft, $otherAdmin)->assertStatus(409);
    $draft->send();
    $ask($draft, $otherAdmin)->assertStatus(409);

    expect($draft->deliverables()->count())->toBe(0);
});
