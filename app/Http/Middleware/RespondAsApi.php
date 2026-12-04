<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Contracts\Support\Responsable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ViewErrorBag;
use Inertia\Inertia;
use Inertia\Support\Header;
use Symfony\Component\HttpFoundation\Response;

/**
 * Lets a program use what the pages of the app use. The API serves the
 * same actions as the app, so whatever the app can do the API can do,
 * with the same checks. Only the answer differs: a page answers with
 * what it shows, as JSON; a change answers with its message, what it
 * created and where the result is read, instead of sending a browser on.
 */
class RespondAsApi
{
    /**
     * The records the action added, noted while it runs.
     *
     * @var list<array{record: string, id: mixed}>
     */
    private array $created = [];

    /** Whether the action is running. The listener outlives the request where one process serves many, and notes nothing then. */
    private bool $listening = false;

    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        // The actions flash their message and their errors to a session and send the browser
        // back; a program has neither, so the request gets a session that lives only as long as it.
        config(['session.driver' => 'array']);
        $session = app('session')->driver();
        $session->flush();
        $session->start();
        $request->setLaravelSession($session);

        $request->headers->set(Header::INERTIA, 'true');
        $request->headers->set('Accept', 'application/json');
        $request->headers->remove('referer');

        $this->listening = true;
        Event::listen('eloquent.created: *', function (string $event, array $models): void {
            if ($this->listening && $models[0] instanceof Model) {
                $this->created[] = ['record' => $models[0]->getTable(), 'id' => $models[0]->getKey()];
            }
        });

        try {
            $response = $next($request);
        } finally {
            $this->listening = false;
        }

        if ($response instanceof JsonResponse && $response->headers->has(Header::INERTIA)) {
            return response()->json($this->props($request, $response->getData(true)));
        }

        if (! $response instanceof RedirectResponse) {
            return $response;
        }

        $errors = $session->get('errors');

        if ($errors instanceof ViewErrorBag && $errors->any()) {
            return response()->json(['message' => $errors->first(), 'errors' => $errors->getBag('default')->toArray()], 422);
        }

        $toast = Inertia::getFlashed($request)['toast'] ?? null;

        if (($toast['type'] ?? null) === 'error') {
            return response()->json(['message' => $toast['message']], 422);
        }

        return response()->json(array_filter([
            'message' => $toast['message'] ?? null,
            'location' => $this->location($request, $response),
            'created' => $this->created,
        ]));
    }

    /**
     * What a page shows. "?only=" names the parts to answer with, as the
     * pages themselves ask for a part. A part a page loads after it is
     * shown, such as what the public databases say about a release, is
     * not in the first answer: the action runs once more for it alone.
     *
     * @param  array{component?: string, props?: array<string, mixed>}  $page
     * @return array<string, mixed>
     */
    private function props(Request $request, array $page): array
    {
        $props = $page['props'] ?? [];
        $only = array_filter(explode(',', (string) $request->query('only')));

        if ($only === []) {
            return $props;
        }

        if (array_diff($only, array_keys($props)) !== [] && isset($page['component'])) {
            $request->headers->set(Header::PARTIAL_COMPONENT, $page['component']);
            $request->headers->set(Header::PARTIAL_ONLY, implode(',', $only));

            $part = $request->route()?->run();

            if ($part instanceof Responsable) {
                $part = $part->toResponse($request);
            }

            if ($part instanceof JsonResponse) {
                $props = [...$props, ...($part->getData(true)['props'] ?? [])];
            }
        }

        return Arr::only($props, $only);
    }

    /**
     * Where the app sent the browser, as the address the API reads it at. An action
     * that sends the browser back where it came from names no place.
     */
    private function location(Request $request, RedirectResponse $response): ?string
    {
        $target = $response->getTargetUrl();

        if (parse_url($target, PHP_URL_HOST) !== $request->getHost()) {
            return $target;
        }

        $path = trim((string) parse_url($target, PHP_URL_PATH), '/');
        $query = parse_url($target, PHP_URL_QUERY);

        return $path === '' ? null : url('api/v1/'.$path).($query ? "?{$query}" : '');
    }
}
