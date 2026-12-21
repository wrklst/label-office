<?php

use App\Enums\LabelRole;
use App\Enums\ReleaseFileKind;
use App\Models\Agreement;
use App\Models\AgreementTemplate;
use App\Models\Artist;
use App\Models\Label;
use App\Models\Payee;
use App\Models\Release;
use App\Models\ReleaseFile;
use App\Models\ReleaseIntake;
use App\Models\ReleaseIntakeItem;
use App\Models\Track;
use App\Models\User;
use App\Notifications\ReleaseIntakeDelivered;
use App\Notifications\ReleaseIntakeItemReturned;
use App\Notifications\ReleaseIntakeOpened;
use Aws\MockHandler;
use Aws\Result;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * A label with its admin, a payee whose account is linked to it, and a
 * release with one track.
 *
 * @return array{label: Label, admin: User, payee: Payee, artist: User, release: Release, track: Track}
 */
function intakeSetup(): array
{
    $label = Label::factory()->create(['name' => 'Example Records']);
    $admin = labelAdmin($label);
    $payee = Payee::factory()->create(['label_id' => $label->id, 'name' => 'Example Artist']);
    $artist = User::factory()->create(['name' => 'Robin Example', 'current_label_id' => $label->id]);
    $label->users()->attach($artist, ['role' => LabelRole::Payee->value, 'payee_id' => $payee->id]);
    $release = Release::factory()->create(['label_id' => $label->id, 'name' => 'Example EP', 'genre' => 'Electronic']);
    $track = Track::factory()->create(['label_id' => $label->id, 'release_id' => $release->id, 'name' => 'First', 'track_number' => 1, 'isrc' => null]);

    return compact('label', 'admin', 'payee', 'artist', 'release', 'track');
}

/**
 * The admin asks the payee for what is given.
 *
 * @param  array{admin: User, payee: Payee, release: Release}  $setup
 * @param  list<string>  $asked
 */
function openIntake(array $setup, array $asked = ['tracklist', 'release_fields', 'track_sheet', 'master', 'cover', 'artwork', 'payee_details']): ReleaseIntake
{
    test()->actingAs($setup['admin'])
        ->post(route('release-intakes.store', $setup['release']->id), ['payee_id' => $setup['payee']->id, 'note' => 'Please send everything by Friday.', 'asked' => $asked])
        ->assertSessionHasNoErrors();

    return ReleaseIntake::query()->withoutGlobalScopes()->latest('id')->firstOrFail();
}

function intakeItem(ReleaseIntake $intake, string $kind, ?int $trackId = null): ReleaseIntakeItem
{
    return $intake->items()->where('kind', $kind)->when($trackId !== null, fn ($items) => $items->where('track_id', $trackId))->firstOrFail();
}

beforeEach(function () {
    Notification::fake();
});

test('a label asks a payee for what a release needs, and the payee is emailed and finds it under My releases', function () {
    $setup = intakeSetup();
    $intake = openIntake($setup);

    // The sheet and the master of each track wait for the tracklist they are made from.
    expect($intake->items()->orderBy('id')->pluck('kind')->all())->toBe(['tracklist', 'release_fields', 'cover', 'artwork', 'payee_details'])
        ->and($intake->status)->toBe('open');
    Notification::assertSentTo($setup['artist'], ReleaseIntakeOpened::class);

    $this->actingAs($setup['artist'])->get(route('my-releases.index'))
        ->assertInertia(fn (Assert $page) => $page->component('my-releases/index')
            ->has('intakes', 1)
            ->where('intakes.0.release', 'Example EP')
            ->where('intakes.0.label', 'Example Records')
            ->where('intakes.0.waiting', 5));

    // It starts from what the label has.
    $this->actingAs($setup['artist'])->get(route('my-releases.show', $intake->id))
        ->assertInertia(fn (Assert $page) => $page->component('my-releases/show')
            ->where('intake.note', 'Please send everything by Friday.')
            ->where('intake.tracklist.0', ['track_id' => $setup['track']->id, 'name' => 'First', 'version' => null, 'isrc' => null, 'featuring' => ''])
            ->where('intake.fields.genre', 'Electronic'));

    // Sheets and masters of a release without tracks would ask for nothing.
    $empty = Release::factory()->create(['label_id' => $setup['label']->id]);
    $this->actingAs($setup['admin'])
        ->post(route('release-intakes.store', $empty->id), ['payee_id' => $setup['payee']->id, 'asked' => ['track_sheet', 'master']])
        ->assertSessionHasErrors('asked');

    // One open intake per release and payee.
    $this->actingAs($setup['admin'])
        ->post(route('release-intakes.store', $setup['release']->id), ['payee_id' => $setup['payee']->id, 'asked' => ['cover']])
        ->assertSessionHasErrors('payee_id');
});

