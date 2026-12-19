<?php

namespace App\Http\Controllers;

use App\Models\Label;
use App\Services\Reports\IncomeReport;
use App\Services\Reports\Selection;
use App\Services\Royalties\MoneyFlow;
use App\Services\Royalties\ProfitabilityReport;
use App\Support\CurrentLabel;
use App\Support\Filters;
use App\Support\Pdf;
use App\Support\Platforms;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The general report: the income, the streams and downloads behind it
 * and what the platforms counted, of the whole label or of whatever it
 * is narrowed to, listed by release, track, artist, month or year. The
 * dashboard and the pages of the records link into it, and it prints
 * as a PDF and downloads as a CSV, each with the columns the page shows.
 * What the payees get of it takes a request of its own, so the page
 * does not wait for it.
 *
 * @phpstan-import-type Platform from IncomeReport
 * @phpstan-import-type Figures from IncomeReport
 * @phpstan-import-type Row from IncomeReport
 */
class ReportController extends Controller
{
    /** What the catalogue of a report can be listed by. */
    public const array GROUPINGS = ['release' => 'Releases', 'track' => 'Tracks', 'artist' => 'Artists', 'month' => 'Months', 'year' => 'Years'];

    /** The groups of columns the catalogue can show; the page switches them and an export names those it wants as `columns`. */
    public const array COLUMNS = ['streams', 'downloads', 'other', 'costs', 'shares'];

    /** How many rows of the catalogue a PDF lists. */
    private const int PRINTED = 200;

    public function index(Request $request): Response
    {
        $selection = Selection::fromRequest($request);

        return Inertia::render('reports/index', [
            ...self::report($selection, self::grouping($request, $selection), withShares: false),
            'flow' => MoneyFlow::of($selection->transactions()),
            // The choice lists are closures: narrowing the report leaves them out (useChoiceLists), and then they are not read.
            'platformOptions' => fn () => Selection::platforms(),
            'kindOptions' => fn () => array_map(fn (string $key, string $name): array => ['id' => $key, 'name' => $name], array_keys(Platforms::KINDS), Platforms::KINDS),
        ]);
    }

    /**
     * What the payees get of the selection and what of that is still owed
     * to them: for the selection as a whole under `figures`, and for the
     * rows of its catalogue under `rows`, by the `id` of the row. The
     * report itself leaves these empty and its page asks for them here
     * once it is shown; the selection and `by` are given as for the report.
     *
     * A row the report has and this has not is one with no share. A row
     * only this has, with its `label` and `hint`, holds nothing else:
     * what a payee is owed beyond their earnings, where nothing was
     * earned. What the label keeps of a row or of the selection is its
     * net less the `payee_share`.
     */
    public function shares(Request $request, CurrentLabel $currentLabel): JsonResponse
    {
        $label = $currentLabel->get() ?? abort(404);
        $selection = Selection::fromRequest($request);
        $column = $selection->range->column();
        $shares = app(ProfitabilityReport::class)->shares($label, $selection->transactions(), $column);
        // Only the shares are read: the figures and the rows they belong to are on the page that asks.
        $rows = IncomeReport::catalogue(null, null, self::grouping($request, $selection), $column, $shares);

        return response()->json([
            'figures' => IncomeReport::shared($shares),
            'rows' => array_map(fn (array $row): array => Arr::only($row, ['id', 'label', 'hint', 'payee_share', 'still_owed']), $rows),
        ]);
    }

