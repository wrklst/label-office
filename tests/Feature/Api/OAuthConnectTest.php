<?php

use App\Enums\ApiAccess;
use App\Enums\LabelRole;
use App\Models\ApiToken;
use App\Models\Label;
use App\Models\Release;
use App\Models\User;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;

const CALLBACK = 'https://claude.ai/api/mcp/auth_callback';

/**
 * An app registers itself, as an MCP client does before it asks a person for access.
 */
function registeredApp(string $redirect = CALLBACK): string
{
    return test()->postJson('/oauth/register', ['client_name' => 'Example Assistant', 'redirect_uris' => [$redirect]])->assertCreated()->json('client_id');
}

/**
 * The app sends the signed-in person to the page that asks whether to connect it.
 *
 * @param  array<string, string>  $with
 */
function askToConnect(User $user, string $client, string $verifier, array $with = []): TestResponse
{
    return test()->actingAs($user)->get('/oauth/authorize?'.http_build_query([
        'client_id' => $client,
        'redirect_uri' => CALLBACK,
        'response_type' => 'code',
        'scope' => ApiAccess::CONNECTED_APP,
        'state' => 'example-state',
        'code_challenge' => strtr(rtrim(base64_encode(hash('sha256', $verifier, true)), '='), '+/', '-_'),
        'code_challenge_method' => 'S256',
        ...$with,
    ]));
}

/**
 * The whole way of connecting an app: the person agrees, the app swaps the code for its tokens.
 *
 * @param  array<string, string>  $with
 * @return array{access_token: string, refresh_token: string, expires_in: int}
 */
function connectApp(User $user, array $with = []): array
{
    $client = registeredApp();
    $verifier = Str::random(64);
    $page = askToConnect($user, $client, $verifier, $with)->assertOk();

    $back = test()->post('/oauth/authorize', ['auth_token' => $page->inertiaProps('authToken'), 'client_id' => $client, 'state' => ''])->assertRedirect();
    parse_str((string) parse_url($back->headers->get('Location'), PHP_URL_QUERY), $answer);

    expect($back->headers->get('Location'))->toStartWith(CALLBACK.'?')
        ->and($answer['state'])->toBe('example-state');

    return test()->post('/oauth/token', [
        'grant_type' => 'authorization_code',
        'client_id' => $client,
        'redirect_uri' => CALLBACK,
        'code_verifier' => $verifier,
        'code' => $answer['code'],
    ])->assertOk()->json() + ['client_id' => $client];
}

test('an app registers itself only with an address of a known assistant', function (string $redirect, int $status) {
    $this->postJson('/oauth/register', ['client_name' => 'Example Assistant', 'redirect_uris' => [$redirect]])->assertStatus($status);
})->with([
    'Claude' => [CALLBACK, 201],
    'a program on this computer' => ['http://localhost:33418/callback', 201],
    'a desktop app' => ['cursor://anysphere.cursor-mcp/oauth/callback', 201],
    'any other site' => ['https://evil.example.com/callback', 400],
    'a site that starts like a known one' => ['https://claude.ai.evil.example.com/callback', 400],
    'a known site without encryption' => ['http://claude.ai/callback', 400],
    'a script' => ['javascript://claude.ai/%0aalert(1)', 400],
]);

test('whoever is not signed in is sent to sign in before an app is connected', function () {
    $client = registeredApp();

    $this->get('/oauth/authorize?'.http_build_query(['client_id' => $client, 'redirect_uri' => CALLBACK, 'response_type' => 'code', 'code_challenge' => str_repeat('a', 43), 'code_challenge_method' => 'S256']))
        ->assertRedirect(route('login'));
});

test('the page that asks says where the access goes and what the app could do', function () {
    $label = Label::factory()->create(['name' => 'Example Records']);
    $admin = labelAdmin($label);
    $admin->update(['name' => 'Zoe Example', 'email' => 'zoe@example.com']);

    askToConnect($admin, registeredApp(), Str::random(64))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('auth/oauth-authorize')
            ->where('client.name', 'Example Assistant')
            ->where('sentTo', 'claude.ai/api/mcp/auth_callback')
            ->where('onThisComputer', false)
            ->where('user', ['name' => 'Zoe Example', 'email' => 'zoe@example.com'])
            ->where('worksIn', 'Example Records')
            ->where('labelsRun', 1)
            ->has('authToken')
            ->has('csrfToken'));
});

test('an app cannot have the access sent somewhere it did not register', function () {
    $label = Label::factory()->create();

    askToConnect(labelAdmin($label), registeredApp(), Str::random(64), ['redirect_uri' => 'https://evil.example.com/callback'])
        ->assertStatus(401);

    expect(ApiToken::query()->count())->toBe(0);
});

test('an app must prove it is the one that asked: without a code challenge nothing is handed out', function () {
    $label = Label::factory()->create();

    askToConnect(labelAdmin($label), registeredApp(), Str::random(64), ['code_challenge' => '', 'code_challenge_method' => ''])
        ->assertStatus(400)
        ->assertJsonPath('hint', 'Code challenge must be provided for public clients');

    expect(ApiToken::query()->count())->toBe(0);
});

