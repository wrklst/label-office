<?php

namespace App\Services\Airplay;

use App\Enums\AirplaySiteCategory;
use App\Models\Airplay;
use App\Models\AirplayFinding;
use App\Models\AirplaySearch;
use App\Models\Label;
use App\Models\Track;
use App\Services\Airplay\Stations\StationDriver;
use App\Services\Airplay\Stations\StationRegistry;
use App\Services\Releases\ArtistCredits;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Looks a track up on the web and keeps the pages that show where it
 * was played: on radio and mix sites, as the label's site register says.
 * Nothing becomes an airplay by itself: findings wait for someone to
 * keep or dismiss them.
 */
class AirplayResearch
{
    /** A track is due again when its last research is older than this. */
    public const int STALE_DAYS = 31;

    /** Every search is billed and takes about half a minute, so known plays get few of their own. */
    private const int MAX_AIRPLAY_SEARCHES = 2;

    /** Seconds after which no further search is started, to stay inside the queue job's time limit. */
    private const int TIME_BUDGET = 420;

    /** The first results are streaming services; plays and mentions come after them. Every ten results are billed. */
    private const int GENERAL_DEPTH = 30;

    /**
     * A site's front page, a search, and the page of an artist, a label,
     * a DJ, a genre, a tag or a category list many tracks and no broadcast.
     * ponytail: read from the address, not from the page; a site that files its playlists under /artist/ loses them.
     */
    private const string OVERVIEW_PATH = '#^/?$|/(?:artists?|labels?|djs?|genres?|tags?|categor(?:y|ies)|search)(?:/[^/]+)?/?$|/Category:[^/]*$#i';

    /** A list of plays is read for every track; the newest of them are. */
    private const int MAX_KNOWN_LISTS = 3;

    /** Opening a page takes seconds; the first findings of a run are checked, the rest are left unchecked. */
    private const int MAX_PAGE_CHECKS = 15;

    /** Pages opened so far in this run. */
    private int $pagesChecked = 0;

    /** The label this run works for. */
    private Label $label;

    public function __construct(
        private readonly WebSearch $search,
        private readonly StationRegistry $drivers,
        private readonly PageCheck $pages,
        private readonly SiteRegister $sites,
    ) {}

    /**
     * The tracks of the current label a research may be started for.
     *
     * @param  array{scope: string, release_id?: int|null, track_ids?: list<int>|null}  $selection
     * @return Builder<Track>
     */
    public function tracks(array $selection): Builder
    {
        return Track::query()->when(true, fn (Builder $query) => match ($selection['scope']) {
            'release' => $query->where('release_id', $selection['release_id'] ?? 0),
            'tracks' => $query->whereIn('id', $selection['track_ids'] ?? []),
            'stale' => $this->stale($query),
            default => $query,
        });
    }

    /**
     * @param  Builder<Track>  $query
     * @return Builder<Track>
     */
    public function stale(Builder $query, int $days = self::STALE_DAYS): Builder
    {
        return $query->where(fn (Builder $query) => $query->whereNull('researched_at')->orWhere('researched_at', '<', now()->subDays($days)));
    }

