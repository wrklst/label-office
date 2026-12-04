<?php

namespace App\Support;

use App\Enums\LabelRole;
use App\Models\User;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Laravel\Passport\Client;
use LogicException;
use Symfony\Component\HttpFoundation\Response;

/**
 * The page Laravel Passport shows a signed-in person when an app, such
 * as an MCP client, asks to be connected to their account.
 */
class OAuthConsent
{
    /**
     * Anyone can register an app under any name, so the page does not
     * rest on the name: it says where the access is sent, which the app
     * cannot make up, and what the app will be able to do.
     *
     * @param  array<string, mixed>  $parameters  What Passport hands its view: the client, the user, the request and the token of the answer.
     */
    public static function page(array $parameters): Response
    {
        $client = $parameters['client'] ?? null;
        $user = $parameters['user'] ?? null;
        $request = $parameters['request'] ?? null;

        if (! $client instanceof Client || ! $user instanceof User || ! $request instanceof Request) {
            throw new LogicException('Passport did not say which app asks whom.');
        }

        $labels = $user->labels()->wherePivot('role', LabelRole::Admin->value)->orderBy('name')->get();
        $target = (string) ($request->query('redirect_uri') ?? ($client->redirect_uris[0] ?? ''));
        $scheme = (string) parse_url($target, PHP_URL_SCHEME);
        $host = (string) parse_url($target, PHP_URL_HOST);

        return Inertia::render('auth/oauth-authorize', [
            'client' => ['id' => (string) $client->getKey(), 'name' => $client->name],
            'sentTo' => in_array($scheme, ['http', 'https'], true) ? $host : "{$scheme}://{$host}",
            'onThisComputer' => in_array($host, ['localhost', '127.0.0.1', '[::1]'], true),
            'authToken' => $parameters['authToken'] ?? '',
            'csrfToken' => csrf_token(),
            'user' => $user->only(['name', 'email']),
            // Not "label" and "labels": every page gets those from the application, and here they would stand in their place.
            'worksIn' => ($labels->firstWhere('id', $user->current_label_id) ?? $labels->first())?->name,
            'labelsRun' => $labels->count(),
        ])->toResponse($request);
    }
}
