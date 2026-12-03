<?php

namespace App\Services\Releases;

use App\Enums\ArtistRole;
use App\Enums\ReleaseType;
use App\Models\Release;
use App\Models\Track;
use Illuminate\Support\Collection;
use XMLWriter;

/**
 * One release as a DDEX release message (ERN 4.3, "NewReleaseMessage"),
 * the format distributors and stores exchange release data in. It says
 * what the release and its tracks are, who is credited on them and
 * which identifiers they go by.
 *
 * ponytail: metadata only. A delivery a store takes in on its own also names every file with its checksum (TechnicalDetails, Image), the terms it is offered on (DealList) and each track as a release of its own (TrackRelease), none of which the catalog holds; add them when a recipient agrees to take deliveries.
 *
 * @see https://ddex.net/standards/electronic-release-notification-message-suite/
 */
class DdexMessage
{
    /** A DDEX party ID as the schema takes it: written without its hyphens. */
    public const string PARTY_ID = '/^PADPIDA[a-zA-Z0-9]+$/';

    /** The version of DDEX's allowed values the messages are checked against. */
    private const string ALLOWED_VALUES = '12';

    /** The reference the label goes by inside a message. */
    private const string LABEL = 'PLabel';

    public function fileName(Release $release): string
    {
        return str($release->catalog_number ?: $release->name)->slug().'-ddex.xml';
    }

    /**
     * Everything that keeps the release from being described in a
     * message a recipient can read, as sentences for the user. Empty
     * when the message can be made.
     *
     * @return list<string>
     */
    public function problems(Release $release): array
    {
        $problems = [];

        foreach (['party_id' => 'The DDEX party ID of the label', 'recipient_party_id' => 'The DDEX party ID of the recipient'] as $setting => $name) {
            if (preg_match(self::PARTY_ID, (string) $release->label->deliverySetting("ddex.{$setting}")) !== 1) {
                $problems[] = "{$name} is missing. Enter it under Settings, Connections, DDEX.";
            }
        }

        foreach ([
            'UPC / EAN' => $release->upc,
            'type (album, EP or single)' => $release->release_type?->value,
            'artist' => ArtistCredits::display($release),
            'genre' => $release->genre,
        ] as $name => $value) {
            if (blank($value)) {
                $problems[] = "The release has no {$name}.";
            }
        }

        if ($release->tracks->isEmpty()) {
            $problems[] = 'The release has no tracks.';
        }

        foreach ($this->tracks($release) as $track) {
            $missing = array_keys(array_filter(['ISRC' => blank($track->isrc), 'duration' => ! $track->duration]));

            if ($missing !== []) {
                $problems[] = sprintf('%s “%s” has no %s.', $track->track_number !== null ? "Track {$track->track_number}" : 'The track', $track->name, implode(' and no ', $missing));
            }
        }

        return $problems;
    }

