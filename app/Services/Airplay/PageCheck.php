<?php

namespace App\Services\Airplay;

use App\Support\PublicAddress;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;
use Psr\Http\Message\UriInterface;
use RuntimeException;
use Throwable;

/**
 * Opens a page the search found and looks whether it really names the
 * track: a search result only shows a snippet, and often a loose match.
 */
class PageCheck
{
    /** Artist and title are both on the page. */
    public const string CONFIRMED = 'confirmed';

    /** Only the artist or only the title is on the page. */
    public const string PARTIAL = 'partial';

    /** The page opened but names neither; it may fill in its content with JavaScript. */
    public const string ABSENT = 'absent';

    public const string UNREACHABLE = 'unreachable';

    private const int MAX_BYTES = 2_000_000;

    /** The lists of plays that societies publish are PDFs of thousands of pages. */
    private const int MAX_PDF_BYTES = 30_000_000;

    private const int MAX_EXCERPT_LINES = 6;

    /**
     * The document read last: a list that names many tracks is asked about one track after the other.
     *
     * @var array{url: string, page_title: string|null, lines: list<string>, rows: bool}|null
     */
    private ?array $document = null;

    /**
     * Open the page and look for the track. Artist and title have to
     * stand together: on one line of a list, or on neighbouring lines of
     * a web page. What is found there is kept as the excerpt, because
     * the page may say something else tomorrow.
     *
     * @param  string|list<string>  $title  The title, or every spelling of it.
     * @param  list<string>  $longer  Titles of other tracks that hold this one, see longer().
     * @return array{verification: string, page_title: string|null, text: string, excerpt: string|null}
     */
    public function check(string $url, ?string $artist, string|array $title, array $longer = []): array
    {
        $document = $this->read($url);

        if ($document === null) {
            return ['verification' => self::UNREACHABLE, 'page_title' => null, 'text' => '', 'excerpt' => null];
        }

        $lines = $document['lines'];
        $reach = $document['rows'] ? 0 : 1;
        $found = [];
        $titleAt = null;
        $artistAt = null;

        // Line by line, keeping nothing: a list of plays has tens of thousands of them.
        foreach ($lines as $index => $line) {
            $plain = self::plain($line);
            $artistAt ??= self::hasArtist($plain, $artist) ? $index : null;

            if (! self::hasTitle($plain, $title, $longer)) {
                continue;
            }

            $titleAt ??= $index;
            $near = array_filter(range($index - $reach, $index + $reach), fn (int $at): bool => $at === $index || (isset($lines[$at]) && self::hasArtist(self::plain($lines[$at]), $artist)));

            if ($artist === null || count($near) > 1 || self::hasArtist($plain, $artist)) {
                $found += array_fill_keys($near, true);
            }

            if (count($found) >= self::MAX_EXCERPT_LINES) {
                break;
            }
        }

        ksort($found);
        $shown = $found !== [] ? array_keys($found) : array_filter([$titleAt ?? $artistAt], is_int(...));

        return [
            'verification' => match (true) {
                $found !== [] => self::CONFIRMED,
                $titleAt !== null || $artistAt !== null => self::PARTIAL,
                default => self::ABSENT,
            },
            'page_title' => $document['page_title'],
            // A list of plays is its rows; what it says about the track is the excerpt.
            'text' => $document['rows'] ? '' : implode("\n", $lines),
            'excerpt' => $shown === [] ? null : mb_substr(implode("\n", array_map(fn (int $at): string => mb_substr($lines[$at], 0, 400), $shown)), 0, 2000),
        ];
    }

    /**
     * Which of artist and title a text names, whatever the case and the
     * punctuation: "Title (Remix)" is "Title - Remix" elsewhere. Of
     * several credited artists one is enough, pages rarely list them all.
     *
     * @param  string|list<string>  $title  The title, or every spelling of it.
     * @param  list<string>  $longer  Titles of other tracks that hold this one, see longer().
     * @return array{artist: bool, title: bool}
     */
    public static function names(string $text, ?string $artist, string|array $title, array $longer = []): array
    {
        $text = self::plain($text);

        return ['artist' => self::hasArtist($text, $artist), 'title' => self::hasTitle($text, $title, $longer)];
    }

    /**
     * Of the titles of other tracks, those that hold a spelling of this
     * title and more, "Title - Example Remix" for "Title". Where one of
     * them stands, the longer title is meant: a list row of the remix
     * names the original's title and artist too.
     *
     * @param  list<string>  $titles  The title in every spelling.
     * @param  list<string>  $others  The titles of the label's other tracks.
     * @return list<string>
     */
    public static function longer(array $titles, array $others): array
    {
        $own = array_map(self::plain(...), $titles);

        return array_values(array_filter($others, fn (string $other): bool => ! in_array(self::plain($other), $own, true) && self::hasTitle(self::plain($other), $titles)));
    }

    /**
     * Lower case, without punctuation and between spaces, so that a name
     * is found as whole words. Search results and lists run their entries
     * together ("Example ArtistNext Title"): a capital after a small
     * letter starts a new word. Not so where $capitalStartsWord is false:
     * a list written in capitals has "McExample" as "MCEXAMPLE", one word.
     */
    public static function plain(string $words, bool $capitalStartsWord = true): string
    {
        $words = $capitalStartsWord ? (string) preg_replace('/(?<=\p{Ll})(?=\p{Lu})/u', ' ', $words) : $words;

        return ' '.trim((string) preg_replace('/[^\p{L}\p{N}]+/u', ' ', Str::lower($words))).' ';
    }

