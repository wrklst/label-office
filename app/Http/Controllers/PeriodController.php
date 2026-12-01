<?php

namespace App\Http\Controllers;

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

    public function show(Period $period, RoyaltyCalculator $calculator): Response
    {
        $report = $calculator->forPeriod($period);
        $statements = Statement::query()->where('period_id', $period->id)->where('archived', false)->get()->keyBy('payee_id');

        return Inertia::render('periods/show', [
            'period' => [...$report['period'], 'closed' => $period->closed_at !== null, 'delete_block' => $period->deleteBlock()],
            'currency' => $report['currency'],
            'totals' => $report['totals'],
            'flow' => MoneyFlow::of(Transaction::query()->whereBetween('paid_timestamp', [$period->starts_on->toDateString(), $period->ends_on->toDateString()])),
            'report' => IncomeReport::of(Transaction::query()->whereBetween('paid_timestamp', [$period->starts_on->toDateString(), $period->ends_on->toDateString()])),
            'audit' => $report['audit'],
            'payees' => collect($report['payees'])->map(fn (array $payee): array => [
                'payee_id' => $payee['payee_id'],
                'payee_name' => $payee['payee_name'],
                'totals' => $payee['totals'],
                'unrecouped' => collect($payee['ledgers'])->contains('unrecouped', true),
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
     * Publish every draft of the period to its payee.
     */
    public function publish(Period $period): RedirectResponse
    {
        $drafts = $period->statements()->where('archived', false)->whereNull('published_at')->get();

        foreach ($drafts as $draft) {
            $draft->publish();
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => trans_choice(':count statement published to its payee.|:count statements published to their payees.', $drafts->count())]);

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

        foreach ($periods as $period) {
            foreach ($generator->generate($period) as $statement) {
                $statement->publish();
                $published++;
            }
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => trans_choice(':count statement of :periods published to its payee.|:count statements of :periods published to their payees.', $published, ['periods' => $periods->pluck('name')->join(', ', ' and ')])]);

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
