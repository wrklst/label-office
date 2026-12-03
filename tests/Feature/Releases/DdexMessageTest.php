<?php

use App\Models\Artist;
use App\Models\Label;
use App\Models\Release;
use App\Models\ReleaseFile;
use App\Models\Track;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    $this->label = Label::factory()->create(['name' => 'Example Records', 'delivery_settings' => ['ddex' => [
        'party_id' => 'PADPIDA2014120301U', 'recipient_party_id' => 'PADPIDA2015010310U', 'recipient_name' => 'Example Store',
    ]]]);
    $this->actingAs(labelAdmin($this->label));
    $this->artist = Artist::factory()->create(['label_id' => $this->label->id, 'name' => 'Die Beispiel-Ärzte']);
});

/**
 * A release that has everything a message asks for, with one track.
 */
function ddexRelease(Label $label, Artist $artist, array $attributes = []): Release
{
    $release = Release::factory()->create([
        'label_id' => $label->id, 'artist_id' => $artist->id, 'name' => 'Übermäßig schön', 'catalog_number' => 'EX001', 'upc' => '4000000000017',
        'release_type' => 'ep', 'genre' => 'Electronic', 'released_on' => '2026-03-31', 'p_line' => '2026 Example Records', 'c_line' => '(C) 2026 Example Records',
        ...$attributes,
    ]);
    Track::factory()->create(['label_id' => $label->id, 'release_id' => $release->id, 'name' => 'A Side', 'track_number' => 1, 'isrc' => 'ZZ-TST-26-00001', 'duration' => 311]);

    return $release;
}

/**
 * The text of every element a path finds in a message, which has no namespace below its root.
 *
 * @return list<string>
 */
function ddexTexts(string $xml, string $path): array
{
    return array_map(strval(...), simplexml_load_string($xml)->xpath($path));
}