    /**
     * The message as XML. Only called for a release without problems().
     */
    public function xml(Release $release): string
    {
        $label = $release->label;
        $sender = (string) $label->deliverySetting('ddex.party_id');
        $tracks = $this->tracks($release);
        $parties = $this->parties($release, $tracks);
        $party = fn (string $name): string => $parties[mb_strtolower($name)]['reference'];
        $discs = $tracks->groupBy(fn (Track $track): int => $track->disc_number ?? 1);
        $items = fn (Collection $onDisc): array => $onDisc->values()->map(fn (Track $track, int $position): array => ['ResourceGroupContentItem', [
            ['SequenceNumber', (string) ($position + 1)],
            ['ReleaseResourceReference', "A{$track->id}"],
        ]])->all();

        $xml = new XMLWriter;
        $xml->openMemory();
        $xml->setIndent(true);
        $xml->setIndentString('  ');
        $xml->startDocument('1.0', 'UTF-8');
        $xml->startElementNs('ern', 'NewReleaseMessage', 'http://ddex.net/xml/ern/43');
        $xml->writeAttributeNs('xsi', 'schemaLocation', 'http://www.w3.org/2001/XMLSchema-instance', 'http://ddex.net/xml/ern/43 http://ddex.net/xml/ern/43/release-notification.xsd');
        $xml->writeAttribute('AvsVersionId', self::ALLOWED_VALUES);
        $xml->writeAttribute('LanguageAndScriptCode', 'en');

        $this->write($xml, [
            ['MessageHeader', [
                ['MessageId', "{$release->id}-".now()->format('YmdHis')],
                ['MessageSender', [['PartyId', $sender], ['PartyName', [['FullName', $label->name]]]]],
                ['MessageRecipient', [
                    ['PartyId', (string) $label->deliverySetting('ddex.recipient_party_id')],
                    ['PartyName', [['FullName', $label->deliverySetting('ddex.recipient_name')]]],
                ]],
                ['MessageCreatedDateTime', now()->toIso8601String()],
            ]],
            ['PartyList', [
                ['Party', [['PartyReference', self::LABEL], ['PartyName', [['FullName', $label->name]]], ['PartyId', [['DPID', $sender]]]]],
                ...array_map(fn (array $named): array => ['Party', [['PartyReference', $named['reference']], ['PartyName', [['FullName', $named['name']]]]]], array_values($parties)),
            ]],
            ['ResourceList', $tracks->map(fn (Track $track): array => ['SoundRecording', [
                ['ResourceReference', "A{$track->id}"],
                ['Type', 'MusicalWorkSoundRecording'],
                ['SoundRecordingEdition', [
                    ['ResourceId', [['ISRC', $this->code($track->isrc)]]],
                    $this->line('P', $track->p_line ?? $release->p_line),
                ]],
                ['WorkId', [['ISWC', $this->code($track->iswc)]]],
                ...$this->title($track),
                // A track without a main artist of its own is by the artists of the release.
                ...$this->displayArtists(
                    ArtistCredits::display($track) === null ? $this->artists($release) + $this->artists($track) : $this->artists($track),
                    ArtistCredits::display($track) ?? ArtistCredits::display($release),
                    $party,
                ),
                ...$this->numbered('Contributor', $this->contributors($track), fn (string $name, array $roles): array => [
                    ['ContributorPartyReference', $party($name)],
                    ...array_map(fn (string $role): array => ['Role', $role], $roles),
                ]),
                ['Duration', $this->duration((int) $track->duration)],
                ['ParentalWarningType', $this->parentalWarning($track->explicit ?? $release->explicit)],
                // Only a language code is a language to the schema; anything else typed into the field is left out.
                ['LanguageOfPerformance', preg_match('/^[a-zA-Z]{2,3}$/', (string) ($track->language ?? $release->language)) === 1 ? strtolower((string) ($track->language ?? $release->language)) : null],
            ]])->all()],
            ['ReleaseList', [['Release', [
                ['ReleaseReference', 'R0'],
                ['ReleaseType', match ($release->release_type) {
                    ReleaseType::Ep => 'EP',
                    ReleaseType::Single => 'Single',
                    default => 'Album',
                }],
                ['ReleaseId', [['ICPN', $release->upc], ['CatalogNumber', $release->catalog_number, ['Namespace' => "DPID:{$sender}"]]]],
                ...$this->title($release),
                ...$this->displayArtists($this->artists($release), ArtistCredits::display($release), $party),
                ['ReleaseLabelReference', self::LABEL],
                $this->line('P', $release->p_line),
                $this->line('C', $release->c_line),
                ['Duration', $this->duration((int) $tracks->sum('duration'))],
                ['Genre', [['GenreText', $release->genre], ['SubGenre', $release->subgenre]]],
                ['ReleaseDate', $release->released_on?->toDateString()],
                ['OriginalReleaseDate', $release->original_released_on?->toDateString()],
                ['ParentalWarningType', $this->parentalWarning($release->explicit)],
                ['IsMultiArtistCompilation', $release->release_type === ReleaseType::Compilation ? 'true' : null],
                // A release on several discs lists its tracks disc by disc.
                ['ResourceGroup', $discs->count() === 1 ? $items($tracks) : $discs->map(fn (Collection $onDisc, int $disc): array => ['ResourceGroup', [
                    ['SequenceNumber', (string) $disc],
                    ...$items($onDisc),
                ], ['ResourceGroupType' => 'Component']])->values()->all()],
            ]]]],
        ]);

        $xml->endElement();
        $xml->endDocument();

        return $xml->outputMemory();
    }

    /**
     * Write elements in the order given: [name, text or child elements,
     * attributes]. One without text and without children is left out,
     * as the schema takes no empty ones.
     *
     * @param  array<int, mixed>  $elements
     */
    private function write(XMLWriter $xml, array $elements): void
    {
        foreach ($elements as $element) {
            [$name, $content, $attributes] = [...(array) $element, null, []];

            if (! $this->hasContent($content)) {
                continue;
            }

            $xml->startElement((string) $name);

            foreach ((array) $attributes as $attribute => $value) {
                $xml->writeAttribute((string) $attribute, (string) $value);
            }

            is_array($content) ? $this->write($xml, $content) : $xml->text((string) $content);
            $xml->endElement();
        }
    }

    /**
     * Whether an element would have text or at least one child that has.
     */
    private function hasContent(mixed $content): bool
    {
        return is_array($content)
            ? array_any($content, fn (mixed $child): bool => is_array($child) && $this->hasContent($child[1] ?? null))
            : filled($content);
    }

    /**
     * @return Collection<int, Track>
     */
    private function tracks(Release $release): Collection
    {
        return $release->tracks
            ->sortBy(fn (Track $track): array => [$track->disc_number ?? 1, $track->track_number ?? PHP_INT_MAX, $track->id])
            ->values();
    }

