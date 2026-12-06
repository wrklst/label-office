<?php

namespace App\Services\Catalog;

use App\Models\Agreement;
use App\Models\AgreementDeliverable;
use App\Models\Release;
use App\Models\Track;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;

/**
 * The metadata sheet of an agreement: what the payee says about each
 * track the agreement is about, who wrote it and with which share, what
 * it samples, whether it is a cover, how AI was used. The payee fills it
 * in under My agreements and confirms it; the confirmed sheet is kept as
 * a text with its SHA-256, like the text of the agreement itself, and
 * what the tracks have fields for is written to them once the label
 * accepts it.
 */
class MetadataSheet
{
    public const array ROLES = ['music', 'words', 'both'];

    public const array AI_USE = ['none', 'partly', 'all'];

    /**
     * The tracks the agreement is about: the ones chosen, or every track
     * of its releases when it covers them as a whole.
     *
     * @return Collection<int, Track>
     */
    public static function tracks(Agreement $agreement): Collection
    {
        $chosen = $agreement->tracks()->orderBy('tracks.id')->get();

        if ($chosen->isNotEmpty()) {
            return $chosen;
        }

        return Track::query()->withoutGlobalScope('label')->onRelease(self::releaseIds($agreement))
            ->orderBy('release_id')->orderBy('disc_number')->orderBy('track_number')->orderBy('id')->get();
    }

    /**
     * What the form opens with: the sheet confirmed last, or for a first
     * time what the label has on the tracks, for the payee to correct.
     *
     * @return list<array<string, mixed>>
     */
    public static function draft(Agreement $agreement, AgreementDeliverable $deliverable): array
    {
        $confirmed = collect(self::read($deliverable)['tracks'] ?? [])->keyBy('track_id');

        return array_values(self::tracks($agreement)->map(function (Track $track) use ($confirmed): array {
            $composers = $track->credits['composers'] ?? [];
            $lyricists = $track->credits['lyricists'] ?? [];

            return [
                'track_id' => $track->id,
                'title' => self::title($track),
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
     * @return bool False, and nothing is kept, when the sheet does not name every track of the agreement and no other.
     */
    public static function confirm(AgreementDeliverable $deliverable, Agreement $agreement, array $tracks, User $user): bool
    {
        $tracks = array_values(array_filter($tracks, is_array(...)));
        $titles = self::tracks($agreement)->mapWithKeys(fn (Track $track): array => [$track->id => self::title($track)]);
        $named = array_map(fn (array $track): int => (int) ($track['track_id'] ?? 0), $tracks);

        if (collect($named)->sort()->values()->all() !== $titles->keys()->sort()->values()->all()) {
            return false;
        }

        $sheet = (string) json_encode([
            'agreement' => $agreement->name,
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

        $deliverable->update([
            'status' => AgreementDeliverable::DELIVERED,
            'sheet' => $sheet,
            'sheet_hash' => hash('sha256', $sheet),
            'delivered_at' => now(),
            'returned_note' => null,
        ]);

        return true;
    }

    /**
     * The confirmed sheet, or null when there is none.
     *
     * @return array{agreement: string, confirmed_by: string, confirmed_at: string, tracks: list<array<string, mixed>>}|null
     */
    public static function read(AgreementDeliverable $deliverable): ?array
    {
        $sheet = $deliverable->sheet === null ? null : json_decode($deliverable->sheet, true);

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
    public static function apply(AgreementDeliverable $deliverable): void
    {
        // ponytail: shares, IPI numbers, samples and covers are read on the sheet only; give tracks fields for them when an export needs them.
        $releaseIds = self::releaseIds($deliverable->agreement);

        foreach (self::read($deliverable)['tracks'] ?? [] as $entry) {
            // Only a track that is still on a release of the agreement.
            $track = Track::query()->withoutGlobalScope('label')->onRelease($releaseIds)->whereKey($entry['track_id'] ?? 0)->first();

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
     * @return list<int>
     */
    private static function releaseIds(Agreement $agreement): array
    {
        return array_values($agreement->releases()->get(['releases.id'])->map(fn (Release $release): int => $release->id)->all());
    }

    private static function title(Track $track): string
    {
        return $track->version ? "{$track->name} ({$track->version})" : $track->name;
    }
}
