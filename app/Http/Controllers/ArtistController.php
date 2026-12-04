<?php

namespace App\Http\Controllers;

use App\Enums\ArtistFileKind;
use App\Enums\TransactionType;
use App\Http\Requests\ArtistProfileRequest;
use App\Http\Requests\ArtistRequest;
use App\Models\Artist;
use App\Models\Contract;
use App\Models\ContractSplit;
use App\Models\PlayCount;
use App\Models\Release;
use App\Models\Track;
use App\Models\Transaction;
use App\Services\Releases\PlayableAudio;
use App\Services\Reports\IncomeReport;
use App\Services\Website\ArtistProfile;
use App\Support\CollectionPage;
use App\Support\Decimal;
use App\Support\Filters;
use App\Support\PageSize;
use App\Support\ReturnTo;
use App\Support\Sorting;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class ArtistController extends Controller
{
    public function index(Request $request): Response
    {
        $sorting = Sorting::for($request, [
            'name' => 'name',
            'releases_count' => 'releases_count',
            'tracks_count' => 'tracks_count',
            'notes' => Sorting::nullsLast('notes'),
        ], fn (Builder $query) => $query->orderBy('name'));

        $onTrack = fn ($query) => $query
            ->whereColumn('tracks.artist_id', 'artists.id')
            ->orWhereExists(fn ($query) => $query->from('artist_track')
                ->whereColumn('artist_track.track_id', 'tracks.id')->whereColumn('artist_track.artist_id', 'artists.id'));

        $artists = Artist::query()
            ->with(['aliasOf:id,name', 'aliases:id,alias_of_id,name'])
            // An alias is listed with its artist; on its own only when asked for.
            ->unless($request->boolean('aliases'), fn ($query) => $query->whereNull('alias_of_id'))
            ->withCount('aliases')
            // Releases and tracks the artist is on in any role, as on the artist's own page.
            ->selectSub(Release::query()->selectRaw('count(*)')->where(fn ($query) => $query
                ->whereColumn('releases.artist_id', 'artists.id')
                ->orWhereExists(fn ($query) => $query->from('artist_release')
                    ->whereColumn('artist_release.release_id', 'releases.id')->whereColumn('artist_release.artist_id', 'artists.id'))
                ->orWhereExists(fn ($query) => $query->from('tracks')->join('release_track', 'release_track.track_id', '=', 'tracks.id')->whereColumn('release_track.release_id', 'releases.id')->where($onTrack))), 'releases_count')
            ->selectSub(Track::query()->selectRaw('count(*)')->where($onTrack), 'tracks_count')
            ->when(trim(Filters::text($request, 'search')), fn ($query, string $search) => $query->where(fn ($query) => $query
                ->where('name', 'like', "%{$search}%")->orWhereHas('aliases', fn ($query) => $query->where('name', 'like', "%{$search}%"))))
            ->tap($sorting)
            ->paginate(PageSize::MAIN)
            ->withQueryString()
            ->through(fn (Artist $artist): array => [
                ...$artist->only(['id', 'name', 'alias_of_id', 'spotify_id', 'discogs_search_name', 'notes', 'releases_count', 'tracks_count', 'aliases_count']),
                'alias_of' => $artist->aliasOf?->name,
                'aliases' => $artist->aliases->sortBy('name')->pluck('name')->values(),
            ]);

        return Inertia::render('artists/index', [
            'artists' => $artists,
            'filters' => ['search' => Filters::text($request, 'search'), 'aliases' => $request->boolean('aliases'), ...$sorting->toArray()],
        ]);
    }

    /**
     * The releases and tracks of one artist, and where the tracks were played.
     */
    public function show(Request $request, Artist $artist): Response
    {
        $tracks = $artist->tracksInAnyRole()->with(['release:id,name', 'releases:id,name'])->withCount('airplays')->orderBy('name')->get();
        $releases = $artist->releasesInAnyRole()->orderByDesc('released_on')->orderBy('name')->get(['id', 'name', 'catalog_number', 'released_on', 'artist_id']);
        $own = $releases->filter(fn (Release $release): bool => $release->artist_id === $artist->id || $release->artists->contains($artist))->modelKeys();
        $contracts = Contract::query()->with('splits.payee:id,name')->orderBy('name')
            ->findMany($tracks->pluck('contract_id')->filter()->unique());

        // Everything booked on the artist's releases, plus what their tracks earned on releases
        // of others, such as compilations. Each transaction counts once.
        $booked = fn () => Transaction::query()->where(fn ($query) => $query
            ->whereIn('release_id', $own)->orWhereIn('track_id', $tracks->modelKeys()));
        $byType = $booked()->selectRaw('type, SUM(converted_total) as total, SUM(quantity) as quantity, COUNT(*) as transactions')
            ->groupBy('type')->toBase()->get()->keyBy('type');
        $incomeByRelease = Transaction::query()->where('type', TransactionType::Income)->whereIn('release_id', $own)
            ->selectRaw('release_id, SUM(converted_total) as total')->groupBy('release_id')->toBase()->pluck('total', 'release_id');
        $incomeOfTracksByRelease = Transaction::query()->where('type', TransactionType::Income)->whereIn('track_id', $tracks->modelKeys())
            ->selectRaw('release_id, SUM(converted_total) as total')->groupBy('release_id')->toBase()->pluck('total', 'release_id');
        $incomeByTrack = Transaction::query()->where('type', TransactionType::Income)->whereIn('track_id', $tracks->modelKeys())
            ->selectRaw('track_id, SUM(converted_total) as total')->groupBy('track_id')->toBase()->pluck('total', 'track_id');
        $income = Decimal::parse($byType['income']->total ?? 0) ?? '0';
        $expense = Decimal::parse($byType['expense']->total ?? 0) ?? '0';

        $releaseRows = $releases->toBase()->map(fn (Release $release): array => [
            ...$release->only(['id', 'name', 'catalog_number']),
            'released_on' => $release->released_on?->toDateString(),
            // On a release of others: what the artist's tracks on it earned.
            'income' => in_array($release->id, $own, true)
                ? Decimal::parse($incomeByRelease[$release->id] ?? 0) ?? '0'
                : Decimal::parse($incomeOfTracksByRelease[$release->id] ?? 0) ?? '0',
        ]);
        $releasePage = CollectionPage::of($releaseRows, $request, ['name', 'catalog_number', 'released_on', 'income'], 'releases');
        $albums = PlayableAudio::albums($releases->whereIn('id', $releasePage['page']->pluck('id')));
        $releasePage['page']->through(fn (array $row): array => [...$row, 'player_tracks' => $albums[$row['id']]]);
        // The other pages of a list open on the tab the list is on: releases on the first, which the address leaves out.
        $releasePage['page']->appends('tab', null);

        // Tracks of one ISRC that were not merged are listed once.
        $trackRows = $tracks->toBase()->groupBy(fn (Track $track): string => $track->isrc ?? "track {$track->id}")->values()
            ->map(fn (Collection $entries): array => [
                ...$entries->first()->only(['id', 'name', 'isrc']),
                'releases' => $entries->flatMap(fn (Track $track) => $track->releases)->unique('id')->values()->map(fn (Release $release): array => ['id' => $release->id, 'name' => $release->name]),
                'release' => $entries->map(fn (Track $track): ?string => $track->release?->name)->filter()->first(),
                'airplays_count' => (int) $entries->sum('airplays_count'),
                'income' => $entries->reduce(fn (string $sum, Track $track): string => Decimal::add($sum, Decimal::parse($incomeByTrack[$track->id] ?? 0) ?? '0'), '0'),
            ]);
        $trackPage = CollectionPage::of($trackRows, $request, ['name', 'release', 'isrc', 'airplays_count', 'income'], 'tracks');
        $trackPage['page']->appends('tab', 'tracks');

        return Inertia::render('artists/show', [
            'artist' => [
                ...$artist->only(['id', 'name', 'alias_of_id', 'spotify_id', 'discogs_search_name', 'notes']),
                'releases_count' => $releases->count(),
                'tracks_count' => $trackRows->count(),
                'image_url' => ArtistImageController::url($artist),
                'alias_of' => $artist->aliasOf?->only(['id', 'name']),
                'aliases' => $artist->aliases()->orderBy('name')->get(['id', 'name'])->map->only(['id', 'name']),
            ],
            'totals' => [
                'income' => $income,
                'expense' => $expense,
                'net' => Decimal::add($income, $expense),
                'units' => Decimal::parse($byType['income']->quantity ?? 0) ?? '0',
                'transactions' => (int) $byType->sum('transactions'),
                'airplays' => (int) $tracks->sum('airplays_count'),
            ],
            'incomeByRelease' => $releaseRows->filter(fn (array $row): bool => (float) $row['income'] > 0)
                ->map(fn (array $row): array => ['name' => $row['name'], 'income' => $row['income']])->values(),
            'releases' => $releasePage['page'],
            'report' => IncomeReport::of($booked(), PlayCount::query()->whereIn('track_id', $tracks->modelKeys())),
            'movers' => IncomeReport::movers($booked(), 'release_id'),
            'contracts' => $contracts->map(fn (Contract $contract): array => [
                ...$contract->only(['id', 'name']),
                'splits' => $contract->splits->map(fn (ContractSplit $split): array => [
                    'payee' => $split->payee?->only(['id', 'name']),
                    'split_amount' => $split->split_amount,
                ])->values(),
            ])->values(),
            'tracks' => $trackPage['page'],
            'profile' => [
                ...$artist->only(['slug', 'on_roster', 'bio', 'booking_contact', 'booking_email', 'promo_email']),
                // As typed, with the name of the place each leads to: what stands in for an empty text.
                'links' => array_map(fn (array $link): array => ['label' => $link['label'] ?? null, 'url' => $link['url'], 'place' => ArtistProfile::placeOf($link['url'])[1]], $artist->links ?? []),
            ],
            'files' => ArtistFileController::props($artist),
            'coverFiles' => ArtistImageController::covers($artist),
            'fileKinds' => array_map(fn (ArtistFileKind $kind): array => ['value' => $kind->value, 'label' => $kind->label()], ArtistFileKind::cases()),
            'maxUploadMegabytes' => (int) round(config('royalties.uploads.max_kilobytes') / 1024),
            // The tab that is open, kept through sorting, paging and saving.
            'filters' => [...$releasePage['filters'], ...$trackPage['filters'], 'tab' => Filters::text($request, 'tab') ?: null],
        ]);
    }

    public function store(ArtistRequest $request): RedirectResponse
    {
        Artist::query()->create($request->safe()->except('move_credits'));

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Artist created.')]);

        return back();
    }

    public function update(ArtistRequest $request, Artist $artist): RedirectResponse
    {
        $artist->update($request->safe()->except('move_credits'));

        if ($request->boolean('move_credits') && $artist->alias_of_id !== null) {
            $this->moveCredits($artist, $artist->alias_of_id);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Artist saved.')]);

        return back();
    }

    /**
     * Save what a website shows about the artist.
     */
    public function profile(ArtistProfileRequest $request, Artist $artist): RedirectResponse
    {
        $artist->update($request->validated());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Profile saved.')]);

        return back();
    }

    /**
     * Give the main artist everything the alias is on: its releases and tracks as main artist and its further credits.
     * A credit the main artist already has in the same role is not doubled.
     */
    private function moveCredits(Artist $alias, int $mainId): void
    {
        DB::transaction(function () use ($alias, $mainId): void {
            Release::query()->where('artist_id', $alias->id)->update(['artist_id' => $mainId]);
            Track::query()->where('artist_id', $alias->id)->update(['artist_id' => $mainId]);

            foreach (['artist_release' => 'release_id', 'artist_track' => 'track_id'] as $table => $owner) {
                DB::table($table)->where('artist_id', $alias->id)
                    ->whereExists(fn ($query) => $query->from("{$table} as main")->whereColumn("main.{$owner}", "{$table}.{$owner}")->whereColumn('main.role', "{$table}.role")->where('main.artist_id', $mainId))
                    ->delete();
                DB::table($table)->where('artist_id', $alias->id)->update(['artist_id' => $mainId]);
            }
        });
    }

    public function destroy(Request $request, Artist $artist): RedirectResponse
    {
        $artist->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Artist deleted.')]);

        return ReturnTo::afterDelete($request, route('artists.show', $artist->id), route('artists.index'));
    }
}
