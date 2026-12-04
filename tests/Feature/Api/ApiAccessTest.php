<?php

use App\Enums\ApiAccess;
use App\Enums\LabelRole;
use App\Models\ApiToken;
use App\Models\Artist;
use App\Models\Label;
use App\Models\Release;
use App\Support\OAuthKeys;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use League\OAuth2\Server\ResourceServer;

test('a request without a token gets 401', function () {
    $this->getJson('/api/v1/releases')->assertUnauthorized()->assertExactJson(['message' => 'Unauthenticated.']);
});

test('a request with a made-up token gets 401', function () {
    withApiToken('not-a-token')->getJson('/api/v1/releases')->assertUnauthorized();
});

test('the session of a signed-in admin does not open the API', function () {
    $label = Label::factory()->create();

    $this->actingAs(labelAdmin($label))->getJson('/api/v1/releases')->assertUnauthorized();
});

test('a token does not sign in to the pages of the app', function () {
    $label = Label::factory()->create();

    withApiToken(apiToken($label))->get(route('releases.index'))->assertRedirect(route('login'));
    withApiToken(apiToken($label))->get(route('team.index'))->assertRedirect(route('login'));
});

test('a token reads the records of its label and of no other', function () {
    $label = Label::factory()->create();
    Release::factory()->create(['label_id' => $label->id, 'name' => 'Ours']);
    $foreign = Release::factory()->create(['label_id' => Label::factory(), 'name' => 'Theirs']);
    $token = apiToken($label, ApiAccess::Read);

    withApiToken($token)->getJson('/api/v1/releases')
        ->assertOk()
        ->assertJsonCount(1, 'releases.data')
        ->assertJsonPath('releases.data.0.name', 'Ours');

    withApiToken($token)->getJson("/api/v1/releases/{$foreign->id}")->assertNotFound();
});

test('a token cannot change a record of another label', function () {
    $label = Label::factory()->create();
    $foreign = Artist::factory()->create(['label_id' => Label::factory(), 'name' => 'Theirs']);
    $token = apiToken($label);

    withApiToken($token)->putJson("/api/v1/artists/{$foreign->id}", ['name' => 'Hijacked'])->assertNotFound();
    withApiToken($token)->deleteJson("/api/v1/artists/{$foreign->id}")->assertNotFound();

    $this->assertDatabaseHas('artists', ['id' => $foreign->id, 'name' => 'Theirs']);
});

test('a token that only reads gets 403 when it tries to change something', function () {
    $label = Label::factory()->create();

    withApiToken(apiToken($label, ApiAccess::Read))->postJson('/api/v1/artists', ['name' => 'Example Artist'])->assertForbidden();

    $this->assertDatabaseMissing('artists', ['name' => 'Example Artist']);
});

test('a website token gets 403 from everything that is not for websites', function (string $method, string $path) {
    $label = Label::factory()->create();

    withApiToken(apiToken($label, ApiAccess::Website))->json($method, $path, ['name' => 'Example Artist'])->assertForbidden();
})->with([
    'reading the releases' => ['GET', '/api/v1/releases'],
    'reading the payees' => ['GET', '/api/v1/payees'],
    'reading the transactions' => ['GET', '/api/v1/transactions'],
    'adding an artist' => ['POST', '/api/v1/artists'],
]);

test('a revoked token gets 401', function () {
    $label = Label::factory()->create();
    [$token, $plain] = ApiToken::issue($label, labelAdmin($label), 'Example integration', ApiAccess::Read);

    $token->revoke();

    withApiToken($plain)->getJson('/api/v1/releases')->assertUnauthorized();
});

test('a token past its end gets 401', function () {
    $label = Label::factory()->create();
    [, $plain] = ApiToken::issue($label, labelAdmin($label), 'Example integration', ApiAccess::Read, now()->addDay());

    withApiToken($plain)->getJson('/api/v1/releases')->assertOk();

    $this->travel(2)->days();

    withApiToken($plain)->getJson('/api/v1/releases')->assertUnauthorized();
});

test('a token stops working when its maker no longer runs the label', function (Closure $change) {
    $label = Label::factory()->create();
    $admin = labelAdmin($label);
    $token = apiToken($label, ApiAccess::Read, $admin);

    $change($label, $admin);

    withApiToken($token)->getJson('/api/v1/releases')
        ->assertForbidden()
        ->assertExactJson(['message' => 'This token opens no label: its user does not run one.']);
})->with([
    'removed from the label' => [fn (Label $label, $admin) => $label->users()->detach($admin)],
    'made a payee' => [fn (Label $label, $admin) => $label->users()->updateExistingPivot($admin->id, ['role' => LabelRole::Payee->value])],
]);