    /**
     * Search for the track and store what is new: in every configured
     * country, at the stations whose driver asks for it, for each
     * station a statement named, and in the country of each play whose
     * station is unknown. The same words in the same country are asked once.
     *
     * @param  (Closure(int, int, string, string): void)|null  $progress
     * @return int The number of new findings.
     *
     * @throws RuntimeException when no search could be run; the track then stays due
     */
    public function research(Track $track, ?Closure $progress = null): int
    {
        $track->loadMissing(['artist:id,name', 'artists:id,name', 'release.artist:id,name', 'release.artists:id,name']);

        $artist = $this->artistOf($track);
        $titles = $this->titlesOf($track);
        $longer = $this->longerTitles($track->label_id, $titles);
        $subject = collect([$artist, $track->name])->filter()->map(fn (string $part): string => "\"{$part}\"")->implode(' ');
        $label = $this->label = Label::query()->findOrFail($track->label_id);
        $this->search->for($label);
        $markets = $label->airplayMarkets();

        $airplays = Airplay::query()->withoutGlobalScope('label')->where('label_id', $track->label_id)->get(['id', 'track_id', 'station', 'region']);
        $stations = $airplays->pluck('station')->filter()->unique(fn (string $station): string => Str::lower($station))->values();
        $own = $airplays->where('track_id', $track->id);

        $searches = collect($markets)
            ->map(fn (string $region): array => ['query' => "{$subject} radio playlist", 'region' => $region, 'depth' => self::GENERAL_DEPTH, 'airplay' => null])
            ->concat(collect($this->drivers->all())
                ->filter(fn (StationDriver $driver): bool => $driver->searchesEveryTrack() && in_array($driver->region() ?? $markets[0], $markets, true))
                ->map(fn (StationDriver $driver): array => ['query' => $driver->queries($artist, $track->name)[0], 'region' => $driver->region() ?? $markets[0], 'depth' => 10, 'airplay' => null])->values())
            ->concat($own->whereNotNull('station')->unique(fn (Airplay $airplay): string => Str::lower($airplay->station))->take(self::MAX_AIRPLAY_SEARCHES)
                ->map(fn (Airplay $airplay): array => [
                    'query' => $this->drivers->forName($airplay->station)?->queries($artist, $track->name)[0] ?? "{$subject} {$airplay->station}",
                    'region' => $airplay->region ?? $this->drivers->forName($airplay->station)?->region() ?? $markets[0],
                    'depth' => 10,
                    'airplay' => $airplay,
                ]))
            ->concat($own->whereNull('station')->whereNotNull('region')->whereNotIn('region', $markets)->unique('region')->take(self::MAX_AIRPLAY_SEARCHES)
                ->map(fn (Airplay $airplay): array => ['query' => "{$subject} radio playlist", 'region' => $airplay->region ?? $markets[0], 'depth' => self::GENERAL_DEPTH, 'airplay' => $airplay]))
            // A play at a station that is searched for every track asks the same again; the search tied to the play is the one run.
            ->reverse()->unique(fn (array $search): string => "{$search['query']}|{$search['region']}")->reverse()->values();

        // A list of plays names many tracks: one that was found for any track of the label is read for this one too.
        $found = $this->knownLists($track->label_id)->sum(fn (AirplayFinding $list): int => (int) $this->store(
            $track->label_id, $track->id, ['title' => $list->title, 'url' => $list->url, 'description' => null, 'domain' => $list->domain],
            __('The list itself, found for another track'), null, $stations, [$artist, $titles, $longer], isList: true,
        ));

        $found += $this->run($searches, $track->label_id, $track->id, $stations, [$artist, $titles, $longer], $progress);

        // ponytail: researched once any search worked; a country that failed is tried again with the next research.
        $track->forceFill(['researched_at' => now()])->save();

        return $found;
    }

    /**
     * Look closer at one play: which show it was in, and whether the
     * station or anyone else wrote about it. Findings are tied to the play.
     *
     * @param  (Closure(int, int, string, string): void)|null  $progress
     * @return int The number of new findings.
     *
     * @throws RuntimeException when no search could be run
     */
    public function researchAirplay(Airplay $airplay, ?Closure $progress = null): int
    {
        $station = $airplay->station;
        $driver = $this->drivers->forName($station);
        $label = $this->label = Label::query()->findOrFail($airplay->label_id);
        $this->search->for($label);
        $region = $airplay->region ?? $driver?->region() ?? $label->airplayMarkets()[0];
        $artist = $airplay->artist_name === null ? null : "\"{$airplay->artist_name}\"";
        $title = "\"{$airplay->track_name}\"";
        $titles = $this->titlesOf($airplay->track, $airplay->track_name);

        $queries = match (true) {
            $station === null => [trim("{$artist} {$title} radio playlist"), trim("{$artist} {$title} radio show tracklist")],
            $driver !== null => [...$driver->queries($airplay->artist_name, $airplay->track_name), "{$title} {$driver->name()} playlist"],
            default => [trim("{$artist} {$title} {$station}"), trim("{$artist} {$station} playlist"), "{$title} {$station} playlist"],
        };

        $searches = collect($queries)->unique()->values()
            ->map(fn (string $query, int $index): array => ['query' => $query, 'region' => $region, 'depth' => $index === 0 ? self::GENERAL_DEPTH : 10, 'airplay' => $airplay]);

        return $this->run($searches, $airplay->label_id, $airplay->track_id, collect($station === null ? [] : [$station]), [$airplay->artist_name, $titles, $this->longerTitles($airplay->label_id, $titles)], $progress);
    }

