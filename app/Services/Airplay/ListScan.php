<?php

namespace App\Services\Airplay;

use App\Models\AirplayFinding;
use App\Models\AirplayList;
use App\Models\Label;
use App\Models\Track;
use App\Services\Airplay\Stations\StationDriver;
use App\Services\Airplay\Stations\StationRegistry;
use App\Services\Imports\Readers\XlsxReader;
use App\Services\Releases\ArtistCredits;
use App\Support\PublicAddress;
use Generator;
use GuzzleHttp\Psr7\Uri;
use GuzzleHttp\Psr7\UriResolver;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;
use Psr\Http\Message\UriInterface;
use RuntimeException;
use SplFileObject;
use Throwable;

/**
 * Reads the lists collecting societies publish of the plays and works
 * they could not pay out, in full and for every track of every label: a
 * row that names a track becomes a finding of that track's label. Nobody
 * has to come across such a list; the societies' pages link them, and
 * StationDriver::listPage() says where.
 */
class ListScan
{
    /** A finding quotes the rows of its track; of more than these the first are shown. */
    private const int MAX_ROWS = 20;

    /** Rows collected per track before the known ones are taken out. */
    private const int MAX_ROWS_READ = 200;

    public function __construct(private readonly StationRegistry $drivers, private readonly SiteRegister $sites) {}

    /**
     * Look at the page of each society and note which lists it links
     * now: a new file is added, one that is no longer linked is forgotten.
     *
     * @return list<string> The societies whose page showed no list, because it could not be read or was rebuilt. Their lists stay as they were.
     */
    public function discover(): array
    {
        $failed = [];

        foreach ($this->drivers->all() as $driver) {
            $page = $driver->listPage();

            if ($page === null) {
                continue;
            }

            try {
                $lists = $this->linkedLists($driver, $this->http()->timeout(20)->get($page)->throw()->body(), $page);
            } catch (Throwable) {
                $lists = [];
            }

            if ($lists === []) {
                $failed[] = $driver->name();

                continue;
            }

            foreach ($lists as $url => $title) {
                AirplayList::query()->firstOrCreate(['url_hash' => sha1($url)], ['society' => $driver->name(), 'title' => $title, 'url' => $url]);
            }

            AirplayList::query()->where('society', $driver->name())->whereNotIn('url_hash', array_map(sha1(...), array_keys($lists)))->delete();
        }

        return $failed;
    }

    /**
     * Read one list and keep what it says about any track. A file that
     * has not changed since it was read is not fetched again, unless the
     * catalog changed since or $force says so.
     *
     * @return int The number of new findings.
     *
     * @throws Throwable when the list cannot be fetched or read
     */
    public function read(AirplayList $list, bool $force = false): int
    {
        $driver = $this->drivers->forDomain((string) parse_url($list->url, PHP_URL_HOST));

        // The address was read from a page: it must not lead into this server or its network.
        if ($driver === null || ! PublicAddress::is($list->url)) {
            throw new RuntimeException('The list is not at a public address of a society the research knows.');
        }

        $catalog = $this->catalog();
        $unchanged = ! $force && $list->read_at !== null && $list->error === null && $list->catalog_hash === $catalog['hash'];
        $file = (string) tempnam(sys_get_temp_dir(), 'airplay-list');
        $found = [];
        $count = 0;

        try {
            $response = $this->http()->timeout(420)->sink($file)
                ->withHeaders($unchanged ? ['If-Modified-Since' => $list->read_at->toRfc7231String()] : [])
                ->get($list->url);

            if ($response->status() === 304) {
                $list->update(['read_at' => now()]);

                return 0;
            }

            $response->throw();

            foreach ($this->rows($file) as $shown => $row) {
                $count++;

                foreach ($this->tracksIn($row, $catalog, $driver->listsWriters()) as $trackId) {
                    if (count($found[$trackId] ?? []) < self::MAX_ROWS_READ) {
                        $found[$trackId][] = $shown;
                    }
                }
            }
        } finally {
            @unlink($file);
        }

        $new = $this->store($list, $driver, $catalog['tracks'], $found);
        $list->update(['rows_count' => $count, 'read_at' => now(), 'catalog_hash' => $catalog['hash'], 'error' => null]);

        return $new;
    }

