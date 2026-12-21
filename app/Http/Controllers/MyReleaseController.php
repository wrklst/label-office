<?php

namespace App\Http\Controllers;

use App\Enums\ArtistRole;
use App\Enums\ReleaseFileKind;
use App\Http\Requests\MetadataSheetRequest;
use App\Models\Label;
use App\Models\ReleaseIntake;
use App\Models\ReleaseIntakeItem;
use App\Models\Track;
use App\Rules\Isrc;
use App\Services\Catalog\MetadataSheet;
use App\Services\Imports\Identifiers;
use App\Services\Releases\ReleaseFileStore;
use App\Services\Releases\ZebralutionGenres;
use App\Support\DirectUploads;
use App\Support\IncomingFile;
use App\Support\Services;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Where a payee hands in what a label asks for a release: the tracklist,
 * the details, a metadata sheet per track, the masters, the cover. Nothing
 * here goes by the label the user works in: an intake is reached only
 * through the user's own memberships, and nothing reaches the release
 * before the label accepts it.
 */
class MyReleaseController extends Controller
{
    /** The smallest cover the shops take. */
    public const int COVER_PIXELS = 3000;

    public function index(Request $request): Response
    {
        $labels = Label::query()->pluck('name', 'id');

        return Inertia::render('my-releases/index', [
            'intakes' => ReleaseIntake::query()->forPayeeUser($request->user())->with('release:id,name')
                ->withCount(['items as waiting' => fn ($items) => $items->whereIn('status', [ReleaseIntakeItem::OPEN, ReleaseIntakeItem::RETURNED])])
                ->latest('id')->get()
                ->map(fn (ReleaseIntake $intake): array => [
                    'id' => $intake->id,
                    'release' => $intake->release->name,
                    'label' => $labels[$intake->label_id] ?? null,
                    'status' => $intake->status,
                    'opened_at' => $intake->opened_at?->toDateString(),
                    'waiting' => (int) $intake->getAttribute('waiting'),
                ]),
        ]);
    }

    public function show(Request $request, int $intake): Response
    {
        $intake = $this->find($request, $intake);
        $items = $intake->items()->with(['file', 'track'])->get();
        $label = Label::query()->find($intake->label_id);

        return Inertia::render('my-releases/show', [
            'intake' => [
                ...$intake->only(['id', 'status', 'note']),
                'label' => $label?->name,
                'release' => $intake->release->name,
                'opened_at' => $intake->opened_at?->toIso8601String(),
                'items' => $intake->itemRows($items),
                'tracklist' => $items->firstWhere('kind', ReleaseIntakeItem::TRACKLIST)?->data()['tracks'] ?? $intake->currentTracklist(),
                'fields' => $items->firstWhere('kind', ReleaseIntakeItem::RELEASE_FIELDS)?->data() ?? $intake->currentFields(),
                'can_deliver' => $intake->status === ReleaseIntake::OPEN,
                'max_megabytes' => (int) round(config('royalties.uploads.max_kilobytes') / 1024),
                'cover_pixels' => self::COVER_PIXELS,
            ],
            'roleOptions' => array_map(fn (ArtistRole $role): array => ['value' => $role->value, 'label' => $role->label()], ArtistRole::cases()),
            'genreOptions' => $label?->usesService(Services::ZEBRALUTION) ? ZebralutionGenres::names() : [],
        ]);
    }

    /**
     * The tracks of the release in their order, with titles, versions,
     * ISRCs and who is featured. A row that names a track changes it once
     * accepted; a row without one becomes a new track.
     */
    public function tracklist(Request $request, int $intake): RedirectResponse
    {
        [$intake, $item] = $this->open($request, $intake, ReleaseIntakeItem::TRACKLIST);

        $rows = $request->validate([
            'tracks' => ['required', 'array', 'min:1', 'max:200'],
            'tracks.*.track_id' => ['nullable', 'integer', 'distinct', Rule::exists('release_track', 'track_id')->where('release_id', $intake->release_id)],
            'tracks.*.name' => ['required', 'string', 'max:255'],
            'tracks.*.version' => ['nullable', 'string', 'max:255'],
            'tracks.*.isrc' => ['nullable', 'string', 'max:16', new Isrc],
            'tracks.*.featuring' => ['nullable', 'string', 'max:500'],
        ], [], ['tracks.*.name' => 'title', 'tracks.*.isrc' => 'ISRC'])['tracks'];

        $rows = array_map(fn (array $row): array => [
            'track_id' => isset($row['track_id']) ? (int) $row['track_id'] : null,
            'name' => trim($row['name']),
            'version' => $row['version'] ?? null,
            'isrc' => Identifiers::isrc($row['isrc'] ?? null),
            'featuring' => $row['featuring'] ?? null,
        ], array_values($rows));

        // A recording is one track: a track of the release cannot take the ISRC another track of the label has.
        foreach ($rows as $position => $row) {
            if ($row['track_id'] !== null && $row['isrc'] !== null && Track::query()->withoutGlobalScope('label')->where('label_id', $intake->label_id)->where('isrc', $row['isrc'])->whereKeyNot($row['track_id'])->exists()) {
                throw ValidationException::withMessages(["tracks.{$position}.isrc" => __('Another track of the label already has this ISRC. Check it, or leave it empty for the label to fill in.')]);
            }
        }

        $wasWaiting = $item->status !== ReleaseIntakeItem::DELIVERED;
        $item->keep(['tracks' => $rows], $request->user());
        $intake->tellLabelIfAllDelivered($wasWaiting);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Tracklist sent. The label looks at it and accepts it or hands it back.')]);

        return back();
    }