    /**
     * Run the searches and store what is new.
     *
     * @param  iterable<int, array{query: string, region: string, depth: int, airplay: Airplay|null}>  $searches
     * @param  Collection<int, string>  $stations  Stations the label already knows.
     * @param  array{string|null, list<string>, list<string>}  $names  Artist and title, the title in every spelling; a page has to mention one of them. Then the longer titles of other tracks, see longerTitles().
     * @param  (Closure(int, int, string, string): void)|null  $progress  Told before each search: its number, how many there are, the words and the country.
     *
     * @throws RuntimeException when no search could be run
     */
    private function run(iterable $searches, int $labelId, ?int $trackId, Collection $stations, array $names, ?Closure $progress = null): int
    {
        $searches = [...$searches];
        $found = 0;
        $succeeded = 0;
        $failure = null;
        $deadline = microtime(true) + self::TIME_BUDGET;

        foreach ($searches as $index => $search) {
            if (microtime(true) > $deadline) {
                break;
            }

            if ($progress !== null) {
                $progress($index + 1, count($searches), $search['query'], $search['region']);
            }

            $log = ['label_id' => $labelId, 'track_id' => $trackId, 'airplay_id' => $search['airplay']?->id, 'query' => $search['query'], 'region' => $search['region']];

            try {
                $results = $this->search->search($search['query'], $search['region'], $search['depth']);
            } catch (RuntimeException $exception) {
                // The search service fails often; one failed search should not lose the others.
                $failure = $exception;
                AirplaySearch::query()->withoutGlobalScope('label')->create([...$log, 'succeeded' => false, 'error' => mb_substr($exception->getMessage(), 0, 500)]);

                continue;
            }

            $succeeded++;
            $new = 0;

            foreach ($results as $result) {
                $new += $this->store($labelId, $trackId, $result, $search['query'], $search['airplay'], $stations, $names) ? 1 : 0;
            }

            $found += $new;
            AirplaySearch::query()->withoutGlobalScope('label')->create([...$log, 'succeeded' => true, 'new_findings' => $new, 'results' => $results]);
        }

        if ($succeeded === 0) {
            throw $failure ?? new RuntimeException('No search could be run.');
        }

        return $found;
    }

    /**
     * Look at the findings that still wait for review with today's rules
     * and today's site register, and remove those that would no longer
     * be listed: the register learns, and the rules get stricter.
     *
     * @return int How many were removed.
     */
    public function prune(Label $label): int
    {
        $this->label = $label;
        $removed = 0;

        $waiting = AirplayFinding::query()->withoutGlobalScope('label')->where(['label_id' => $label->id, 'status' => AirplayFinding::NEW])
            ->with(['track.artist:id,name', 'track.artists:id,name', 'track.release.artist:id,name', 'track.release.artists:id,name', 'airplay:id,artist_name,track_name'])
            ->get();

        foreach ($waiting as $finding) {
            [$artist, $title] = match (true) {
                $finding->track !== null => [$this->artistOf($finding->track), $this->titlesOf($finding->track)],
                $finding->airplay !== null => [$finding->airplay->artist_name, $finding->airplay->track_name],
                default => [null, null],
            };

            if ($title === null) {
                continue;
            }

            $result = ['title' => $finding->title, 'url' => $finding->url, 'description' => $finding->description, 'domain' => $finding->domain];
            $confirmed = $finding->verification === PageCheck::CONFIRMED;
            $named = $this->namesTrack($result, Str::lower((string) $finding->domain), $artist, $title, $confirmed);
            $category = $named === null || (! $named && ! $confirmed) ? AirplaySiteCategory::Other : $this->sites->category($label, $finding->domain, $result, $artist);

            if ($category?->isListed() === false) {
                $finding->delete();
                $removed++;
            } elseif ($finding->is_radio !== ($category !== null)) {
                $finding->update(['is_radio' => $category !== null]);
            }
        }

        return $removed;
    }