test('a payee of another label or another payee does not find the intake', function () {
    $setup = intakeSetup();
    $intake = openIntake($setup);
    $cover = intakeItem($intake, 'cover');
    $stranger = intakeSetup()['artist'];

    foreach ([$stranger, $setup['admin']] as $user) {
        $this->actingAs($user)->get(route('my-releases.show', $intake->id))->assertNotFound();
        $this->actingAs($user)->post(route('my-releases.tracklist', $intake->id), ['tracks' => [['name' => 'Taken']]])->assertNotFound();
        $this->actingAs($user)->post(route('my-releases.deliver', [$intake->id, $cover->id]), ['file' => UploadedFile::fake()->image('cover.jpg', 10, 10)])->assertNotFound();
        $this->actingAs($user)->postJson(route('my-releases.uploads.sign', $intake->id), ['name' => 'cover.jpg'])->assertNotFound();
    }

    $this->actingAs($stranger)->get(route('my-releases.index'))->assertInertia(fn (Assert $page) => $page->has('intakes', 0));
    expect(intakeItem($intake, 'tracklist')->status)->toBe('open');
});

test('what the payee sends reaches the release only when the label accepts it', function () {
    ['admin' => $admin, 'artist' => $artist, 'release' => $release, 'track' => $first] = $setup = intakeSetup();
    $intake = openIntake($setup);

    $this->actingAs($artist)->post(route('my-releases.tracklist', $intake->id), ['tracks' => [
        ['track_id' => $first->id, 'name' => 'First', 'version' => 'Radio Edit', 'isrc' => 'DE-A00-26-00001', 'featuring' => 'Guest Singer'],
        ['name' => 'Second', 'version' => '', 'isrc' => '', 'featuring' => ''],
    ]])->assertSessionHasNoErrors();
    $this->actingAs($artist)->post(route('my-releases.release-fields', $intake->id), [
        'genre' => 'Techno', 'p_line' => '2026 Example Records', 'explicit' => 'clean',
        'artists' => [['name' => 'Guest Singer', 'role' => 'featuring']],
    ])->assertSessionHasNoErrors();

    $tracklist = intakeItem($intake, 'tracklist');

    expect($release->refresh()->only(['genre', 'p_line', 'explicit']))->toBe(['genre' => 'Electronic', 'p_line' => null, 'explicit' => null])
        ->and($release->tracks()->count())->toBe(1)
        ->and($first->refresh()->only(['version', 'isrc']))->toBe(['version' => null, 'isrc' => null])
        ->and($tracklist->status)->toBe('delivered')
        ->and($tracklist->payload_hash)->toBe(hash('sha256', (string) $tracklist->payload))
        ->and(Artist::query()->withoutGlobalScopes()->count())->toBe(0);

    $this->actingAs($admin)->post(route('release-intakes.accept', [$intake->id, $tracklist->id]))->assertSessionHasNoErrors();

    $tracks = $release->tracks()->get();

    expect($tracks->map(fn (Track $track) => [$track->track_number, $track->title(), $track->isrc])->all())->toBe([[1, 'First (Radio Edit)', 'DEA002600001'], [2, 'Second', null]])
        ->and($tracks->first()->artists()->wherePivot('role', 'featuring')->pluck('name')->all())->toBe(['Guest Singer'])
        // Now there are tracks, each has its sheet and master to deliver.
        ->and($intake->items()->whereIn('kind', ['track_sheet', 'master'])->count())->toBe(4);

    $this->actingAs($admin)->post(route('release-intakes.accept', [$intake->id, intakeItem($intake, 'release_fields')->id]))->assertSessionHasNoErrors();

    expect($release->refresh()->only(['genre', 'p_line', 'explicit']))->toBe(['genre' => 'Techno', 'p_line' => '2026 Example Records', 'explicit' => 'clean'])
        ->and($release->artists()->wherePivot('role', 'featuring')->pluck('name')->all())->toBe(['Guest Singer'])
        // The artist named twice is one artist of the label.
        ->and(Artist::query()->withoutGlobalScopes()->where('name', 'Guest Singer')->count())->toBe(1);
});