    /**
     * What the payee says about the release, in the fields the release
     * form has: genre, language, the lines of rights, explicit content,
     * AI in the artwork and further artists.
     */
    public function releaseFields(Request $request, int $intake): RedirectResponse
    {
        [$intake, $item] = $this->open($request, $intake, ReleaseIntakeItem::RELEASE_FIELDS);

        $data = $request->validate([
            'genre' => ['nullable', 'string', 'max:255'],
            'subgenre' => ['nullable', 'string', 'max:255'],
            'language' => ['nullable', 'string', 'max:8'],
            'p_line' => ['nullable', 'string', 'max:255'],
            'c_line' => ['nullable', 'string', 'max:255'],
            'explicit' => ['nullable', Rule::in(['explicit', 'clean'])],
            'ai_artwork' => ['nullable', Rule::in(['none', 'partly', 'all'])],
            'artists' => ['array', 'max:50'],
            'artists.*.name' => ['required', 'string', 'max:255'],
            'artists.*.role' => ['required', Rule::enum(ArtistRole::class)],
        ], [], ['artists.*.name' => 'artist']);

        $wasWaiting = $item->status !== ReleaseIntakeItem::DELIVERED;
        $item->keep([
            ...array_fill_keys(ReleaseIntakeItem::RELEASE_FIELD_NAMES, null),
            ...array_intersect_key($data, array_flip(ReleaseIntakeItem::RELEASE_FIELD_NAMES)),
            'artists' => array_values(array_map(fn (array $credit): array => ['name' => trim($credit['name']), 'role' => $credit['role']], $data['artists'] ?? [])),
        ], $request->user());
        $intake->tellLabelIfAllDelivered($wasWaiting);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Release details sent. The label looks at them and accepts them or hands them back.')]);

        return back();
    }

    /**
     * The metadata sheet of one track, to fill in.
     */
    public function sheet(Request $request, int $intake, int $track): Response
    {
        [$intake, $item] = $this->open($request, $intake, ReleaseIntakeItem::TRACK_SHEET, $track);

        return Inertia::render('my-releases/sheet', [
            'agreement' => ['name' => $intake->release->name, 'label' => Label::query()->whereKey($intake->label_id)->value('name')],
            'deliverable' => $item->only(['id', 'title', 'status', 'returned_note']),
            'tracks' => MetadataSheet::draft($item, $item),
            'action' => route('my-releases.sheet.confirm', [$intake->id, $track]),
            'back' => ['href' => route('my-releases.show', $intake->id), 'label' => __('Back to the release')],
        ]);
    }

    public function confirmSheet(MetadataSheetRequest $request, int $intake, int $track): RedirectResponse
    {
        [$intake, $item] = $this->open($request, $intake, ReleaseIntakeItem::TRACK_SHEET, $track);
        $wasWaiting = $item->status !== ReleaseIntakeItem::DELIVERED;

        if (! MetadataSheet::confirm($item, $item, (array) $request->validated('tracks'), $request->user())) {
            throw ValidationException::withMessages(['tracks' => 'The sheet has to name this track and no other. Open it again.']);
        }

        $intake->tellLabelIfAllDelivered($wasWaiting);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Metadata sheet confirmed.')]);

        return to_route('my-releases.show', $intake->id);
    }

    /**
     * Tell the browser where to send a file itself, as the label's own
     * upload page does, for the label of the intake.
     */
    public function signUpload(Request $request, int $intake): JsonResponse
    {
        $intake = $this->find($request, $intake);

        abort_unless($intake->status === ReleaseIntake::OPEN, 409, 'This intake is not open any more.');

        $validated = $request->validate(['name' => ['required', 'string', 'max:255']]);
        $origin = $request->getSchemeAndHttpHost();

        if (! Cache::remember(DirectUploads::cacheKey($origin), 600, fn (): bool => DirectUploads::allowed($origin) !== false)) {
            return response()->json(['url' => null]);
        }

        return response()->json(DirectUploads::sign($intake->label_id, $validated['name']) ?? ['url' => null]);
    }