test('a release is downloaded as a DDEX message that names its parties, its tracks and their codes', function () {
    $this->travelTo('2026-12-03 10:00:00');
    $guest = Artist::factory()->create(['label_id' => $this->label->id, 'name' => 'Guest & <Sons>']);
    $remixer = Artist::factory()->create(['label_id' => $this->label->id, 'name' => 'Example Remixer']);
    $release = ddexRelease($this->label, $this->artist, ['version' => 'Deluxe', 'subgenre' => 'House', 'explicit' => 'clean']);
    $release->artists()->attach($guest, ['role' => 'featuring', 'position' => 0]);
    $first = $release->tracks()->sole();
    $first->update(['version' => 'Remix', 'iswc' => 'T-123.456.789-0', 'explicit' => 'explicit', 'language' => 'DE', 'credits' => [
        'composers' => ['First Writer', 'Die Beispiel-Ärzte'], 'lyricists' => ['First Writer'], 'publishers' => ['Example Publishing'],
    ]]);
    $first->artists()->attach($remixer, ['role' => 'remixer', 'position' => 0]);
    $second = Track::factory()->create(['label_id' => $this->label->id, 'release_id' => $release->id, 'artist_id' => $guest->id, 'name' => 'B Side', 'track_number' => 1, 'disc_number' => 2, 'isrc' => 'ZZTST2600002', 'duration' => 3725, 'language' => 'English']);

    $response = $this->get(route('releases.ddex', $release->id))->assertOk()->assertHeader('Content-Type', 'application/xml');
    $xml = $response->streamedContent();
    $texts = fn (string $path): array => ddexTexts($xml, $path);

    expect($response->headers->get('Content-Disposition'))->toContain('ex001-ddex.xml')
        ->and($xml)->toStartWith('<?xml version="1.0" encoding="UTF-8"?>')->toContain('xmlns:ern="http://ddex.net/xml/ern/43"')->toContain('Übermäßig schön')->toContain('Guest &amp; &lt;Sons&gt;')
        ->and($texts('/*/MessageHeader/MessageSender/PartyId | /*/MessageHeader/MessageSender/PartyName/FullName'))->toBe(['PADPIDA2014120301U', 'Example Records'])
        ->and($texts('/*/MessageHeader/MessageRecipient/PartyId | /*/MessageHeader/MessageRecipient/PartyName/FullName'))->toBe(['PADPIDA2015010310U', 'Example Store'])
        ->and($texts('/*/MessageHeader/MessageId | /*/MessageHeader/MessageCreatedDateTime'))->toBe(["{$release->id}-20261203100000", '2026-12-03T10:00:00+00:00'])
        // Everyone is listed once and pointed to: the artist who also wrote the track is one party.
        ->and($texts('/*/PartyList/Party/PartyName/FullName'))->toBe(['Example Records', 'Die Beispiel-Ärzte', 'Guest & <Sons>', 'Example Remixer', 'First Writer', 'Example Publishing'])
        ->and($texts('/*/PartyList/Party[PartyReference="PLabel"]/PartyId/DPID'))->toBe(['PADPIDA2014120301U'])
        ->and($texts('/*/ResourceList/SoundRecording/SoundRecordingEdition/ResourceId/ISRC'))->toBe(['ZZTST2600001', 'ZZTST2600002'])
        ->and($texts('/*/ResourceList/SoundRecording[1]/*[self::DisplayTitleText or self::Duration or self::ParentalWarningType or self::LanguageOfPerformance] | /*/ResourceList/SoundRecording[1]/WorkId/ISWC | /*/ResourceList/SoundRecording[1]/DisplayTitle/SubTitle'))
        ->toBe(['T1234567890', 'A Side (Remix)', 'Remix', 'PT0H5M11S', 'Explicit', 'de'])
        ->and($texts('/*/ResourceList/SoundRecording[1]/SoundRecordingEdition/PLine/*'))->toBe(['2026', '℗ 2026 Example Records'])
        // A track without an artist of its own is by the artists of the release.
        ->and($texts('/*/ResourceList/SoundRecording[1]/DisplayArtistName | /*/ResourceList/SoundRecording[1]/DisplayArtist/*'))->toBe(['Die Beispiel-Ärzte feat. Guest & <Sons>', 'P1', 'MainArtist', 'P2', 'FeaturedArtist'])
        ->and($texts('/*/ResourceList/SoundRecording[1]/Contributor/*'))->toBe(['P3', 'Remixer', 'P4', 'Composer', 'Lyricist', 'P1', 'Composer', 'P5', 'MusicPublisher'])
        // The second track has its own artist, takes the rating of the release, and a language that is no code is left out.
        ->and($texts('/*/ResourceList/SoundRecording[2]/DisplayArtist/* | /*/ResourceList/SoundRecording[2]/*[self::Duration or self::ParentalWarningType or self::LanguageOfPerformance]'))->toBe(['P2', 'MainArtist', 'PT1H2M5S', 'ExplicitContentEdited'])
        ->and($texts('/*/ReleaseList/Release/*[self::ReleaseType or self::DisplayTitleText or self::DisplayArtistName or self::ReleaseLabelReference or self::Duration or self::ReleaseDate or self::ParentalWarningType]'))
        ->toBe(['EP', 'Übermäßig schön (Deluxe)', 'Die Beispiel-Ärzte feat. Guest & <Sons>', 'PLabel', 'PT1H7M16S', '2026-03-31', 'ExplicitContentEdited'])
        ->and($texts('/*/ReleaseList/Release/ReleaseId/* | /*/ReleaseList/Release/ReleaseId/CatalogNumber/@Namespace'))->toBe(['4000000000017', 'EX001', 'DPID:PADPIDA2014120301U'])
        ->and($texts('/*/ReleaseList/Release/Genre/* | /*/ReleaseList/Release/CLine/CLineText'))->toBe(['(C) 2026 Example Records', 'Electronic', 'House'])
        // Two discs: the tracks are listed disc by disc.
        ->and($texts('/*/ReleaseList/Release/ResourceGroup/ResourceGroup/@ResourceGroupType | /*/ReleaseList/Release/ResourceGroup/ResourceGroup/SequenceNumber'))->toBe(['Component', '1', 'Component', '2'])
        ->and($texts('/*/ReleaseList/Release/ResourceGroup/ResourceGroup/ResourceGroupContentItem/ReleaseResourceReference'))->toBe(["A{$first->id}", "A{$second->id}"])
        ->and($texts('/*/ResourceList/SoundRecording/ResourceReference'))->toBe(["A{$first->id}", "A{$second->id}"]);
});