test('the metadata sheet of a track is filled in by the payee and written to the track on accepting', function () {
    ['admin' => $admin, 'artist' => $artist, 'track' => $track] = $setup = intakeSetup();
    $intake = openIntake($setup, ['track_sheet']);
    $sheet = intakeItem($intake, 'track_sheet', $track->id);

    $this->actingAs($artist)->get(route('my-releases.sheet', [$intake->id, $track->id]))
        ->assertInertia(fn (Assert $page) => $page->component('my-releases/sheet')->has('tracks', 1)->where('tracks.0.title', 'First'));

    $this->actingAs($artist)->post(route('my-releases.sheet.confirm', [$intake->id, $track->id]), ['confirmed' => true, 'tracks' => [[
        'track_id' => $track->id,
        'writers' => [['name' => 'Robin Example', 'role' => 'both', 'share' => '100']],
        'samples' => [], 'cover' => false,
        'ai_recording' => 'none', 'ai_composition' => 'none', 'ai_lyrics' => 'none', 'language' => 'en',
    ]]])->assertRedirect(route('my-releases.show', $intake->id));

    expect($track->refresh()->credits['composers'] ?? null)->toBeNull()
        ->and($sheet->refresh()->status)->toBe('delivered');

    $this->actingAs($admin)->post(route('release-intakes.accept', [$intake->id, $sheet->id]))->assertSessionHasNoErrors();

    expect($track->refresh()->credits)->toMatchArray(['composers' => ['Robin Example'], 'lyricists' => ['Robin Example']])
        ->and($track->only(['ai_recording', 'language']))->toBe(['ai_recording' => 'none', 'language' => 'en'])
        ->and($intake->refresh()->status)->toBe('complete');
});

test('a form is accepted only once it was sent, and what was accepted cannot be replaced', function () {
    ['admin' => $admin, 'artist' => $artist] = $setup = intakeSetup();
    $intake = openIntake($setup, ['release_fields', 'cover']);
    $fields = intakeItem($intake, 'release_fields');
    $cover = intakeItem($intake, 'cover');

    $this->actingAs($admin)->post(route('release-intakes.accept', [$intake->id, $fields->id]))->assertConflict();

    $this->actingAs($artist)->post(route('my-releases.release-fields', $intake->id), ['genre' => 'Techno'])->assertSessionHasNoErrors();
    $this->actingAs($admin)->post(route('release-intakes.accept', [$intake->id, $fields->id]))->assertSessionHasNoErrors();
    $this->actingAs($artist)->post(route('my-releases.release-fields', $intake->id), ['genre' => 'House'])->assertConflict();

    // A file that came another way is marked as received; then nothing replaces it.
    $this->actingAs($admin)->post(route('release-intakes.accept', [$intake->id, $cover->id]))->assertSessionHasNoErrors();
    $this->actingAs($artist)->post(route('my-releases.deliver', [$intake->id, $cover->id]), ['file' => UploadedFile::fake()->image('cover.jpg', 3000, 3000)])->assertConflict();

    expect($setup['release']->refresh()->genre)->toBe('Techno')
        ->and(ReleaseFile::query()->withoutGlobalScopes()->count())->toBe(0);
});

