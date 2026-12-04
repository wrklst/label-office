<?php

use App\Console\Commands\WriteApiReference;
use App\Models\ApiToken;
use App\Models\Label;
use App\Services\Api\ApiReference;
use Laravel\Passport\Client;

test('the reference in the handbook is the one the application writes now', function () {
    expect(file_get_contents(base_path(WriteApiReference::PATH)))->toBe(
        ApiReference::markdown(),
        'An action of the app was added, removed or changed: run "php artisan royalties:api-reference" and commit '.WriteApiReference::PATH.'.',
    );
});

test('the command writes the reference', function () {
    $this->artisan('royalties:api-reference')->expectsOutputToContain('endpoints written to docs/54-api-reference.md')->assertSuccessful();
});

test('every endpoint says what it does and which token it needs', function () {
    $endpoints = ApiReference::endpoints();

    expect($endpoints)->not->toBeEmpty();

    foreach ($endpoints as $endpoint) {
        expect($endpoint['summary'])->not->toBe('', "{$endpoint['method']} {$endpoint['path']}")
            ->and($endpoint['access'])->toBeIn(['Website', 'Read', 'Read and change', 'Signed address']);
    }
});

test('an endpoint that changes lists the fields its form checks', function () {
    $store = ApiReference::endpoints()->first(fn (array $endpoint): bool => $endpoint['method'] === 'POST' && $endpoint['path'] === '/payees');

    expect($store['access'])->toBe('Read and change')
        ->and(collect($store['fields'])->firstWhere('name', 'name')['rules'])->toContain('required');
});

test('apps that registered themselves and were never connected are removed after a day', function () {
    $label = Label::factory()->create();
    apiToken($label);
    $connected = Client::factory()->asPublic()->create(['created_at' => now()->subWeek()]);
    ApiToken::query()->create(['id' => 'example-token', 'user_id' => labelAdmin($label)->id, 'client_id' => $connected->id, 'scopes' => ['mcp:use'], 'revoked' => false, 'expires_at' => now()->addDay()]);
    $unused = Client::factory()->asPublic()->create(['created_at' => now()->subWeek()]);
    $fresh = Client::factory()->asPublic()->create();
    Client::query()->where('grant_types', 'like', '%personal_access%')->update(['created_at' => now()->subWeek()]);

    expect(ApiToken::pruneUnusedApps())->toBe(1)
        ->and(Client::query()->whereKey($unused->id)->exists())->toBeFalse()
        ->and(Client::query()->whereKey([$connected->id, $fresh->id])->count())->toBe(2)
        ->and(Client::query()->where('grant_types', 'like', '%personal_access%')->count())->toBe(1);
});
