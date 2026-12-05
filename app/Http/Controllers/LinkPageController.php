<?php

namespace App\Http\Controllers;

use App\Models\LinkPage;
use App\Models\PlatformLink;
use App\Models\Release;
use App\Services\Catalog\PlatformLinks;
use App\Services\Releases\ArtistCredits;
use App\Services\Releases\ImageTooLarge;
use App\Services\Releases\LinkPageCounts;
use App\Services\Releases\ReleaseImageSize;
use App\Services\Releases\ReleaseImageVariants;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Link pages: public pages of a release that list where it is heard and
 * bought. The label's admins make, arrange and delete them; the page
 * itself and its cover open without an account, for anyone who has the
 * address. The public side sets no cookie, writes nothing to the
 * database and keeps nothing about a visitor: it only counts, see
 * LinkPageCounts.
 */
class LinkPageController extends Controller
{
    /**
     * What a request that is no visit says about itself: services that
     * fetch a page to show a preview of its address, and programs.
     */
    private const string NOT_A_VISITOR = '/bot|crawl|spider|preview|facebookexternalhit|whatsapp|slack-img|mastodon|cardyb|headless|lighthouse|curl|wget|python|go-http|^$/i';

    /**
     * What the page of a release needs to list its link pages.
     *
     * @return list<array{id: int, name: string|null, url: string, links: int, visits: int, clicks: int}>
     */
    public static function props(Release $release): array
    {
        // ponytail: one query per page for its counts; a release has a handful of pages at most.
        return array_values($release->linkPages->map(function (LinkPage $page) use ($release): array {
            $counts = LinkPageCounts::of($page);

            return [
                'id' => $page->id,
                'name' => $page->name,
                'url' => $page->setRelation('release', $release)->url(),
                'links' => count($page->entries),
                'visits' => $counts['visits'],
                'clicks' => $counts['clicks'],
            ];
        })->all());
    }

