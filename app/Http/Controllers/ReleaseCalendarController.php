<?php

namespace App\Http\Controllers;

use App\Models\Label;
use App\Models\Release;
use App\Services\Catalog\ReleaseCalendar;
use App\Services\Catalog\ReleaseReadiness;
use App\Support\CurrentLabel;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The release dates and pre-order dates of a label as a calendar, and
 * the feed a calendar application reads them from.
 */
class ReleaseCalendarController extends Controller
{
    public function __construct(private readonly CurrentLabel $currentLabel) {}

    /**
     * One month, with the days of the weeks it begins and ends in.
     */
    public function index(Request $request): Response
    {
        $input = $request->validate(['month' => ['nullable', 'date_format:Y-m']]);
        $month = CarbonImmutable::createFromFormat('!Y-m', $input['month'] ?? today()->format('Y-m')) ?: CarbonImmutable::today()->startOfMonth();
        $from = $month->startOfWeek(CarbonImmutable::MONDAY);
        $to = $month->endOfMonth()->endOfWeek(CarbonImmutable::SUNDAY)->startOfDay();
        $releases = ReleaseCalendar::releases((int) $this->currentLabel->id(), $from, $to);
        // What a release still lacks is said for the ones that are yet to come out.
        $missing = ReleaseReadiness::missing($releases->filter(fn (Release $release): bool => $release->released_on?->gte(today()) ?? false)->values());

        return Inertia::render('calendar/index', [
            'month' => $month->format('Y-m'),
            'previous' => $month->subMonth()->format('Y-m'),
            'next' => $month->addMonth()->format('Y-m'),
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'today' => today()->toDateString(),
            'entries' => array_map(fn (array $entry): array => [...$entry, 'missing' => $missing[$entry['id']] ?? []], ReleaseCalendar::entries($releases, $from, $to)),
        ]);
    }

    /**
     * The address of the feed, which is on no page: whoever has it reads
     * the days of releases that are not out yet.
     */
    public function feedAddress(): JsonResponse
    {
        return $this->address($this->label());
    }

    /**
     * Give the feed an address, or a new one: the address before stops working.
     */
    public function makeFeed(): JsonResponse
    {
        $label = $this->label();
        $label->forceFill(['calendar_token' => Str::random(40)])->save();

        return $this->address($label);
    }

    public function closeFeed(): JsonResponse
    {
        $label = $this->label();
        $label->forceFill(['calendar_token' => null])->save();

        return $this->address($label);
    }

    /**
     * The feed itself, for a calendar application: it knows no sign-in,
     * so the address is what lets it in.
     */
    public function feed(string $token): HttpResponse
    {
        $label = Label::query()->where('calendar_token', $token)->firstOrFail();

        return response(ReleaseCalendar::ics($label), 200, [
            'Content-Type' => 'text/calendar; charset=utf-8',
            'Content-Disposition' => 'inline; filename="releases.ics"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    private function label(): Label
    {
        return $this->currentLabel->get() ?? abort(404);
    }

    private function address(Label $label): JsonResponse
    {
        return response()->json(['url' => $label->calendar_token === null ? null : route('calendar.feed', $label->calendar_token)])
            ->header('Cache-Control', 'no-store');
    }
}