test('masters wait for the label to accept the tracklist, are audio, and are put on their track on accepting', function () {
    ['admin' => $admin, 'artist' => $artist, 'track' => $track] = $setup = intakeSetup();
    $intake = openIntake($setup, ['tracklist', 'master']);
    $tracklist = intakeItem($intake, 'tracklist');

    expect($intake->items()->where('kind', 'master')->exists())->toBeFalse();

    $this->actingAs($artist)->post(route('my-releases.tracklist', $intake->id), ['tracks' => [['track_id' => $track->id, 'name' => 'First']]])->assertSessionHasNoErrors();
    $this->actingAs($admin)->post(route('release-intakes.accept', [$intake->id, $tracklist->id]))->assertSessionHasNoErrors();
    $master = intakeItem($intake, 'master', $track->id);

    // Handed back, the tracklist holds the masters back again.
    $this->actingAs($admin)->post(route('release-intakes.return', [$intake->id, $tracklist->id]), ['returned_note' => 'The order is wrong.'])->assertSessionHasNoErrors();
    $this->actingAs($artist)->post(route('my-releases.deliver', [$intake->id, $master->id]), ['file' => UploadedFile::fake()->create('01 First.wav', 100, 'audio/wav')])->assertConflict();

    $this->actingAs($artist)->post(route('my-releases.tracklist', $intake->id), ['tracks' => [['track_id' => $track->id, 'name' => 'First']]])->assertSessionHasNoErrors();
    $this->actingAs($admin)->post(route('release-intakes.accept', [$intake->id, $tracklist->id]))->assertSessionHasNoErrors();

    $this->actingAs($artist)->post(route('my-releases.deliver', [$intake->id, $master->id]), ['file' => UploadedFile::fake()->create('first.pdf', 10, 'application/pdf')])
        ->assertSessionHasErrors(['file' => 'A master is an audio file, such as WAV, FLAC or AIFF.']);
    $this->actingAs($artist)->post(route('my-releases.deliver', [$intake->id, $master->id]), ['file' => UploadedFile::fake()->create('01 First.wav', 100, 'audio/wav')])
        ->assertSessionHasNoErrors();

    // Filed with the release, but not the audio of the track before it is accepted, whatever its name says.
    $file = $master->refresh()->file;

    expect($file->only(['release_id', 'track_id']))->toBe(['release_id' => $setup['release']->id, 'track_id' => null]);

    $this->actingAs($admin)->post(route('release-intakes.accept', [$intake->id, $master->id]))->assertSessionHasNoErrors();

    expect($file->refresh()->track_id)->toBe($track->id)
        ->and($file->kind)->toBe(ReleaseFileKind::Audio);
});

test('a picture is made the cover only when the label accepts it, and the cover before is kept as artwork', function () {
    ['admin' => $admin, 'artist' => $artist, 'label' => $label, 'release' => $release] = $setup = intakeSetup();
    $old = ReleaseFile::factory()->create(['label_id' => $label->id, 'release_id' => $release->id, 'kind' => ReleaseFileKind::Cover]);
    $intake = openIntake($setup, ['cover']);
    $cover = intakeItem($intake, 'cover');

    $this->actingAs($artist)->post(route('my-releases.deliver', [$intake->id, $cover->id]), ['file' => UploadedFile::fake()->image('cover.jpg', 1200, 1000)])
        ->assertSessionHasErrors(['file' => 'The cover has to be square and at least 3000 × 3000 pixels. This one is 1200 × 1000.']);

    $this->actingAs($artist)->post(route('my-releases.deliver', [$intake->id, $cover->id]), ['file' => UploadedFile::fake()->image('cover.jpg', 3000, 3000)])
        ->assertSessionHasNoErrors();
    $new = $cover->refresh()->file;

    expect($new->kind)->toBe(ReleaseFileKind::Artwork)
        ->and($old->refresh()->kind)->toBe(ReleaseFileKind::Cover);

    $this->actingAs($admin)->post(route('release-intakes.accept', [$intake->id, $cover->id]))->assertSessionHasNoErrors();

    expect($new->refresh()->kind)->toBe(ReleaseFileKind::Cover)
        ->and($old->refresh()->kind)->toBe(ReleaseFileKind::Artwork)
        ->and($release->refresh()->files()->count())->toBe(2);
});

