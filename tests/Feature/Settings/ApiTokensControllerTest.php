<?php

use App\Enums\ApiAccess;
use App\Enums\LabelRole;
use App\Models\ApiToken;
use App\Models\Label;
use App\Models\User;
use Illuminate\Support\Str;
use Inertia\Support\SessionKey;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Passport\Client;
use Laravel\Passport\RefreshToken;

/**
 * An admin of the label who confirmed their password, as the token page asks.
 */
function confirmedAdmin(Label $label, ?User $admin = null): mixed
{
    return test()->actingAs($admin ?? labelAdmin($label))->withSession(['auth.password_confirmed_at' => now()->unix()]);
}

/**
 * What an app holds that a person connected to their account through OAuth.
 */
function connectedApp(User $user, string $name = 'Example Assistant'): ApiToken
{
    $client = Client::factory()->asPublic()->create(['name' => $name, 'redirect_uris' => ['https://assistant.example.com/callback']]);

    $token = ApiToken::query()->create([
        'id' => Str::random(80),
        'user_id' => $user->id,
        'client_id' => $client->id,
        'scopes' => [ApiAccess::CONNECTED_APP],
        'revoked' => false,
        'expires_at' => now()->addDay(),
    ]);

    RefreshToken::query()->create(['id' => Str::random(80), 'access_token_id' => $token->id, 'revoked' => false, 'expires_at' => now()->addDays(90)]);

    return $token;
}

test('the token page is for admins who are signed in', function () {
    $label = Label::factory()->create();
    $payee = User::factory()->create(['current_label_id' => $label->id]);
    $label->users()->attach($payee, ['role' => LabelRole::Payee->value]);

    [$token] = ApiToken::issue($label, labelAdmin($label), 'Website', ApiAccess::Read);

    $this->get(route('api-tokens.index'))->assertRedirect(route('login'));

    $asPayee = fn () => $this->actingAs($payee)->withSession(['auth.password_confirmed_at' => now()->unix()]);

    $asPayee()->get(route('api-tokens.index'))->assertRedirect(route('portal.index'));
    $asPayee()->post(route('api-tokens.store'), ['name' => 'Mine', 'access' => 'write', 'expires' => 'never'])->assertForbidden();
    $asPayee()->delete(route('api-tokens.destroy', $token->id))->assertForbidden();

    expect(ApiToken::query()->sole()->revoked)->toBeFalse();
});

test('seeing and making tokens asks for the password again', function () {
    $label = Label::factory()->create();
    $admin = labelAdmin($label);

    $this->actingAs($admin)->get(route('api-tokens.index'))->assertRedirect(route('password.confirm'));
    $this->actingAs($admin)
        ->post(route('api-tokens.store'), ['name' => 'Website', 'access' => 'write', 'expires' => 'never'])
        ->assertRedirect(route('password.confirm'));

    expect(ApiToken::query()->count())->toBe(0);
});

