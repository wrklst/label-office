<?php

use App\Jobs\PackDownloadLink;
use App\Models\DownloadLink;
use App\Models\Label;
use App\Models\Release;
use App\Models\ReleaseFile;
use App\Models\Track;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    Storage::fake('local');
    // ffmpeg writes nothing here, so the audio goes into the ZIP as it is.
    Process::fake();
    $this->label = Label::factory()->create(['name' => 'Die Beispiel-Ärzte Records']);
    $this->actingAs(labelAdmin($this->label));
});

/**
 * A release with a cover and one track with audio, so it can be packed.
 */
function packableRelease(Label $label, array $attributes = []): Release
{
    $release = Release::factory()->create(['label_id' => $label->id, ...$attributes]);
    $track = Track::factory()->create(['label_id' => $label->id, 'release_id' => $release->id, 'name' => 'Opening', 'track_number' => 1]);

    foreach ([['cover', 'front.jpg', 'image/jpeg', null], ['audio', 'one.wav', 'audio/wav', $track->id]] as [$kind, $name, $mimeType, $trackId]) {
        $file = ReleaseFile::factory()->create([
            'label_id' => $label->id, 'release_id' => $release->id, 'track_id' => $trackId, 'kind' => $kind,
            'original_name' => $name, 'mime_type' => $mimeType, 'path' => "releases/{$release->id}/{$name}",
        ]);
        Storage::disk('local')->put($file->path, "contents of {$name}");
    }

    return $release;
}

test('a download link packs every released release of the label and says why one is left out', function () {
    $ready = packableRelease($this->label, ['name' => 'Example Release', 'catalog_number' => 'EX001', 'released_on' => today()]);
    $unfinished = Release::factory()->create(['label_id' => $this->label->id, 'name' => 'Unfinished', 'catalog_number' => 'EX002', 'released_on' => '2024-05-01']);
    packableRelease($this->label, ['catalog_number' => 'EX003', 'released_on' => today()->addDay()]);
    packableRelease($this->label, ['catalog_number' => 'EX004', 'released_on' => null]);
    packableRelease(Label::factory()->create(), ['released_on' => '2024-05-01']);

    $this->post(route('download-links.store'))->assertRedirect();

    $link = DownloadLink::query()->withoutGlobalScopes()->sole();

    expect($link->label_id)->toBe($this->label->id)
        ->and($link->release_ids)->toBe([$ready->id, $unfinished->id])
        ->and(array_keys($link->packed))->toBe([$ready->id])
        ->and($link->left_out)->toBe([$unfinished->id => ['The release has no cover.', 'The release has no tracks.']])
        ->and($link->expires_at->toDateString())->toBe(now()->addDays(DownloadLink::DAYS)->toDateString());
    Storage::disk('local')->assertExists($link->zipPath($ready->id));

    $this->get(route('download-links.index'))->assertInertia(fn (Assert $page) => $page
        ->component('releases/download-links')
        ->where('links.0.packed', 1)
        ->where('links.0.pending', 0)
        ->where('links.0.left_out.0.name', 'EX002 Unfinished')
        ->where('links.0.left_out.0.reasons', ['The release has no cover.', 'The release has no tracks.']));
});

test('a release whose packing stops for good is left out, and the releases after it are still packed', function () {
    Queue::fake();
    [$stuck, $next] = [packableRelease($this->label, ['released_on' => today()]), packableRelease($this->label, ['released_on' => today()])];
    $link = DownloadLink::factory()->create(['label_id' => $this->label->id, 'release_ids' => [$stuck->id, $next->id]]);

    // What the queue does with a job that ran out of time on its last try.
    (new PackDownloadLink($link->id, $stuck->id))->chain([new PackDownloadLink($link->id, $next->id)])
        ->failed(new RuntimeException('The job has timed out.'));

    expect($link->refresh()->left_out)->toBe([$stuck->id => ['The ZIP could not be made: The job has timed out.']])
        ->and($link->pending())->toBe([$next->id]);
    Queue::assertPushed(PackDownloadLink::class, fn (PackDownloadLink $job): bool => $job->releaseId === $next->id);
});

