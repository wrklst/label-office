<?php

use App\Enums\LabelRole;
use App\Models\Label;
use App\Models\Payee;
use App\Models\Release;
use App\Models\ReleaseIntake;
use App\Models\Track;
use App\Models\User;
use Illuminate\Support\Facades\Notification;

test('a label asks an artist for the tracklist, the artist orders and sends it, and the label accepts it after comparing', function () {
    Notification::fake();
    $label = Label::factory()->create(['name' => 'Example Records']);
    $admin = labelAdmin($label);
    $payee = Payee::factory()->create(['label_id' => $label->id, 'name' => 'Example Artist']);
    $artist = User::factory()->create(['name' => 'Robin Example', 'current_label_id' => $label->id]);
    $label->users()->attach($artist, ['role' => LabelRole::Payee->value, 'payee_id' => $payee->id]);
    $release = Release::factory()->create(['label_id' => $label->id, 'name' => 'Example EP', 'genre' => 'Electronic']);
    $first = Track::factory()->create(['label_id' => $label->id, 'release_id' => $release->id, 'name' => 'First', 'track_number' => 1, 'isrc' => null]);

    $this->actingAs($admin);

    visit("/releases/{$release->id}?tab=intake")
        ->click('#intake_payee_id')
        ->click('Example Artist')
        ->uncheck('Further artwork')
        ->fill('#intake_note', 'Please send everything by Friday.')
        ->press('Open the intake')
        ->assertSee('Intake opened. Example Artist is emailed and finds it under My releases.')
        ->assertSee('From Example Artist')
        ->assertSee('Waiting for the payee')
        ->screenshot(filename: 'intake-label-opened')
        ->assertNoJavaScriptErrors();

    $intake = ReleaseIntake::query()->sole();

    $this->actingAs($artist);

    visit('/my-releases')
        ->assertSee('Example EP')
        ->assertSee('4 things waiting for you')
        ->click('Example EP')
        ->assertSee('Please send everything by Friday.')
        ->assertValue('[aria-label="Title of track 1"]', 'First')
        ->click('Add a track')
        ->fill('[aria-label="Title of track 2"]', 'Second')
        ->fill('[aria-label="Featured on track 2"]', 'Guest Singer')
        ->click('[aria-label="Move up"] >> nth=1')
        ->assertValue('[aria-label="Title of track 1"]', 'Second')
        ->press('Send the tracklist')
        ->assertSee('Tracklist sent.')
        ->screenshot(filename: 'intake-artist-sent')
        ->assertNoJavaScriptErrors();

    $this->actingAs($admin);

    visit("/releases/{$release->id}?tab=intake")
        ->assertSee('New track')
        ->assertSee('was number 1')
        ->screenshot(filename: 'intake-label-compare')
        ->press('Accept')
        ->assertSee('Accepted. The release has the tracks of the list now.')
        ->assertSee('Metadata sheet: Second')
        ->assertSee('Master: First')
        ->assertNoJavaScriptErrors();

    expect($release->tracks()->pluck('name')->all())->toBe(['Second', 'First'])
        ->and($first->refresh()->track_number)->toBe(2)
        ->and($intake->refresh()->status)->toBe('open');
});