    /**
     * A new page for the release, filled with the pages the release has
     * on platforms, shops first, and tinted in the main colour of its cover.
     * It is public from the moment it is made, at an address only its
     * maker knows.
     */
    public function store(Release $release, ReleaseImageVariants $variants): RedirectResponse
    {
        $order = array_flip(array_unique([...PlatformLinks::SHOPS, ...array_keys(PlatformLinks::PLATFORMS)]));

        $page = LinkPage::create([
            'release_id' => $release->id,
            'code' => LinkPage::newCode(),
            'color' => ($release->cover === null ? null : $variants->mainColor($release->cover)) ?? LinkPage::DEFAULT_COLOR,
            'entries' => $release->platformLinks()->whereNull('dismissed_at')->whereNotIn('platform', LinkPage::NOT_OFFERED)->get()
                ->sortBy(fn (PlatformLink $link): array => [$order[$link->platform] ?? 999, $link->id])
                ->take(LinkPage::MAX_ENTRIES)
                ->map(fn (PlatformLink $link): array => ['platform' => $link->platform, 'url' => $link->url, 'label' => null])
                ->values()->all(),
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Link page made. Whoever has its address can open it.')]);

        return to_route('link-pages.edit', $page->id);
    }

    public function edit(LinkPage $linkPage): Response
    {
        $linkPage->load(['release.artist:id,name', 'release.artists:id,name', 'release.cover', 'release.label:id,privacy_policy,imprint']);

        return Inertia::render('releases/link-page', [
            'linkPage' => [
                ...$linkPage->only(['id', 'name', 'description', 'color', 'entries']),
                'url' => $linkPage->url(),
                'short_url' => route('link-pages.show', $linkPage->code),
                'version' => substr(md5((string) json_encode($linkPage->only(['name', 'description', 'color', 'entries']))), 0, 8),
            ],
            'release' => $linkPage->release->only(['id', 'name']),
            'shared' => [
                'title' => $linkPage->title(),
                'summary' => $linkPage->summary(),
                'image' => self::coverUrl($linkPage, ReleaseImageSize::Medium),
                'host' => parse_url($linkPage->url(), PHP_URL_HOST),
            ],
            'platformLinks' => PlatformLinkController::props($linkPage->release),
            'counts' => LinkPageCounts::of($linkPage),
            'hasPrivacyPolicy' => filled($linkPage->release->label->privacy_policy),
            'hasImprint' => filled($linkPage->release->label->imprint),
        ]);
    }

    /**
     * Save the page as a whole: its text, its colour and its links in
     * the order they were sent. A link without a platform gets the one
     * its address belongs to.
     */
    public function update(Request $request, LinkPage $linkPage): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['nullable', 'string', 'max:80'],
            'description' => ['nullable', 'string', 'max:500'],
            'color' => ['required', 'string', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'entries' => ['present', 'array', 'max:'.LinkPage::MAX_ENTRIES],
            'entries.*.url' => ['required', 'string', 'max:1000', 'url:https,http'],
            'entries.*.platform' => ['nullable', 'string', Rule::in([...array_keys(PlatformLinks::PLATFORMS), PlatformLinks::OTHER])],
            'entries.*.label' => ['nullable', 'string', 'max:60'],
        ], [
            'color.regex' => __('The colour has to be given as #rrggbb.'),
            'entries.max' => __('A link page holds :max links at most.'),
        ], [
            'entries.*.url' => __('link'),
            'entries.*.label' => __('name'),
        ]);

        $linkPage->update([
            'name' => $validated['name'] ?? null,
            'description' => $validated['description'] ?? null,
            'color' => Str::lower($validated['color']),
            'entries' => array_map(fn (array $entry): array => [
                'platform' => $entry['platform'] ?? PlatformLinks::platformOf($entry['url']),
                'url' => trim($entry['url']),
                'label' => $entry['label'] ?? null,
            ], array_values($validated['entries'])),
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Link page saved.')]);

        return back();
    }

    /**
     * Delete a page. Its address opens nothing from then on, and no new page gets the same one.
     */
    public function destroy(LinkPage $linkPage): RedirectResponse
    {
        $linkPage->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Link page deleted.')]);

        return to_route('releases.show', [$linkPage->release_id, 'tab' => 'links']);
    }

    /**
     * The public page. What follows the code in the address is only
     * there to be read: the code alone finds the page, so an address
     * shared before the release was renamed keeps working.
     */
    public function show(Request $request, string $code): View
    {
        $page = LinkPage::findByCode($code) ?? abort(404);
        $page->load(['release.artist:id,name', 'release.artists:id,name', 'release.cover', 'release.label:id,name,privacy_policy,imprint']);
        $release = $page->release;
        $marks = PlatformLinks::marks();
        // The page as its maker looks at it while arranging it: not a visit, and its links count nothing.
        $preview = $request->has('preview');

        if (! $preview && $this->isVisit($request)) {
            LinkPageCounts::count($page);
        }

        return view('link-page', [
            'page' => $page,
            'counts' => ! $preview,
            'imprint' => blank($release->label->imprint) ? null : route('link-pages.imprint', $page->code),
            'privacy' => blank($release->label->privacy_policy) ? null : route('link-pages.privacy', $page->code),
            'release' => $release,
            'title' => $page->title(),
            'summary' => $page->summary(),
            'url' => $page->url(),
            'artist' => ArtistCredits::display($release),
            'facts' => array_filter([
                $release->catalog_number,
                $release->release_type?->label(),
                match (true) {
                    $release->released_on === null => null,
                    $release->released_on->isFuture() => 'Out on '.$release->released_on->format('j F Y'),
                    default => $release->released_on->format('Y'),
                },
            ]),
            'links' => array_map(fn (array $link): array => [...$link, 'mark' => $marks[$link['platform']] ?? null], $page->links()),
            'cover' => self::coverUrl($page, ReleaseImageSize::Medium),
            'coverLarge' => self::coverUrl($page, ReleaseImageSize::Share),
        ]);
    }

    /**
     * A visitor followed the link at this place of the page: the page
     * says so by itself as the visitor leaves, and it is counted under
     * the name of the link.
     */
    public function click(Request $request, string $code, int $position): HttpResponse
    {
        $page = LinkPage::findByCode($code) ?? abort(404);
        $link = $page->links()[$position] ?? abort(404);

        if ($this->isVisit($request)) {
            LinkPageCounts::count($page, $link['name']);
        }

        return response()->noContent();
    }

    /**
     * The privacy policy of the label, for the visitors of its pages. A label that has written none has no such page.
     */
    public function privacy(string $code): HttpResponse
    {
        return $this->legal($code, 'privacy_policy', 'Privacy policy');
    }

    /**
     * The imprint of the label: who is behind its pages. A label that has written none has no such page.
     */
    public function imprint(string $code): HttpResponse
    {
        return $this->legal($code, 'imprint', 'Imprint');
    }

    /**
     * A text the label wrote for the visitors of its pages, on a page of its own.
     * The text may hold a picture by its address, as Markdown allows: the page is
     * told to load nothing from anywhere else, so a visitor's browser asks no other
     * site for one, as the privacy policy says of these pages.
     */
    private function legal(string $code, string $field, string $name): HttpResponse
    {
        $page = LinkPage::findByCode($code) ?? abort(404);
        $page->load(['release.artist:id,name', 'release.artists:id,name', "release.label:id,name,{$field}"]);
        $label = $page->release->label;

        abort_if(blank($label->{$field}), 404);

        return response()->view('link-page-legal', [
            'page' => $page,
            'label' => $label,
            'name' => $name,
            // What the label wrote is text, never markup of its own. A line of it stays a line: an address is written one below the other.
            'text' => Str::markdown((string) $label->{$field}, ['html_input' => 'escape', 'allow_unsafe_links' => false, 'renderer' => ['soft_break' => "<br>\n"]]),
        ])->header('Content-Security-Policy', "default-src 'none'; img-src 'self'; style-src 'unsafe-inline'; frame-ancestors 'self'");
    }

    /**
     * The cover of the page, resized. It is sent from this server, where
     * resized images are kept, so that a service that shows a preview of
     * the address gets the picture itself, and it may be kept by anyone:
     * its address changes when the release gets another cover.
     */
    public function cover(string $code, string $size, ReleaseImageVariants $variants): StreamedResponse
    {
        $cover = LinkPage::findByCode($code)?->release->cover ?? abort(404);

        try {
            $path = $variants->path($cover, ReleaseImageSize::from($size));
        } catch (ImageTooLarge) {
            $path = null;
        }

        abort_if($path === null, 404);

        return Storage::disk(ReleaseImageVariants::DISK)->response($path, 'cover.jpg', [
            'Content-Type' => 'image/jpeg',
            'Cache-Control' => 'public, max-age=31536000, immutable',
        ]);
    }

    /**
     * Whether a request comes from a person looking at the page, as far
     * as it says: not from a service or a program, and not from a browser
     * that loads the page ahead in case it is wanted.
     */
    private function isVisit(Request $request): bool
    {
        return preg_match(self::NOT_A_VISITOR, (string) $request->userAgent()) !== 1
            && ! str_contains((string) $request->header('Sec-Purpose', $request->header('Purpose', '')), 'prefetch');
    }

    private static function coverUrl(LinkPage $page, ReleaseImageSize $size): ?string
    {
        $cover = $page->release->cover;

        return $cover === null ? null : route('link-pages.cover', ['code' => $page->code, 'size' => $size->value, 'v' => $cover->id]);
    }
}