test('the page lists the tokens of the label and of no other', function () {
    $this->travelTo('2026-12-04 10:00:00');
    $label = Label::factory()->create();
    $admin = labelAdmin($label);
    $admin->update(['name' => 'Zoe Example']);
    [$token] = ApiToken::issue($label, $admin, 'Website', ApiAccess::Website, now()->addDays(30));
    apiToken(Label::factory()->create());

    confirmedAdmin($label, $admin)->get(route('api-tokens.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('settings/api-tokens')
            ->where('tokens', [[
                'id' => $token->id,
                'name' => 'Website',
                'access' => 'Website',
                'made_by' => 'Zoe Example',
                'created_at' => '2026-12-04T10:00:00+00:00',
                'last_used_at' => null,
                'expires_at' => $token->expires_at->toIso8601String(),
                'expired' => false,
            ]])
            ->where('apps', [])
            ->where('apiUrl', url('api/v1'))
            ->where('mcpUrl', url('mcp'))
            ->has('levels', 3));
});

test('making a token hands it out once and it opens the label', function () {
    $label = Label::factory()->create();
    $admin = labelAdmin($label);

    confirmedAdmin($label, $admin)->from(route('api-tokens.index'))
        ->post(route('api-tokens.store'), ['name' => 'Accounting script', 'access' => 'read', 'expires' => '90'])
        ->assertRedirect(route('api-tokens.index'))
        ->assertInertiaFlash('apiToken.name', 'Accounting script')
        ->assertInertiaFlash('toast.message', 'Token made. Copy it now: it is not shown again.');

    $plain = session(SessionKey::FLASH_DATA)['apiToken']['token'];
    $token = ApiToken::query()->sole();

    expect($token->label_id)->toBe($label->id)
        ->and($token->user_id)->toBe($admin->id)
        ->and($token->scopes)->toBe(['website', 'read'])
        ->and($token->expires_at->isSameDay(now()->addDays(90)))->toBeTrue();

    // The page that follows shows it; the one after that no longer has it.
    $this->get(route('api-tokens.index'))->assertInertia(fn (Assert $page) => $page->hasFlash('apiToken.token', $plain));
    $this->get(route('api-tokens.index'))->assertInertia(fn (Assert $page) => $page->missingFlash('apiToken'));

    withApiToken($plain)->getJson('/api/v1/releases')->assertOk();
});

test('a token made without an end is listed without one', function () {
    $label = Label::factory()->create();

    confirmedAdmin($label)->post(route('api-tokens.store'), ['name' => 'Website', 'access' => 'website', 'expires' => 'never']);

    $this->get(route('api-tokens.index'))->assertInertia(fn (Assert $page) => $page
        ->where('tokens.0.expires_at', null)
        ->where('tokens.0.expired', false));
});

test('a token is not made from input the form does not offer', function (array $input, string $field, string $message) {
    $label = Label::factory()->create();

    confirmedAdmin($label)
        ->post(route('api-tokens.store'), [...['name' => 'Website', 'access' => 'read', 'expires' => '30'], ...$input])
        ->assertSessionHasErrors([$field => $message]);

    expect(ApiToken::query()->count())->toBe(0);
})->with([
    'no name' => [['name' => ''], 'name', 'The name field is required.'],
    'an access level there is none of' => [['access' => 'everything'], 'access', 'The selected access is invalid.'],
    'the scope of a connected app' => [['access' => 'mcp:use'], 'access', 'The selected access is invalid.'],
    'an end of its own' => [['expires' => '100000'], 'expires', 'The selected expires is invalid.'],
]);

test('deleting a token stops it, whoever of the admins made it', function () {
    $label = Label::factory()->create();
    [$token, $plain] = ApiToken::issue($label, labelAdmin($label), 'Website', ApiAccess::Read);

    $this->actingAs(labelAdmin($label))->from(route('api-tokens.index'))
        ->delete(route('api-tokens.destroy', $token->id))
        ->assertRedirect(route('api-tokens.index'))
        ->assertInertiaFlash('toast.message', 'Token deleted. It stopped working.');

    expect($token->fresh()->revoked)->toBeTrue();
    withApiToken($plain)->getJson('/api/v1/releases')->assertUnauthorized();
});

test('an admin cannot delete the token of another label', function () {
    $label = Label::factory()->create();
    $other = Label::factory()->create();
    [$token, $plain] = ApiToken::issue($other, labelAdmin($other), 'Website', ApiAccess::Read);

    $this->actingAs(labelAdmin($label))->delete(route('api-tokens.destroy', $token->id))->assertNotFound();

    expect($token->fresh()->revoked)->toBeFalse();
    withApiToken($plain)->getJson('/api/v1/releases')->assertOk();
});

test('an admin sees the apps connected to their own account only', function () {
    $this->travelTo('2026-12-04 10:00:00');
    $label = Label::factory()->create();
    $admin = labelAdmin($label);
    $app = connectedApp($admin);
    connectedApp(labelAdmin($label), 'App of a colleague');

    confirmedAdmin($label, $admin)->get(route('api-tokens.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('tokens', [])
            ->where('apps', [[
                'id' => $app->client_id,
                'name' => 'Example Assistant',
                'sent_to' => 'assistant.example.com/callback',
                'connected_at' => '2026-12-04T10:00:00+00:00',
                'last_used_at' => null,
            ]]));
});

test('an app whose access ran out and cannot be renewed is no longer listed', function () {
    $label = Label::factory()->create();
    $admin = labelAdmin($label);
    connectedApp($admin);

    $this->travel(91)->days();

    confirmedAdmin($label, $admin)->get(route('api-tokens.index'))->assertInertia(fn (Assert $page) => $page->where('apps', []));
});

test('disconnecting an app stops what it holds and what would renew it', function () {
    $label = Label::factory()->create();
    $admin = labelAdmin($label);
    $app = connectedApp($admin);

    $this->actingAs($admin)->from(route('api-tokens.index'))
        ->delete(route('api-tokens.disconnect', $app->client_id))
        ->assertRedirect(route('api-tokens.index'))
        ->assertInertiaFlash('toast.message', 'App disconnected.');

    expect($app->fresh()->revoked)->toBeTrue()
        ->and(RefreshToken::query()->where('access_token_id', $app->id)->sole()->revoked)->toBeTrue();
});

test('an admin cannot disconnect the app of someone else', function () {
    $label = Label::factory()->create();
    $app = connectedApp(labelAdmin($label));

    $this->actingAs(labelAdmin($label))->delete(route('api-tokens.disconnect', $app->client_id))->assertNotFound();

    expect($app->fresh()->revoked)->toBeFalse();
});