    /**
     * The newest lists of plays found for any track of the label, on
     * the sites whose driver says they list many tracks.
     *
     * @return Collection<int, AirplayFinding>
     */
    private function knownLists(int $labelId): Collection
    {
        $domains = collect($this->drivers->all())->filter(fn (StationDriver $driver): bool => $driver->listsManyTracks())->flatMap(fn (StationDriver $driver): array => $driver->domains());

        if ($domains->isEmpty()) {
            return new Collection;
        }

        return AirplayFinding::query()->withoutGlobalScope('label')->where('label_id', $labelId)
            ->where(fn (Builder $query) => $domains->each(fn (string $domain) => $query->orWhere('domain', $domain)->orWhere('domain', 'like', "%.{$domain}")))
            ->latest('id')->get(['id', 'url', 'title', 'domain'])->unique('url')->take(self::MAX_KNOWN_LISTS)->values()->toBase();
    }

    private function artistOf(Track $track): ?string
    {
        return ArtistCredits::display($track) ?? ($track->release ? ArtistCredits::display($track->release) : null);
    }

    /**
     * The title of a track in every spelling: its name and what is
     * entered as its other spellings, such as a typo a platform shows.
     * Results are recognised by all of them.
     *
     * ponytail: only the name is searched for, Google answers a quoted title nobody wrote with near spellings; search each spelling when a play turns up that only the other one finds.
     *
     * @param  string|null  $known  A spelling to put first, the one a play was entered with.
     * @return list<string>
     */
    private function titlesOf(?Track $track, ?string $known = null): array
    {
        return PageCheck::spellings(array_values(array_filter([$known, $track?->name, ...($track->aliases ?? [])], is_string(...))));
    }

    /**
     * The titles of the label's tracks that hold this title and more,
     * such as its remixes: a row or a line that names one of them is
     * about that track, though it names this one's title and artist too.
     *
     * @param  list<string>  $titles  The title in every spelling.
     * @return list<string>
     */
    private function longerTitles(int $labelId, array $titles): array
    {
        $others = Track::query()->withoutGlobalScope('label')->where('label_id', $labelId)->get(['name', 'aliases'])
            ->flatMap(fn (Track $track): array => [$track->name, ...($track->aliases ?? [])])->all();

        return PageCheck::longer($titles, array_values($others));
    }

    /**
     * Whether a search result can be a finding, as far as the result
     * itself tells: null when it cannot, otherwise whether it already
     * names artist and title together.
     *
     * @param  array{title: string, url: string, description: string|null, domain: string|null}  $result
     * @param  string|list<string>  $title  The title, or every spelling of it.
     * @param  bool  $isList  A list of plays is read whatever the result says.
     * @param  list<string>  $longer  Titles of other tracks that hold this one: where they stand, they are meant.
     */
    private function namesTrack(array $result, string $domain, ?string $artist, string|array $title, bool $isList = false, array $longer = []): ?bool
    {
        $path = (string) parse_url($result['url'], PHP_URL_PATH);
        $driver = $this->drivers->forDomain($domain);

        if (preg_match(self::OVERVIEW_PATH, $path) === 1 || ($driver !== null && ! array_any((array) $title, fn (string $spelling): bool => $driver->coversTrack($path, $spelling)))) {
            return null;
        }

        $named = PageCheck::names("{$result['title']} {$result['description']} {$domain}", $artist, $title, $longer);

        // Google also returns pages that only share a word with the title; they say nothing about this track.
        if (! $isList && ! $named['artist'] && ! $named['title']) {
            return null;
        }

        if ($artist === null) {
            return $named['title'];
        }

        // Together in the title or in one piece of the snippet: Google strings unrelated entries of a tracklist together with "…", and a short title is a word in any of them.
        return array_any(
            [$result['title'], ...(preg_split('/\.{3}|…/u', (string) $result['description']) ?: [])],
            fn (string $piece): bool => ! in_array(false, PageCheck::names($piece, $artist, $title, $longer), true),
        );
    }