    /**
     * Everyone the message names besides the label, by lower-case name:
     * the name as written and the reference it goes by. A message lists
     * its parties once and points to them from the release and tracks.
     *
     * @param  Collection<int, Track>  $tracks
     * @return array<string, array{reference: string, name: string}>
     */
    private function parties(Release $release, Collection $tracks): array
    {
        $names = [
            ...array_keys($this->artists($release)),
            ...$tracks->flatMap(fn (Track $track): array => [...array_keys($this->artists($track)), ...array_keys($this->contributors($track))])->all(),
        ];
        $parties = [];

        foreach ($names as $name) {
            $parties[mb_strtolower((string) $name)] ??= ['reference' => 'P'.(count($parties) + 1), 'name' => (string) $name];
        }

        return $parties;
    }

    /**
     * The artists a release or track is shown under, by name, with the
     * role DDEX gives each. A name credited twice keeps its first role.
     *
     * @return array<string, string>
     */
    private function artists(Release|Track $record): array
    {
        $artists = [];

        foreach (ArtistRole::cases() as $role) {
            $shown = match ($role) {
                ArtistRole::Primary => 'MainArtist',
                ArtistRole::Featuring => 'FeaturedArtist',
                ArtistRole::With, ArtistRole::Versus, ArtistRole::Meets, ArtistRole::Presents => 'Artist',
                default => null,
            };

            foreach ($shown === null ? [] : ArtistCredits::names($record, $role) as $name) {
                $artists[$name] ??= $shown;
            }
        }

        return $artists;
    }

    /**
     * Everyone credited on a track without being shown as its artist,
     * by name, with their roles as DDEX names them.
     *
     * @return array<string, list<string>>
     */
    private function contributors(Track $track): array
    {
        $contributors = [];

        foreach ([
            'Remixer' => [...ArtistCredits::names($track, ArtistRole::Remixer), ...($track->credits['remixers'] ?? [])],
            'StudioProducer' => [...ArtistCredits::names($track, ArtistRole::Producer), ...($track->credits['producers'] ?? [])],
            'Composer' => $track->credits['composers'] ?? [],
            'Lyricist' => $track->credits['lyricists'] ?? [],
            'MusicPublisher' => $track->credits['publishers'] ?? [],
        ] as $role => $names) {
            foreach (array_unique(array_filter(array_map(trim(...), $names))) as $name) {
                $contributors[$name][] = $role;
            }
        }

        return $contributors;
    }

    /**
     * The title as one line and in its parts.
     *
     * @return list<array<int, mixed>>
     */
    private function title(Release|Track $record): array
    {
        return [
            ['DisplayTitleText', $record->name.($record->version ? " ({$record->version})" : '')],
            ['DisplayTitle', [['TitleText', $record->name], ['SubTitle', $record->version, ['SubTitleType' => 'Version']]]],
        ];
    }

    /**
     * The artists as one line and one by one, in the order they are shown.
     *
     * @param  array<string, string>  $artists
     * @param  callable(string): string  $party
     * @return list<array<int, mixed>>
     */
    private function displayArtists(array $artists, ?string $shownAs, callable $party): array
    {
        return [
            ['DisplayArtistName', $shownAs],
            ...$this->numbered('DisplayArtist', $artists, fn (string $name, string $role): array => [
                ['ArtistPartyReference', $party($name)],
                ['DisplayArtistRole', $role],
            ]),
        ];
    }

    /**
     * One element per name, numbered in the order given.
     *
     * @template TValue
     *
     * @param  array<string, TValue>  $byName
     * @param  callable(string, TValue): list<array<int, mixed>>  $children
     * @return list<array<int, mixed>>
     */
    private function numbered(string $element, array $byName, callable $children): array
    {
        $elements = [];

        foreach ($byName as $name => $value) {
            $elements[] = [$element, $children((string) $name, $value), ['SequenceNumber' => (string) (count($elements) + 1)]];
        }

        return $elements;
    }

    /**
     * A ℗ or © line with its year, when it names one. The sign is put
     * in front of a line that was entered without it.
     *
     * @return array<int, mixed>
     */
    private function line(string $kind, ?string $text): array
    {
        $text = trim((string) $text);
        $sign = $kind === 'P' ? '℗' : '©';

        return ["{$kind}Line", $text === '' ? null : [
            ['Year', preg_match('/\b(?:19|20)\d{2}\b/', $text, $year) === 1 ? $year[0] : null],
            ["{$kind}LineText", preg_match('/^(?:℗|©|\([PC]\))/iu', $text) === 1 ? $text : "{$sign} {$text}"],
        ]];
    }

    /**
     * An ISRC or ISWC as a message carries it: without hyphens and dots.
     */
    private function code(?string $code): string
    {
        return strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', (string) $code));
    }

    private function duration(int $seconds): string
    {
        return sprintf('PT%dH%dM%dS', intdiv($seconds, 3600), intdiv($seconds % 3600, 60), $seconds % 60);
    }

    private function parentalWarning(?string $explicit): string
    {
        return match ($explicit) {
            'explicit' => 'Explicit',
            'clean' => 'ExplicitContentEdited',
            default => 'NotExplicit',
        };
    }
}
