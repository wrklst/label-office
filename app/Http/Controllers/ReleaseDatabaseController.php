<?php

namespace App\Http\Controllers;

use App\Models\PlatformLink;
use App\Models\Release;
use App\Services\Releases\DiscogsSheet;
use App\Services\Releases\MusicBrainzSeed;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Adding a release to the public music databases, MusicBrainz and Discogs.
 */
class ReleaseDatabaseController extends Controller
{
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

        return to_route('releases.show', $release);
    }

    /**
     * The release as Discogs' submission form asks for it, to copy from.
     */
    public function discogs(Release $release, DiscogsSheet $sheet): Response
    {
        return Inertia::render('releases/discogs', [
            'release' => ['id' => $release->id, 'name' => $release->name, 'discogs_id' => $release->discogs_id],
            'sheet' => $sheet->sheet($this->load($release)),
            'form' => DiscogsSheet::FORM,
        ]);
    }

    private function load(Release $release): Release
    {
        return $release->load(['artist', 'artists', 'label', 'files', 'platformLinks', 'tracks.artist', 'tracks.artists']);
    }
}