    /**
     * Remembers with the account of the person signed in which groups of
     * columns of the catalogue they switched off, for every report they open.
     */
    public function remember(Request $request): JsonResponse
    {
        $validated = $request->validate(['hidden' => ['present', 'array'], 'hidden.*' => ['string', Rule::in(self::COLUMNS)]]);
        $hidden = array_values(array_unique($validated['hidden']));

        $request->user()->forceFill(['hidden_report_columns' => $hidden])->save();

        return response()->json(['hidden' => $hidden]);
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
            'logo' => Pdf::logo($label),
            'title' => $title,
            'name' => $name ?? $label->name,
            'grouping' => self::GROUPINGS[$by],
            'columns' => self::columns($request),
            'more' => max(0, count($report['rows']) - self::PRINTED),
            'rows' => array_slice($report['rows'], 0, self::PRINTED),
        ])->render(), "{$label->name} · {$title}".($name === null ? '' : ": {$name}").' · page {PAGE_NUM} of {PAGE_COUNT}');

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => ($request->boolean('inline') ? 'inline' : 'attachment').'; filename="'.self::filename($selection, $label).'.pdf"',
        ]);
    }

    /**
     * The catalogue of the selection as a CSV, every row of it, with the
     * columns the page shows and the selection as a whole on the last line.
     */
    public function csv(Request $request, CurrentLabel $currentLabel): StreamedResponse
    {
        $label = $currentLabel->get() ?? abort(404);
        $selection = Selection::fromRequest($request);
        $by = self::grouping($request, $selection);
        $report = self::report($selection, $by);
        $has = fn (string $group): bool => in_array($group, self::columns($request), true);
        // As on the page: what the platforms counted has a column once one of them counted something.
        $counted = collect($report['report']['platforms'])->contains(fn (array $platform): bool => $platform['plays'] !== null);
        $value = fn (string $key): Closure => fn (array $of): mixed => $of[$key];
        // Every column of the file: its heading and what a row, or the selection as a whole, has in it.
        $table = [
            ...(in_array($by, ['release', 'track'], true) ? ['Artist' => $value('hint')] : []),
            ...($has('streams') && $counted ? ['Counted by platforms' => $value('plays')] : []),
            ...($has('streams') ? [
                'Streams on statements' => $value('streams'),
                'Income from streams' => $value('stream_total'),
                'Per stream' => fn (array $of): ?float => $of['streams'] > 0 ? round($of['stream_total'] / $of['streams'], 6) : null,
            ] : []),
            ...($has('downloads') ? ['Downloads' => $value('downloads'), 'Income from downloads' => $value('download_total')] : []),
            ...($has('other') ? ['Other income' => $value('other_total')] : []),
            'Income' => $value('income'),
            ...($has('costs') ? ['Expenses' => $value('expense'), 'Net' => $value('net')] : []),
            ...($has('shares') ? ['Payee share' => $value('payee_share'), 'Still owed' => $value('still_owed'), 'Label keeps' => $value('label_result')] : []),
        ];
        $figures = $report['figures'];
        $whole = [...$figures, 'label' => 'Whole selection', 'hint' => null, 'other_total' => round($figures['income'] - $figures['stream_total'] - $figures['download_total'], 4)];

        return response()->streamDownload(function () use ($report, $table, $whole, $by): void {
            $stream = fopen('php://output', 'w');

            if ($stream === false) {
                throw new RuntimeException('The download stream could not be opened.');
            }

            // Text starting with =, +, - or @ would run as a formula in a spreadsheet.
            $safe = fn (mixed $cell): mixed => is_string($cell) && ! is_numeric($cell) && preg_match('/^[=+\-@\t\r]/', $cell) ? "'".$cell : $cell;
            $put = fn (array $row) => fputcsv($stream, array_map($safe, $row), ',', '"', '');

            $put([rtrim(self::GROUPINGS[$by], 's'), ...array_keys($table)]);

            foreach ([...$report['rows'], $whole] as $row) {
                $put([$row['label'], ...array_map(fn (Closure $cell): mixed => $cell($row), array_values($table))]);
            }

            fclose($stream);
        }, self::filename($selection, $label).'.csv', ['Content-Type' => 'text/csv']);
    }

    /**
     * Everything a report shows of a selection, the same for the page,
     * the PDF and the CSV. The page reads it without the shares.
     *
     * @param  'release'|'track'|'artist'|'month'|'year'  $by
     * @return array{
     *     filters: array<string, int|string|null>,
     *     chosen: array<string, array<string, int|string>|string|null>,
     *     figures: Figures,
     *     report: array{months: list<string>, total: float, platforms: list<Platform>, kinds: list<array{key: string, label: string, total: float, units: float}>, regions: list<array{label: string|null, total: float, units: float}>},
     *     uses: list<array{label: string|null, meaning: string|null, total: float, units: float}>,
     *     rows: list<Row>,
     * }
     */
    public static function report(Selection $selection, string $by, bool $withShares = true): array
    {
        return [
            'filters' => [...$selection->toArray(), 'by' => $by],
            'chosen' => $selection->chosen(),
            ...self::catalogue($selection, $by, $withShares),
            'report' => IncomeReport::of($selection->transactions(), $selection->plays(), $selection->range->column()),
            // Every platform has words of its own for what it pays for, so they are told for one alone.
            'uses' => $selection->platform === null || $selection->use !== null ? [] : IncomeReport::uses($selection->transactions()),
        ];
    }

    /**
     * The main figures of a selection and the rows of its catalogue,
     * with or without what the payees get of them.
     *
     * @param  'release'|'track'|'artist'|'month'|'year'  $by
     * @return array{figures: Figures, rows: list<Row>}
     */
    private static function catalogue(Selection $selection, string $by, bool $withShares): array
    {
        $plays = $selection->plays();
        $column = $selection->range->column();
        $label = app(CurrentLabel::class)->get();
        // Worked out once, by the rules of the profitability report and the statements, for the figures and the rows alike.
        // It reads every line of the selection again, apart by track, month and paid day: the slowest part of a report, which is why the page asks for it apart.
        $shares = $withShares && $label !== null ? app(ProfitabilityReport::class)->shares($label, $selection->transactions(), $column) : null;

        return [
            'figures' => IncomeReport::figures($selection->transactions(), $plays, $shares),
            'rows' => IncomeReport::catalogue($selection->transactions(), $plays, $by, $column, $shares),
        ];
    }

    /**
     * The groups of columns an export holds: those named in `columns`,
     * every one when it names none. "none" asks for the bare income.
     *
     * @return list<string>
     */
    private static function columns(Request $request): array
    {
        $asked = Filters::text($request, 'columns');

        return $asked === '' ? self::COLUMNS : array_values(array_intersect(self::COLUMNS, explode(',', $asked)));
    }

    /**
     * What a download of the report is called, without its ending: "release-report-example-release".
     */
    private static function filename(Selection $selection, Label $label): string
    {
        [$kind, $name] = $selection->subject();

        return Str::slug("{$kind} report ".($name ?? $label->name)) ?: 'report';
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