    /**
     * Keep a result as a finding when it is a page about a broadcast on
     * a radio or mix site and names artist and title: in the search
     * result, or on the page when the result names only one of them.
     * What the page says about the play is read now and kept, because
     * the page may say something else tomorrow.
     *
     * @param  array{title: string, url: string, description: string|null, domain: string|null}  $result
     * @param  Collection<int, string>  $stations  Stations the label already knows.
     * @param  array{string|null, list<string>, list<string>}  $names  Artist and title, the title in every spelling, and the longer titles of other tracks.
     * @param  bool  $isList  A list of plays is read whatever the result says.
     */
    private function store(int $labelId, ?int $trackId, array $result, string $query, ?Airplay $airplay, Collection $stations, array $names, bool $isList = false): bool
    {
        $domain = Str::lower((string) ($result['domain'] ?? parse_url($result['url'], PHP_URL_HOST)));
        [$artist, $title, $longer] = $names;
        $namedInResult = $this->namesTrack($result, $domain, $artist, $title, $isList, $longer);
        $key = ['label_id' => $labelId, 'track_id' => $trackId, 'url_hash' => sha1($result['url'])];

        if ($namedInResult === null || AirplayFinding::query()->withoutGlobalScope('label')->where($key)->exists()) {
            return false;
        }

        $category = $this->sites->category($this->label, $domain, $result, $artist, ask: false);

        if ($category?->isListed() === false) {
            return false;
        }

        $driver = $this->drivers->forDomain($domain);
        $page = null;
        $described = [];

        if ($this->pagesChecked < self::MAX_PAGE_CHECKS) {
            $this->pagesChecked++;
            $page = $this->pages->check($result['url'], $artist, $title, $longer);
            // Only lines that name the track say where it was played.
            $described = $driver?->describe((string) $page['page_title'], $page['text'], $page['verification'] === PageCheck::CONFIRMED ? (string) $page['excerpt'] : '') ?? [];
        }

        // A result that names only the artist or only the title counts when its page names both.
        if (! $namedInResult && ($page['verification'] ?? null) !== PageCheck::CONFIRMED) {
            return false;
        }

        // Only a result that would be listed is worth asking the AI service about its site.
        $category ??= $this->sites->category($this->label, $domain, $result, $artist);

        if ($category?->isListed() === false) {
            return false;
        }

        $text = Str::lower("{$result['title']} {$result['description']} {$domain}");
        $station = $described['station'] ?? $airplay->station ?? $driver?->name()
            ?? $stations->first(fn (string $station): bool => str_contains($text, Str::lower($station)));

        AirplayFinding::query()->withoutGlobalScope('label')->create([
            ...$key,
            'airplay_id' => $airplay?->id,
            // False while nobody has said what kind of site this is.
            'is_radio' => $category !== null,
            'station' => $station === null ? null : mb_substr($station, 0, 255),
            'url' => mb_substr($result['url'], 0, 2000),
            'title' => mb_substr($result['title'], 0, 500),
            'description' => $result['description'],
            'domain' => $domain ?: null,
            'query' => $query,
            'verification' => $page['verification'] ?? null,
            'page_title' => $page['page_title'] ?? null,
            'show' => isset($described['show']) ? mb_substr($described['show'], 0, 500) : null,
            'excerpt' => $page['excerpt'] ?? null,
        ]);

        return true;
    }
}