test('a release on one disc lists its tracks without disc groups, and a compilation is an album by several artists', function () {
    $release = ddexRelease($this->label, $this->artist, ['release_type' => 'compilation', 'p_line' => null, 'c_line' => null, 'released_on' => null]);

    $xml = $this->get(route('releases.ddex', $release->id))->assertOk()->streamedContent();

    expect(ddexTexts($xml, '/*/ReleaseList/Release/ReleaseType | /*/ReleaseList/Release/IsMultiArtistCompilation'))->toBe(['Album', 'true'])
        ->and(ddexTexts($xml, '/*/ReleaseList/Release/ResourceGroup/ResourceGroupContentItem/*'))->toBe(['1', 'A'.$release->tracks()->sole()->id])
        ->and(ddexTexts($xml, '//ResourceGroup/ResourceGroup | //PLine | //CLine | //ReleaseDate | //SubTitle | //Contributor'))->toBe([]);
});

test('the message is not made while party IDs or codes are missing, and the release page says what', function () {
    $this->label->update(['delivery_settings' => ['ddex' => ['party_id' => 'Example Records']]]);
    $release = Release::factory()->create(['label_id' => $this->label->id, 'artist_id' => null, 'upc' => null, 'release_type' => null, 'genre' => null]);
    Track::factory()->create(['label_id' => $this->label->id, 'release_id' => $release->id, 'name' => 'A Side', 'track_number' => 3, 'isrc' => null, 'duration' => null]);
    Track::factory()->create(['label_id' => $this->label->id, 'release_id' => $release->id, 'name' => 'B Side', 'track_number' => null, 'isrc' => 'ZZTST2600002', 'duration' => 0]);

    $this->get(route('releases.ddex', $release->id))->assertRedirect(route('releases.show', $release))->assertSessionHasErrors(['ddex_message' => implode("\n", [
        'The DDEX party ID of the label is missing. Enter it under Settings, Connections, DDEX.',
        'The DDEX party ID of the recipient is missing. Enter it under Settings, Connections, DDEX.',
        'The release has no UPC / EAN.',
        'The release has no type (album, EP or single).',
        'The release has no artist.',
        'The release has no genre.',
        'Track 3 “A Side” has no ISRC and no duration.',
        'The track “B Side” has no duration.',
    ])]);
});

test('a release without tracks is not made into a message', function () {
    $release = ddexRelease($this->label, $this->artist);
    $release->tracks->each->delete();

    $this->get(route('releases.ddex', $release->id))->assertSessionHasErrors(['ddex_message' => 'The release has no tracks.']);
});

test('a message of another label cannot be downloaded', function () {
    $this->get(route('releases.ddex', Release::factory()->create(['label_id' => Label::factory()])->id))->assertNotFound();
});

test('the full package carries the message once it can be made, and not for a label that switched DDEX off', function (array $settings, array $release, bool $carried) {
    Storage::fake('local');
    $this->label->update(['delivery_settings' => array_replace_recursive($this->label->delivery_settings, $settings)]);
    $release = ddexRelease($this->label, $this->artist, $release);
    Storage::disk('local')->put('releases/p/1.jpg', 'cover');
    ReleaseFile::factory()->create(['label_id' => $this->label->id, 'release_id' => $release->id, 'kind' => 'cover', 'original_name' => 'front.jpg', 'mime_type' => 'image/jpeg', 'path' => 'releases/p/1.jpg']);

    $zip = new ZipArchive;
    $zip->open($this->get(route('releases.package', $release))->assertOk()->baseResponse->getFile()->getPathname());
    $message = $zip->getFromName('EX001 - Die Beispiel-Ärzte - Übermäßig schön/ddex.xml');

    expect($message !== false)->toBe($carried);

    if ($carried) {
        expect(ddexTexts((string) $message, '/*/ReleaseList/Release/ReleaseId/ICPN'))->toBe(['4000000000017']);
    }
})->with([
    'party IDs entered and the release complete' => [[], [], true],
    'a release without UPC' => [[], ['upc' => null], false],
    'no party ID of the recipient' => [['ddex' => ['recipient_party_id' => null]], [], false],
    'DDEX switched off' => [['distributors' => ['ddex' => false]], [], false],
]);
