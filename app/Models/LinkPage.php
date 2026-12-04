<?php

namespace App\Models;

use App\Models\Concerns\BelongsToLabel;
use App\Services\Catalog\PlatformLinks;
use App\Services\Releases\ArtistCredits;
use Carbon\CarbonImmutable;
use Database\Factories\LinkPageFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * A public page of a release that lists where it is heard and bought,
 * with its cover: one address to share instead of many. A release can
 * have several, each with its own links in its own order, and none is
 * made unless someone asks for it. Anyone who has the address can open
 * the page; it needs no account. How often it is opened and its links
 * are followed is counted by LinkPageCounts, which keeps nothing about who it was.
 *
 * @property int $id
 * @property int $label_id
 * @property int $release_id
 * @property string $code The short part of the address.
 * @property string|null $name What the page is for. Only the label sees it.
 * @property string|null $description
 * @property string $color The colour of the page, as "#rrggbb".
 * @property list<array{platform: string, url: string, label: string|null}> $entries The links in their order.
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Release $release
 */
#[Fillable(['label_id', 'release_id', 'code', 'name', 'description', 'color', 'entries'])]
class LinkPage extends Model
{
    /** @use HasFactory<LinkPageFactory> */
    use BelongsToLabel, HasFactory;

    /** The colour of a page whose release has no cover to take one from. */
    public const string DEFAULT_COLOR = '#e7e5e4';

    /** Pages that describe a release rather than offer it: left out when a page is first filled. */
    public const array NOT_OFFERED = ['discogs', 'musicbrainz', 'songlink'];

    public const int MAX_ENTRIES = 40;

    /** What a code is made of: no letter or digit that is taken for another when read out or typed. */
    private const string ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    private const int CODE_LENGTH = 8;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'entries' => 'array',
        ];
    }

    /**
     * @return BelongsTo<Release, $this>
     */
    public function release(): BelongsTo
    {
        return $this->belongsTo(Release::class);
    }

    /**
     * A code no page has yet.
     */
    public static function newCode(): string
    {
        do {
            $code = implode('', array_map(fn (): string => self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)], range(1, self::CODE_LENGTH)));
        } while (self::query()->withoutGlobalScope('label')->where('code', $code)->exists());

        return $code;
    }

    /**
     * The page with this code, whichever label is signed in, if any. A code typed in small letters is the same code.
     */
    public static function findByCode(string $code): ?self
    {
        return self::query()->withoutGlobalScope('label')->where('code', Str::upper($code))->first();
    }

    /**
     * The address to share: the code, and the name of the release so the address says where it leads.
     */
    public function url(): string
    {
        return route('link-pages.show', array_filter(['code' => $this->code, 'slug' => Str::slug($this->release->name)]));
    }

    /**
     * "Artist – Release (Version)", as the page and a shared link are titled.
     */
    public function title(): string
    {
        $name = $this->release->name.(filled($this->release->version) ? " ({$this->release->version})" : '');
        $artist = ArtistCredits::display($this->release);

        return $artist === null ? $name : "{$artist} – {$name}";
    }

    /**
     * The line under the title of a shared link: the text of the page, or else where the release is offered.
     */
    public function summary(): ?string
    {
        if (filled($this->description)) {
            return Str::limit(Str::squish((string) $this->description), 200);
        }

        $names = array_column($this->links(), 'name');

        return $names === [] ? null : 'On '.implode(', ', array_slice($names, 0, 4)).(count($names) > 4 ? ' and more' : '').'.';
    }

    /**
     * The links as the page shows them, each under the name it goes by: its
     * own label, the platform, or for a page on no known platform its host.
     *
     * @return list<array{platform: string, url: string, name: string}>
     */
    public function links(): array
    {
        return array_map(fn (array $entry): array => [
            'platform' => $entry['platform'],
            'url' => $entry['url'],
            'name' => $entry['label'] ?? ($entry['platform'] === PlatformLinks::OTHER
                ? (string) preg_replace('/^www\./', '', (string) parse_url($entry['url'], PHP_URL_HOST))
                : PlatformLinks::nameOf($entry['platform'])),
        ], $this->entries);
    }

    /**
     * Whether the colour of the page is dark, so that what is written on it has to be light.
     */
    public function isDark(): bool
    {
        [$red, $green, $blue] = array_map(hexdec(...), str_split(substr($this->color, 1), 2));

        return 0.2126 * $red + 0.7152 * $green + 0.0722 * $blue < 140;
    }
}
