<?php

use App\Enums\ApiAccess;
use App\Models\ApiToken;
use App\Models\Label;

test('a token is made after the password was confirmed, shown once to copy, and deleted again', function () {
    $label = Label::factory()->create(['name' => 'Example Records']);
    $this->actingAs(labelAdmin($label));

    visit('/settings/api-tokens')
        ->assertSee('Confirm password')
        ->fill('password', 'password')
        ->click('[data-test="confirm-password-button"]')
        ->assertSee('No tokens yet.')
        ->assertSee('No connected apps.')
        ->fill('name', 'Website')
        ->select('access', 'website')
        ->assertSee('A website token may sit in the code of a page')
        ->press('Make token')
        ->assertSee('Your token “Website”')
        ->assertSee('Copy it now.')
        ->assertSee('Made by')
        ->assertValue('name', '')
        ->refresh()
        ->assertDontSee('Your token “Website”')
        ->assertSee('Made by')
        ->click('button[aria-label="Delete Website"]')
        ->assertSee('Whatever uses this token stops working at once.')
        ->press('Delete')
        ->assertSee('No tokens yet.')
        ->assertNoJavaScriptErrors();

    expect(ApiToken::query()->sole()->revoked)->toBeTrue();
});

test('the page that asks whether to connect an app shows where the access goes and sends the answer as the app expects it', function () {
    $label = Label::factory()->create(['name' => 'Example Records']);
    $this->actingAs(labelAdmin($label));
    $client = $this->postJson('/oauth/register', ['client_name' => 'Example Assistant', 'redirect_uris' => ['https://claude.ai/api/mcp/auth_callback']])->json('client_id');

    visit('/oauth/authorize?'.http_build_query([
        'client_id' => $client,
        'redirect_uri' => 'https://claude.ai/api/mcp/auth_callback',
        'response_type' => 'code',
        'scope' => ApiAccess::CONNECTED_APP,
        'state' => 'example-state',
        'code_challenge' => str_repeat('a', 43),
        'code_challenge_method' => 'S256',
    ]))
        ->assertSee('Example Assistant')
        ->assertSee('claude.ai')
        ->assertSee('Read and change everything you can in Example Records.')
        ->assertSee('Connect')
        ->assertSee('Cancel')
        ->assertPresent('form[action$="/oauth/authorize"][method="post"] input[name="auth_token"]')
        ->assertPresent('form[action$="/oauth/authorize"][method="post"] input[name="_token"]')
        ->assertPresent('form[action*="_method=DELETE"] input[name="auth_token"]')
        ->assertNoJavaScriptErrors();
});