    /**
     * Hand in a master, the cover or further artwork. The file is filed
     * with the release at once, where the label finds it with its other
     * files; a master is put on its track and a cover made the cover only
     * when the label accepts it.
     */
    public function deliver(Request $request, int $intake, int $item, ReleaseFileStore $files): RedirectResponse
    {
        $intake = $this->find($request, $intake);

        abort_unless($intake->status === ReleaseIntake::OPEN, 409, 'This intake is not open any more.');

        $item = $intake->items()->whereIn('kind', ReleaseIntakeItem::FILES)->findOrFail($item);

        abort_if($item->isAccepted(), 409, 'This was accepted and cannot be replaced.');
        abort_if($item->kind === ReleaseIntakeItem::MASTER && $intake->items()->where('kind', ReleaseIntakeItem::TRACKLIST)->where('status', '!=', ReleaseIntakeItem::ACCEPTED)->exists(), 409, 'Masters are handed in once the label has accepted the tracklist.');

        $max = (int) config('royalties.uploads.max_kilobytes');
        $request->validate([
            'file' => ['nullable', 'required_without:upload', 'file', "max:{$max}"],
            ...IncomingFile::RULES,
        ], ['file.uploaded' => 'The upload did not arrive completely. The file may be larger than the server accepts.']);

        $upload = IncomingFile::from($request, $intake->label_id, $max);
        $kind = ReleaseFileKind::guess($upload->mimeType, $upload->extension());

        $problem = match (true) {
            in_array(strtolower(pathinfo($upload->name, PATHINFO_EXTENSION)), ReleaseFileController::REFUSED_EXTENSIONS, true) => 'Files of this type cannot be stored here.',
            $item->kind === ReleaseIntakeItem::MASTER && $kind !== ReleaseFileKind::Audio => 'A master is an audio file, such as WAV, FLAC or AIFF.',
            $item->kind === ReleaseIntakeItem::COVER => $this->coverProblem($upload),
            default => null,
        };

        if ($problem !== null) {
            $upload->discard();

            throw ValidationException::withMessages(['file' => $problem]);
        }

        // A picture becomes the cover only when the label accepts it, and a master is put on its track then.
        $file = $files->store($intake->release, $upload, $item->kind === ReleaseIntakeItem::COVER ? ReleaseFileKind::Artwork : $kind, null, $request->user(), guessTrack: false);

        $wasWaiting = $item->status !== ReleaseIntakeItem::DELIVERED;
        $item->markDelivered(['release_file_id' => $file->id]);
        $intake->tellLabelIfAllDelivered($wasWaiting);

        Inertia::flash('toast', ['type' => 'success', 'message' => __(':name delivered.', ['name' => $file->original_name])]);

        return back();
    }

    /**
     * Why a picture cannot be the cover: the shops take a square of at
     * least 3000 pixels a side, as JPEG, PNG or WebP.
     */
    private function coverProblem(IncomingFile $upload): ?string
    {
        if (! in_array($upload->mimeType, ReleaseFileStore::COVER_TYPES, true)) {
            return 'A cover must be a JPEG, PNG or WebP image.';
        }

        [$width, $height] = @getimagesize($upload->path()) ?: [0, 0];
        $min = self::COVER_PIXELS;

        return $width >= $min && $width === $height ? null : "The cover has to be square and at least {$min} × {$min} pixels. This one is {$width} × {$height}.";
    }

    /**
     * An intake of the user's payees, in whichever label.
     */
    private function find(Request $request, int $id): ReleaseIntake
    {
        return ReleaseIntake::query()->forPayeeUser($request->user())->with(['release' => fn ($release) => $release->withoutGlobalScope('label')])->findOrFail($id);
    }

    /**
     * An item the user may hand in right now: of an open intake of theirs,
     * and not accepted yet. A metadata sheet is found by its track.
     *
     * @return array{ReleaseIntake, ReleaseIntakeItem}
     */
    private function open(Request $request, int $intake, string $kind, ?int $track = null): array
    {
        $intake = $this->find($request, $intake);

        abort_unless($intake->status === ReleaseIntake::OPEN, 409, 'This intake is not open any more.');

        $item = $intake->items()->where('kind', $kind)->when($track !== null, fn ($items) => $items->where('track_id', $track))->firstOrFail();

        abort_if($item->isAccepted(), 409, 'This was accepted and cannot be replaced.');

        return [$intake, $item];
    }
}