    /**
     * The lists a society's page links, address => text of the link.
     * Only a document on the society's own site is taken: the page is not ours.
     *
     * @return array<string, string>
     */
    private function linkedLists(StationDriver $driver, string $html, string $page): array
    {
        preg_match_all('/<a\b[^>]*\bhref\s*=\s*(["\'])(.*?)\1[^>]*>(.*?)<\/a>/isu', mb_scrub($html), $links, PREG_SET_ORDER);
        $lists = [];

        foreach ($links as [, , $href, $text]) {
            try {
                $url = (string) UriResolver::resolve(new Uri($page), new Uri(html_entity_decode(trim($href), ENT_QUOTES | ENT_HTML5)));
            } catch (Throwable) {
                continue;
            }

            if (isset($lists[$url]) || ! $driver->owns((string) parse_url($url, PHP_URL_HOST)) || ! $driver->isList($url)) {
                continue;
            }

            $text = trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5)));
            $lists[$url] = mb_substr($text !== '' ? $text : rawurldecode(basename((string) parse_url($url, PHP_URL_PATH))), 0, 500);
        }

        return $lists;
    }

    private function http(): PendingRequest
    {
        return Http::withUserAgent('Mozilla/5.0 (compatible; airplay-research)')->connectTimeout(10)->withOptions([
            'allow_redirects' => ['max' => 3, 'on_redirect' => function ($request, $response, UriInterface $target): void {
                if (! PublicAddress::is((string) $target)) {
                    throw new RuntimeException('The address redirects to one that is not public.');
                }
            }],
        ]);
    }

    /**
     * What is looked for: every recording of every label with its ISRC,
     * its title in every spelling, its performers and its composers, as
     * plain words. The hash changes when any of it does.
     *
     * ponytail: the longer titles compare every title of a label with every other; index them by word when a label has tens of thousands of tracks.
     *
     * @return array{
     *     hash: string,
     *     tracks: array<int, array{label_id: int, artist: string|null, titles: list<string>, longer: list<string>, performers: list<string>, writers: list<string>}>,
     *     isrcs: array<string, array<int, int>>,
     *     words: array<string, list<int>>,
     * } isrcs: ISRC => label => track; words: first word of a title => tracks.
     */
    private function catalog(): array
    {
        $tracks = [];
        $isrcs = [];
        $words = [];

        // Every label's, also when a person of one label started the reading.
        $ofAnyLabel = fn (Builder|Relation $query) => $query->withoutGlobalScope('label');

        /** @var Collection<int, Track> $all */
        $all = Track::query()->withoutGlobalScope('label')->orderBy('id')
            ->with(['artist' => $ofAnyLabel, 'artists' => $ofAnyLabel, 'release' => $ofAnyLabel, 'release.artist' => $ofAnyLabel, 'release.artists' => $ofAnyLabel])->get();
        $titlesOfLabel = [];

        foreach ($all as $track) {
            $titlesOfLabel[$track->label_id] = [...($titlesOfLabel[$track->label_id] ?? []), $track->name, ...($track->aliases ?? [])];
        }

        foreach ($all as $track) {
            $isrc = Str::upper((string) preg_replace('/[^A-Za-z0-9]/', '', (string) $track->isrc));

            // Tracks that share an ISRC are one recording: its first track stands for it.
            if ($isrc !== '' && isset($isrcs[$isrc][$track->label_id])) {
                continue;
            }

            $artist = ArtistCredits::display($track) ?? ($track->release ? ArtistCredits::display($track->release) : null);
            $spellings = PageCheck::spellings([$track->name, ...($track->aliases ?? [])]);
            $titles = array_values(array_filter(self::bothWays($spellings), fn (string $title): bool => trim($title) !== ''));

            $tracks[$track->id] = [
                'label_id' => $track->label_id,
                'artist' => $artist,
                'titles' => $titles,
                'longer' => self::bothWays(PageCheck::longer($spellings, $titlesOfLabel[$track->label_id])),
                'performers' => $this->people(PageCheck::artists($artist)),
                'writers' => $this->people($track->credits['composers'] ?? []),
            ];

            if ($isrc !== '') {
                $isrcs[$isrc][$track->label_id] = $track->id;
            }

            foreach ($titles as $title) {
                $words[explode(' ', trim($title))[0]][] = $track->id;
            }
        }

        return ['hash' => sha1(serialize([$tracks, $isrcs])), 'tracks' => $tracks, 'isrcs' => $isrcs, 'words' => $words];
    }

    /**
     * Names as plain words in both ways a list writes one that has a
     * capital inside a word: "McExample" is "mc example" where the list
     * keeps its capitals and small letters, and "mcexample" where it is
     * written in capitals throughout, as most lists of societies are.
     *
     * @param  list<string>  $names
     * @return list<string>
     */
    private static function bothWays(array $names): array
    {
        return array_values(array_unique([
            ...array_map(fn (string $name): string => PageCheck::plain($name), $names),
            ...array_map(fn (string $name): string => PageCheck::plain($name, capitalStartsWord: false), $names),
        ]));
    }

    /**
     * Names as plain words, each also with the family name first: a
     * society writes a person "Family, Given" or in two columns.
     *
     * ponytail: the last word is taken for the family name; "van der Berg" is found only as it is written.
     *
     * @param  list<string>  $names
     * @return list<string>
     */
    private function people(array $names): array
    {
        $plain = [];

        foreach (self::bothWays($names) as $name) {
            $given = array_values(array_filter(explode(' ', $name), fn (string $word): bool => $word !== ''));
            $family = array_pop($given);

            if ($family === null) {
                continue;
            }

            $plain[] = ' '.implode(' ', [...$given, $family]).' ';

            if ($given !== [] && mb_strlen($family) > 1) {
                $plain[] = ' '.implode(' ', [$family, ...$given]).' ';
            }
        }

        return array_values(array_unique($plain));
    }

    /**
     * The rows of a list file, each as it is shown => as it is searched.
     * A PDF gives its lines of text, an Excel workbook its rows: shown
     * with the column headings, searched without them. Where the PDF
     * sets columns apart, the searched row has a tab: a name is not
     * found across two columns, as "Artist, Example" would be in the
     * row of "Other Artist" with the title "Example Track".
     *
     * @return Generator<string, string>
     */
    private function rows(string $file): Generator
    {
        $start = (string) file_get_contents($file, length: 4);

        if (str_starts_with($start, 'PK')) {
            foreach ((new XlsxReader($file))->rows() as $cells) {
                $cells = array_filter($cells, fn (string $cell): bool => $cell !== '');

                yield mb_substr(implode(' | ', array_map(fn (int|string $heading, string $cell): string => "{$heading}: {$cell}", array_keys($cells), $cells)), 0, 400) => implode(' | ', $cells);
            }

            return;
        }

        if (! str_starts_with($start, '%PDF')) {
            throw new RuntimeException('The list is neither a PDF nor an Excel workbook.');
        }

        $text = "{$file}.txt";

        try {
            // Into a file and from there line by line: the text of a list is tens of megabytes.
            if (! Process::timeout(180)->run(['pdftotext', '-layout', $file, $text])->successful() || ! is_file($text)) {
                throw new RuntimeException('The PDF could not be turned into text. That needs the program pdftotext (package poppler-utils) on the server.');
            }

            $lines = new SplFileObject($text);

            while (! $lines->eof()) {
                $cells = preg_split('/\s{2,}/u', trim(mb_scrub($lines->fgets())), flags: PREG_SPLIT_NO_EMPTY) ?: [];

                if ($cells !== []) {
                    yield mb_substr((string) preg_replace('/\s+/u', ' ', implode(' ', $cells)), 0, 400) => implode("\t", $cells);
                }
            }
        } finally {
            @unlink($text);
        }
    }

    /**
     * The tracks a row names: by its ISRC, or by its title together with
     * a performer, on a list of works with a composer. A row belongs to
     * the longest of a label's titles it names, and a row with the ISRC
     * of one recording of a label is not another one's.
     *
     * ponytail: a row is one line. A title or a name that the PDF breaks over two lines of its cell is found only by the ISRC; join the lines of a cell by their column when a list with such rows matters.
     *
     * @param  array{tracks: array<int, array{label_id: int, titles: list<string>, longer: list<string>, performers: list<string>, writers: list<string>}>, isrcs: array<string, array<int, int>>, words: array<string, list<int>>}  $catalog
     * @return list<int>
     */
    private function tracksIn(string $row, array $catalog, bool $writers): array
    {
        $byIsrc = [];

        if (preg_match_all('/\b[A-Za-z]{2}-?[A-Za-z0-9]{3}-?\d{2}-?\d{5}\b/', $row, $isrcs) > 0) {
            foreach ($isrcs[0] as $isrc) {
                $byIsrc += $catalog['isrcs'][Str::upper(str_replace('-', '', $isrc))] ?? [];
            }
        }

        $found = array_fill_keys($byIsrc, true);
        $plain = implode("\t", array_map(PageCheck::plain(...), explode("\t", $row)));
        $has = fn (array $needles): bool => array_any($needles, fn (string $needle): bool => str_contains($plain, $needle));

        // Only tracks whose title starts with a word of the row are looked at: a list has hundreds of thousands of rows.
        foreach (array_unique(explode(' ', trim($plain))) as $word) {
            foreach ($catalog['words'][$word] ?? [] as $trackId) {
                $track = $catalog['tracks'][$trackId];

                if (! isset($byIsrc[$track['label_id']]) && $has($track['titles']) && ! $has($track['longer']) && $has($writers ? $track['writers'] : $track['performers'])) {
                    $found[$trackId] = true;
                }
            }
        }

        return array_keys($found);
    }

    /**
     * Keep the rows of each track as a finding of its label, unless the
     * label ignores the society's site or knows the rows already: a
     * society publishes its list anew with every distribution, at a new
     * address and with most of the old rows.
     *
     * @param  array<int, array{label_id: int, artist: string|null}>  $tracks
     * @param  array<int, list<string>>  $found  Track => its rows.
     */
    private function store(AirplayList $list, StationDriver $driver, array $tracks, array $found): int
    {
        $domain = Str::lower((string) parse_url($list->url, PHP_URL_HOST));
        $page = ['title' => "{$list->society}: {$list->title}", 'url' => $list->url, 'description' => null];
        $labels = Label::query()->findMany(array_map(fn (int $trackId): int => $tracks[$trackId]['label_id'], array_keys($found)))->keyBy('id');
        $new = 0;

        foreach ($found as $trackId => $rows) {
            $key = ['label_id' => $tracks[$trackId]['label_id'], 'track_id' => $trackId];
            $known = AirplayFinding::query()->withoutGlobalScope('label')->where($key)
                ->where(fn (Builder $query) => array_map(fn (string $own) => $query->orWhere('domain', $own)->orWhere('domain', 'like', "%.{$own}"), $driver->domains()))
                ->get(['id', 'url_hash', 'excerpt']);
            $rows = array_filter($rows, fn (string $row): bool => ! $known->contains(fn (AirplayFinding $finding): bool => str_contains((string) $finding->excerpt, $row)));
            $ofThisList = $known->firstWhere('url_hash', $list->url_hash);

            if ($rows === [] || ($ofThisList === null
                && $this->sites->category($labels[$key['label_id']], $domain, $page, $tracks[$trackId]['artist'], ask: false)?->isListed() === false)) {
                continue;
            }

            $excerpt = implode("\n", array_slice($rows, 0, self::MAX_ROWS));

            // A search can turn the list up before it is read here, and keeps a finding of it without having read it:
            // that finding gets its rows. One that has rows keeps them, whatever the label has made of it since.
            if ($ofThisList !== null) {
                if (blank($ofThisList->excerpt)) {
                    $ofThisList->update(['verification' => PageCheck::CONFIRMED, 'page_title' => $list->title, 'excerpt' => $excerpt]);
                }

                continue;
            }

            AirplayFinding::query()->withoutGlobalScope('label')->create([
                ...$key,
                'url_hash' => $list->url_hash,
                'is_radio' => true,
                'station' => mb_substr($driver->describe('', '', $excerpt)['station'] ?? $driver->name(), 0, 255),
                'url' => $list->url,
                'title' => mb_substr($page['title'], 0, 500),
                'domain' => $domain,
                'query' => __('The list of the society, read in full'),
                'verification' => PageCheck::CONFIRMED,
                'page_title' => $list->title,
                'excerpt' => $excerpt,
            ]);
            $new++;
        }

        return $new;
    }
}
