<?php

namespace App\Http\Controllers;

use App\Enums\ReleaseFileKind;
use App\Models\PlatformLink;
use App\Models\Release;
use App\Services\Catalog\DatabaseComparison;
use App\Services\Releases\DiscogsSheet;
use App\Services\Releases\MusicBrainzSeed;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Adding a release to the public music databases, MusicBrainz and Discogs.
 */
class ReleaseDatabaseController extends Controller
{
    /** Raised whenever the userscript changes, so the page can ask for the new one. */
    public const string USERSCRIPT_VERSION = '1.0';

    /**
     * A page that sends the release to MusicBrainz's release editor at
     * once. The user checks the edit and saves it there; MusicBrainz then
     * comes back to musicBrainzAdded().
     */
    public function musicBrainz(Release $release, MusicBrainzSeed $seed): View
    {
        $this->load($release);

        return view('musicbrainz', [
            'action' => MusicBrainzSeed::EDITOR,
            'title' => $release->name,
            'fields' => $seed->fields($release, route('releases.musicbrainz-added', $release)),
        ]);
    }

    /**
     * Keep the link to the release MusicBrainz made, then add the ISRCs
     * of its tracks through MagicISRC, as the release editor cannot.
     */
    public function musicBrainzAdded(Request $request, Release $release, MusicBrainzSeed $seed): RedirectResponse
    {
        $mbid = (string) $request->query('release_mbid');
        abort_unless(Str::isUuid($mbid), 404);

        PlatformLink::query()->updateOrCreate(
            ['release_id' => $release->id, 'url' => "https://musicbrainz.org/release/{$mbid}"],
            ['label_id' => $release->label_id, 'platform' => 'musicbrainz', 'origin' => PlatformLink::MANUAL, 'dismissed_at' => null],
        );

        $isrcs = $seed->isrcLink($this->load($release), $mbid);

        if ($isrcs !== null) {
            return redirect()->away($isrcs);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Added to MusicBrainz.')]);

        return to_route('releases.show', [$release, 'tab' => 'links']);
    }

    /**
     * What the release page read on MusicBrainz, from the user's browser:
     * the linked release, the one its barcode found, or nothing found.
     * Answered without a page, so the user's own visits go on undisturbed.
     */
    public function musicBrainzRecord(Request $request, Release $release, DatabaseComparison $comparison): HttpResponse
    {
        $request->validate(['record' => ['present', 'nullable', 'string', 'json', 'max:4000000']]);
        $record = $request->filled('record') ? json_decode($request->string('record')->value(), true) : null;
        $readable = $record === null || (is_array($record) && Str::isUuid($record['id'] ?? null) && is_string($record['title'] ?? null));

        if (! $readable || ! $comparison->keepMusicBrainz($release, $record)) {
            throw ValidationException::withMessages(['record' => __('This is not the release on MusicBrainz.')]);
        }

        return response()->noContent();
    }

    /**
     * Read MusicBrainz and Discogs again, after something was corrected there.
     */
    public function refresh(Release $release, DatabaseComparison $comparison): RedirectResponse
    {
        $comparison->forget($release);

        return back();
    }

    /**
     * The release for Discogs, in the two ways it can get there: a draft
     * the userscript creates with the user's Discogs account, or a sheet
     * to copy into Discogs' form.
     */
    public function discogs(Release $release, DiscogsSheet $sheet): Response
    {
        $this->load($release);
        $cover = $release->files->where('kind', ReleaseFileKind::Cover)->sortByDesc('id')->first();

        return Inertia::render('releases/discogs', [
            'release' => ['id' => $release->id, 'name' => $release->name],
            'discogsUrl' => $release->platformLinks->whereNull('dismissed_at')->firstWhere('platform', 'discogs')?->url,
            'sheet' => $sheet->sheet($release),
            'draft' => [
                ...$sheet->draft($release),
                'cover_url' => $cover === null ? null : route('release-files.show', $cover),
                'cover_name' => $cover?->original_name,
            ],
            'form' => DiscogsSheet::FORM,
            'script' => ['url' => route('discogs-userscript'), 'version' => self::USERSCRIPT_VERSION],
        ]);
    }

    /**
     * The userscript that creates Discogs drafts from this installation's
     * release pages. It is public: it holds no data, only the address of
     * the installation it works on.
     */
    public function userscript(): HttpResponse
    {
        return response()
            ->view('discogs-userscript', ['site' => url('/'), 'script' => route('discogs-userscript'), 'version' => self::USERSCRIPT_VERSION])
            ->header('Content-Type', 'text/javascript; charset=utf-8');
    }

    private function load(Release $release): Release
    {
        return $release->load(['artist', 'artists', 'label', 'files', 'platformLinks', 'tracks.artist', 'tracks.artists']);
    }
}
