<?php

namespace App\Services\Catalog;

use App\Models\AgreementDeliverable;
use App\Models\ReleaseIntakeItem;
use App\Models\Track;
use App\Models\User;

/**
 * The metadata sheet: what the payee says about each track an agreement
 * or a release intake asks about, who wrote it and with which share, what
 * it samples, whether it is a cover, how AI was used. The payee fills it
 * in and confirms it; the confirmed sheet is kept as a text with its
 * SHA-256, like the text of an agreement itself, and what the tracks
 * have fields for is written to them once the label accepts it.
 *
 * It is held by the deliverable of an agreement or by the item of an
 * intake, which keep the text under different names.
 */
class MetadataSheet
{
    public const array ROLES = ['music', 'words', 'both'];

    public const array AI_USE = ['none', 'partly', 'all'];

    /**
     * What the form opens with: the sheet confirmed last, or for a first
     * time what the label has on the tracks, for the payee to correct.
     *
     * @return list<array<string, mixed>>
     */
    public static function draft(SheetSubject $subject, AgreementDeliverable|ReleaseIntakeItem $holder): array
    {
        $confirmed = collect(self::read($holder)['tracks'] ?? [])->keyBy('track_id');

        return array_values($subject->sheetTracks()->map(function (Track $track) use ($confirmed): array {
            $composers = $track->credits['composers'] ?? [];
            $lyricists = $track->credits['lyricists'] ?? [];

            return [
                'track_id' => $track->id,
                'title' => $track->title(),
                'writers' => array_map(fn (string $name): array => [
                    'name' => $name,
                    'role' => match (true) {
                        in_array($name, $composers, true) && in_array($name, $lyricists, true) => 'both',
                        in_array($name, $lyricists, true) => 'words',
                        default => 'music',
                    },
                    'share' => '', 'ipi' => '', 'society' => '', 'publisher' => '',
                ], array_values(array_unique([...$composers, ...$lyricists]))),
                'samples' => [],
                'cover' => false,
                'cover_title' => '',
                'cover_writers' => '',
                'ai_recording' => $track->ai_recording ?? '',
                'ai_composition' => $track->ai_composition ?? '',
                'ai_lyrics' => $track->ai_lyrics ?? '',
                'explicit' => $track->explicit ?? '',
                'language' => $track->language ?? '',
                'lyrics' => $track->lyrics ?? '',
                // A track the sheet confirmed last had opens as it was confirmed.
                ...collect($confirmed->get($track->id, []))->except(['track_id', 'title'])->map(fn (mixed $value): mixed => $value ?? '')->all(),
            ];
        })->all());
    }

    /**
     * Keep what the payee confirmed, as the text its hash is taken of.
     *
     * @param  array<mixed>  $tracks  As MetadataSheetRequest validated them.
     * @return bool False, and nothing is kept, when the sheet does not name every track of the subject and no other.
     */
    public static function confirm(AgreementDeliverable|ReleaseIntakeItem $holder, SheetSubject $subject, array $tracks, User $user): bool
    {
        $tracks = array_values(array_filter($tracks, is_array(...)));
        $titles = $subject->sheetTracks()->mapWithKeys(fn (Track $track): array => [$track->id => $track->title()]);
        $named = array_map(fn (array $track): int => (int) ($track['track_id'] ?? 0), $tracks);

        if (collect($named)->sort()->values()->all() !== $titles->keys()->sort()->values()->all()) {
            return false;
        }

        $sheet = (string) json_encode([
            'agreement' => $subject->sheetName(),
            'confirmed_by' => $user->name,
            'confirmed_at' => now()->toIso8601String(),
            'tracks' => array_map(fn (array $track): array => [
                'track_id' => (int) $track['track_id'],
                'title' => $titles[(int) $track['track_id']],
                'writers' => array_map(fn (array $writer): array => [
                    'name' => $writer['name'],
                    'role' => $writer['role'],
                    'share' => (string) (float) $writer['share'],
                    'ipi' => $writer['ipi'] ?? null,
                    'society' => $writer['society'] ?? null,
                    'publisher' => $writer['publisher'] ?? null,
                ], array_values($track['writers'])),
                'samples' => array_map(fn (array $sample): array => [
                    'what' => $sample['what'],
                    'link' => $sample['link'] ?? null,
                    'cleared' => (bool) $sample['cleared'],
                ], array_values($track['samples'] ?? [])),
                'cover' => (bool) $track['cover'],
                'cover_title' => $track['cover'] ? ($track['cover_title'] ?? null) : null,
                'cover_writers' => $track['cover'] ? ($track['cover_writers'] ?? null) : null,
                'ai_recording' => $track['ai_recording'],
                'ai_composition' => $track['ai_composition'],
                'ai_lyrics' => $track['ai_lyrics'],
                'explicit' => $track['explicit'] ?? null,
                'language' => $track['language'] ?? null,
                'lyrics' => $track['lyrics'] ?? null,
            ], $tracks),
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);

        $column = self::column($holder);
        $holder->markDelivered([$column => $sheet, "{$column}_hash" => hash('sha256', $sheet)]);

        return true;
    }

    /**
     * The confirmed sheet, or null when there is none.
     *
     * @return array{agreement: string, confirmed_by: string, confirmed_at: string, tracks: list<array<string, mixed>>}|null
     */
    public static function read(AgreementDeliverable|ReleaseIntakeItem $holder): ?array
    {
        $text = $holder->getAttribute(self::column($holder));
        $sheet = is_string($text) ? json_decode($text, true) : null;

        return is_array($sheet) && is_array($sheet['tracks'] ?? null) ? [
            'agreement' => (string) ($sheet['agreement'] ?? ''),
            'confirmed_by' => (string) ($sheet['confirmed_by'] ?? ''),
            'confirmed_at' => (string) ($sheet['confirmed_at'] ?? ''),
            'tracks' => array_values($sheet['tracks']),
        ] : null;
    }

    /**
     * The label accepts the sheet: what a track has fields for is written
     * to it. Writers become its composers and lyricists and their
     * publishers its publishers, so the exports carry them; shares,
     * samples and what it covers stay on the sheet.
     */
    public static function apply(AgreementDeliverable|ReleaseIntakeItem $holder): void
    {
        // ponytail: shares, IPI numbers, samples and covers are read on the sheet only; give tracks fields for them when an export needs them.
        $subject = $holder instanceof ReleaseIntakeItem ? $holder : $holder->agreement;
        // Only a track the sheet is still about.
        $tracks = $subject->sheetTracks()->keyBy('id');

        foreach (self::read($holder)['tracks'] ?? [] as $entry) {
            $track = $tracks->get((int) ($entry['track_id'] ?? 0));

            if ($track === null) {
                continue;
            }

            $writers = collect(is_array($entry['writers'] ?? null) ? $entry['writers'] : []);
            $named = fn (array $roles): array => array_values($writers->whereIn('role', $roles)->pluck('name')->unique()->all());

            $track->update([
                'credits' => array_filter([
                    ...($track->credits ?? []),
                    'composers' => $named(['music', 'both']),
                    'lyricists' => $named(['words', 'both']),
                    'publishers' => array_values($writers->pluck('publisher')->filter()->unique()->all()),
                ]),
                ...collect($entry)->only(['ai_recording', 'ai_composition', 'ai_lyrics', 'explicit', 'language', 'lyrics'])->all(),
            ]);
        }
    }

    /**
     * Where the holder keeps the confirmed text.
     */
    private static function column(AgreementDeliverable|ReleaseIntakeItem $holder): string
    {
        return $holder instanceof ReleaseIntakeItem ? 'payload' : 'sheet';
    }
}
