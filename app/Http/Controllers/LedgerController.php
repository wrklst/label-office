<?php

namespace App\Http\Controllers;

use App\Http\Requests\LedgerRequest;
use App\Models\ContractSplit;
use App\Models\Ledger;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class LedgerController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('ledgers/index', [
            'ledgers' => Ledger::query()
                ->withCount('splits')
                ->with(['splits.payee:id,name', 'splits.contract:id,name'])
                ->orderBy('name')
                ->get()
                ->map(fn (Ledger $ledger): array => [
                    'id' => $ledger->id,
                    'name' => $ledger->name,
                    'splits_count' => $ledger->splits_count,
                    'payees' => $ledger->splits->pluck('payee.name')->filter()->unique()->values()->all(),
                    'contracts' => $ledger->splits->pluck('contract.name')->filter()->unique()->values()->all(),
                    'split_ids' => $ledger->splits->pluck('id')->all(),
                ]),
            // Every split of the label, to choose those that book to a ledger.
            'splits' => ContractSplit::query()->whereHas('contract')->with(['payee:id,name', 'contract:id,name'])->get()
                ->sortBy([fn (ContractSplit $a, ContractSplit $b): int => [$a->payee?->name, $a->contract?->name] <=> [$b->payee?->name, $b->contract?->name]])
                ->map(fn (ContractSplit $split): array => [
                    'id' => $split->id,
                    'payee' => $split->payee?->name,
                    'contract' => $split->contract?->name,
                    'share' => $split->split_amount,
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
