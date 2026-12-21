<?php

namespace App\Http\Controllers;

use App\Enums\ArtistRole;
use App\Enums\ReleaseFileKind;
use App\Enums\ReleaseStatus;
use App\Enums\ReleaseType;
use App\Http\Requests\ReleaseAiRequest;
use App\Http\Requests\ReleaseContractRequest;
use App\Http\Requests\ReleaseRequest;
use App\Models\Agreement;
use App\Models\AgreementDeliverable;
use App\Models\Artist;
use App\Models\Item;
use App\Models\PlayCount;
use App\Models\Release;
use App\Models\ReleaseFile;
use App\Models\Track;
use App\Models\Transaction;
use App\Services\Catalog\DatabaseComparison;
use App\Services\Catalog\ReleaseReadiness;
use App\Services\Imports\Identifiers;
use App\Services\Releases\ArtistCredits;
use App\Services\Releases\PlayableAudio;
use App\Services\Reports\IncomeReport;
use App\Support\Filters;
use App\Support\Options;
use App\Support\PageSize;
use App\Support\ReturnTo;
use App\Support\Sorting;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use SortDirection;

class ReleaseController extends Controller
{
    public function index(Request $request): Response
    {
        $sorting = Sorting::for($request, [
            'catalog_number' => Sorting::nullsLast('catalog_number'),
            'name' => 'name',
            'artist' => Sorting::related(Artist::class, 'artist_id'),
            'upc' => Sorting::nullsLast('upc'),
            'released_on' => Sorting::nullsLast('released_on'),
            'tracks_count' => 'tracks_count',
            // By the first contract name among its tracks; releases without one come last.
            'contract' => function (Builder $query, SortDirection $direction): void {
                $contracts = fn () => DB::table('release_track')->join('tracks', 'tracks.id', '=', 'release_track.track_id')->join('contracts', 'contracts.id', '=', 'tracks.contract_id')
                    ->whereColumn('release_track.release_id', 'releases.id');

                $query->orderBy($contracts()->selectRaw('count(*) = 0'))->orderBy($contracts()->selectRaw('min(contracts.name)'), $direction);
            },
            'income' => Sorting::sum('income'),
        ], fn (Builder $query) => $query->orderByRaw('catalog_number IS NULL')->orderBy('catalog_number')->orderBy('name'));

        $upcoming = ReleaseReadiness::upcoming();
        $missing = array_column($upcoming, 'missing', 'id');

        $releases = Release::query()
            ->with(['artist:id,name', 'artists:id,name', 'tracks.contract:id,name', 'cover:id,release_id'])
            ->withCount('tracks')
            ->withSum(['transactions as income' => fn ($query) => $query->where('type', 'income')], 'converted_total')
            ->when(trim(Filters::text($request, 'search')), fn ($query, string $search) => $query->where(fn ($query) => $query
                ->where('name', 'like', "%{$search}%")
                ->orWhere('catalog_number', 'like', "%{$search}%")
                ->orWhere('upc', 'like', "%{$search}%")))
            // An artist is on a release in any role: as its main or credited artist, or on one of its tracks, as the Artists list counts it.
            ->when($request->integer('artist'), fn ($query, int $artist) => $query->where(fn ($query) => $query
                ->where('releases.artist_id', $artist)
                ->orWhereExists(fn ($query) => $query->from('artist_release')->whereColumn('artist_release.release_id', 'releases.id')->where('artist_release.artist_id', $artist))
                ->orWhereExists(fn ($query) => $query->from('tracks')->join('release_track', 'release_track.track_id', '=', 'tracks.id')->whereColumn('release_track.release_id', 'releases.id')->where(fn ($query) => $query
                    ->where('tracks.artist_id', $artist)
                    ->orWhereExists(fn ($query) => $query->from('artist_track')->whereColumn('artist_track.track_id', 'tracks.id')->where('artist_track.artist_id', $artist))))))
            ->when($request->boolean('without_contract'), fn ($query) => $query->withoutContract())
            ->when($request->boolean('not_ready'), fn ($query) => $query->whereKey(array_column($upcoming, 'id')))
            ->when(ReleaseStatus::tryFrom(Filters::text($request, 'status')), fn ($query, ReleaseStatus $status) => $query->where('status', $status))
            ->tap($sorting)
            ->paginate(PageSize::MAIN)
            ->withQueryString();
        $albums = PlayableAudio::albums($releases->getCollection());
        $releases = $releases
            ->through(fn (Release $release): array => [
                ...$release->only(['id', 'name', 'catalog_number', 'upc', 'tracks_count', 'artist_id']),
                'player_tracks' => $albums[$release->id],
                'released_on' => $release->released_on?->toDateString(),
                'artist' => ArtistCredits::display($release),
                'status' => $release->status->value,
                'release_type' => $release->release_type?->label(),
                'cover_file_id' => $release->cover?->id,
                ...$release->contractSummary(),
                'income' => (string) ($release->income ?? '0'),
                'missing' => $missing[$release->id] ?? [],
            ]);

        return Inertia::render('releases/index', [
            'releases' => $releases,
            'filters' => [
                'search' => Filters::text($request, 'search'),
                'artist' => $request->integer('artist') ?: null,
                'without_contract' => $request->boolean('without_contract'),
                'not_ready' => $request->boolean('not_ready'),
                'status' => ReleaseStatus::tryFrom(Filters::text($request, 'status'))?->value,
                ...$sorting->toArray(),
            ],
        ]);
    }

