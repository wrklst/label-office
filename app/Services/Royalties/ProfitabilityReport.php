<?php

namespace App\Services\Royalties;

use App\Models\Label;
use App\Models\Release;
use App\Models\Transaction;
use App\Services\Reports\IncomeReport;
use App\Support\Decimal;
use App\Support\Formats;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * Shows what the label itself is left with per release.
 *
 * - Income and recoupable expenses form the net that is split with payees,
 *   using the same contract and territory rules as the royalty calculator.
 * - Label costs are expenses that are not recoupable: the label bears them
 *   alone, so they lower the label result but not the payee share.
 * - Label result = net − payee share + label costs (costs are negative).
 * - Label costs without a release (subscriptions, admin) are listed as
 *   "Overheads".
 * - Advances are transfers given to payees. They are prepaid royalties, not
 *   costs, and are listed for information only.
 * - Transactions without a converted amount are left out and counted.
 * - A release with a pressing quantity says how many of its copies the
 *   statements paid for and at how many it breaks even; see copies().
 *
 * @phpstan-import-type Split from SplitResolver
 * @phpstan-import-type TransferRow from RoyaltyCalculator
 *
 * @phpstan-type Figures array{
 *     income: numeric-string,
 *     expense: numeric-string,
 *     net: numeric-string,
 *     payee_share: numeric-string,
 *     label_costs: numeric-string,
 *     label_result: numeric-string,
 *     margin: numeric-string|null,
 *     advances: numeric-string
 * }
 * @phpstan-type ReleaseRow array{
 *     release_id: int|null,
 *     release_name: string,
 *     catalog_number: string|null,
 *     artist_name: string|null,
 *     artist_id: int|null,
 *     income: numeric-string,
 *     expense: numeric-string,
 *     net: numeric-string,
 *     payee_share: numeric-string,
 *     label_costs: numeric-string,
 *     label_result: numeric-string,
 *     margin: numeric-string|null,
 *     advances: numeric-string,
 *     copies: Copies|null
 * }
 * @phpstan-type Copies array{pressed: int, sold: float, covered: bool, break_even: int|null}
 * @phpstan-type Sums array{
 *     income: numeric-string,
 *     expense: numeric-string,
 *     payee_share: numeric-string,
 *     label_costs: numeric-string,
 *     advances: numeric-string
 * }
 * @phpstan-type ActivityRow array{
 *     contract_id: int|null,
 *     release_id: int|null,
 *     type: string,
 *     recoupable: int|bool|string,
 *     region: string|null,
 *     total: int|float|string|null,
 *     track_id?: int|null,
 *     month?: string|null,
 *     paid_on?: string|null
 * }
 * @phpstan-type Share array{release_id: int|null, track_id: int|null, month: string|null, payee_share: numeric-string, still_owed: numeric-string}
 * @phpstan-type AdvanceRow array{release_id: int|null, total: int|float|string|null}
 * @phpstan-type Report array{
 *     currency: string,
 *     rows: list<ReleaseRow>,
 *     totals: Figures,
 *     unconverted: int
 * }
 */
class ProfitabilityReport
{
    public const string UNASSIGNED = 'Not assigned to a release';

    public const string OVERHEADS = 'Overheads';

    /** Row key for label costs that belong to no release. */
    private const int OVERHEAD_KEY = -1;

    private const string RESOLVED_CONTRACT = 'COALESCE(t.contract_id, i.contract_id, tr.contract_id)';

    public function __construct(private readonly SplitResolver $splitResolver, private readonly RoyaltyCalculator $calculator) {}

