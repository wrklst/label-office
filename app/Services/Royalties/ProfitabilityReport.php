<?php

namespace App\Services\Royalties;

use App\Models\Label;
use App\Models\Release;
use App\Models\Transaction;
use App\Services\Reports\IncomeReport;
use App\Support\Decimal;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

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
 *
 * @phpstan-import-type Split from SplitResolver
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
 *     advances: numeric-string
 * }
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
 *     paid_month?: string|null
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

        $rows = [];
        $unassigned = null;
        $overheads = null;
        $totals = $this->emptySums();

        foreach ($releases as $releaseId => $sums) {
            foreach ($sums as $column => $value) {
                $totals[$column] = Decimal::add($totals[$column], $value);
            }

            if ($releaseId === self::OVERHEAD_KEY) {
                $overheads = ['release_id' => null, 'release_name' => self::OVERHEADS, 'catalog_number' => null, 'artist_name' => null, 'artist_id' => null, ...$this->figures($sums)];

                continue;
            }

            if ($releaseId === 0) {
                $unassigned = ['release_id' => null, 'release_name' => self::UNASSIGNED, 'catalog_number' => null, 'artist_name' => null, 'artist_id' => null, ...$this->figures($sums)];

                continue;
            }

            $release = $catalog->get($releaseId);

            $rows[] = [
                'release_id' => $releaseId,
                'release_name' => $release->name ?? 'Unknown release',
                'catalog_number' => $release?->catalog_number,
                'artist_name' => $release?->artist?->name,
                'artist_id' => $release?->artist?->id,
                ...$this->figures($sums),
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
     * @param  EloquentBuilder<Transaction>  $transactions
     * @param  'timestamp'|'paid_timestamp'  $dateColumn
     * @return list<Share>
     */
    public function shares(Label $label, EloquentBuilder $transactions, string $dateColumn = 'timestamp'): array
    {
        $splits = $this->splitResolver->forLabel($label->id);
        $unpaid = $this->unpaid($label->id, $splits);
        $scope = $this->shared($label->id)->whereIn('t.id', $transactions->clone()->select('transactions.id'));
        $shares = [];

        foreach ($this->activity($scope, self::usesTerritories($splits), $label->id, IncomeReport::month("t.{$dateColumn}")) as $row) {
            $track = $row['track_id'] ?? null;
            $month = $row['month'] ?? null;
            $key = "{$row['release_id']} {$track} {$month}";
            $shares[$key] ??= ['release_id' => $row['release_id'], 'track_id' => $track, 'month' => $month, 'payee_share' => Decimal::add('0', '0'), 'still_owed' => Decimal::add('0', '0')];

            foreach (self::applying($splits, $row['contract_id'], $row['region']) as $split) {
                $part = Decimal::mul(Decimal::parse($row['total']) ?? '0', $split['fraction']);
                $shares[$key]['payee_share'] = Decimal::add($shares[$key]['payee_share'], $part);

                if ($row['type'] === 'income') {
                    // A line without a paid date has no month here: the label has not had the money, so none of it is owed.
                    $shares[$key]['still_owed'] = Decimal::add($shares[$key]['still_owed'], Decimal::mul($part, $unpaid[self::ledger($split['payee_id'], $split['ledger_id'])][$row['paid_month'] ?? ''] ?? '0'));
                }
            }
        }

        return array_values($shares);
    }

    /**
     * What part of each ledger's earnings of a month is still owed to
     * its payee, from 0 to 1, by ledger and by the month of the paid date.
     *
     * A ledger takes what its payee earns. Advances and other transfers,
     * the payee's part of recoupable expenses and the payouts are set
     * against that, the earliest earnings first: that is how a balance
     * carries from period to period on the statements. So the earnings
     * of every ledger add up to what it is owed, and to nothing while it
     * is unrecouped. What a payee is owed beyond their earnings, such as
     * an opening balance entered as a transfer, belongs to no earnings
     * and is not in here. Nor is a line without a paid date: it is in no
     * period until the label has the money, so it is neither owed nor
     * does it recoup anything.
     *
     * @param  array<int, array<int, Split>>  $splits
     * @return array<string, array<string, numeric-string>>
     */
    private function unpaid(int $labelId, array $splits): array
    {
        $earned = [];
        $settled = [];
        $zero = Decimal::add('0', '0');

        // ponytail: every line of the label is read for this with each report; keep the ledgers' months in a table once that is felt.
        foreach ($this->activity($this->shared($labelId)->whereNotNull('t.paid_timestamp'), self::usesTerritories($splits), $labelId, IncomeReport::month('t.paid_timestamp')) as $row) {
            foreach (self::applying($splits, $row['contract_id'], $row['region']) as $split) {
                $ledger = self::ledger($split['payee_id'], $split['ledger_id']);
                $part = Decimal::mul(Decimal::parse($row['total']) ?? '0', $split['fraction']);

                if ($row['type'] === 'income') {
                    $earned[$ledger][$row['paid_month'] ?? ''] = Decimal::add($earned[$ledger][$row['paid_month'] ?? ''] ?? $zero, $part);
                } else {
                    $settled[$ledger] = Decimal::sub($settled[$ledger] ?? $zero, $part);
                }
            }
        }

        foreach ($this->calculator->transfers($labelId) as $transfer) {
            $ledger = self::ledger($transfer['payee_id'], RoyaltyCalculator::ledgerOf($splits, $transfer));
            $settled[$ledger] = Decimal::sub($settled[$ledger] ?? $zero, Decimal::parse($transfer['converted_total']) ?? '0');
        }

        $payouts = DB::table('payout_allocations as a')->join('payouts as p', 'p.id', '=', 'a.payout_id')
            ->where('p.label_id', $labelId)->get(['p.payee_id', 'a.ledger_id', 'a.amount']);

        foreach ($payouts as $payout) {
            $ledger = self::ledger((int) $payout->payee_id, $payout->ledger_id === null ? null : (int) $payout->ledger_id);
            $settled[$ledger] = Decimal::add($settled[$ledger] ?? $zero, Decimal::parse($payout->amount) ?? '0');
        }

        $unpaid = [];

        foreach ($earned as $ledger => $months) {
            ksort($months);
            // A month that took more back than it brought in is set against the others like an expense.
            $open = array_reduce($months, fn (string $sum, string $month): string => Decimal::isPositive($month) ? $sum : Decimal::sub($sum, $month), $settled[$ledger] ?? $zero);

            // ponytail: first in, first out by month, not by day: in the month a payout reaches into, every line is paid at the same rate.
            foreach ($months as $month => $sum) {
                $taken = Decimal::isPositive($sum) ? Decimal::max($zero, Decimal::min($open, $sum)) : $zero;
                $open = Decimal::sub($open, $taken);
                $unpaid[$ledger][$month] = Decimal::isPositive($sum) ? Decimal::div(Decimal::sub($sum, $taken), $sum) : $zero;
            }
        }

        return $unpaid;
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
        return array_values(array_filter($splits[$contractId] ?? [], fn (array $split): bool => $split['countries'] === null || in_array($region, $split['countries'], true)));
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
            ->when($from !== null, fn (Builder $query) => $query->where($dateColumn, '>=', $from))
            ->when($to !== null, fn (Builder $query) => $query->where($dateColumn, '<=', $to))
            ->when($artistId !== null, fn (Builder $query) => $query->where('r.artist_id', $artistId));
    }

    /**
     * The lines of the label that are split with payees: its income and the expenses set against it.
     */
    private function shared(int $labelId): Builder
    {
        return $this->lines($labelId)->where(fn (Builder $shared) => $shared->where('t.type', 'income')->orWhere('t.recoupable', true));
    }

    /**
     * Every transaction of the label, with what its contract is read from.
     */
    private function lines(int $labelId): Builder
    {
        return DB::table('transactions as t')
            ->leftJoin('items as i', 'i.id', '=', 't.item_id')
            ->leftJoin('tracks as tr', 'tr.id', '=', 't.track_id')
            ->leftJoin('releases as r', 'r.id', '=', 't.release_id')
            ->where('t.label_id', $labelId);
    }

    /**
     * Income and expenses summed per release, applicable contract and,
     * when territory splits exist, country.
     *
     * @param  literal-string|null  $month  SQL of the month a line falls in: the sums are then kept apart by track, by that month and by the month it was paid in.
     * @return iterable<ActivityRow>
     */
    private function activity(Builder $scope, bool $withRegion, int $labelId, ?string $month = null): iterable
    {
        $region = $withRegion ? 't.region' : 'NULL';

        $rows = $scope
            ->whereIn('t.type', ['income', 'expense'])
            ->whereNotNull('t.converted_total')
            ->selectRaw(self::RESOLVED_CONTRACT." as contract_id, t.release_id, t.type, t.recoupable, {$region} as region, ".ReleaseSales::BOOKED_ON_RELEASE.' as booked_on_release, SUM(t.converted_total) as total')
            ->groupByRaw('1, 2, 3, 4, 5, 6')
            ->when($month !== null, fn (Builder $query) => $query->selectRaw("t.track_id, {$month} as month, ".IncomeReport::month('t.paid_timestamp').' as paid_month')->groupByRaw('8, 9, 10'))
            ->cursor();
        $releaseSales = new ReleaseSales($labelId);

        foreach ($rows as $row) {
            // As on the statements: what is booked on a release as a whole is paid through the contracts of its tracks.
            foreach ($releaseSales->parts($row->contract_id, $row->release_id, (bool) $row->booked_on_release) as [$contractId, $fraction]) {
                yield [
                    'contract_id' => $contractId,
                    'release_id' => $row->release_id,
                    'type' => $row->type,
                    'recoupable' => $row->recoupable,
                    'region' => $row->region,
                    'total' => ReleaseSales::part($row->total, $fraction),
                    ...($month === null ? [] : ['track_id' => $row->track_id, 'month' => $row->month, 'paid_month' => $row->paid_month]),
                ];
            }
        }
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
