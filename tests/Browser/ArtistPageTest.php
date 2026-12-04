<?php

use App\Models\Artist;
use App\Models\ArtistFile;
use App\Models\Label;
use App\Models\Release;
use App\Models\ReleaseFile;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

test('the artist page shows one part at a time and stays on it through sorting and a reload', function () {
    $label = Label::factory()->create();
    $artist = Artist::factory()->create(['label_id' => $label->id, 'name' => 'Example Artist']);
    Release::factory()->create(['label_id' => $label->id, 'artist_id' => $artist->id, 'name' => 'Example Release', 'catalog_number' => 'EX001']);
    $this->actingAs(labelAdmin($label));

    visit("/artists/{$artist->id}")
        ->assertSee('Income to date')
        ->assertSee('EX001')
        ->assertDontSee('No income is booked on this artist yet.')
        ->click('[role="tab"]:has-text("Income")')
        ->assertSee('No income is booked on this artist yet.')
        ->assertDontSee('EX001')
        ->assertQueryStringHas('tab', 'income')
        ->refresh()
        ->assertSee('No income is booked on this artist yet.')
        ->assertDontSee('EX001')
        ->click('[role="tab"]:has-text("Overview")')
        ->assertSee('EX001')
        ->assertQueryStringMissing('tab')
        ->click('button:has-text("Catalog number")')
        ->assertQueryStringHas('releases_sort', 'catalog_number')
        ->assertQueryStringMissing('tab')
        ->assertSee('EX001')
        ->assertNoJavaScriptErrors();
});

test('the profile keeps what was typed while another tab is open, and is saved with its links in their order', function () {
    $label = Label::factory()->create();
    $artist = Artist::factory()->create(['label_id' => $label->id, 'name' => 'Example Artist']);
    $this->actingAs(labelAdmin($label));

    visit("/artists/{$artist->id}?tab=profile")
        ->assertValue('slug', 'example-artist')
        ->fill('bio', 'Plays records.')
        ->click('Add link')
        ->fill('[name="links[0][url]"]', 'https://example.bandcamp.com')
        ->click('Add link')
        ->fill('[name="links[1][label]"]', 'Feature in a magazine')
        ->fill('[name="links[1][url]"]', 'https://magazine.example/features/example-artist')
        ->click('[data-artist-links] > div:nth-child(2) button[aria-label="Move the link up"]')
        ->assertValue('[name="links[0][label]"]', 'Feature in a magazine')
        ->click('[role="tab"]:has-text("Tracks")')
        ->assertSee('No tracks credited to this artist')
        ->click('[role="tab"]:has-text("Profile")')
        ->assertValue('bio', 'Plays records.')
        ->check('input[type="checkbox"][name="on_roster"]')
        ->press('Save profile')
        ->assertSee('Profile saved.')
        ->assertQueryStringHas('tab', 'profile')
        ->assertAttribute('[name="links[1][label]"]', 'placeholder', 'Bandcamp')
        ->assertNoJavaScriptErrors();

    expect($artist->refresh()->only(['bio', 'on_roster', 'links']))->toBe([
        'bio' => 'Plays records.',
        'on_roster' => true,
        'links' => [
            ['label' => 'Feature in a magazine', 'url' => 'https://magazine.example/features/example-artist'],
            ['label' => null, 'url' => 'https://example.bandcamp.com'],
        ],
    ]);
});

test('a file of an artist is uploaded on the files tab and marked for a website with one click', function () {
    Storage::fake('local');
    $label = Label::factory()->create();
    $artist = Artist::factory()->create(['label_id' => $label->id, 'name' => 'Example Artist']);
    $rider = ArtistFile::factory()->create(['label_id' => $label->id, 'artist_id' => $artist->id, 'kind' => 'rider', 'original_name' => 'Rider.pdf', 'mime_type' => 'application/pdf', 'path' => 'artists/browser/rider.pdf']);
    Storage::disk('local')->put($rider->path, 'the rider');
    $photo = tempnam(sys_get_temp_dir(), 'photo').'.txt';
    file_put_contents($photo, 'a text about the artist');
    $this->actingAs(labelAdmin($label));

    visit("/artists/{$artist->id}?tab=files")
        ->assertSee('Rider.pdf')
        ->assertNotChecked('input[aria-label="Show Rider.pdf on a website"]')
        ->check('input[aria-label="Show Rider.pdf on a website"]')
        ->assertChecked('input[aria-label="Show Rider.pdf on a website"]')
        ->attach('[data-artist-files] input[type="file"]', $photo)
        ->assertPresent('select[aria-label="Type of '.basename($photo).'"]')
        ->assertSeeIn('[role="tab"]:has-text("Files")', '2')
        ->assertChecked('input[aria-label="Show Rider.pdf on a website"]')
        ->assertQueryStringHas('tab', 'files')
        ->assertNoJavaScriptErrors();

    expect($rider->refresh()->is_public)->toBeTrue()
        ->and($artist->files()->where('original_name', basename($photo))->sole()->kind->value)->toBe('document')
        ->and($artist->files()->where('original_name', basename($photo))->sole()->is_public)->toBeFalse();

    @unlink($photo);
});

test('the picture of an artist is chosen from the images stored with them', function () {
    Storage::fake('local');
    $label = Label::factory()->create();
    $artist = Artist::factory()->create(['label_id' => $label->id, 'name' => 'Example Artist']);
    $photo = ArtistFile::factory()->create(['label_id' => $label->id, 'artist_id' => $artist->id, 'kind' => 'photo', 'original_name' => 'Press shot.png', 'mime_type' => 'image/png', 'path' => 'artists/browser/press.png']);
    Storage::disk('local')->put($photo->path, UploadedFile::fake()->image('press.png', 300, 200)->getContent());
    ArtistFile::factory()->create(['label_id' => $label->id, 'artist_id' => $artist->id, 'kind' => 'rider', 'original_name' => 'Rider.pdf', 'mime_type' => 'application/pdf']);
    $release = Release::factory()->create(['label_id' => $label->id, 'artist_id' => $artist->id, 'name' => 'Example Release']);
    $cover = ReleaseFile::factory()->create(['label_id' => $label->id, 'release_id' => $release->id, 'kind' => 'cover', 'original_name' => 'cover.png', 'mime_type' => 'image/png', 'path' => 'releases/browser/cover.png']);
    Storage::disk('local')->put($cover->path, UploadedFile::fake()->image('cover.png', 300, 300)->getContent());
    $this->actingAs(labelAdmin($label));

    visit("/artists/{$artist->id}?tab=profile")
        ->assertNotPresent('img[alt="Current picture"]')
        ->press('Choose from files')
        ->assertSee('Files of the artist')
        ->assertSeeIn('[data-media-library] section:last-child', 'Covers of their releases')
        ->assertPresent('[data-media-library] section:last-child [aria-label="Use Example Release"]')
        ->assertNotPresent('[aria-label="Use Rider.pdf"]')
        ->click('[aria-label="Use Press shot.png"]')
        ->assertSee('Picture set.')
        ->assertPresent('img[alt="Current picture"]')
        ->assertQueryStringHas('tab', 'profile')
        ->assertNoJavaScriptErrors();

    expect($artist->refresh()->image_path)->not->toBeNull();
});
