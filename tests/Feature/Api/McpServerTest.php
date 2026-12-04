<?php

use App\Enums\ApiAccess;
use App\Models\Artist;
use App\Models\Label;
use App\Models\Release;
use Illuminate\Testing\TestResponse;

/**
 * Send the MCP server one message, signed in with the token.
 *
 * @param  array<string, mixed>  $params
 */
function mcp(string $token, string $method, array $params = []): TestResponse
{
    return withApiToken($token)->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => $method, 'params' => $params], ['Accept' => 'application/json, text/event-stream']);
}

/**
 * Call a tool of the MCP server and answer with what it said.
 *
 * @param  array<string, mixed>  $arguments
 * @return array{text: string, failed: bool}
 */
function mcpTool(string $token, string $name, array $arguments = []): array
{
    $result = mcp($token, 'tools/call', ['name' => $name, 'arguments' => $arguments])->assertOk()->json('result');

    return ['text' => $result['content'][0]['text'] ?? '', 'failed' => $result['isError'] ?? false];
}

test('the MCP server asks whoever has no token to sign in and says where', function () {
    $this->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'])
        ->assertUnauthorized()
        ->assertHeader('WWW-Authenticate', 'Bearer realm="mcp", resource_metadata="'.url('.well-known/oauth-protected-resource/mcp').'"');
});

test('the session of a signed-in admin does not open the MCP server', function () {
    $label = Label::factory()->create();

    $this->actingAs(labelAdmin($label))->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'])->assertUnauthorized();
});

test('a website token does not open the MCP server', function () {
    $label = Label::factory()->create();

    mcp(apiToken($label, ApiAccess::Website), 'tools/list')->assertForbidden();
});

test('the tool that changes is only offered to a token that may change', function (ApiAccess $access, array $tools) {
    $label = Label::factory()->create();

    expect(mcp(apiToken($label, $access), 'tools/list')->assertOk()->json('result.tools.*.name'))->toBe($tools);
})->with([
    'a token that reads' => [ApiAccess::Read, ['find_endpoints', 'read', 'handbook']],
    'a token that changes' => [ApiAccess::Write, ['find_endpoints', 'read', 'change', 'handbook']],
]);

test('reading answers with the records of the label of the token and of no other', function () {
    $label = Label::factory()->create();
    Release::factory()->create(['label_id' => $label->id, 'name' => 'Ours']);
    $foreign = Release::factory()->create(['label_id' => Label::factory(), 'name' => 'Theirs']);
    $token = apiToken($label, ApiAccess::Read);

    $list = mcpTool($token, 'read', ['path' => 'releases']);

    expect($list['failed'])->toBeFalse()
        ->and(json_decode($list['text'], true)['releases']['data'])->toHaveCount(1)
        ->and($list['text'])->toContain('Ours')->not->toContain('Theirs');

    expect(mcpTool($token, 'read', ['path' => "releases/{$foreign->id}"]))->toMatchArray(['failed' => true])
        ->and(mcpTool($token, 'read', ['path' => "releases/{$foreign->id}"])['text'])->toStartWith('The API answered 404');
});

test('reading takes the query of the page', function () {
    $label = Label::factory()->create();
    Artist::factory()->create(['label_id' => $label->id, 'name' => 'Example Artist']);
    Artist::factory()->create(['label_id' => $label->id, 'name' => 'Someone Else']);

    $found = mcpTool(apiToken($label, ApiAccess::Read), 'read', ['path' => 'artists', 'query' => ['search' => 'Example', 'only' => 'artists']]);

    expect(array_keys(json_decode($found['text'], true)))->toBe(['artists'])
        ->and($found['text'])->toContain('Example Artist')->not->toContain('Someone Else');
});

test('changing does what the API does, in the label of the token', function () {
    $label = Label::factory()->create();

    $answer = mcpTool(apiToken($label), 'change', ['method' => 'POST', 'path' => 'artists', 'data' => ['name' => 'Example Artist']]);

    $artist = Artist::query()->withoutGlobalScope('label')->where('name', 'Example Artist')->sole();

    expect($answer['failed'])->toBeFalse()
        ->and(json_decode($answer['text'], true))->toBe(['message' => 'Artist created.', 'created' => [['record' => 'artists', 'id' => $artist->id]]])
        ->and($artist->label_id)->toBe($label->id);
});

test('a change the form refuses says which field is wrong', function () {
    $label = Label::factory()->create();

    $answer = mcpTool(apiToken($label), 'change', ['method' => 'POST', 'path' => 'artists', 'data' => ['name' => '']]);

    expect($answer['failed'])->toBeTrue()
        ->and($answer['text'])->toStartWith('The API answered 422')->toContain('The name field is required.');

    $this->assertDatabaseCount('artists', 0);
});

test('a token that only reads changes nothing through the MCP server', function () {
    $label = Label::factory()->create();

    mcp(apiToken($label, ApiAccess::Read), 'tools/call', ['name' => 'change', 'arguments' => ['method' => 'POST', 'path' => 'artists', 'data' => ['name' => 'Example Artist']]])
        ->assertJsonPath('error.message', 'Tool [change] not found.');

    $this->assertDatabaseCount('artists', 0);
});

test('the tools reach nothing but the API', function (string $tool, array $arguments) {
    $label = Label::factory()->create();

    $answer = mcpTool(apiToken($label), $tool, $arguments);

    expect($answer['failed'])->toBeTrue()
        ->and($answer['text'])->toStartWith('The API answered 404');
})->with([
    'a page of the app' => ['read', ['path' => '../../dashboard']],
    'a page of the app, encoded' => ['read', ['path' => '%2e%2e/%2e%2e/settings/team']],
    'another site' => ['read', ['path' => '//example.com/releases']],
    'the people of the label' => ['read', ['path' => 'settings/team']],
    'the logins of other services' => ['read', ['path' => 'settings/connections']],
    'the tokens' => ['read', ['path' => 'settings/api-tokens']],
    'adding a person to the label' => ['change', ['method' => 'POST', 'path' => 'settings/team', 'data' => ['email' => 'someone@example.com', 'role' => 'admin']]],
    'making a token' => ['change', ['method' => 'POST', 'path' => 'settings/api-tokens', 'data' => ['name' => 'Mine', 'access' => 'write', 'expires' => 'never']]],
    'the MCP server itself' => ['change', ['method' => 'POST', 'path' => '../../mcp']],
    'a query in the address' => ['read', ['path' => 'releases?search=x']],
]);

test('the endpoints are found with what they do and the fields they take', function () {
    $label = Label::factory()->create();

    $found = mcpTool(apiToken($label, ApiAccess::Read), 'find_endpoints', ['search' => 'artists']);

    expect($found['failed'])->toBeFalse()
        ->and($found['text'])->toContain('GET /artists [Read] The list of artists, as its page shows it.')
        ->toContain("POST /artists [Read and change] Add an artist.\n    name: required, string, max:255")
        ->toContain('GET /website/artists [Website]');

    expect(mcpTool(apiToken($label, ApiAccess::Read), 'find_endpoints', ['search' => 'no-such-thing'])['text'])->toStartWith('Nothing matches');
});

test('the handbook is listed and read by chapter', function () {
    $label = Label::factory()->create();
    $token = apiToken($label, ApiAccess::Read);

    expect(mcpTool($token, 'handbook')['text'])->toContain('32-periods-statements-and-payouts: ')
        ->and(mcpTool($token, 'handbook', ['chapter' => '32-periods-statements-and-payouts'])['text'])->toStartWith('# ')
        ->and(mcpTool($token, 'handbook', ['chapter' => '../composer']))->toMatchArray(['failed' => true]);
});
