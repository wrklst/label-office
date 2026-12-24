<?php

namespace App\Http\Controllers\Api;

use App\Enums\ApiAccess;
use App\Http\Controllers\ArtistImageController;
use App\Http\Controllers\Controller;
use App\Http\Resources\Website\ArtistResource;
use App\Http\Resources\Website\ReleaseResource;
use App\Models\Artist;
use App\Models\ArtistFile;
use App\Models\Release;
use App\Services\Releases\ImageTooLarge;
use App\Services\Releases\ReleaseImageSize;
use App\Services\Releases\ReleaseImageVariants;
use App\Services\Website\ArtistProfile;
use App\Support\CurrentLabel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Laravel\Passport\AccessToken;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * What a label's website shows: its releases that are out or open for
 * pre-order, with their tracks, links and covers, and its artists with
 * their profiles and the files the label marked for it. Nothing of
 * the label's accounts, contracts, notes or unannounced releases is
 * here, so a token that only reads this may sit in the code of a page.
 * A program that prepares releases before they are announced, as the
 * admin of a shop does, asks for them with "upcoming=1" and a token
 * that reads the whole label.
 * The fields are fixed: a website built on them keeps working when the
 * app changes.
 */
class WebsiteController extends Controller
{
    /** How many records a page of a list holds unless asked otherwise, and at most. */
    private const int PER_PAGE = 24;

    private const int MAX_PER_PAGE = 100;

    /**
     * The label the token opens, and how much of it is public.
     */
    public function label(CurrentLabel $currentLabel): JsonResponse
    {
        return response()->json(['data' => [
            'name' => $currentLabel->get()?->name,
            'releases' => Release::query()->announced()->count(),
            'artists' => $this->artists()->count(),
        ]]);
    }

    /**
     * The public releases, newest first. "artist" narrows them to the
     * releases of one artist, "search" to a name or catalog number.
     * "upcoming=1" adds those not announced yet and needs a Read token.
     */
    public function releases(Request $request): AnonymousResourceCollection
    {
        $search = trim((string) $request->query('search'));

        return ReleaseResource::collection(
            Release::query()
                ->unless($this->showsUpcoming($request), fn (Builder $releases) => $releases->announced())
                ->with(['artist:id,name', 'artists:id,name', 'cover', 'platformLinks' => fn ($links) => $links->whereNull('dismissed_at')])
                ->when($request->integer('artist'), fn (Builder $releases, int $artist) => $this->creditedTo($releases, $artist))
                ->when($search !== '', fn (Builder $releases) => $releases->where(fn (Builder $matching) => $matching
                    ->where('releases.name', 'like', "%{$search}%")->orWhere('releases.catalog_number', 'like', "%{$search}%")))
                ->orderByDesc('released_on')->orderByDesc('id')
                ->paginate($this->perPage($request))->withQueryString(),
        );
    }

    /**
     * One public release with its tracks. "upcoming=1" also finds one
     * not announced yet and needs a Read token.
     */
    public function release(Request $request, Release $release): ReleaseResource
    {
        abort_unless($this->showsUpcoming($request) || $release->isAnnounced(), 404);

        return new ReleaseResource($release->load([
            'artist:id,name', 'artists:id,name', 'cover',
            'platformLinks' => fn ($links) => $links->whereNull('dismissed_at'),
            'tracks.artist:id,name', 'tracks.artists:id,name',
            'tracks.platformLinks' => fn ($links) => $links->whereNull('dismissed_at'),
        ]));
    }

    /**
     * The artists of the label, by name: those on its roster and those
     * with a public release. "roster=1" narrows them to the roster.
     */
    public function artistIndex(Request $request): AnonymousResourceCollection
    {
        return ArtistResource::collection($this->artists()
            ->when($request->boolean('roster'), fn (Builder $artists) => $artists->where('on_roster', true))
            ->orderBy('name')
            ->paginate($this->perPage($request))->withQueryString());
    }

    /**
     * One artist, by number or by the address the label gave them, with
     * their profile, their public releases, newest first, and the files
     * the label marked for the website.
     */
    public function artist(string $artist): ArtistResource
    {
        $found = $this->artists()->where('slug', $artist)->first()
            ?? $this->artists()->whereKey(ctype_digit($artist) ? (int) $artist : 0)->firstOrFail();

        return new ArtistResource($found->setRelation('publicReleases', ArtistProfile::releases($found)
            ->load(['cover', 'platformLinks' => fn ($links) => $links->whereNull('dismissed_at')])));
    }

    /**
     * The cover of a public release. The address carries a signature in
     * place of a token, so a page can show the image; it stops working
     * when the release is no longer public. The address of one not
     * announced yet says so, and works for an hour.
     */
    public function cover(Request $request, Release $release, ReleaseImageSize $size, ReleaseImageVariants $variants): Response
    {
        // Under the signature: only ReleaseResource writes this into an address, and never without an end.
        $isUpcoming = $request->boolean('upcoming');

        abort_unless($isUpcoming || $release->isAnnounced(), 404);

        $file = $release->cover ?? abort(404);

        try {
            $path = $variants->path($file, $size) ?? abort(404);
        } catch (ImageTooLarge) {
            abort(404);
        }

        return Storage::disk(ReleaseImageVariants::DISK)->response($path, "cover-{$size->value}.jpg", [
            ...self::imageHeaders('image/jpeg'),
            ...($isUpcoming ? ['Cache-Control' => 'private, no-store'] : []),
        ]);
    }

