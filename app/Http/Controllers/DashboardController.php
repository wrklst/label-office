<?php

namespace App\Http\Controllers;

use App\Enums\ImportStatus;
use App\Models\DataImport;
use App\Models\Item;
use App\Models\Payee;
use App\Models\Release;
use App\Models\Track;
use App\Models\Transaction;
use App\Services\Catalog\PlatformTitles;
use App\Services\Catalog\ReleaseReadiness;
use App\Services\Reports\IncomeReport;
use App\Services\Reports\Selection;
use App\Services\Royalties\PeriodSchedule;
use App\Support\DateRange;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __invoke(Request $request): Response
    {
        // The dashboard shows the last twelve months unless other dates are chosen; the control says so.
        $chosen = DateRange::fromRequest($request);
        $last = $chosen->to === null ? now()->endOfMonth() : CarbonImmutable::parse($chosen->to);
        $range = new DateRange($chosen->from ?? $last->subMonths(11)->startOfMonth()->toDateString(), $last->toDateString(), $chosen->paid);
        $dateColumn = $range->column();
        $from = $range->from;
        $to = $range->to;

        $selection = new Selection($range);
        // The same number of days right before the range, to say which way the figures went.
        $first = CarbonImmutable::parse($from);
        $before = $selection->during(new DateRange($first->subDays((int) $first->diffInDays(CarbonImmutable::parse($to)) + 1)->toDateString(), $first->subDay()->toDateString(), $range->paid));

        return Inertia::render('dashboard', [
            'filters' => $range->toArray(),
            'figures' => IncomeReport::figures($selection->transactions(), $selection->plays()),
            'before' => IncomeReport::figures($before->transactions(), $before->plays()),
            'report' => IncomeReport::of($selection->transactions(), $selection->plays(), $dateColumn),
            'movers' => IncomeReport::movers($selection->transactions(), 'release_id', 8, $dateColumn),
            'attention' => [
                'unassigned_items' => Item::query()->whereNull('release_id')->count(),
                'releases_without_contract' => Release::query()->withoutContract()->count(),
                'titles_differing' => PlatformTitles::differing()->count(),
                'unconverted' => Transaction::query()->whereNull('converted_total')->count(),
                'imports' => DataImport::query()->where('status', ImportStatus::Imported)->needingCleanup()->count(),
                'periods_due' => count(PeriodSchedule::plan()['due']),
                'uninvoiced' => DataImport::query()->paidOnInvoice()->withInvoicing()->get()
                    ->filter(fn (DataImport $import): bool => (float) $import->total >= 0.005 && in_array($import->invoicing()['state'], ['not_invoiced', 'partly'], true))->count(),
                'payment_details_changed' => Payee::query()->paymentDetailsChanged()->count(),
                // Only a label that marks registrations is told of the tracks it has not marked.
                'not_registered' => Track::query()->whereNotNull('registered_on')->exists() ? Track::query()->outAndNotRegistered()->count() : 0,
            ],
            'upcoming' => ReleaseReadiness::upcoming(),
            'hasData' => Transaction::query()->exists(),
        ]);
    }
}