    /**
     * @param  string|null  $from  First day counted, or null for no lower bound.
     * @param  string|null  $to  Last day counted, or null for no upper bound.
     * @param  bool  $byPaidDate  Apply the range to the paid date instead of the sale date.
     * @param  int|null  $artistId  Only releases of this artist.
     * @return Report
     */
    public function forLabel(Label $label, ?string $from = null, ?string $to = null, bool $byPaidDate = false, ?int $artistId = null): array
    {
        $splits = $this->splitResolver->forLabel($label->id);
        $scope = fn (): Builder => $this->scope($label->id, $from, $to, $byPaidDate, $artistId);

        $releases = [];

        foreach ($this->activity($scope(), self::usesTerritories($splits), $label->id) as $row) {
            $isLabelCost = $row['type'] === 'expense' && ! $row['recoupable'];
            $key = $row['release_id'] ?? ($isLabelCost ? self::OVERHEAD_KEY : 0);
            $releases[$key] ??= $this->emptySums();
            $amount = Decimal::parse($row['total']) ?? '0';

            if ($isLabelCost) {
                $releases[$key]['label_costs'] = Decimal::add($releases[$key]['label_costs'], $amount);

                continue;
            }

            $column = $row['type'] === 'income' ? 'income' : 'expense';
            $releases[$key][$column] = Decimal::add($releases[$key][$column], $amount);
            $releases[$key]['payee_share'] = Decimal::add($releases[$key]['payee_share'], self::payeeShare($splits, $row['contract_id'], $row['region'], $amount));
        }

        foreach ($this->advances($scope()) as $row) {
            $key = $row['release_id'] ?? 0;
            $releases[$key] ??= $this->emptySums();
            $releases[$key]['advances'] = Decimal::add($releases[$key]['advances'], Decimal::parse($row['total']) ?? '0');
        }

        $catalog = Release::query()
            ->withoutGlobalScope('label')
            ->where('label_id', $label->id)
            ->whereIn('id', array_keys($releases))
            ->with(['artist' => fn ($query) => $query->withoutGlobalScope('label')])
            ->get()
            ->keyBy('id');
        $sold = $this->copiesSold($scope(), $catalog->filter(fn (Release $release): bool => $release->pressing_quantity !== null)->modelKeys());

        $rows = [];
        $unassigned = null;
        $overheads = null;
        $totals = $this->emptySums();

        foreach ($releases as $releaseId => $sums) {
            foreach ($sums as $column => $value) {
                $totals[$column] = Decimal::add($totals[$column], $value);
            }

            if ($releaseId === self::OVERHEAD_KEY) {
                $overheads = ['release_id' => null, 'release_name' => self::OVERHEADS, 'catalog_number' => null, 'artist_name' => null, 'artist_id' => null, ...$this->figures($sums), 'copies' => null];

                continue;
            }

            if ($releaseId === 0) {
                $unassigned = ['release_id' => null, 'release_name' => self::UNASSIGNED, 'catalog_number' => null, 'artist_name' => null, 'artist_id' => null, ...$this->figures($sums), 'copies' => null];

                continue;
            }

            $release = $catalog->get($releaseId);
            $figures = $this->figures($sums);

            $rows[] = [
                'release_id' => $releaseId,
                'release_name' => $release->name ?? 'Unknown release',
                'catalog_number' => $release?->catalog_number,
                'artist_name' => $release?->artist?->name,
                'artist_id' => $release?->artist?->id,
                ...$figures,
                'copies' => $release?->pressing_quantity === null ? null : self::copies($release->pressing_quantity, $sold[$releaseId] ?? null, $figures),
            ];
        }

        usort($rows, fn (array $a, array $b): int => Decimal::cmp($b['label_result'], $a['label_result']) ?: strcasecmp($a['release_name'], $b['release_name']));

        if ($unassigned !== null) {
            $rows[] = $unassigned;
        }

        if ($overheads !== null) {
            $rows[] = $overheads;
        }

        return [
            'currency' => $label->currency,
            'rows' => $rows,
            'totals' => $this->figures($totals),
            'unconverted' => $scope()->whereNull('t.converted_total')->count(),
        ];
    }