    /**
     * The picture of an artist a website shows, one on the roster or with a public release, under a signed address like a cover.
     */
    public function artistImage(Artist $artist): Response
    {
        abort_unless($this->artists($artist->label_id)->whereKey($artist->id)->exists(), 404);

        [$disk, $path] = ArtistImageController::stored($artist) ?? abort(404);

        abort_unless(Storage::disk($disk)->exists($path), 404);

        return Storage::disk($disk)->response($path, null, [...self::imageHeaders(null), 'Content-Security-Policy' => ArtistImageController::NOT_A_PAGE]);
    }

    /**
     * A file of an artist the label marked for the website, under a
     * signed address like a cover. A file that is not marked, or no
     * longer, is not sent whatever the address says. Only a picture is
     * shown in place; anything else is a download.
     */
    public function artistFile(ArtistFile $artistFile): Response
    {
        $this->publicOrFail($artistFile);

        abort_unless(Storage::disk($artistFile->disk)->exists($artistFile->path), 404);

        // Kept for a day and not for good: the label may take the file off its website again.
        return Storage::disk($artistFile->disk)->response($artistFile->path, $artistFile->original_name, [
            'Content-Type' => $artistFile->mime_type ?? 'application/octet-stream',
            'Cache-Control' => 'public, max-age=86400',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
        ], $artistFile->isImage() ? 'inline' : 'attachment');
    }

    /**
     * A smaller copy of a picture among those files.
     */
    public function artistFileImage(ArtistFile $artistFile, ReleaseImageSize $size, ReleaseImageVariants $variants): Response
    {
        $this->publicOrFail($artistFile);

        abort_unless($artistFile->isImage(), 404);

        try {
            $path = $variants->path($artistFile, $size) ?? abort(404);
        } catch (ImageTooLarge) {
            abort(404);
        }

        return Storage::disk(ReleaseImageVariants::DISK)->response($path, "{$size->value}.jpg", [...self::imageHeaders('image/jpeg'), 'Cache-Control' => 'public, max-age=86400']);
    }

    /**
     * @throws NotFoundHttpException unless the file is marked for the website and its artist is shown there
     */
    private function publicOrFail(ArtistFile $file): void
    {
        abort_unless($file->is_public && $this->artists($file->label_id)->whereKey($file->artist_id)->exists(), 404);
    }

    /**
     * The artists a website shows: those the label put on its roster,
     * and those who are the main artist of a public release or credited
     * on one. Someone who is only on a track of it, as a remixer is, is
     * named there and not listed as an artist of the label.
     *
     * @return Builder<Artist>
     */
    private function artists(?int $labelId = null): Builder
    {
        // An image is asked for without a token, so no label is set: its artist names the label.
        $announced = fn (): Builder => Release::query()->announced()
            ->when($labelId !== null, fn (Builder $releases) => $releases->withoutGlobalScope('label')->where('releases.label_id', $labelId));

        return Artist::query()
            ->when($labelId !== null, fn (Builder $artists) => $artists->withoutGlobalScope('label')->where('artists.label_id', $labelId))
            ->where(fn (Builder $shown) => $shown
                ->where('artists.on_roster', true)
                ->orWhereIn('artists.id', $announced()->whereNotNull('artist_id')->select('artist_id'))
                ->orWhereIn('artists.id', DB::table('artist_release')->whereIn('release_id', $announced()->select('releases.id'))->select('artist_id')));
    }

    /**
     * @param  Builder<Release>  $releases
     * @return Builder<Release>
     */
    private function creditedTo(Builder $releases, int $artistId): Builder
    {
        return $releases->where(fn (Builder $credited) => $credited
            ->where('releases.artist_id', $artistId)
            ->orWhereHas('artists', fn (Builder $artists) => $artists->whereKey($artistId)));
    }

    /**
     * Whether the request asks for releases the public may not know of
     * yet. A token that sits in the code of a page never gets them.
     */
    private function showsUpcoming(Request $request): bool
    {
        if (! $request->boolean('upcoming')) {
            return false;
        }

        $token = $request->user()?->currentAccessToken();

        abort_unless(
            $token instanceof AccessToken && ($token->can(ApiAccess::Read->value) || $token->can(ApiAccess::CONNECTED_APP)),
            403,
            'Releases that are not announced yet need a token with the access Read.',
        );

        return true;
    }

    private function perPage(Request $request): int
    {
        return min(max($request->integer('per_page', self::PER_PAGE), 1), self::MAX_PER_PAGE);
    }

    /**
     * An image under a signed address may be kept by browsers and caches:
     * a changed image gets a new address.
     *
     * @return array<string, string>
     */
    private static function imageHeaders(?string $type): array
    {
        return array_filter([
            'Content-Type' => $type,
            'Cache-Control' => 'public, max-age=31536000, immutable',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
