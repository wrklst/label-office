<?php

namespace App\Http\Controllers;

use App\Enums\TransactionType;
use App\Http\Requests\PayoutRequest;
use App\Http\Requests\PeriodRequest;
use App\Models\Payee;
use App\Models\Period;
use App\Models\Statement;
use App\Models\Transaction;
use App\Services\Reports\IncomeReport;
use App\Services\Royalties\MoneyFlow;
use App\Services\Royalties\PayoutService;
use App\Services\Royalties\PeriodSchedule;
use App\Services\Royalties\RoyaltyCalculator;
use App\Services\Royalties\StatementGenerator;
use App\Support\Decimal;
use App\Support\PageSize;
use App\Support\Sorting;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class PeriodController extends Controller
{
    public function index(Request $request): Response
    {
        $sorting = Sorting::for($request, [
            'name' => 'name',
            'starts_on' => 'starts_on',
            'ends_on' => 'ends_on',
            'statements_count' => 'statements_count',
            'payouts_count' => 'payouts_count',
            'paid' => Sorting::sum('paid'),
        ], fn (Builder $query) => $query->orderByDesc('starts_on'));

        return Inertia::render('periods/index', [
            'filters' => $sorting->toArray(),
            'periods' => Period::query()
                ->withCount(['payouts', 'statements' => fn ($query) => $query->where('archived', false)])
                ->withSum('payouts as paid', 'total')
                ->tap($sorting)
                ->paginate(PageSize::MAIN)
                ->withQueryString()
                ->through(fn (Period $period): array => [
                    ...$period->only(['id', 'name', 'payouts_count', 'statements_count']),
                    'starts_on' => $period->starts_on->toDateString(),
                    'ends_on' => $period->ends_on->toDateString(),
                    'paid' => Decimal::parse($period->getAttribute('paid')) ?? Decimal::add('0', '0'),
                    'closed' => $period->closed_at !== null,
                ]),
            'plan' => PeriodSchedule::plan(),
            'unpublished' => Period::query()->awaitingPublication()->orderBy('starts_on')->pluck('name'),
        ]);
    }

    public function store(PeriodRequest $request): RedirectResponse
    {
        $this->ensureNoOverlap($request);

        $period = Period::query()->create($request->validated());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Period created.')]);

        return to_route('periods.show', $period);
    }

    /**
     * Create every period that has ended since the latest one, dated and
     * named the way the label's periods are.
     */
    public function due(): RedirectResponse
    {
        $periods = collect(PeriodSchedule::plan()['due'])->map(fn (array $period): Period => Period::query()->create($period));

        Inertia::flash('toast', ['type' => 'success', 'message' => trans_choice(':count period created.|:count periods created.', $periods->count())]);

        return $periods->count() === 1 ? to_route('periods.show', $periods->sole()) : to_route('periods.index');
    }

    public function show(Period $period, RoyaltyCalculator $calculator, PayoutService $payouts): Response
    {
        $report = $calculator->forPeriod($period);
        $settledLater = $payouts->laterPayoutPeriods($period);
        $waiting = Transaction::query()->where('type', TransactionType::Income->value)->whereNull('paid_timestamp')->selectRaw('COUNT(*) as line_count, SUM(converted_total) as total')->first();
        $statements = Statement::query()->where('period_id', $period->id)->where('archived', false)->get()->keyBy('payee_id');
        $detailsChanged = Payee::query()->paymentDetailsChanged()->pluck('id')->all();

        return Inertia::render('periods/show', [
            'period' => [...$report['period'], 'closed' => $period->closed_at !== null, 'delete_block' => $period->deleteBlock()],
            'currency' => $report['currency'],
            'totals' => $report['totals'],
            'flow' => MoneyFlow::of(Transaction::query()->whereBetween('paid_timestamp', [$period->starts_on->toDateString(), $period->ends_on->toDateString()])),
            'report' => IncomeReport::of(Transaction::query()->whereBetween('paid_timestamp', [$period->starts_on->toDateString(), $period->ends_on->toDateString()])),
            'audit' => $report['audit'],
            'waiting' => ['lines' => (int) $waiting?->getAttribute('line_count'), 'total' => Decimal::parse($waiting?->getAttribute('total')) ?? '0'],
            'payees' => collect($report['payees'])->map(fn (array $payee): array => [
                'payee_id' => $payee['payee_id'],
                'payee_name' => $payee['payee_name'],
                'totals' => $payee['totals'],
                'unrecouped' => collect($payee['ledgers'])->contains('unrecouped', true),
                'payment_details_changed' => in_array($payee['payee_id'], $detailsChanged, true),
                'settled_on' => $settledLater->get($payee['payee_id']),
                'statement' => isset($statements[$payee['payee_id']]) ? [
                    'id' => $statements[$payee['payee_id']]->id,
                    'published' => $statements[$payee['payee_id']]->published_at !== null,
                    'created_at' => $statements[$payee['payee_id']]->created_at->toIso8601String(),
                ] : null,
            ]),
        ]);
    }

    public function update(PeriodRequest $request, Period $period): RedirectResponse
    {
        $this->ensureNoOverlap($request, $period);

        $period->update($request->validated());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Period saved.')]);

        return back();
    }

    public function destroy(Period $period): RedirectResponse
    {
        if ($reason = $period->deleteBlock()) {
            Inertia::flash('toast', ['type' => 'error', 'message' => $reason]);

            return back();
        }

        $period->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Period deleted.')]);

        return to_route('periods.index');
    }

    /**
     * The full earnings breakdown of one payee for the period.
     */
    public function payee(Period $period, Payee $payee, RoyaltyCalculator $calculator): Response
    {
        $report = $calculator->forPeriod($period, $payee->id);

        return Inertia::render('periods/payee', [
            'period' => $report['period'],
            'payee' => $payee->only(['id', 'name']),
            'statement' => isset($report['payees'][0]) ? [
                'period' => $report['period'],
                'currency' => $report['currency'],
                ...$report['payees'][0],
            ] : null,
            'currency' => $report['currency'],
        ]);
    }

    /**
     * Generate statements for all payees, or one payee.
     */
    public function statements(Request $request, Period $period, StatementGenerator $generator): RedirectResponse
    {
        $payeeId = $request->integer('payee_id') ?: null;
        $statements = $generator->generate($period, $payeeId ? [$payeeId] : null);

        Inertia::flash('toast', ['type' => 'success', 'message' => trans_choice(':count statement generated.|:count statements generated.', $statements->count())]);

        return back();
    }

    /**
     * Publish the newest draft of every payee. Publishing one archives the
     * other statements of its payee, so older drafts must not follow it.
     */
    public function publish(Period $period): RedirectResponse
    {
        $drafts = $period->statements()->where('archived', false)->whereNull('published_at')->latest('id')->get()->unique('payee_id');

        foreach ($drafts as $draft) {
            $draft->publish();
        }

        if ($drafts->isEmpty() && ! $period->statements()->where('archived', false)->exists()) {
            $period->update(['closed_at' => now()]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => trans_choice(':count statement published to its payee.|:count statements published to their payees.', $drafts->count())]);

        return back();
    }

    /**
     * Take every current statement of the period back from its payees. They
     * stay as drafts and can be revised or published again.
     */
    public function unpublish(Period $period): RedirectResponse
    {
        $count = $period->statements()->where('archived', false)->whereNotNull('published_at')->update(['published_at' => null]);

        Inertia::flash('toast', ['type' => 'success', 'message' => trans_choice(':count statement taken back to a draft.|:count statements taken back to drafts.', $count)]);

        return back();
    }

    /**
     * Generate and publish the statements of every ended period none of
     * whose statements is published yet, oldest first, so each shows the
     * figures as they are now. A published period is revised on its own page.
     */
    public function publishAll(StatementGenerator $generator): RedirectResponse
    {
        $periods = Period::query()->awaitingPublication()->orderBy('starts_on')->get();
        $published = 0;
        $closed = [];

        foreach ($periods as $period) {
            $statements = $generator->generate($period);

            foreach ($statements as $statement) {
                $statement->publish();
                $published++;
            }

            if ($statements->isEmpty()) {
                $period->update(['closed_at' => now()]);
                $closed[] = $period->name;
            }
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => trans_choice(':count statement of :periods published to its payee.|:count statements of :periods published to their payees.', $published, ['periods' => $periods->pluck('name')->join(', ', ' and ')]).($closed === [] ? '' : ' '.collect($closed)->join(', ', ' and ').' had nothing to state and is closed.')]);

        return back();
    }

    public function payout(PayoutRequest $request, Period $period, PayoutService $payouts): RedirectResponse
    {
        $payouts->record(
            $period,
            Payee::query()->whereKey($request->validated('payee_id'))->firstOrFail(),
            (string) $request->validated('total'),
            $request->validated('paid_on'),
            $request->validated('memo'),
            $request->user(),
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Payout booked.')]);

        return back();
    }

    /**
     * Pay every payee what is still to pay in one go, as separate payouts
     * dated and noted the same. A payee settled on a later period is left out.
     */
    public function payoutAll(Request $request, Period $period, RoyaltyCalculator $calculator, PayoutService $payouts): RedirectResponse
    {
        $validated = $request->validate(['paid_on' => ['required', 'date'], 'memo' => ['nullable', 'string', 'max:1000']]);
        $settledLater = $payouts->laterPayoutPeriods($period);

        // All or nothing: a payout refused for one payee must not leave the others booked beside an error.
        $booked = DB::transaction(function () use ($calculator, $payouts, $period, $settledLater, $validated, $request): int {
            $booked = 0;

            foreach ($calculator->forPeriod($period)['payees'] as $row) {
                $amount = Decimal::round($row['totals']['outstanding'], 2);

                if (Decimal::cmp($amount, $row['totals']['outstanding']) > 0) {
                    $amount = Decimal::sub($amount, '0.01');
                }

                if ($settledLater->has($row['payee_id']) || ! Decimal::isPositive($amount)) {
                    continue;
                }

                $payouts->record($period, Payee::query()->findOrFail($row['payee_id']), $amount, $validated['paid_on'], $validated['memo'] ?? null, $request->user());
                $booked++;
            }

            return $booked;
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => trans_choice(':count payout booked.|:count payouts booked.', $booked)]);

        return back();
    }

    private function ensureNoOverlap(PeriodRequest $request, ?Period $except = null): void
    {
        $overlapping = Period::query()
            ->when($except, fn ($query) => $query->whereKeyNot($except->id))
            ->where('starts_on', '<=', $request->validated('ends_on'))
            ->where('ends_on', '>=', $request->validated('starts_on'))
            ->first();

        if ($overlapping) {
            throw ValidationException::withMessages([
                'starts_on' => "These dates overlap with the period \"{$overlapping->name}\". A transaction may only count in one period.",
            ]);
        }
    }
}
