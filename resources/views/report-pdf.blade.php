@php
    /** @var \App\Models\Label $label */
    $currency = $label->currency;
    $money = fn (float|int|null $value, int $digits = 2): string => $value === null ? '–' : number_format((float) $value, $digits).' '.$currency;
    $each = fn (float $total, float $units, int $digits = 4): string => $units > 0 ? $money($total / $units, $digits) : '–';
    $number = fn (float|int|null $value): string => $value === null ? '–' : number_format((float) $value);
    $day = fn (?string $date): ?string => $date === null ? null : \Carbon\CarbonImmutable::parse($date)->format('j M Y');
    $monthName = fn (string $label): string => preg_match('/^\d{4}-\d{2}$/', $label) === 1 ? \Carbon\CarbonImmutable::parse($label.'-01')->format('M Y') : $label;
    $country = fn (?string $code): string => $code === null ? 'Unknown' : (class_exists(\Locale::class) ? (\Locale::getDisplayRegion('-'.$code, 'en') ?: $code) : $code);

    $dates = match (true) {
        $filters['from'] !== null && $filters['to'] !== null => $day($filters['from']).' – '.$day($filters['to']),
        $filters['from'] !== null => 'From '.$day($filters['from']),
        $filters['to'] !== null => 'Until '.$day($filters['to']),
        default => 'All time',
    };
    $narrowed = array_filter([
        $chosen['artist'] ? 'Artist: '.$chosen['artist']['name'] : null,
        $chosen['release'] ? 'Release: '.$chosen['release']['name'] : null,
        $chosen['track'] ? 'Track: '.$chosen['track']['name'] : null,
        $chosen['platform'] ? 'Platform: '.$chosen['platform']['name'] : null,
        $chosen['kind'] ? 'Only: '.$chosen['kind']['label'] : null,
        $chosen['region'] ? 'Country: '.$country($chosen['region']) : null,
        $chosen['import'] ? 'Import: '.$chosen['import']['name'] : null,
        $chosen['use'] ? 'Paid for: '.$chosen['use'] : null,
    ]);

    $platforms = $report['platforms'];
    $counted = collect($platforms)->contains(fn (array $platform): bool => $platform['plays'] !== null);
    $pendingPlays = collect($platforms)->sum('pending_plays');
    $pendingTotal = collect($platforms)->sum('pending_total');
    $monthly = collect($report['months'])->map(fn (string $month, int $at): array => [
        'month' => $month,
        'income' => collect($platforms)->sum(fn (array $platform): float => $platform['series']['total'][$at]),
        'streams' => collect($platforms)->sum(fn (array $platform): float => $platform['series']['streams'][$at]),
        'stream_total' => collect($platforms)->sum(fn (array $platform): float => $platform['series']['stream_total'][$at]),
        'plays' => collect($platforms)->sum(fn (array $platform): float => $platform['series']['plays'][$at]),
    ]);
    $peak = max((float) $monthly->max('income'), 0.0);

    // The groups of columns the page shows; a report printed without naming any has them all.
    $columns ??= \App\Http\Controllers\ReportController::COLUMNS;
    $logo ??= null;
    $has = fn (string $group): bool => in_array($group, $columns, true);
    $shared = $has('shares') && $figures['payee_share'] !== null;
    $plain = fn (float|int|null $value, int $digits = 2): string => $value === null ? '–' : number_format((float) $value, $digits);
    // The columns of the catalogue table: a heading, and what a row or the whole selection has under it. Amounts stand without the currency, which the head of the report names.
    $table = array_values(array_filter([
        $has('streams') && $counted ? ['Counted', fn (array $of): string => $of['plays'] ? $number($of['plays']) : '–'] : null,
        $has('streams') ? ['Streams', fn (array $of): string => $of['streams'] > 0 ? $number($of['streams']) : '–'] : null,
        $has('streams') ? ['Per stream', fn (array $of): string => $of['streams'] > 0 ? $plain($of['stream_total'] / $of['streams'], 4) : '–'] : null,
        $has('downloads') ? ['Downloads', fn (array $of): string => $of['downloads'] > 0 ? $number($of['downloads']) : '–'] : null,
        $has('other') ? ['Other income', fn (array $of): string => $of['other_total'] != 0 ? $plain($of['other_total']) : '–'] : null,
        ['Income', fn (array $of): string => $plain($of['income'])],
        $has('costs') ? ['Expenses', fn (array $of): string => $of['expense'] != 0 ? $plain($of['expense']) : '–'] : null,
        $has('costs') ? ['Net', fn (array $of): string => $plain($of['net'])] : null,
        $shared ? ['Payee share', fn (array $of): string => $plain($of['payee_share'])] : null,
        $shared ? ['Still owed', fn (array $of): string => $plain($of['still_owed'])] : null,
        $shared ? ['Label keeps', fn (array $of): string => $plain($of['label_result'])] : null,
    ]));
    $whole = [...$figures, 'other_total' => $figures['income'] - $figures['stream_total'] - $figures['download_total']];