    /**
     * The spellings of a title that differ in more than case and
     * punctuation, the first one first: a platform that got a typo
     * hands it on to the stations and lists that copy from it.
     *
     * @param  list<string>  $titles
     * @return list<string>
     */
    public static function spellings(array $titles): array
    {
        return array_values(array_intersect_key($titles, array_unique(array_map(self::plain(...), $titles))));
    }

    /**
     * @param  string|list<string>  $title
     * @param  list<string>  $longer  Where one of these stands, the title is part of it.
     */
    private static function hasTitle(string $plainText, string|array $title, array $longer = []): bool
    {
        return array_any((array) $title, fn (string $spelling): bool => trim($spelling = self::plain($spelling)) !== '' && str_contains($plainText, $spelling))
            && ($longer === [] || ! self::hasTitle($plainText, $longer));
    }

    /**
     * The end of the name is not looked at: a label written in small
     * letters follows the artist without a gap, "Example Artistexample label".
     */
    private static function hasArtist(string $plainText, ?string $artist): bool
    {
        return array_any(self::artists($artist), fn (string $name): bool => trim($name = rtrim(self::plain($name))) !== '' && str_contains($plainText, $name));
    }

    /**
     * The credit as a whole and each artist in it, "Main Artist & Second Artist feat. Guest".
     *
     * @return list<string>
     */
    public static function artists(?string $artist): array
    {
        return $artist === null ? [] : [$artist, ...(preg_split('/\s+(?:&|feat\.)\s+/u', $artist) ?: [])];
    }

    /**
     * Fetch a page or a PDF and turn it into lines of text.
     *
     * @return array{url: string, page_title: string|null, lines: list<string>, rows: bool}|null Null when it cannot be opened or read.
     */
    private function read(string $url): ?array
    {
        if ($this->document !== null && $this->document['url'] === $url) {
            return $this->document;
        }

        // The address comes from a search result: it must not lead into this server or its network.
        if (! PublicAddress::is($url)) {
            return null;
        }

        try {
            $response = Http::withUserAgent('Mozilla/5.0 (compatible; airplay-research)')
                ->accept('text/html, application/pdf')->connectTimeout(5)->timeout(12)->withOptions([
                    'stream' => true,
                    'allow_redirects' => ['max' => 3, 'on_redirect' => function ($request, $response, UriInterface $target): void {
                        if (! PublicAddress::is((string) $target)) {
                            throw new RuntimeException('The page redirects to an address that is not public.');
                        }
                    }],
                ])->get($url);

            if ($response->failed()) {
                return null;
            }

            // One read returns one piece of a page that is still arriving. Read on, but no more than is looked at.
            $stream = $response->toPsrResponse()->getBody();
            $body = '';
            $limit = self::MAX_BYTES;

            while (! $stream->eof() && strlen($body) < $limit) {
                $body .= $stream->read(65_536);
                $limit = str_starts_with($body, '%PDF-') ? self::MAX_PDF_BYTES : self::MAX_BYTES;
            }

            $isPdf = str_starts_with($body, '%PDF-');
            $text = $isPdf ? $this->pdfText($body, strlen($body) >= $limit) : null;
        } catch (Throwable) {
            return null;
        }

        if ($isPdf && $text === null) {
            return null;
        }

        $html = $isPdf ? '' : mb_scrub($body);
        $pageTitle = preg_match('/<title[^>]*>(.*?)<\/title>/is', $html, $match) === 1 ? mb_substr(implode(' ', $this->lines($match[1], html: true)), 0, 500) : null;

        return $this->document = [
            'url' => $url,
            'page_title' => $pageTitle === '' ? null : $pageTitle,
            'lines' => $this->lines($text ?? (string) preg_replace('/<(script|style|noscript|title)\b.*?<\/\1>/is', ' ', $html), html: ! $isPdf),
            'rows' => $isPdf,
        ];
    }

    /**
     * The text of a PDF with its rows kept as lines, or null when it is
     * cut off or cannot be read. Needs pdftotext (poppler-utils) on the server.
     */
    private function pdfText(string $pdf, bool $cutOff): ?string
    {
        $path = $cutOff ? false : tempnam(sys_get_temp_dir(), 'airplay');

        if ($path === false) {
            return null;
        }

        try {
            file_put_contents($path, $pdf);
            $result = Process::timeout(90)->run(['pdftotext', '-layout', $path, '-']);

            return $result->successful() ? mb_scrub($result->output()) : null;
        } finally {
            @unlink($path);
        }
    }

    /**
     * Text as lines without empty ones. In a web page a paragraph, a
     * list entry or a table row is a line.
     *
     * @return list<string>
     */
    private function lines(string $text, bool $html = false): array
    {
        if ($html) {
            $text = (string) preg_replace('/<\/?(?:br|p|div|li|tr|h[1-6]|ul|ol|table|section|article|header|footer|blockquote|pre|dt|dd|hr)\b[^>]*>/i', "\n", $text);
            $text = html_entity_decode(strip_tags((string) preg_replace('/<[^>]+>/', ' $0', $text)), ENT_QUOTES | ENT_HTML5);
        }

        return array_values(array_filter(array_map(
            fn (string $line): string => trim((string) preg_replace('/\s+/u', ' ', $line)),
            preg_split('/\R/u', $text) ?: [],
        ), fn (string $line): bool => $line !== ''));
    }
}