test('handing back tells the payee why, and the label hears once everything is delivered', function () {
    ['admin' => $admin, 'artist' => $artist, 'payee' => $payee] = $setup = intakeSetup();
    $intake = openIntake($setup, ['release_fields', 'payee_details']);

    $this->actingAs($artist)->post(route('my-releases.release-fields', $intake->id), ['genre' => 'Techno'])->assertSessionHasNoErrors();
    Notification::assertNotSentTo($admin, ReleaseIntakeDelivered::class);

    // The payee's details count once they are confirmed with an address, a country and where they are paid.
    $this->actingAs($artist)->put(route('my-details.update', $payee->label_id), ['address' => '1 Example Street', 'country' => 'DE', 'payment_details' => 'Example Bank, account 111'])
        ->assertSessionHasNoErrors();

    expect(intakeItem($intake, 'payee_details')->status)->toBe('delivered');
    Notification::assertSentToTimes($admin, ReleaseIntakeDelivered::class, 1);

    $fields = intakeItem($intake, 'release_fields');
    $this->actingAs($admin)->post(route('release-intakes.return', [$intake->id, $fields->id]), ['returned_note' => 'Techno is not the genre.'])->assertSessionHasNoErrors();

    expect($fields->refresh()->only(['status', 'returned_note']))->toBe(['status' => 'returned', 'returned_note' => 'Techno is not the genre.']);
    Notification::assertSentTo($artist, ReleaseIntakeItemReturned::class, fn (ReleaseIntakeItemReturned $mail) => $mail->note === 'Techno is not the genre.');
});

test('once everything is accepted the agreement is drafted from the release', function () {
    ['admin' => $admin, 'artist' => $artist, 'label' => $label, 'payee' => $payee, 'release' => $release] = $setup = intakeSetup();
    $intake = openIntake($setup, ['release_fields']);

    $this->actingAs($artist)->post(route('my-releases.release-fields', $intake->id), ['genre' => 'Techno'])->assertSessionHasNoErrors();
    $this->actingAs($admin)->post(route('release-intakes.accept', [$intake->id, intakeItem($intake, 'release_fields')->id]))->assertSessionHasNoErrors();

    expect($intake->refresh()->status)->toBe('complete');

    $this->actingAs($admin)->get(route('agreements.create', ['intake' => $intake->id]))
        ->assertInertia(fn (Assert $page) => $page->component('agreements/form')
            ->where('prefill.intake_id', $intake->id)
            ->where('prefill.payee_id', $payee->id)
            ->where('prefill.coverage.0.id', $release->id));

    $this->actingAs($admin)->post(route('agreements.store'), [
        'name' => 'Example EP', 'agreement_template_id' => AgreementTemplate::factory()->create(['label_id' => $label->id])->id,
        'licensor' => 'label', 'payee_id' => $payee->id, 'release_ids' => [$release->id], 'intake_id' => $intake->id,
    ])->assertSessionHasNoErrors();

    expect($intake->refresh()->agreement_id)->toBe(Agreement::query()->sole()->id);
});