    /**
     * What the payees get of a selection of transactions, by release,
     * track and month, under the same contract, territory and release
     * rules as forLabel(), and what of it is still owed to them. Costs
     * the label bears alone have no share and are left out; what the
     * label keeps of a row is its net less the share.
     *
     * What a payee is owed beyond their earnings, such as an opening
     * balance or money they paid back, is a transfer to them: what is
     * still owed of it is on the release and the month of the transfer,
     * with no share beside it.
     *
     * @param  EloquentBuilder<Transaction>  $transactions
     * @param  'timestamp'|'paid_timestamp'  $dateColumn
     * @return list<Share>
     */
    public function shares(Label $label, EloquentBuilder $transactions, string $dateColumn = 'timestamp'): array
    {
        $splits = $this->splitResolver->forLabel($label->id);
        $transfers = iterator_to_array($this->calculator->transfers($label->id), false);
        $unpaid = $this->unpaid($label->id, $splits, $transfers);
        $zero = Decimal::add('0', '0');
        $shares = [];

        foreach ($this->activity($this->shared($label->id, $transactions), self::usesTerritories($splits), $label->id, IncomeReport::month("t.{$dateColumn}"), true) as $row) {
            $track = $row['track_id'] ?? null;
            $month = $row['month'] ?? null;
            $key = "{$row['release_id']} {$track} {$month}";
            $shares[$key] ??= ['release_id' => $row['release_id'], 'track_id' => $track, 'month' => $month, 'payee_share' => $zero, 'still_owed' => $zero];

            foreach (self::applying($splits, $row['contract_id'], $row['region']) as $split) {
                $part = Decimal::mul(Decimal::parse($row['total']) ?? '0', $split['fraction']);
                $shares[$key]['payee_share'] = Decimal::add($shares[$key]['payee_share'], $part);

                if ($row['type'] === 'income') {
                    // A line without a paid date has no day here: the label has not had the money, so none of it is owed.
                    $shares[$key]['still_owed'] = Decimal::add($shares[$key]['still_owed'], Decimal::mul($part, $unpaid[self::ledger($split['payee_id'], $split['ledger_id'])][$row['paid_on'] ?? ''] ?? '0'));
                }
            }
        }

        $beyond = array_filter($transfers, fn (array $transfer): bool => Decimal::isPositive(Decimal::parse($transfer['converted_total']) ?? '0'));
        $months = $beyond === [] ? [] : $transactions->clone()->where('type', 'transfer')->toBase()
            ->selectRaw('transactions.id, '.IncomeReport::month("transactions.{$dateColumn}").' as month')->pluck('month', 'id')->all();

        foreach ($beyond as $transfer) {
            if (! array_key_exists($transfer['id'], $months)) {
                continue;
            }

            $month = $months[$transfer['id']];
            $key = "{$transfer['release_id']}  {$month}";
            $shares[$key] ??= ['release_id' => $transfer['release_id'], 'track_id' => null, 'month' => $month, 'payee_share' => $zero, 'still_owed' => $zero];
            $ledger = self::ledger($transfer['payee_id'], RoyaltyCalculator::ledgerOf($splits, $transfer));
            $shares[$key]['still_owed'] = Decimal::add($shares[$key]['still_owed'], Decimal::mul(Decimal::parse($transfer['converted_total']) ?? '0', $unpaid[$ledger][substr($transfer['paid_timestamp'], 0, 10)] ?? '0'));
        }

        return array_values($shares);
    }

    /**
     * What part of what a ledger took in on a day is still owed to its
     * payee, from 0 to 1, by ledger and by the day the money was paid.
     *
     * A ledger takes what its payee earns, and what they are owed
     * beyond that: an opening balance, or money they paid back. Advances
     * and other transfers given, the payee's part of recoupable expenses
     * and the payouts are set against that, the earliest day first: that
     * is how a balance carries from period to period on the statements.
     * So what every ledger took in adds up to what it is owed, and to
     * nothing while it is unrecouped. A line without a paid date is not
     * in here: it is in no period until the label has the money, so it
     * is neither owed nor does it recoup anything.
     *
     * @param  array<int, array<int, Split>>  $splits
     * @param  list<TransferRow>  $transfers
     * @return array<string, array<string, numeric-string>>
     */
    private function unpaid(int $labelId, array $splits, array $transfers): array
    {
        $taken = [];
        $settled = [];
        $zero = Decimal::add('0', '0');

        foreach ($this->parted($this->paidLines($labelId, self::usesTerritories($splits)), $labelId) as $row) {
            foreach (self::applying($splits, $row['contract_id'], $row['region']) as $split) {
                $ledger = self::ledger($split['payee_id'], $split['ledger_id']);
                $part = Decimal::mul(Decimal::parse($row['total']) ?? '0', $split['fraction']);

                if ($row['type'] === 'income') {
                    $taken[$ledger][$row['paid_on'] ?? ''] = Decimal::add($taken[$ledger][$row['paid_on'] ?? ''] ?? $zero, $part);
                } else {
                    $settled[$ledger] = Decimal::sub($settled[$ledger] ?? $zero, $part);
                }
            }
        }

        foreach ($transfers as $transfer) {
            $ledger = self::ledger($transfer['payee_id'], RoyaltyCalculator::ledgerOf($splits, $transfer));
            $amount = Decimal::parse($transfer['converted_total']) ?? '0';

            if (Decimal::isPositive($amount)) {
                $day = substr($transfer['paid_timestamp'], 0, 10);
                $taken[$ledger][$day] = Decimal::add($taken[$ledger][$day] ?? $zero, $amount);
            } else {
                $settled[$ledger] = Decimal::sub($settled[$ledger] ?? $zero, $amount);
            }
        }

        $payouts = DB::table('payout_allocations as a')->join('payouts as p', 'p.id', '=', 'a.payout_id')
            ->where('p.label_id', $labelId)->get(['p.payee_id', 'a.ledger_id', 'a.amount']);

        foreach ($payouts as $payout) {
            $ledger = self::ledger((int) $payout->payee_id, $payout->ledger_id === null ? null : (int) $payout->ledger_id);
            $settled[$ledger] = Decimal::add($settled[$ledger] ?? $zero, Decimal::parse($payout->amount) ?? '0');
        }

        $unpaid = [];

        foreach ($taken as $ledger => $days) {
            ksort($days);
            // A day that took more back than it brought in is set against the others like an expense.
            $open = array_reduce($days, fn (string $sum, string $day): string => Decimal::isPositive($day) ? $sum : Decimal::sub($sum, $day), $settled[$ledger] ?? $zero);

            // First in, first out by the day: what reached the label on one day is paid at one rate.
            foreach ($days as $day => $sum) {
                $covered = Decimal::isPositive($sum) ? Decimal::max($zero, Decimal::min($open, $sum)) : $zero;
                $open = Decimal::sub($open, $covered);
                $unpaid[$ledger][$day] = Decimal::isPositive($sum) ? Decimal::div(Decimal::sub($sum, $covered), $sum) : $zero;
            }
        }

        return $unpaid;
    }