    public function create(Request $request): Response
    {
        return Inertia::render('releases/form', ['release' => null, 'returnTo' => ReturnTo::path($request->query('return_to')), ...$this->options()]);
    }

    public function store(ReleaseRequest $request): RedirectResponse
    {
        $release = DB::transaction(function () use ($request): Release {
            $release = Release::query()->create($this->attributes($request));
            $this->syncArtists($release, $request);
            $this->syncTracks($release, $request);

            return $release;
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Release created.')]);

        return redirect(ReturnTo::from($request, route('releases.show', $release)));
    }

    public function show(Request $request, Release $release, DatabaseComparison $databases): Response
    {
        $itemSorting = Sorting::for($request, [
            'name' => 'name',
            'track' => Sorting::related(Track::class, 'track_id'),
            'transactions_count' => 'transactions_count',
            'total' => Sorting::sum('total'),
        ], fn (Builder $query) => $query->orderBy('name'), 'items');
        $items = $release->items()
            ->with(['contract:id,name', 'track:id,name'])
            ->withCount('transactions')
            ->withSum('transactions as total', 'converted_total')
            ->tap($itemSorting)
            ->paginate(PageSize::SECONDARY, pageName: 'items_page')->withQueryString()
            // The other pages of the list open on the tab the list is on.
            ->appends('tab', 'items');

        $release->load([
            'artist:id,name', 'artists:id,name', 'tracks.artist:id,name', 'tracks.artists:id,name', 'tracks.contract:id,name',
            'files.track:id,name',
        ]);
        // Audio belongs to the recording: a master uploaded on another release of the track plays here too.
        $audioByTrack = PlayableAudio::forTracks($release->tracks);

        $incomeByTrack = Transaction::query()->where('release_id', $release->id)->where('type', 'income')
            ->selectRaw('track_id, SUM(converted_total) as total, SUM(quantity) as quantity')->groupBy('track_id')->get()->keyBy('track_id');
        $byType = Transaction::query()->where('release_id', $release->id)
            ->selectRaw('type, SUM(converted_total) as total, COUNT(*) as transactions')->groupBy('type')->get()->keyBy(fn ($row) => $row->type->value);

        $bookedByItem = Transaction::query()->whereIn('item_id', $items->getCollection()->modelKeys())
            ->selectRaw('item_id, importer_source, COUNT(*) as transactions, SUM(converted_total) as total')
            ->groupBy('item_id', 'importer_source')->orderBy('importer_source')->toBase()->get()->groupBy('item_id');

        return Inertia::render('releases/show', [
            'agreements' => Agreement::linkedTo($release),
            'release' => [
                ...$release->only([
                    'id', 'name', 'artist_id', 'catalog_number', 'upc', 'spotify_id', 'discogs_id', 'notes', 'version', 'genre', 'subgenre', 'language', 'explicit',
                    'p_line', 'c_line', 'press_release', 'key_facts', 'todo', 'files_url', 'blocked_services', 'blocked_territories', 'ai_artwork', 'pressing_quantity',
                ]),
                'released_on' => $release->released_on?->toDateString(),
                'original_released_on' => $release->original_released_on?->toDateString(),
                'preorder_on' => $release->preorder_on?->toDateString(),
                'status' => $release->status->value,
                'release_type' => $release->release_type?->label(),
                'artist' => ArtistCredits::display($release),
                'cover_file_id' => $release->files->where('kind', ReleaseFileKind::Cover)->sortByDesc('id')->first()?->id,
                // What it lacks is said while it is still to come out.
                'missing' => $release->released_on?->isBefore(today()) === false ? ReleaseReadiness::missing($release->newCollection([$release]))[$release->id] ?? [] : [],
                ...$release->contractSummary(),
                'files' => $release->files->sortBy([['kind', 'asc'], ['id', 'asc']])->values()->map(fn (ReleaseFile $file): array => [
                    ...$file->only(['id', 'original_name', 'mime_type', 'size', 'track_id']),
                    'kind' => $file->kind->value,
                    'track' => $file->track?->name,
                    'inline' => $file->canBeShownInline(),
                    'is_image' => $file->isImage(),
                    'uploaded_at' => $file->created_at?->toDateString(),
                ]),
                'tracks' => $release->tracks->sortBy([['disc_number', 'asc'], ['track_number', 'asc'], ['id', 'asc']])->values()->map(fn (Track $track): array => [
                    ...TrackController::editable($track),
                    'artist' => ArtistCredits::display($track),
                    'audio_file_id' => $audioByTrack->get($track->id)?->id,
                    'contract' => $track->contract?->only(['id', 'name']),
                    'income' => (string) ($incomeByTrack[$track->id]->total ?? '0'),
                    'quantity' => (string) ($incomeByTrack[$track->id]->quantity ?? '0'),
                ]),
            ],
            'items' => $items->through(fn (Item $item): array => [
                ...$item->only(['id', 'name', 'format_group', 'is_additionals']),
                'track' => $item->track?->name,
                'contract' => $item->contract?->only(['id', 'name']),
                'sources' => ($booked = $bookedByItem->get($item->id) ?? collect())->pluck('importer_source')->filter()->values(),
                'transactions' => $item->transactions_count,
                'total' => (string) ($item->total ?? '0'),
            ]),
            // With the tab that is open, kept through sorting, paging and saving.
            'filters' => [...$itemSorting->toArray(), 'tab' => Filters::text($request, 'tab') ?: null],
            'totals' => [
                'income' => (string) ($byType['income']->total ?? '0'),
                'expense' => (string) ($byType['expense']->total ?? '0'),
                'transactions' => (int) $byType->sum('transactions'),
                'release_level_income' => (string) ($incomeByTrack->get('')->total ?? '0'),
            ],
            'report' => IncomeReport::of(Transaction::query()->where('release_id', $release->id), PlayCount::query()->whereIn('track_id', $release->tracks->modelKeys())),
            'movers' => IncomeReport::movers(Transaction::query()->where('release_id', $release->id), 'track_id', 30),
            'platformLinks' => PlatformLinkController::props($release),
            'linkPages' => LinkPageController::props($release),
            'intakes' => ReleaseIntakeController::props($release),
            // What agreements about this release still wait for, beside what an intake asks.
            'deliverables' => Agreement::query()->whereIn('status', [Agreement::SENT, Agreement::SIGNED])
                ->whereHas('releases', fn (Builder $covered) => $covered->whereKey($release->id))
                ->whereHas('deliverables', fn (Builder $open) => $open->where('status', '!=', AgreementDeliverable::ACCEPTED))
                ->with(['payee:id,name', 'deliverables' => fn ($open) => $open->where('status', '!=', AgreementDeliverable::ACCEPTED)->with('file')])
                ->oldest('id')->get()
                ->map(fn (Agreement $agreement): array => [
                    ...$agreement->only(['id', 'name', 'status']),
                    'payee' => $agreement->payee?->name,
                    'deliverables' => $agreement->deliverables->map->toRow()->all(),
                ]),
            'databases' => Inertia::defer(fn (): array => $databases->compare($release), rescue: true),
            'genreOptions' => Options::genres(),
            'fileKinds' => array_map(fn (ReleaseFileKind $kind): array => ['value' => $kind->value, 'label' => $kind->label()], ReleaseFileKind::cases()),
            'maxUploadMegabytes' => (int) floor(config('royalties.uploads.max_kilobytes') / 1024),
        ]);
    }

    public function edit(Request $request, Release $release): Response
    {
        $release->load(['tracks', 'artists:id,name']);

        return Inertia::render('releases/form', [
            'returnTo' => ReturnTo::path($request->query('return_to')),
            'release' => [
                ...$release->only([
                    'id', 'name', 'artist_id', 'catalog_number', 'upc', 'spotify_id', 'discogs_id', 'accounts_mechanicals', 'mechanicals_rate',
                    'ppd_rate', 'reserves_rate', 'notes', 'version', 'genre', 'subgenre', 'language', 'explicit', 'p_line', 'c_line', 'press_release',
                    'key_facts', 'todo', 'files_url', 'ai_artwork', 'pressing_quantity',
                ]),
                'released_on' => $release->released_on?->toDateString(),
                'original_released_on' => $release->original_released_on?->toDateString(),
                'preorder_on' => $release->preorder_on?->toDateString(),
                'status' => $release->status->value,
                'release_type' => $release->release_type?->value,
                'blocked_services' => $release->blocked_services ?? [],
                'blocked_territories' => $release->blocked_territories ?? [],
                'artists' => $release->artists->map(fn (Artist $artist): array => ['artist_id' => $artist->id, 'role' => $artist->pivot->role])->values(),
                'tracks' => $release->tracks->sortBy([['disc_number', 'asc'], ['track_number', 'asc'], ['id', 'asc']])->values()
                    ->map->only(['id', 'name', 'artist_id', 'contract_id', 'isrc', 'iswc', 'track_number', 'duration', 'version']),
            ],
            ...$this->options(),
        ]);
    }

    public function update(ReleaseRequest $request, Release $release): RedirectResponse
    {
        DB::transaction(function () use ($request, $release): void {
            $release->update($this->attributes($request));
            $this->syncArtists($release, $request);
            $this->syncTracks($release, $request);
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Release saved.')]);

        return redirect(ReturnTo::from($request, route('releases.show', $release)));
    }

    /**
     * Write one contract on the tracks of a release. Without "replace" it
     * only fills the tracks that have none; with it, every track gets it,
     * and no contract clears them all.
     */
    public function contract(ReleaseContractRequest $request, Release $release): RedirectResponse
    {
        $contractId = $request->validated('contract_id');
        $tracks = $release->tracks()->get();
        $set = $request->boolean('replace') ? $tracks : $tracks->whereNull('contract_id');

        Track::query()->whereKey($set->modelKeys())->update(['contract_id' => $contractId]);

        $message = $contractId === null
            ? trans_choice(':count track now has no contract.|:count tracks now have no contract.', $set->count())
            : trans_choice('Contract set on :count track.|Contract set on :count tracks.', $set->count());
        $kept = $tracks->count() - $set->count();

        Inertia::flash('toast', ['type' => 'success', 'message' => $kept > 0 ? $message.' '.trans_choice(':count track kept its own.|:count tracks kept their own.', $kept) : $message]);

        return back();
    }

    /**
     * Write the AI declarations on the tracks of a release. A declaration
     * left empty is not touched; without "replace" one only fills the
     * tracks that have not declared it yet.
     */
    public function ai(ReleaseAiRequest $request, Release $release): RedirectResponse
    {
        $tracks = $release->tracks()->get();
        $changed = [];

        foreach (['ai_recording', 'ai_composition', 'ai_lyrics'] as $field) {
            $value = $request->validated($field);

            if ($value === null) {
                continue;
            }

            $set = $request->boolean('replace') ? $tracks : $tracks->whereNull($field);
            Track::query()->whereKey($set->modelKeys())->update([$field => $value]);
            $changed = [...$changed, ...$set->modelKeys()];
        }

        $count = count(array_unique($changed));

        Inertia::flash('toast', ['type' => 'success', 'message' => trans_choice('AI declarations set on :count track.|AI declarations set on :count tracks.', $count)]);

        return back();
    }

    public function destroy(Release $release): RedirectResponse
    {
        $release->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Release deleted. Its transactions are kept and now unassigned.')]);

        return to_route('releases.index');
    }

    /**
     * @return array<string, mixed>
     */
    private function attributes(ReleaseRequest $request): array
    {
        $attributes = $request->safe()->except(['tracks', 'artists']);

        if (array_key_exists('upc', $attributes)) {
            $attributes['upc'] = Identifiers::upc($attributes['upc']);
        }

        return $attributes;
    }

    /**
     * Replace the additional artist credits when the form sent them.
     */
    private function syncArtists(Release $release, ReleaseRequest $request): void
    {
        if ($request->has('artists')) {
            ArtistCredits::sync($release, $request->validated('artists', []));
        }
    }

    /**
     * Update, create and remove tracks to match the submitted rows.
     */
    private function syncTracks(Release $release, ReleaseRequest $request): void
    {
        if (! $request->has('tracks')) {
            return;
        }

        $kept = [];

        foreach ($request->validated('tracks', []) as $index => $row) {
            $attributes = [
                'name' => $row['name'],
                'artist_id' => $row['artist_id'] ?? null,
                'contract_id' => $row['contract_id'] ?? null,
                'isrc' => Identifiers::isrc($row['isrc'] ?? null),
                'iswc' => $row['iswc'] ?? null,
                'duration' => $row['duration'] ?? null,
            ];

            // The release form does not edit a track's version; leaving it out must not clear it.
            if (array_key_exists('version', $row)) {
                $attributes['version'] = $row['version'];
            }

            $track = isset($row['id']) ? $release->tracks()->whereKey($row['id'])->first() : null;
            $sameRecording = $attributes['isrc'] === null ? null : Track::query()->where('isrc', $attributes['isrc'])->when($track, fn ($query) => $query->whereKeyNot($track->id))->first();

            if ($track && $sameRecording) {
                throw ValidationException::withMessages(["tracks.{$index}.isrc" => __('Another track already has this ISRC: :name. Remove this row and add a new one with the ISRC to put that track on this release.', ['name' => $sameRecording->name])]);
            }

            if ($track) {
                $track->update($attributes);
            } elseif ($sameRecording) {
                // A recording is one track: a new row with a known ISRC puts that track on this release too. It keeps its own details.
                $track = $sameRecording;
                $track->addAlias($row['name']);
            } else {
                $track = Track::query()->create([...$attributes, 'label_id' => $release->label_id, 'release_id' => $release->id]);
            }

            $track->putOn($release->id, $row['track_number'] ?? null);
            $kept[] = $track->id;
        }

        $release->tracks()->whereNotIn('tracks.id', $kept)->get()->each(fn (Track $track) => $track->takeOff($release->id));
    }

    /**
     * @return array<string, mixed>
     */
    private function options(): array
    {
        return [
            'statusOptions' => array_map(fn (ReleaseStatus $status): array => ['value' => $status->value, 'label' => $status->label()], ReleaseStatus::cases()),
            'typeOptions' => array_map(fn (ReleaseType $type): array => ['value' => $type->value, 'label' => $type->label()], ReleaseType::cases()),
            // The genres a distributor takes are suggested; without one the field is free text.
            'genreOptions' => Options::genres(),
            'roleOptions' => array_map(fn (ArtistRole $role): array => ['value' => $role->value, 'label' => $role->label()], ArtistRole::cases()),
        ];
    }
}