@endphp
<html>
<head>
    <meta charset="utf-8">
    <style>
        @page { margin: 20mm 18mm 22mm; }
        body { font-family: "DejaVu Sans", sans-serif; font-size: 8.5pt; line-height: 1.35; color: #111; }
        h1 { font-size: 17pt; margin: 2pt 0 2pt; }
        h2 { font-size: 10.5pt; margin: 16pt 0 5pt; padding-bottom: 3pt; border-bottom: 1px solid #111; }
        .label { font-size: 8pt; text-transform: uppercase; letter-spacing: 0.6pt; color: #555; }
        .meta { color: #555; margin: 0; }
        table { width: 100%; border-collapse: collapse; }
        th { text-align: left; font-weight: normal; color: #555; font-size: 7.5pt; padding: 3pt 6pt 3pt 0; border-bottom: 1px solid #999; }
        td { padding: 3pt 6pt 3pt 0; border-bottom: 1px solid #ddd; vertical-align: top; }
        tr { page-break-inside: avoid; }
        .n { text-align: right; white-space: nowrap; }
        .name { white-space: nowrap; }
        .fixed { table-layout: fixed; }
        .fixed th { white-space: normal; vertical-align: bottom; }
        th.n, td.n { padding-right: 0; padding-left: 6pt; }
        tfoot td { font-weight: bold; border-bottom: 0; border-top: 1px solid #999; }
        .figures td { width: 25%; border: 0; padding: 6pt 8pt 6pt 0; }
        .figures .value { font-size: 12.5pt; font-weight: bold; }
        .figures small, small { color: #555; font-size: 7.5pt; }
        .bar { background: #111; height: 5pt; }
        .note { color: #555; font-size: 7.5pt; margin: 4pt 0 0; }
        .logo { float: right; max-height: 44pt; max-width: 150pt; }
        .catalogue td, .catalogue th { font-size: 7.5pt; padding-right: 4pt; }
        .catalogue th { font-size: 6.5pt; }
    </style>
</head>
<body>
    @if ($logo !== null)
        <img class="logo" src="{{ $logo }}" alt="">
    @endif
    <div class="label">{{ $label->name }} · {{ $title }}</div>
    <h1>{{ $name }}</h1>
    <p class="meta">{{ $dates }}, by {{ $filters['date'] === 'paid' ? 'paid' : 'sale' }} date{{ $narrowed === [] ? '' : ' · '.implode(' · ', $narrowed) }}</p>
    <p class="meta">Made on {{ now()->format('j M Y') }}. Amounts in {{ $currency }}.</p>

    <table class="figures" style="margin-top: 10pt">
        <tr>
            <td><small>Income</small><br><span class="value">{{ $money($figures['income']) }}</span></td>
            <td><small>Expenses</small><br><span class="value">{{ $money($figures['expense']) }}</span></td>
            <td><small>Net</small><br><span class="value">{{ $money($figures['net']) }}</span></td>
            <td><small>Downloads</small><br><span class="value">{{ $number($figures['downloads']) }}</span><br><small>{{ $each($figures['download_total'], $figures['downloads'], 2) }} each</small></td>
        </tr>
        <tr>
            <td><small>Streams on statements</small><br><span class="value">{{ $number($figures['streams']) }}</span><br><small>{{ $each($figures['stream_total'], $figures['streams']) }} per stream</small></td>
            <td><small>Income from streams</small><br><span class="value">{{ $money($figures['stream_total']) }}</span></td>
            @if ($counted)
                <td><small>Counted by the platforms</small><br><span class="value">{{ $number($figures['plays']) }}</span><br><small>plays</small></td>
                <td><small>Not on statements yet</small><br><span class="value">{{ $number($pendingPlays) }}</span><br><small>plays, about {{ $money($pendingTotal) }} to come</small></td>
            @else
                <td></td><td></td>
            @endif
        </tr>
        @if ($shared)
            <tr>
                <td><small>Payee share</small><br><span class="value">{{ $money($figures['payee_share']) }}</span><br><small>of the net, under the contracts</small></td>
                <td><small>Still owed</small><br><span class="value">{{ $money($figures['still_owed']) }}</span><br><small>to the payees, after advances and payouts</small></td>
                <td><small>Label keeps</small><br><span class="value">{{ $money($figures['label_result']) }}</span><br><small>the net less the payee share</small></td>
                <td></td>
            </tr>
        @endif
    </table>

    @if ($monthly->isNotEmpty())
        <h2>Month by month</h2>
        <table>
            <thead><tr><th>Month</th><th style="width: 30%"></th><th class="n">Income</th><th class="n">Streams on statements</th><th class="n">Per stream</th>@if ($counted)<th class="n">Counted by the platforms</th>@endif</tr></thead>
            <tbody>
                @foreach ($monthly as $row)
                    <tr>
                        <td class="name">{{ $monthName($row['month']) }}</td>
                        <td><div class="bar" style="width: {{ $peak > 0 ? round(max($row['income'], 0) / $peak * 100, 1) : 0 }}%"></div></td>
                        <td class="n">{{ $money($row['income']) }}</td>
                        <td class="n">{{ $row['streams'] > 0 ? $number($row['streams']) : '–' }}</td>
                        <td class="n">{{ $each($row['stream_total'], $row['streams']) }}</td>
                        @if ($counted)<td class="n">{{ $row['plays'] > 0 ? $number($row['plays']) : '–' }}</td>@endif
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    @if ($platforms !== [])
        <h2>Platforms</h2>
        {{-- Nine columns on a page: their widths are set, so a long name wraps and no column leaves the page. --}}
        <table class="fixed">
            <thead><tr><th style="width: {{ $counted ? 21 : 40 }}%">Platform</th><th class="n" style="width: 12%">Income</th><th class="n" style="width: 6%">Share</th><th class="n" style="width: 9%">Streams</th><th class="n" style="width: 11%">Per stream</th><th class="n" style="width: 9%">Downloads</th>@if ($counted)<th class="n" style="width: 9%">Counted</th><th class="n" style="width: 11%">Per counted play</th><th class="n" style="width: 12%">Not on statements</th>@endif</tr></thead>
            <tbody>
                @foreach ($platforms as $platform)
                    <tr>
                        <td>{{ $platform['name'] }}</td>
                        <td class="n">{{ $money($platform['total']) }}</td>
                        <td class="n">{{ $report['total'] > 0 ? round($platform['total'] / $report['total'] * 100).'%' : '–' }}</td>
                        <td class="n">{{ $platform['streams'] > 0 ? $number($platform['streams']) : '–' }}</td>
                        <td class="n">{{ $each($platform['stream_total'], $platform['streams']) }}</td>
                        <td class="n">{{ $platform['downloads'] > 0 ? $number($platform['downloads']) : '–' }}</td>
                        @if ($counted)
                            <td class="n">{{ $number($platform['plays']) }}</td>
                            <td class="n">{{ $money($platform['per_play'], 4) }}</td>
                            <td class="n">{{ $platform['pending_plays'] ? $number($platform['pending_plays']) : '–' }}@if ($platform['pending_total'])<br><small>about {{ $money($platform['pending_total']) }}</small>@endif</td>
                        @endif
                    </tr>
                @endforeach
            </tbody>
        </table>
        @if ($counted)
            <p class="note">Counted is what a platform's own figures say was played. Per counted play is what the statements paid for streams, for every play counted in the months they cover. Not on statements yet are the plays counted after the platform's last statement, valued at that rate: an estimate.</p>
        @endif
    @endif

    @if ($report['total'] > 0)
        <table style="margin-top: 0"><tr>
            <td style="width: 50%; border: 0; padding: 0 12pt 0 0">
                <h2>What it was</h2>
                <table>
                    @foreach ($report['kinds'] as $kind)
                        <tr><td>{{ $kind['label'] }}</td><td class="n">{{ $kind['units'] > 0 ? $number($kind['units']) : '–' }}</td><td class="n">{{ $money($kind['total']) }}</td></tr>
                    @endforeach
                </table>
            </td>
            <td style="width: 50%; border: 0; padding: 0 0 0 12pt">
                <h2>Where it was</h2>
                <table>
                    @foreach ($report['regions'] as $region)
                        <tr><td>{{ $country($region['label']) }}</td><td class="n">{{ $region['units'] > 0 ? $number($region['units']) : '–' }}</td><td class="n">{{ $money($region['total']) }}</td></tr>
                    @endforeach
                </table>
            </td>
        </tr></table>
    @endif

    @if ($uses !== [])
        <h2>What {{ $chosen['platform']['name'] }} paid for</h2>
        <table>
            @foreach ($uses as $use)
                <tr><td>{{ $use['label'] ?? 'Not named on the statement' }}@if ($use['meaning']) <small>{{ $use['meaning'] }}</small>@endif</td><td class="n">{{ $use['units'] > 0 ? $number($use['units']) : '–' }}</td><td class="n">{{ $money($use['total']) }}</td></tr>
            @endforeach
        </table>
    @endif

    @if ($rows !== [])
        <h2>{{ $grouping }}</h2>
        <table class="fixed catalogue">
            <thead><tr><th style="width: {{ max(16, 100 - count($table) * 8.4) }}%">{{ rtrim($grouping, 's') }}</th>@foreach ($table as [$heading])<th class="n">{{ $heading }}</th>@endforeach</tr></thead>
            <tbody>
                @foreach ($rows as $row)
                    <tr>
                        <td>{{ $monthName($row['label']) }}@if ($row['hint'])<br><small>{{ $row['hint'] }}</small>@endif</td>
                        @foreach ($table as [, $cell])<td class="n">{{ $cell($row) }}</td>@endforeach
                    </tr>
                @endforeach
            </tbody>
            <tfoot>
                <tr>
                    <td>Whole selection</td>
                    @foreach ($table as [, $cell])<td class="n">{{ $cell($whole) }}</td>@endforeach
                </tr>
            </tfoot>
        </table>
        @if ($more > 0)
            <p class="note">The first {{ $number(count($rows)) }} are listed; {{ $number($more) }} more are in the report on screen.</p>
        @endif
        @if (in_array($filters['by'], ['artist', 'release'], true))
            <p class="note">{{ $filters['by'] === 'artist' ? 'Music with several artists counts for each of them' : 'The plays of a track on several releases count for each of them' }}, so the rows can add up to more than the selection.</p>
        @endif
        @if ($shared)
            <p class="note">Payee share is what the payees get of the net under their contracts. Still owed is what the payees still have to get on the day of this report: advances, the payees' part of expenses and payouts are set against what each payee took in first, by the day it was paid, and income the label has not been paid yet is not owed. An opening balance or money a payee paid back is owed on the release it is booked on. Label keeps is the net less the payee share.</p>
        @endif
    @endif
</body>
</html>