test('a token of one label does not follow its maker into another label', function () {
    $label = Label::factory()->create();
    $other = Label::factory()->create();
    $admin = labelAdmin($label);
    $other->users()->attach($admin, ['role' => LabelRole::Admin->value]);
    Release::factory()->create(['label_id' => $other->id, 'name' => 'Of the other label']);
    $token = apiToken($label, ApiAccess::Read, $admin);

    // Working in the other label in the browser changes nothing for the token.
    $admin->forceFill(['current_label_id' => $other->id])->save();

    withApiToken($token)->getJson('/api/v1/releases')->assertOk()->assertJsonCount(0, 'releases.data');
});

test('what holds logins, people, tokens, backups or the version is not in the API', function (string $method, string $path) {
    $label = Label::factory()->create();

    withApiToken(apiToken($label))->json($method, $path)->assertNotFound();
})->with([
    ['GET', '/api/v1/settings/team'],
    ['POST', '/api/v1/settings/team'],
    ['GET', '/api/v1/settings/connections'],
    ['PUT', '/api/v1/settings/connections/ai'],
    ['GET', '/api/v1/settings/api-tokens'],
    ['POST', '/api/v1/settings/api-tokens'],
    ['GET', '/api/v1/settings/backups'],
    ['POST', '/api/v1/settings/backups/restore'],
    ['POST', '/api/v1/settings/updates/install'],
    ['POST', '/api/v1/settings/terms'],
    ['GET', '/api/v1/settings/bandcamp'],
    ['GET', '/api/v1/my-statements'],
    ['POST', '/api/v1/labels'],
]);

test('only the hash of a token is stored', function () {
    $label = Label::factory()->create();
    [$token, $plain] = ApiToken::issue($label, labelAdmin($label), 'Example integration', ApiAccess::Read);

    expect($token->label_id)->toBe($label->id)
        ->and($token->scopes)->toBe(['website', 'read'])
        ->and(json_encode($token->fresh()->getAttributes()))->not->toContain($plain);
});

test('using a token notes when it was last used', function () {
    $label = Label::factory()->create();
    [$token, $plain] = ApiToken::issue($label, labelAdmin($label), 'Example integration', ApiAccess::Read);
    $this->travelTo('2026-12-04 10:00:00');

    withApiToken($plain)->getJson('/api/v1/releases')->assertOk();

    expect($token->fresh()->last_used_at->toDateTimeString())->toBe('2026-12-04 10:00:00');
    Auth::forgetGuards();
});

test('the keys tokens are signed with are made once and kept encrypted with the settings of the installation', function () {
    config(['passport.private_key' => null, 'passport.public_key' => null]);
    $label = Label::factory()->create();

    $plain = apiToken($label, ApiAccess::Read);

    $stored = DB::table('installation_settings')->where('key', 'like', 'oauth_keys:%')->value('value');

    expect($stored)->not->toContain('PRIVATE KEY')
        ->and(Crypt::decryptString($stored))->toContain('PRIVATE KEY');

    // Another request, which knows nothing but what is stored, takes the token and signs the next with the same keys.
    config(['passport.private_key' => null, 'passport.public_key' => null]);
    app()->forgetInstance(ResourceServer::class);

    withApiToken($plain)->getJson('/api/v1/releases')->assertOk();
    apiToken($label, ApiAccess::Read);

    expect(DB::table('installation_settings')->where('key', 'like', 'oauth_keys:%')->value('value'))->toBe($stored);
});

test('keys stored with another APP_KEY are left alone: that key gets its own, and the first key finds the first ones again', function () {
    $keysWith = function (string $appKey): string {
        config(['app.key' => $appKey, 'passport.private_key' => null, 'passport.public_key' => null]);
        app()->forgetInstance('encrypter');
        Crypt::clearResolvedInstance('encrypter');

        OAuthKeys::ensure();

        return config('passport.public_key');
    };

    $first = $keysWith($firstAppKey = config('app.key'));
    $second = $keysWith('base64:'.base64_encode(random_bytes(32)));

    expect($second)->not->toBe($first)
        ->and($keysWith($firstAppKey))->toBe($first)
        ->and(DB::table('installation_settings')->where('key', 'like', 'oauth_keys:%')->count())->toBe(2);
});
