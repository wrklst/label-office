<?php

use App\Enums\ApiAccess;
use App\Models\Artist;
use App\Models\Item;
use App\Models\Label;
use App\Models\Release;
use App\Models\Transaction;
use App\Services\Api\ApiRoutes;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Route;

test('a page of the app answers with what it shows', function () {
    $label = Label::factory()->create();
    $artist = Artist::factory()->create(['label_id' => $label->id, 'name' => 'Example Artist']);

    withApiToken(apiToken($label, ApiAccess::Read))->getJson("/api/v1/artists/{$artist->id}")
        ->assertOk()
        ->assertJsonPath('artist.id', $artist->id)
        ->assertJsonPath('artist.name', 'Example Artist')
        ->assertJsonMissingPath('component')
        ->assertJsonMissingPath('props');
});

test('a list takes the search and the page of the app', function () {
    $label = Label::factory()->create();
    Artist::factory()->create(['label_id' => $label->id, 'name' => 'Example Artist']);
    Artist::factory()->create(['label_id' => $label->id, 'name' => 'Someone Else']);

    withApiToken(apiToken($label, ApiAccess::Read))->getJson('/api/v1/artists?search=Example')
        ->assertOk()
        ->assertJsonCount(1, 'artists.data')
        ->assertJsonPath('artists.data.0.name', 'Example Artist');
});

test('creating a record answers with the message of the app and what was created', function () {
    $label = Label::factory()->create();

    $response = withApiToken(apiToken($label))->postJson('/api/v1/artists', ['name' => 'Example Artist'])->assertOk();

    $artist = Artist::query()->withoutGlobalScope('label')->where('name', 'Example Artist')->sole();

    $response->assertExactJson(['message' => 'Artist created.', 'created' => [['record' => 'artists', 'id' => $artist->id]]]);
    expect($artist->label_id)->toBe($label->id);
});

test('changing a record says where the result is read', function () {
    $label = Label::factory()->create();
    $release = Release::factory()->create(['label_id' => $label->id, 'name' => 'Before']);

    withApiToken(apiToken($label))->putJson("/api/v1/releases/{$release->id}", ['name' => 'After'])
        ->assertOk()
        ->assertExactJson(['message' => 'Release saved.', 'location' => url("/api/v1/releases/{$release->id}")]);

    $this->assertDatabaseHas('releases', ['id' => $release->id, 'name' => 'After']);
});

test('deleting a record deletes it', function () {
    $label = Label::factory()->create();
    $artist = Artist::factory()->create(['label_id' => $label->id]);

    withApiToken(apiToken($label))->deleteJson("/api/v1/artists/{$artist->id}")
        ->assertOk()
        ->assertJsonPath('message', 'Artist deleted.');

    $this->assertDatabaseMissing('artists', ['id' => $artist->id]);
});

test('input the app would not take gets 422 with the errors of the form', function () {
    $label = Label::factory()->create();

    withApiToken(apiToken($label))->postJson('/api/v1/artists', ['name' => ''])
        ->assertUnprocessable()
        ->assertJsonPath('errors.name.0', 'The name field is required.');

    $this->assertDatabaseCount('artists', 0);
});

test('an action the app refuses with a message gets 422 with that message', function () {
    $label = Label::factory()->create();
    $item = Item::factory()->create(['label_id' => $label->id]);
    Transaction::factory()->create(['label_id' => $label->id, 'item_id' => $item->id]);

    withApiToken(apiToken($label))->deleteJson("/api/v1/items/{$item->id}")
        ->assertUnprocessable()
        ->assertExactJson(['message' => 'This item has transactions. Delete or reassign them first.']);

    $this->assertDatabaseHas('items', ['id' => $item->id]);
});

test('a download comes as the file the app sends', function () {
    $label = Label::factory()->create();

    $response = withApiToken(apiToken($label, ApiAccess::Read))->get('/api/v1/data-imports/template')->assertOk();

    expect($response->headers->get('Content-Type'))->toContain('text/csv')
        ->and($response->streamedContent())->toContain('Release name');
});

test('a file is uploaded as the form of the app sends it', function () {
    $label = Label::factory()->create();
    $release = Release::factory()->create(['label_id' => $label->id]);

    withApiToken(apiToken($label))
        ->post("/api/v1/releases/{$release->id}/files", ['file' => UploadedFile::fake()->create('Press kit.pdf', 20, 'application/pdf')])
        ->assertOk()
        ->assertJsonPath('created.0.record', 'release_files');

    $this->assertDatabaseHas('release_files', ['release_id' => $release->id, 'original_name' => 'Press kit.pdf']);
});

test('what the app answers as data is passed on unchanged', function () {
    $label = Label::factory()->create();
    Release::factory()->create(['label_id' => $label->id, 'name' => 'Example Release']);

    withApiToken(apiToken($label, ApiAccess::Read))->getJson('/api/v1/options/releases?search=Example')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.name', 'Example Release');
});

test('the agreement tools answer 403 until the label accepted the terms of use', function () {
    $label = Label::factory()->create(['terms_accepted' => null]);

    withApiToken(apiToken($label, ApiAccess::Read))->getJson('/api/v1/agreements')
        ->assertForbidden()
        ->assertJsonPath('message', 'Accept the terms of use for the label first.');
});

test('the API offers every action an admin has in the app outside the closed settings and where payees are paid', function () {
    $closed = ['settings/connections', 'settings/backups', 'settings/updates', 'settings/team', 'settings/terms', 'settings/bandcamp', 'settings/api-tokens', 'settings/calendar-feed', 'handbook'];
    $api = collect(Route::getRoutes()->getRoutes())->filter(fn ($route) => str_starts_with($route->uri(), 'api/v1/'))
        ->map(fn ($route) => implode('|', $route->methods()).' '.substr($route->uri(), strlen('api/v1/')));

    $app = collect(Route::getRoutes()->getRoutes())
        ->filter(fn ($route) => in_array('label.admin', $route->middleware(), true));

    expect($app)->not->toBeEmpty();

    foreach ($app as $route) {
        $isClosed = str($route->uri())->startsWith($closed) || str($route->uri())->contains('/payment-details');
        $signature = implode('|', $route->methods()).' '.$route->uri();

        expect(ApiRoutes::offers($route))->toBe(! $isClosed, $signature)
            ->and($api->contains($signature))->toBe(! $isClosed, $signature);
    }
});