    /**
     * The paid lines of the label that are split with payees, summed as
     * far as a ledger needs them and by the day they were paid.
     *
     * Reading them goes through every line of the label, with every
     * report that says what is still owed, so they are kept between
     * requests, beside the state of what they are read from: the lines,
     * and the items and tracks a line takes its contract from. The
     * splits, the transfers and the payouts are few and read each time.
     * They are kept as plain arrays: the cache gives no objects back.
     *
     * @return list<array<string, mixed>>
     */
    private function paidLines(int $labelId, bool $withRegion): array
    {
        $of = fn (string $table): string => implode(' ', (array) DB::table($table)->where('label_id', $labelId)->selectRaw('COUNT(*) as entries, MAX(id) as newest, MAX(updated_at) as changed')->first());
        $state = implode(' | ', [$of('transactions'), $of('items'), $of('tracks'), $withRegion ? 'by country' : 'everywhere']);
        $kept = Cache::get($key = "paid-lines:{$labelId}");

        if (is_array($kept) && ($kept['state'] ?? null) === $state) {
            return $kept['rows'];
        }

        $rows = $this->sums($this->shared($labelId)->whereNotNull('t.paid_timestamp'), $withRegion, null, true);
        // ponytail: a line changed without its updated_at, by a raw update, keeps the state; ten minutes later the lines are read anew.
        Cache::put($key, ['state' => $state, 'rows' => $rows], 600);

        return $rows;
    }

    /**
     * The name a ledger of a payee goes by here; the primary one has no id.
     */
    private static function ledger(int $payeeId, ?int $ledgerId): string
    {
        return "{$payeeId} {$ledgerId}";
    }

    /**
     * @param  array<int, array<int, Split>>  $splits
     */
    private static function usesTerritories(array $splits): bool
    {
        return collect($splits)->flatten(1)->contains(fn (array $split): bool => $split['countries'] !== null);
    }

    /**
     * The splits of a contract that apply in a country.
     *
     * @param  array<int, array<int, Split>>  $splits
     * @return list<Split>
     */
    private static function applying(array $splits, ?int $contractId, ?string $region): array
    {
        return array_values(array_filter($splits[$contractId ?? 0] ?? [], fn (array $split): bool => $split['countries'] === null || in_array($region, $split['countries'], true)));
    }

    /**
     * The part of an amount the payees of a contract get in a country.
     *
     * @param  array<int, array<int, Split>>  $splits
     * @param  numeric-string  $amount
     * @return numeric-string
     */
    private static function payeeShare(array $splits, ?int $contractId, ?string $region, string $amount): string
    {
        return array_reduce(self::applying($splits, $contractId, $region), fn (string $share, array $split): string => Decimal::add($share, Decimal::mul($amount, $split['fraction'])), Decimal::add('0', '0'));
    }

