<?php

use App\Models\DownloadLink;
use App\Models\Label;
use App\Models\Release;

test('the download links show what is packed and what is left out, and the link opens without an account', function () {
    $label = Label::factory()->create(['name' => 'Die Beispiel-Ärzte Records']);
    $packed = Release::factory()->create(['label_id' => $label->id, 'name' => 'Example Release', 'catalog_number' => 'EX001']);
    $packing = Release::factory()->create(['label_id' => $label->id, 'name' => 'Second Release', 'catalog_number' => 'EX002']);
    $unfinished = Release::factory()->create(['label_id' => $label->id, 'name' => 'Unfinished', 'catalog_number' => 'EX003']);
    $link = DownloadLink::factory()->create([
        'label_id' => $label->id,
        'release_ids' => [$packed->id, $packing->id, $unfinished->id],
        'packed' => [$packed->id => 734_003_200],
        'left_out' => [$unfinished->id => ['The release has no cover.']],
    ]);
    $this->actingAs(labelAdmin($label));

    visit('/download-links')
        ->assertSee('Packing: 1 of 2 ready')
        ->assertSee('EX003 Unfinished')
        ->assertSee('The release has no cover.')
        ->assertValue('input[aria-label="Download link"]', route('download-links.show', $link->token))
        ->assertNoJavaScriptErrors();

    auth()->logout();

    visit("/download/{$link->token}")
        ->assertSee('Die Beispiel-Ärzte Records')
        ->assertSee('Example Release')
        ->assertSee('700.0 MB')
        ->assertSee('Being packed')
        ->assertDontSee('Unfinished')
        ->assertSee('Metadata CSV')
        ->assertNoJavaScriptErrors();
});
