<?php

namespace App\Services\Reports;

use App\Models\Artist;
use App\Models\DataImport;
use App\Models\PlayCount;
use App\Models\Release;
use App\Models\Track;
use App\Models\Transaction;
use App\Support\DateRange;
use App\Support\Filters;
use App\Support\Platforms;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * What a report is about: its dates, and the artist, release, track,
 * platform, kind of use, country or import it is narrowed to, and of a
 * platform the one use it paid for. The report page,
 * its PDF and every link that leads into them read the address the same
 * way here, so a figure and the page behind it are the same lines.
 */
final readonly class Selection
{
    public function __construct(
        public DateRange $range,
        public ?Artist $artist = null,
        public ?Release $release = null,
        public ?Track $track = null,
        public ?string $platform = null,
        public ?string $kind = null,
        public ?string $region = null,
        public ?DataImport $import = null,
        public ?string $use = null,
    ) {}

    /**
     * Read the selection of the request. A record that is gone, or a kind
     * there is none of, narrows nothing: an old link still opens.
     */
    public static function fromRequest(Request $request): self
    {
        $kind = Filters::text($request, 'kind');
        $platform = Filters::text($request, 'platform') ?: null;
        $use = Filters::text($request, 'use');

        return new self(
            DateRange::fromRequest($request),
            Artist::query()->find($request->integer('artist')),
            Release::query()->find($request->integer('release')),
            Track::query()->find($request->integer('track')),
            $platform,
            isset(Platforms::KINDS[$kind]) ? $kind : null,
            Filters::text($request, 'region') ?: null,
            DataImport::query()->find($request->integer('import')),
            // Each platform has words of its own: one chosen after another drops the use of the first.
            $platform !== null && $use !== '' && Transaction::query()->where('usage_type', $use)->distinct()->pluck('retailer')
                ->contains(fn (?string $retailer): bool => Platforms::of($retailer)['key'] === $platform) ? $use : null,
        );
    }

    /**
     * The same selection with other dates.
     */
    public function during(DateRange $range): self
    {
        return new self($range, $this->artist, $this->release, $this->track, $this->platform, $this->kind, $this->region, $this->import, $this->use);
    }

    /**
     * Every transaction of the selection, of any type.
     *
     * @return Builder<Transaction>
     */
    public function transactions(): Builder
    {
        $query = $this->range->apply(Transaction::query());

        if ($this->artist !== null) {
            // As on the artist's page: everything booked on their releases, and what their tracks earned on releases of others.
            $own = Release::query()->where(fn ($releases) => $releases->where('releases.artist_id', $this->artist->id)
                ->orWhereHas('artists', fn ($artists) => $artists->whereKey($this->artist->id)))->select('releases.id');
            $query->where(fn ($booked) => $booked->whereIn('release_id', $own)->orWhereIn('track_id', $this->artist->tracksInAnyRole()->select('tracks.id')));
        }

        if ($this->release !== null) {
            $query->where('release_id', $this->release->id);
        }

        if ($this->track !== null) {
            $query->whereIn('track_id', $this->track->recordingIds());
        }

        if ($this->platform !== null) {
            self::among($query, 'retailer', fn (?string $retailer): bool => Platforms::of($retailer)['key'] === $this->platform);
        }

        if ($this->kind !== null) {
            self::among($query, 'format', fn (?string $format): bool => Platforms::kind($format) === $this->kind);
        }

        if ($this->region !== null) {
            $query->where('region', $this->region);
        }

        if ($this->import !== null) {
            $query->where('data_import_id', $this->import->id);
        }

        if ($this->use !== null) {
            $query->where('usage_type', $this->use);
        }

        return $query;
    }

    /**
     * What the platforms counted for the selection. Null where a count
     * says nothing: counts are plays of a track on a platform on a day,
     * never by country, never anything but streams and never of a statement
     * or of a use it names.
     *
     * @return Builder<PlayCount>|null
     */
    public function plays(): ?Builder
    {
        if ($this->region !== null || $this->import !== null || $this->use !== null || ($this->kind !== null && $this->kind !== Platforms::STREAMS)) {
            return null;
        }

        return PlayCount::query()
            ->when($this->range->from, fn ($query, string $from) => $query->where('play_counts.period_end', '>=', $from))
            ->when($this->range->to, fn ($query, string $to) => $query->where('play_counts.period_start', '<=', $to))
            ->when($this->artist, fn ($query, Artist $artist) => $query->whereIn('play_counts.track_id', $artist->tracksInAnyRole()->select('tracks.id')))
            ->when($this->release, fn ($query, Release $release) => $query->whereIn('play_counts.track_id', DB::table('release_track')->where('release_id', $release->id)->select('track_id')))
            ->when($this->track, fn ($query, Track $track) => $query->whereIn('play_counts.track_id', $track->recordingIds()))
            ->when($this->platform, fn ($query, string $platform) => $query->where('play_counts.platform', $platform));
    }

    /**
     * The selection as the query of an address, and the page's `filters`.
     *
     * @return array{from: string|null, to: string|null, date: 'paid'|null, artist: int|null, release: int|null, track: int|null, platform: string|null, kind: string|null, region: string|null, import: int|null, use: string|null}
     */
    public function toArray(): array
    {
        return [
            ...$this->range->toArray(),
            'artist' => $this->artist?->id,
            'release' => $this->release?->id,
            'track' => $this->track?->id,
            'platform' => $this->platform,
            'kind' => $this->kind,
            'region' => $this->region,
            'import' => $this->import?->id,
            'use' => $this->use,
        ];
    }

    /**
     * What the selection is narrowed to, by name, for the page to say.
     *
     * @return array{artist: array{id: int, name: string}|null, release: array{id: int, name: string}|null, track: array{id: int, name: string}|null, platform: array{key: string, name: string}|null, kind: array{key: string, label: string}|null, region: string|null, import: array{id: int, name: string}|null, use: string|null}
     */
    public function chosen(): array
    {
        return [
            'artist' => $this->artist === null ? null : ['id' => $this->artist->id, 'name' => $this->artist->name],
            'release' => $this->release === null ? null : ['id' => $this->release->id, 'name' => $this->release->name],
            'track' => $this->track === null ? null : ['id' => $this->track->id, 'name' => $this->track->name],
            'platform' => $this->platform === null ? null : ['key' => $this->platform, 'name' => self::platformName($this->platform)],
            'kind' => $this->kind === null ? null : ['key' => $this->kind, 'label' => Platforms::KINDS[$this->kind]],
            'region' => $this->region,
            'import' => $this->import === null ? null : ['id' => $this->import->id, 'name' => $this->import->name],
            'use' => $this->use,
        ];
    }

    /**
     * What the report is of, most specific first, and its name: a track,
     * a release, an artist, or the whole label when it is none of them.
     *
     * @return array{0: 'track'|'release'|'artist'|'label', 1: string|null}
     */
    public function subject(): array
    {
        return match (true) {
            $this->track !== null => ['track', $this->track->name],
            $this->release !== null => ['release', $this->release->name],
            $this->artist !== null => ['artist', $this->artist->name],
            default => ['label', null],
        };
    }

    /**
     * Every platform there is income or a count of, by name, for the page to offer.
     *
     * @return list<array{id: string, name: string}>
     */
    public static function platforms(): array
    {
        return array_values(Transaction::query()->where('type', 'income')->distinct()->pluck('retailer')
            ->map(fn (?string $retailer): array => Platforms::of($retailer))
            ->concat(PlayCount::query()->distinct()->pluck('platform')->map(fn (string $key): array => ['key' => $key, 'name' => Platforms::names()[$key] ?? Platforms::of(null)['name']]))
            ->unique('key')->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)
            ->map(fn (array $platform): array => ['id' => $platform['key'], 'name' => $platform['name']])->all());
    }

    private static function platformName(string $key): string
    {
        return collect(self::platforms())->firstWhere('id', $key)['name'] ?? $key;
    }

    /**
     * Keep the lines whose value of a column the test accepts, whichever
     * way the statements spell it: "Apple" and "Apple/iTunes" are one platform.
     *
     * @param  Builder<Transaction>  $query
     * @param  callable(string|null): bool  $accepts
     */
    private static function among(Builder $query, string $column, callable $accepts): void
    {
        $spellings = Transaction::query()->whereNotNull($column)->distinct()->pluck($column)->filter($accepts)->values()->all();

        $query->where(fn ($lines) => $lines->whereIn($column, $spellings)->when($accepts(null), fn ($lines) => $lines->orWhereNull($column)));
    }
}