    /**
     * @return Sums
     */
    private function emptySums(): array
    {
        $zero = Decimal::add('0', '0');

        return ['income' => $zero, 'expense' => $zero, 'payee_share' => $zero, 'label_costs' => $zero, 'advances' => $zero];
    }

    /**
     * @param  Sums  $sums
     * @return Figures
     */
    private function figures(array $sums): array
    {
        $net = Decimal::add($sums['income'], $sums['expense']);
        $result = Decimal::add(Decimal::sub($net, $sums['payee_share']), $sums['label_costs']);

        return [
            'income' => $sums['income'],
            'expense' => $sums['expense'],
            'net' => $net,
            'payee_share' => $sums['payee_share'],
            'label_costs' => $sums['label_costs'],
            'label_result' => $result,
            'margin' => Decimal::isZero($sums['income']) ? null : Decimal::div($result, $sums['income']),
            'advances' => $sums['advances'],
        ];
    }

    /**
     * Every transaction of the label inside the date range and artist filter.
     */
    private function scope(int $labelId, ?string $from, ?string $to, bool $byPaidDate, ?int $artistId): Builder
    {
        $dateColumn = $byPaidDate ? 't.paid_timestamp' : 't.timestamp';

        return $this->lines($labelId)
            ->leftJoin('releases as r', 'r.id', '=', 't.release_id')
            ->when($from !== null, fn (Builder $query) => $query->where($dateColumn, '>=', $from))
            ->when($to !== null, fn (Builder $query) => $query->where($dateColumn, '<=', $to))
            ->when($artistId !== null, fn (Builder $query) => $query->where('r.artist_id', $artistId));
    }

    /**
     * The lines of the label that are split with payees: its income and the expenses set against it.
     *
     * @param  EloquentBuilder<Transaction>|null  $among  Only the lines of this selection.
     */
    private function shared(int $labelId, ?EloquentBuilder $among = null): Builder
    {
        return $this->lines($labelId, $among)->where(fn (Builder $shared) => $shared->where('t.type', 'income')->orWhere('t.recoupable', true));
    }

    /**
     * Every transaction of the label, with what its contract is read from.
     *
     * A selection is read as the table itself, which the database folds
     * into the one query: asked for by id in a sub-select, it read every
     * line of the label first, however few the selection had.
     *
     * @param  EloquentBuilder<Transaction>|null  $among  Only the lines of this selection.
     */
    private function lines(int $labelId, ?EloquentBuilder $among = null): Builder
    {
        return ($among === null ? DB::table('transactions as t') : DB::query()->fromSub($among->clone()->select('transactions.*')->toBase(), 't'))
            ->leftJoin('items as i', 'i.id', '=', 't.item_id')
            ->leftJoin('tracks as tr', 'tr.id', '=', 't.track_id')
            ->where('t.label_id', $labelId);
    }

    /**
     * Income and expenses summed per release, applicable contract and,
     * when territory splits exist, country.
     *
     * @param  literal-string|null  $month  SQL of the month a line falls in: the sums are then kept apart by track and by that month.
     * @param  bool  $byPaidDay  Keep the sums apart by the day they were paid, too.
     * @return iterable<ActivityRow>
     */
    private function activity(Builder $scope, bool $withRegion, int $labelId, ?string $month = null, bool $byPaidDay = false): iterable
    {
        return $this->parted($this->sums($scope, $withRegion, $month, $byPaidDay), $labelId);
    }

    /**
     * The sums of activity() as the database has them, before a sale of
     * a release as a whole is divided among its tracks.
     *
     * @param  literal-string|null  $month
     * @return list<array<string, mixed>>
     */
    private function sums(Builder $scope, bool $withRegion, ?string $month, bool $byPaidDay): array
    {
        $region = $withRegion ? 't.region' : 'NULL';

        return array_values(array_map(fn (stdClass $row): array => (array) $row, $scope
            ->whereIn('t.type', ['income', 'expense'])
            ->whereNotNull('t.converted_total')
            ->selectRaw(self::RESOLVED_CONTRACT." as contract_id, t.release_id, t.type, t.recoupable, {$region} as region, ".ReleaseSales::BOOKED_ON_RELEASE.' as booked_on_release, SUM(t.converted_total) as total')
            ->groupByRaw('1, 2, 3, 4, 5, 6')
            ->when($month !== null, fn (Builder $query) => $query->selectRaw("t.track_id, {$month} as month")->groupByRaw('8, 9'))
            ->when($byPaidDay, fn (Builder $query) => $query->selectRaw('DATE(t.paid_timestamp) as paid_on')->groupByRaw('DATE(t.paid_timestamp)'))
            ->get()->all()));
    }

