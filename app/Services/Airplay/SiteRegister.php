<?php

namespace App\Services\Airplay;

use App\Ai\Agents\SiteCategoriser;
use App\Enums\AirplaySiteCategory;
use App\Models\AirplayFinding;
use App\Models\AirplaySite;
use App\Models\Label;
use App\Services\Airplay\Stations\StationRegistry;
use App\Services\Receipts\AiConnection;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;
use Throwable;

/**
 * The label's register of sites: what kind of site a domain is. The
 * research asks it about every result and lists only what it finds on
 * radio and mix sites. What a person entered comes first, then what the
 * software knows by itself, then a site the label has kept a finding
 * from, then, when the label allows it, its AI service.
 */
class SiteRegister
{
    /**
     * Shops, streaming services and lyric sites list a track without anyone having played it.
     *
     * @var list<string>
     */
    private const array SHOPS = [
        'spotify.com', 'apple.com', 'youtube.com', 'youtu.be', 'deezer.com', 'tidal.com', 'amazon.com', 'amazon.de', 'bandcamp.com',
        'beatport.com', 'traxsource.com', 'junodownload.com', 'juno.co.uk', 'soundcloud.com', 'shazam.com', 'genius.com', 'zvuk.com',
        'music.yandex.ru', 'boomplay.com', 'qobuz.com', 'napster.com', 'pandora.com', 'audiomack.com', 'anghami.com', 'jiosaavn.com',
        'discogs.com', 'musicbrainz.org', 'last.fm', 'tiktok.com', 'instagram.com', 'facebook.com', 'x.com', 'viberate.com', 'freefy.app',
        'rateyourmusic.com', 'musicme.com',
    ];

    private const int AI_TIMEOUT = 45;

    /** Set when the AI service failed, so that one research does not wait for it again and again. */
    private bool $aiFailed = false;

    public function __construct(private readonly StationRegistry $drivers) {}

    /**
     * The name a site is registered under: its host without "www".
     */
    public static function host(?string $domain): string
    {
        return (string) preg_replace('/^www\d*\./', '', Str::lower(trim((string) $domain)));
    }

    /**
     * What kind of site the domain is, or null when nobody has said yet.
     *
     * @param  array{title: string, url: string, description: string|null}  $page  One page of the site as the search showed it.
     * @param  bool  $ask  Whether the AI service may be asked about a site that is not known.
     */
    public function category(Label $label, ?string $domain, array $page, ?string $artist, bool $ask = true): ?AirplaySiteCategory
    {
        $host = self::host($domain);

        if ($host === '') {
            return null;
        }

        $entry = AirplaySite::query()->withoutGlobalScope('label')->where(['label_id' => $label->id, 'domain' => $host])->first();

        if ($entry?->decided_by === AirplaySite::BY_USER) {
            return $entry->category;
        }

        return $this->known($label, $host, $artist)
            ?? $this->keptFrom($label, $host)
            ?? $entry->category
            ?? ($ask ? $this->ask($label, $host, $page, $artist) : null);
    }

    /**
     * A site the label kept a finding from shows plays, whatever the AI
     * service thinks of it: a person's decision outranks it.
     */
    private function keptFrom(Label $label, string $host): ?AirplaySiteCategory
    {
        return $this->findingsOn($label, $host, AirplayFinding::KEPT)->exists() ? AirplaySiteCategory::Radio : null;
    }

    /**
     * @return Builder<AirplayFinding>
     */
    private function findingsOn(Label $label, string $host, string $status): Builder
    {
        return AirplayFinding::query()->withoutGlobalScope('label')->where(['label_id' => $label->id, 'status' => $status])
            ->where(fn (Builder $query) => $query->where('domain', $host)->orWhere('domain', 'like', "www%.{$host}"));
    }

    /**
     * Enter what a person says a site is, and apply it to the findings
     * that wait for review: those on a site that is not listed go.
     */
    public function decide(Label $label, string $domain, AirplaySiteCategory $category): void
    {
        $host = self::host($domain);
        AirplaySite::query()->withoutGlobalScope('label')->updateOrCreate(['label_id' => $label->id, 'domain' => $host], ['category' => $category, 'decided_by' => AirplaySite::BY_USER]);

        $waiting = $this->findingsOn($label, $host, AirplayFinding::NEW);

        $category->isListed() ? $waiting->update(['is_radio' => true]) : $waiting->delete();
    }

    /**
     * What the software knows without being told: the stations and
     * sources of the research, the shops, and a site named after the
     * label or the artist, which is their own.
     */
    private function known(Label $label, string $host, ?string $artist): ?AirplaySiteCategory
    {
        if ($this->drivers->forDomain($host) !== null) {
            return AirplaySiteCategory::Radio;
        }

        if (array_any(self::SHOPS, fn (string $shop): bool => $host === $shop || str_ends_with($host, ".{$shop}"))) {
            return AirplaySiteCategory::Shop;
        }

        $squash = fn (string $name): string => (string) preg_replace('/[^a-z0-9]+/', '', Str::lower(Str::ascii($name)));
        // ponytail: the name as one word, "example-records.com" for Example Records; "examplerecordsmusic.com" is left to the AI or a person.
        $own = array_filter(array_map($squash, [$label->name, ...PageCheck::artists($artist)]), fn (string $name): bool => strlen($name) >= 4);

        return array_any(array_slice(explode('.', $host), 0, -1), fn (string $part): bool => in_array($squash($part), $own, true))
            ? AirplaySiteCategory::Own
            : null;
    }

    /**
     * Ask the label's AI service, when the label turned that on. It is
     * sent the site's address, the page as the search showed it and the
     * names of the label and the artist. Its answer is entered in the
     * register, where a person can change it.
     *
     * @param  array{title: string, url: string, description: string|null}  $page
     */
    private function ask(Label $label, string $host, array $page, ?string $artist): ?AirplaySiteCategory
    {
        if ($this->aiFailed || ! $label->airplay_site_ai || ! AiConnection::isConfigured($label)) {
            return null;
        }

        try {
            $answer = (new SiteCategoriser)->prompt(implode("\n", [
                "Site: {$host}",
                "Page: {$page['url']}",
                "Title of the page: {$page['title']}",
                'Text of the page: '.mb_substr((string) $page['description'], 0, 600),
                "Label: {$label->name}",
                'Artist: '.($artist ?? 'unknown'),
            ]), provider: [AiConnection::provider($label)], model: AiConnection::model($label), timeout: self::AI_TIMEOUT);

            $category = AirplaySiteCategory::tryFrom((string) ($answer['category'] ?? ''));
        } catch (Throwable $exception) {
            report($exception);
            $this->aiFailed = true;

            return null;
        }

        if ($category !== null) {
            AirplaySite::query()->withoutGlobalScope('label')->updateOrCreate(['label_id' => $label->id, 'domain' => $host], ['category' => $category, 'decided_by' => AirplaySite::BY_AI]);
        }

        return $category;
    }
}
