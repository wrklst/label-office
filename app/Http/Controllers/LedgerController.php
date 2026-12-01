<?php

namespace App\Http\Controllers;

use App\Http\Requests\LedgerRequest;
use App\Models\ContractSplit;
use App\Models\Ledger;
use App\Models\Period;
use App\Services\Royalties\RoyaltyCalculator;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class LedgerController extends Controller
{
    public function index(RoyaltyCalculator $calculator): Response
    {
        // What each payee has on each ledger at the end of the latest period, as their own page shows it.
        $latestPeriod = Period::query()->orderByDesc('ends_on')->first();
        $held = [];

        foreach ($latestPeriod === null ? [] : $calculator->forPeriod($latestPeriod)['payees'] as $payee) {
            foreach ($payee['ledgers'] as $ledger) {
                if ($ledger['ledger_id'] !== null) {
                    $held[$ledger['ledger_id']][$payee['payee_id']] = ['id' => $payee['payee_id'], 'name' => $payee['payee_name'], 'balance' => $ledger['balance']];
                }
            }
        }

        return Inertia::render('ledgers/index', [
            'balanceAt' => $latestPeriod?->name,
            'ledgers' => Ledger::query()
                ->withCount(['splits', 'transactions'])
                ->with(['splits.payee:id,name', 'splits.contract:id,name'])
                ->orderBy('name')
                ->get()
                ->map(fn (Ledger $ledger): array => [
                    'id' => $ledger->id,
                    'name' => $ledger->name,
                    'splits_count' => $ledger->splits_count,
                    'transfers_count' => $ledger->transactions_count,
                    // A payee is on the ledger through a split, or through a transfer or payout booked to it by hand.
                    'payees' => collect($held[$ledger->id] ?? [])
                        ->union($ledger->splits->filter(fn (ContractSplit $split): bool => $split->payee !== null)
                            ->mapWithKeys(fn (ContractSplit $split): array => [$split->payee_id => ['id' => $split->payee_id, 'name' => $split->payee->name, 'balance' => null]]))
                        ->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)->values()->all(),
                    'contracts' => $ledger->splits->pluck('contract')->filter()->unique('id')->map->only(['id', 'name'])->values()->all(),
                    'split_ids' => $ledger->splits->pluck('id')->all(),
                ]),
            // Every split of the label, to choose those that book to a ledger.
            'splits' => ContractSplit::query()->whereHas('contract')->with(['payee:id,name', 'contract:id,name', 'territory:id,name'])->get()
                ->sortBy([fn (ContractSplit $a, ContractSplit $b): int => [$a->payee?->name, $a->contract?->name] <=> [$b->payee?->name, $b->contract?->name]])
                ->map(fn (ContractSplit $split): array => [
                    'id' => $split->id,
                    'payee' => $split->payee?->name,
                    'contract' => $split->contract?->name,
                    'share' => $split->split_amount,
                    'territory' => $split->territory?->name,
                    'ledger_id' => $split->ledger_id,
                ])->values(),
        ]);
    }

    public function store(LedgerRequest $request): RedirectResponse
    {
        $ledger = Ledger::query()->create($request->safe()->only('name'));
        $this->book($ledger, $request->validated('splits'));

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Ledger created.')]);

        return back();
    }

    public function update(LedgerRequest $request, Ledger $ledger): RedirectResponse
    {
        $ledger->update($request->safe()->only('name'));
        $this->book($ledger, $request->validated('splits'));

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Ledger saved.')]);

        return back();
    }

    /**
     * Let the chosen splits book to the ledger; a split no longer chosen
     * books to its payee's primary ledger again. Without a choice sent,
     * the splits stay as they are. Splits of another label are left alone.
     *
     * @param  list<int|string|null>|null  $splitIds
     */
    private function book(Ledger $ledger, ?array $splitIds): void
    {
        if ($splitIds === null) {
            return;
        }

        $chosen = array_values(array_filter(array_map(intval(...), $splitIds)));

        ContractSplit::query()->whereHas('contract')->where('ledger_id', $ledger->id)->whereNotIn('id', $chosen)->update(['ledger_id' => null]);
        ContractSplit::query()->whereHas('contract')->whereIn('id', $chosen)->update(['ledger_id' => $ledger->id]);
    }

    public function destroy(Ledger $ledger): RedirectResponse
    {
        $ledger->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Ledger deleted. Its splits now book to the primary ledger.')]);

        return back();
    }
}
