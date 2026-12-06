<?php

namespace App\Services\Catalog;

use App\Models\Release;
use App\Models\Track;
use App\Services\Releases\PlayableAudio;
use Illuminate\Database\Eloquent\Collection;

/**
 * Says what a release still lacks before it can come out: what a
 * distributor or a shop asks for, and what the statements are matched by
 * afterwards.
 */
class ReleaseReadiness
{
    /**
     * What each of these releases lacks, by release id. A release that
     * lacks nothing is not in it.
     *
     * @param  Collection<int, Release>  $releases
     * @return array<int, list<string>>
     */
    public static function missing(Collection $releases): array
    {
        $releases->loadMissing(['tracks', 'cover:id,release_id']);
        $audio = PlayableAudio::forTracks($releases->flatMap(fn (Release $release) => $release->tracks)->unique('id')->values());
        $count = fn (int $tracks, string $what): string => trans_choice('{1} 1 track :what|[2,*] :count tracks :what', $tracks, ['what' => $what]);

        return $releases->mapWithKeys(function (Release $release) use ($audio, $count): array {
            $tracks = $release->tracks;
            $without = fn (callable $has): int => $tracks->reject($has)->count();
            $undeclared = $release->ai_artwork === null
                || $tracks->contains(fn (Track $track): bool => $track->ai_recording === null || $track->ai_composition === null || $track->ai_lyrics === null);

            return [$release->id => array_values(array_filter([
                $release->catalog_number === null ? 'no catalog number' : null,
                $release->upc === null ? 'no UPC' : null,
                $release->cover === null ? 'no cover' : null,
                $tracks->isEmpty() ? 'no tracks' : null,
                ($isrc = $without(fn (Track $track): bool => $track->isrc !== null)) > 0 ? $count($isrc, 'without an ISRC') : null,
                ($silent = $without(fn (Track $track): bool => $audio->get($track->id) !== null)) > 0 ? $count($silent, 'without audio') : null,
                ($open = $without(fn (Track $track): bool => $track->contract_id !== null)) > 0 ? $count($open, 'without a contract') : null,
                $undeclared ? 'use of AI not declared' : null,
            ]))];
        })->filter()->all();
    }

    /**
     * The releases that are still to come out and lack something, soonest
     * first, with what each lacks.
     *
     * @return list<array{id: int, name: string, catalog_number: string|null, released_on: string, missing: list<string>}>
     */
    public static function upcoming(): array
    {
        $releases = Release::query()->whereDate('released_on', '>=', today())->orderBy('released_on')->orderBy('id')->get();
        $missing = self::missing($releases);

        return array_values($releases->filter(fn (Release $release): bool => isset($missing[$release->id]))->map(fn (Release $release): array => [
            ...$release->only(['id', 'name', 'catalog_number']),
            'released_on' => (string) $release->released_on?->toDateString(),
            'missing' => $missing[$release->id],
        ])->all());
    }
}