test('an agreement is linked only to a complete intake of its own payee and release, and only once', function () {
    ['admin' => $admin, 'artist' => $artist, 'label' => $label, 'payee' => $payee, 'release' => $release] = $setup = intakeSetup();
    $intake = openIntake($setup, ['release_fields']);
    $input = [
        'name' => 'Example EP', 'agreement_template_id' => AgreementTemplate::factory()->create(['label_id' => $label->id])->id,
        'licensor' => 'label', 'payee_id' => $payee->id, 'release_ids' => [$release->id], 'intake_id' => $intake->id,
    ];

    // Not while a part waits to be accepted.
    $this->actingAs($admin)->post(route('agreements.store'), $input)->assertSessionHasErrors('intake_id');

    $this->actingAs($artist)->post(route('my-releases.release-fields', $intake->id), ['genre' => 'Techno'])->assertSessionHasNoErrors();
    $this->actingAs($admin)->post(route('release-intakes.accept', [$intake->id, intakeItem($intake, 'release_fields')->id]))->assertSessionHasNoErrors();

    // Not with another payee or about another release.
    $this->actingAs($admin)->post(route('agreements.store'), [...$input, 'payee_id' => Payee::factory()->create(['label_id' => $label->id])->id])->assertSessionHasErrors('intake_id');
    $this->actingAs($admin)->post(route('agreements.store'), [...$input, 'release_ids' => [Release::factory()->create(['label_id' => $label->id])->id]])->assertSessionHasErrors('intake_id');

    expect(Agreement::query()->count())->toBe(0);

    $this->actingAs($admin)->post(route('agreements.store'), $input)->assertSessionHasNoErrors();
    $this->actingAs($admin)->post(route('agreements.store'), $input)->assertSessionHasErrors('intake_id');

    expect($intake->refresh()->agreement_id)->toBe(Agreement::query()->sole()->id);
});

test('handing files in takes sixty requests a minute on each route', function () {
    ['label' => $label, 'payee' => $payee, 'artist' => $artist] = $setup = intakeSetup();
    $intake = openIntake($setup, ['cover']);
    $agreement = Agreement::factory()->create(['label_id' => $label->id, 'payee_id' => $payee->id]);
    $deliverable = $agreement->deliverables()->create(['title' => 'Master as WAV', 'kind' => 'file']);

    foreach ([
        route('my-releases.uploads.sign', $intake->id),
        route('my-releases.deliver', [$intake->id, intakeItem($intake, 'cover')->id]),
        route('my-agreements.uploads.sign', $agreement->id),
        route('my-agreements.deliver', [$agreement->id, $deliverable->id]),
    ] as $url) {
        foreach (range(1, 60) as $request) {
            expect($this->actingAs($artist)->postJson($url)->status())->not->toBe(429);
        }

        $this->actingAs($artist)->postJson($url)->assertTooManyRequests();
    }
});

test('the deliverables of an agreement still wait for every signature', function () {
    ['label' => $label, 'payee' => $payee, 'artist' => $artist, 'release' => $release] = intakeSetup();
    $agreement = Agreement::factory()->create(['label_id' => $label->id, 'payee_id' => $payee->id]);
    $agreement->cover([$release->id], []);
    $agreement->forceFill(['status' => Agreement::SENT])->save();
    $deliverable = $agreement->deliverables()->create(['title' => 'Master as WAV', 'kind' => 'file']);

    $this->actingAs($artist)->post(route('my-agreements.deliver', [$agreement->id, $deliverable->id]), ['file' => UploadedFile::fake()->create('master.wav', 10, 'audio/wav')])
        ->assertForbidden();
});

test('the upload address for a file sent straight to the bucket is signed for the label of the intake', function () {
    config(['royalties.storage.disk' => 's3', 'filesystems.disks.s3' => [
        'driver' => 's3', 'key' => 'example', 'secret' => 'example', 'region' => 'us-east-1', 'bucket' => 'example-bucket',
        'endpoint' => 'https://storage.invalid', 'use_path_style_endpoint' => true,
        'handler' => new MockHandler([new Result(['CORSRules' => [['AllowedOrigins' => ['http://localhost'], 'AllowedMethods' => ['PUT']]]])]),
    ]]);
    Storage::forgetDisk('s3');
    $setup = intakeSetup();
    $intake = openIntake($setup, ['cover']);
    // The account works in a label of its own as well: the intake's label decides.
    $own = Label::factory()->create();
    $own->users()->attach($setup['artist'], ['role' => LabelRole::Admin->value]);
    $setup['artist']->update(['current_label_id' => $own->id]);

    $target = $this->actingAs($setup['artist'])->postJson(route('my-releases.uploads.sign', $intake->id), ['name' => 'cover.jpg'])->assertOk()->json();

    expect($target['key'])->toStartWith("uploads/{$setup['label']->id}/");
});