test('a connected app works in the label its person works in, through the MCP server and the API', function () {
    $label = Label::factory()->create();
    $admin = labelAdmin($label);
    Release::factory()->create(['label_id' => $label->id, 'name' => 'Ours']);

    $tokens = connectApp($admin);
    $token = ApiToken::query()->sole();

    expect($token->label_id)->toBeNull()
        ->and($token->user_id)->toBe($admin->id)
        ->and($token->scopes)->toBe([ApiAccess::CONNECTED_APP])
        ->and($tokens['expires_in'])->toBeLessThanOrEqual(86400)
        ->and(mcp($tokens['access_token'], 'tools/list')->assertOk()->json('result.tools.*.name'))->toContain('change')
        ->and(mcpTool($tokens['access_token'], 'read', ['path' => 'releases'])['text'])->toContain('Ours');

    withApiToken($tokens['access_token'])->getJson('/api/v1/releases')->assertOk()->assertJsonPath('releases.data.0.name', 'Ours');
});

test('a connected app follows its person into the other labels they run and into none they do not', function () {
    $label = Label::factory()->create();
    $other = Label::factory()->create();
    $foreign = Label::factory()->create();
    $admin = labelAdmin($label);
    $other->users()->attach($admin, ['role' => LabelRole::Admin->value]);
    $foreign->users()->attach($admin, ['role' => LabelRole::Payee->value]);
    Release::factory()->create(['label_id' => $other->id, 'name' => 'Of the other label']);
    Release::factory()->create(['label_id' => $foreign->id, 'name' => 'Of a label they do not run']);
    $tokens = connectApp($admin);

    $admin->forceFill(['current_label_id' => $other->id])->save();
    withApiToken($tokens['access_token'])->getJson('/api/v1/releases')->assertOk()->assertJsonPath('releases.data.0.name', 'Of the other label');

    // Where they are only a payee, the app gets the label they run instead.
    $admin->forceFill(['current_label_id' => $foreign->id])->save();
    withApiToken($tokens['access_token'])->getJson('/api/v1/releases')->assertOk()->assertJsonMissing(['name' => 'Of a label they do not run']);
});

test('an app connected by someone who runs no label opens nothing', function () {
    $label = Label::factory()->create();
    $payee = User::factory()->create(['current_label_id' => $label->id]);
    $label->users()->attach($payee, ['role' => LabelRole::Payee->value]);

    $tokens = connectApp($payee);

    withApiToken($tokens['access_token'])->getJson('/api/v1/releases')->assertForbidden();
    mcp($tokens['access_token'], 'tools/list')->assertForbidden();
});

test('an app that asks for the access of a token instead of that of a connected app opens nothing', function () {
    $label = Label::factory()->create();

    $tokens = connectApp(labelAdmin($label), ['scope' => 'read write']);

    expect(ApiToken::query()->sole()->scopes)->toBe(['read', 'write']);
    withApiToken($tokens['access_token'])->getJson('/api/v1/releases')->assertUnauthorized();
    mcp($tokens['access_token'], 'tools/list')->assertUnauthorized();
});

test('saying no connects nothing', function () {
    $label = Label::factory()->create();
    $client = registeredApp();
    $page = askToConnect(labelAdmin($label), $client, Str::random(64))->assertOk();

    $back = $this->delete('/oauth/authorize', ['auth_token' => $page->inertiaProps('authToken'), 'client_id' => $client, 'state' => ''])->assertRedirect();

    expect($back->headers->get('Location'))->toStartWith(CALLBACK.'?')->toContain('error=access_denied')
        ->and(ApiToken::query()->count())->toBe(0);
});

test('the answer of the page cannot be sent by another site', function () {
    $label = Label::factory()->create();
    $client = registeredApp();
    askToConnect(labelAdmin($label), $client, Str::random(64))->assertOk();

    $this->post('/oauth/authorize', ['auth_token' => 'guessed', 'client_id' => $client, 'state' => ''])->assertForbidden();

    expect(ApiToken::query()->count())->toBe(0);
});

test('a connected app renews its access and the old one stops working', function () {
    $label = Label::factory()->create();
    $tokens = connectApp(labelAdmin($label));

    $renewed = $this->post('/oauth/token', ['grant_type' => 'refresh_token', 'refresh_token' => $tokens['refresh_token'], 'client_id' => $tokens['client_id']])->assertOk()->json();

    withApiToken($renewed['access_token'])->getJson('/api/v1/releases')->assertOk();
    withApiToken($tokens['access_token'])->getJson('/api/v1/releases')->assertUnauthorized();

    // What renewed once does not renew again.
    $this->post('/oauth/token', ['grant_type' => 'refresh_token', 'refresh_token' => $tokens['refresh_token'], 'client_id' => $tokens['client_id']])->assertStatus(400);
});

test('a disconnected app can neither go on nor renew its access', function () {
    $label = Label::factory()->create();
    $admin = labelAdmin($label);
    $tokens = connectApp($admin);

    $this->actingAs($admin)->delete(route('api-tokens.disconnect', $tokens['client_id']))->assertRedirect();

    withApiToken($tokens['access_token'])->getJson('/api/v1/releases')->assertUnauthorized();
    $this->post('/oauth/token', ['grant_type' => 'refresh_token', 'refresh_token' => $tokens['refresh_token'], 'client_id' => $tokens['client_id']])->assertStatus(400);
});
