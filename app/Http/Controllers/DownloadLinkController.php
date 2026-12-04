<?php

namespace App\Http\Controllers;

use App\Jobs\PackDownloadLink;
use App\Models\DownloadLink;
use App\Models\Release;
use App\Services\Releases\ArtistCredits;
use App\Services\Releases\ReleaseMetadataExport;
use App\Services\Releases\SubvertPackage;
use App\Support\WorkingCopy;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Response as FileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Download links: the label's catalog for someone without an account,
 * such as a store that moves the releases over. The label's admins make
 * and stop them; the link itself needs no sign-in, only its token.
 */
class DownloadLinkController extends Controller
{
    /** How long a link to a ZIP in a bucket works: long enough to start the download. */
    private const int BUCKET_LINK_MINUTES = 10;

    public function index(): Response
    {
        $links = DownloadLink::query()->latest('id')->get();
        $names = Release::query()->whereIn('id', $links->flatMap(fn (DownloadLink $link): array => array_keys($link->left_out ?? [])))
            ->get(['id', 'name', 'catalog_number'])->keyBy('id');

        return Inertia::render('releases/download-links', [
            'days' => DownloadLink::DAYS,
            'links' => $links->map(fn (DownloadLink $link): array => [
                'id' => $link->id,
                'url' => route('download-links.show', $link->token),
                'created_at' => $link->created_at?->toIso8601String(),
                'expires_at' => $link->expires_at->toIso8601String(),
                'expired' => $link->expires_at->isPast(),
                'releases' => count($link->release_ids),
                'packed' => count($link->packed ?? []),
                'bytes' => array_sum($link->packed ?? []),
                'pending' => count($link->pending()),
                'left_out' => collect($link->left_out ?? [])->map(fn (array $reasons, int $id): array => [
                    'id' => $id,
                    'name' => isset($names[$id]) ? trim("{$names[$id]->catalog_number} {$names[$id]->name}") : null,
                    'reasons' => $reasons,
                ])->values()->all(),
            ])->all(),
        ]);
    }

    /**
     * A new link to every release of the label that is out: one without
     * a release date, or with one still ahead, is not handed out. Its
     * ZIPs are packed by the queue, one release after the other.
     */
    public function store(): RedirectResponse
    {
        $link = DownloadLink::create([
            'token' => Str::random(40),
            'disk' => WorkingCopy::disk(),
            'release_ids' => Release::query()->whereDate('released_on', '<=', today())->orderByRaw('catalog_number IS NULL')->orderBy('catalog_number')->orderBy('name')->pluck('id')->all(),
            'expires_at' => now()->addDays(DownloadLink::DAYS),
        ]);

        PackDownloadLink::all($link);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Download link made. Its releases are being packed.')]);

        return back();
    }

    /**
     * Stop a link before it expires; its ZIPs are deleted with it.
     */
    public function destroy(DownloadLink $downloadLink): RedirectResponse
    {
        $downloadLink->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Download link stopped.')]);

        return back();
    }

    /**
     * The page the link opens: the releases with their ZIPs, and the metadata.
     */
    public function show(string $token): Response
    {
        $link = DownloadLink::findWorking($token) ?? abort(404);

        return Inertia::render('download-link', [
            'label' => $link->label->name,
            'token' => $link->token,
            'expires_at' => $link->expires_at->toIso8601String(),
            'releases' => $this->releases($link)->map(fn (Release $release): array => [
                ...$release->only(['id', 'name', 'version', 'catalog_number', 'upc']),
                'artist' => ArtistCredits::display($release),
                'released_on' => $release->released_on?->toDateString(),
                'tracks' => $release->tracks->count(),
                'bytes' => $link->packed[$release->id] ?? null,
            ])->values()->all(),
        ]);
    }

    /**
     * One packed ZIP. From a bucket the browser is sent to the file itself, so it does not pass through this server.
     */
    public function download(string $token, int $release, SubvertPackage $package): FileResponse
    {
        $link = DownloadLink::findWorking($token) ?? abort(404);
        abort_unless(isset($link->packed[$release]), 404);

        $name = $package->fileName(Release::query()->withoutGlobalScope('label')->where('label_id', $link->label_id)->findOrFail($release));

        if (WorkingCopy::isLocal($link->disk)) {
            return response()->download(Storage::disk($link->disk)->path($link->zipPath($release)), $name, ['Content-Type' => 'application/zip']);
        }

        return redirect()->away(Storage::disk($link->disk)->temporaryUrl($link->zipPath($release), now()->addMinutes(self::BUCKET_LINK_MINUTES), [
            'ResponseContentType' => 'application/zip',
            'ResponseContentDisposition' => HeaderUtils::makeDisposition(HeaderUtils::DISPOSITION_ATTACHMENT, $name, preg_replace('/[^\x20-\x7E]|[%\/\\\\]/', '_', $name) ?? 'release.zip'),
        ]));
    }

    /**
     * The metadata of the releases of the link as a CSV sheet, one line per track.
     */
    public function metadata(string $token, ReleaseMetadataExport $export): StreamedResponse
    {
        $link = DownloadLink::findWorking($token) ?? abort(404);
        $releases = $this->releases($link);

        return response()->streamDownload(function () use ($releases, $export): void {
            $stream = fopen('php://output', 'w');

            if ($stream === false) {
                throw new RuntimeException('The download stream could not be opened.');
            }

            $export->write($stream, $releases->flatMap(fn (Release $release): array => $export->rows($release)));
            fclose($stream);
        }, Str::slug($link->label->name).'-metadata.csv', ['Content-Type' => 'text/csv']);
    }

    /**
     * The releases of a link that are packed or still being packed, in
     * catalog order. Whoever opens the link is not signed in to its
     * label, so the label is named here instead of taken from the session.
     *
     * @return Collection<int, Release>
     */
    private function releases(DownloadLink $link): Collection
    {
        $ids = array_values(array_diff($link->release_ids, array_keys($link->left_out ?? [])));

        return Release::query()->withoutGlobalScope('label')->where('label_id', $link->label_id)->whereKey($ids)
            ->with(['artist', 'artists', 'label', 'tracks.artist', 'tracks.artists'])->get()
            ->sortBy(fn (Release $release): int|false => array_search($release->id, $ids, true))->values();
    }
}
