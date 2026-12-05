<?php

namespace App\Http\Controllers;

use App\Services\Reports\IncomeReport;
use App\Services\Reports\Selection;
use App\Services\Royalties\MoneyFlow;
use App\Support\CurrentLabel;
use App\Support\Filters;
use App\Support\Pdf;
use App\Support\Platforms;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The general report: the income, the streams and downloads behind it
 * and what the platforms counted, of the whole label or of whatever it
 * is narrowed to, listed by release, track, artist, month or year. The
 * dashboard and the pages of the records link into it, and it prints
 * as a PDF.
 *
 * @phpstan-import-type Platform from IncomeReport
 * @phpstan-import-type Figures from IncomeReport
 * @phpstan-import-type Row from IncomeReport
 */
class ReportController extends Controller
{
    /** What the catalogue of a report can be listed by. */
    public const array GROUPINGS = ['release' => 'Releases', 'track' => 'Tracks', 'artist' => 'Artists', 'month' => 'Months', 'year' => 'Years'];

    /** How many rows of the catalogue a PDF lists. */
    private const int PRINTED = 200;

    public function index(Request $request): Response
    {
        $selection = Selection::fromRequest($request);

        return Inertia::render('reports/index', [
            ...self::report($selection, self::grouping($request, $selection)),
            'flow' => MoneyFlow::of($selection->transactions()),
            // The choice lists are closures: narrowing the report leaves them out (useChoiceLists), and then they are not read.
            'platformOptions' => fn () => Selection::platforms(),
            'kindOptions' => fn () => array_map(fn (string $key, string $name): array => ['id' => $key, 'name' => $name], array_keys(Platforms::KINDS), Platforms::KINDS),
        ]);
    }

    /**
     * The report of the selection as a PDF: of the label, an artist, a release or a track.
     */
    public function pdf(Request $request, CurrentLabel $currentLabel): HttpResponse
    {
        $label = $currentLabel->get() ?? abort(404);
        $selection = Selection::fromRequest($request);
        $by = self::grouping($request, $selection);
        [$kind, $name] = $selection->subject();
        $title = ucfirst($kind).' report';
        $report = self::report($selection, $by);

        $pdf = Pdf::render(view('report-pdf', [
            ...$report,
            'label' => $label,
            'title' => $title,
            'name' => $name ?? $label->name,
            'grouping' => self::GROUPINGS[$by],
            'more' => max(0, count($report['rows']) - self::PRINTED),
            'rows' => array_slice($report['rows'], 0, self::PRINTED),
        ])->render(), "{$label->name} · {$title}".($name === null ? '' : ": {$name}").' · page {PAGE_NUM} of {PAGE_COUNT}');

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => ($request->boolean('inline') ? 'inline' : 'attachment').'; filename="'.(Str::slug("{$kind} report ".($name ?? $label->name)) ?: 'report').'.pdf"',
        ]);
    }

    /**
     * Everything a report shows of a selection, the same for the page and the PDF.
     *
     * @param  'release'|'track'|'artist'|'month'|'year'  $by
     * @return array{
     *     filters: array<string, int|string|null>,
     *     chosen: array<string, array<string, int|string>|string|null>,
     *     figures: Figures,
     *     report: array{months: list<string>, total: float, platforms: list<Platform>, kinds: list<array{key: string, label: string, total: float, units: float}>, regions: list<array{label: string|null, total: float, units: float}>},
     *     rows: list<Row>,
     * }
     */
    public static function report(Selection $selection, string $by): array
    {
        $plays = $selection->plays();
        $column = $selection->range->column();

        return [
            'filters' => [...$selection->toArray(), 'by' => $by],
            'chosen' => $selection->chosen(),
            'figures' => IncomeReport::figures($selection->transactions(), $plays),
            'report' => IncomeReport::of($selection->transactions(), $plays, $column),
            'rows' => IncomeReport::catalogue($selection->transactions(), $plays, $by, $column),
        ];
    }

    /**
     * What the catalogue is listed by: what the address asks for, otherwise
     * the next level below what the report is narrowed to.
     *
     * @return 'release'|'track'|'artist'|'month'|'year'
     */
    private static function grouping(Request $request, Selection $selection): string
    {
        return match (true) {
            isset(self::GROUPINGS[$by = Filters::text($request, 'by')]) => $by,
            $selection->track !== null => 'month',
            $selection->release !== null => 'track',
            default => 'release',
        };
    }
}