    /**
     * As on the statements: what is booked on a release as a whole is
     * paid through the contracts of its tracks, each with its part.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return iterable<ActivityRow>
     */
    private function parted(array $rows, int $labelId): iterable
    {
        $releaseSales = new ReleaseSales($labelId);

        foreach ($rows as $row) {
            foreach ($releaseSales->parts($row['contract_id'], $row['release_id'], (bool) $row['booked_on_release']) as [$contractId, $fraction]) {
                yield [
                    'contract_id' => $contractId,
                    'release_id' => $row['release_id'],
                    'type' => $row['type'],
                    'recoupable' => $row['recoupable'],
                    'region' => $row['region'],
                    'total' => ReleaseSales::part($row['total'], $fraction),
                    ...(array_key_exists('month', $row) ? ['track_id' => $row['track_id'], 'month' => $row['month']] : []),
                    ...(array_key_exists('paid_on', $row) ? ['paid_on' => $row['paid_on']] : []),
                ];
            }
        }
    }

    /**
     * The physical copies of these releases the statements paid for in
     * the range: how many, and what they brought. Read for the releases
     * with a pressing quantity only, by their id, so a label that enters
     * none pays nothing for it.
     *
     * @param  array<int, int|string>  $releaseIds
     * @return array<int, array{units: float, total: float}>
     */
    private function copiesSold(Builder $scope, array $releaseIds): array
    {
        if ($releaseIds === []) {
            return [];
        }

        return $scope->where('t.type', 'income')->whereNotNull('t.converted_total')
            ->whereIn('t.release_id', $releaseIds)->whereIn('t.format', Formats::of('Physical'))
            ->groupBy('t.release_id')->selectRaw('t.release_id, SUM(t.quantity) as units, SUM(t.converted_total) as total')->get()
            ->mapWithKeys(fn (stdClass $row): array => [(int) $row->release_id => ['units' => (float) $row->units, 'total' => (float) $row->total]])->all();
    }

    /**
     * How a pressing stands: the copies pressed and sold, whether what
     * the release brought covers what it cost the label, and if not, at
     * how many copies sold it would.
     *
     * A further copy brings what a copy brought on average so far, and
     * the label keeps of it the part of the release's net that the
     * payees did not get so far. Without a copy sold there is nothing
     * to go by, and no number.
     *
     * @param  array{units: float, total: float}|null  $sold
     * @param  Figures  $figures
     * @return Copies
     */
    private static function copies(int $pressed, ?array $sold, array $figures): array
    {
        $units = $sold['units'] ?? 0.0;
        $covered = Decimal::cmp($figures['label_result'], '0') >= 0;
        $net = (float) $figures['net'];
        // ponytail: the label's part of a further copy is taken from what it kept of the release so far, which is the split of its deals in one figure; read the contracts of the release's tracks if deals that differ by track make that wrong.
        $kept = $net === 0.0 ? 1.0 : min(1.0, max(0.0, 1 - (float) $figures['payee_share'] / $net));
        $perCopy = $units > 0 ? ($sold['total'] ?? 0.0) / $units * $kept : 0.0;

        return [
            'pressed' => $pressed,
            'sold' => $units,
            'covered' => $covered,
            'break_even' => $covered || $perCopy <= 0 ? null : (int) ceil($units - (float) $figures['label_result'] / $perCopy),
        ];
    }

    /**
     * Transfers given to payees (negative amounts) per release.
     *
     * @return iterable<AdvanceRow>
     */
    private function advances(Builder $scope): iterable
    {
        $rows = $scope
            ->where('t.type', 'transfer')
            ->whereNotNull('t.payee_id')
            ->where('t.converted_total', '<', 0)
            ->selectRaw('t.release_id, SUM(t.converted_total) as total')
            ->groupBy('t.release_id')
            ->get();

        foreach ($rows as $row) {
            yield ['release_id' => $row->release_id, 'total' => $row->total];
        }
    }
}