test('whoever has the link downloads the ZIPs and the metadata without an account', function () {
    $release = packableRelease($this->label, ['name' => 'Example Release', 'catalog_number' => 'EX001', 'released_on' => '2024-05-01']);
    $unfinished = Release::factory()->create(['label_id' => $this->label->id, 'name' => 'Unfinished', 'catalog_number' => 'EX002', 'released_on' => '2024-05-01']);
    $this->post(route('download-links.store'));
    $link = DownloadLink::query()->withoutGlobalScopes()->sole();
    auth()->logout();

    $this->get(route('download-links.show', $link->token))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('download-link')
        ->where('label', 'Die Beispiel-Ärzte Records')
        ->has('releases', 1)
        ->where('releases.0.name', 'Example Release')
        ->where('releases.0.bytes', $link->packed[$release->id]));

    $zip = $this->get(route('download-links.download', [$link->token, $release->id]))->assertOk()->assertDownload('Example Release.zip');
    $archive = new ZipArchive;
    $archive->open($zip->baseResponse->getFile()->getPathname());
    expect($archive->getFromName('01 Opening.wav'))->toBe('contents of one.wav')
        ->and($archive->getFromName('cover.jpg'))->toBe('contents of front.jpg');

    $this->get(route('download-links.download', [$link->token, $unfinished->id]))->assertNotFound();

    $csv = $this->get(route('download-links.metadata', $link->token))->assertOk()->streamedContent();
    expect($csv)->toContain('EX001')->not->toContain('EX002');
});

test('a ZIP kept in a bucket is downloaded from the bucket by a short-lived link', function () {
    Storage::fake('s3');
    config(['filesystems.disks.s3.driver' => 's3']);
    $release = Release::factory()->create(['label_id' => $this->label->id, 'name' => 'Example Release']);
    $link = DownloadLink::factory()->create(['label_id' => $this->label->id, 'disk' => 's3', 'release_ids' => [$release->id], 'packed' => [$release->id => 3]]);
    Storage::disk('s3')->put($link->zipPath($release->id), 'zip');

    $response = $this->get(route('download-links.download', [$link->token, $release->id]))->assertRedirect();

    expect($response->headers->get('Location'))->toContain($link->zipPath($release->id))->toContain('expiration=');
});

test('a link that expired or never existed opens nothing', function (string $route) {
    $release = packableRelease($this->label);
    $link = DownloadLink::factory()->create(['label_id' => $this->label->id, 'release_ids' => [$release->id], 'packed' => [$release->id => 3], 'expires_at' => now()->subMinute()]);
    Storage::disk('local')->put($link->zipPath($release->id), 'zip');

    $this->get(route($route, ['token' => $link->token, 'release' => $release->id]))->assertNotFound();
    $this->get(route($route, ['token' => 'not-a-link', 'release' => $release->id]))->assertNotFound();
})->with(['download-links.show', 'download-links.download', 'download-links.metadata']);

test('stopping a link deletes its ZIPs, and only an admin of its label can stop it', function () {
    $link = DownloadLink::factory()->create(['label_id' => $this->label->id]);
    Storage::disk('local')->put($link->zipPath(1), 'zip');

    $this->actingAs(labelAdmin(Label::factory()->create()))->delete(route('download-links.destroy', $link))->assertNotFound();
    $this->actingAs(labelAdmin($this->label))->delete(route('download-links.destroy', $link))->assertRedirect();

    expect(DownloadLink::query()->withoutGlobalScopes()->exists())->toBeFalse();
    Storage::disk('local')->assertMissing($link->zipPath(1));
});

test('expired links are deleted with their ZIPs', function () {
    $expired = DownloadLink::factory()->create(['label_id' => $this->label->id, 'expires_at' => now()->subMinute()]);
    $working = DownloadLink::factory()->create(['label_id' => $this->label->id]);
    Storage::disk('local')->put($expired->zipPath(1), 'zip');
    Storage::disk('local')->put($working->zipPath(1), 'zip');

    $this->artisan('model:prune', ['--model' => [DownloadLink::class]])->assertSuccessful();

    expect(DownloadLink::query()->withoutGlobalScopes()->pluck('id')->all())->toBe([$working->id]);
    Storage::disk('local')->assertMissing($expired->zipPath(1));
    Storage::disk('local')->assertExists($working->zipPath(1));
});
