<?php

namespace App\Services\Api;

use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/**
 * A request to the API made from inside the application, for the MCP
 * server: it goes through everything a request from outside goes
 * through, with the token of whoever asked, so a tool can do exactly
 * what that token can do through the API and nothing else.
 */
class ApiCall
{
    /** What an address may be made of: the names and numbers of the API, and nothing that leads elsewhere. */
    private const string ADDRESS = '#^[A-Za-z0-9_\-]+([/.][A-Za-z0-9_\-]+)*$#';

    public function __construct(private readonly Kernel $kernel) {}

    /**
     * @param  array<string, mixed>  $query
     * @param  array<string, mixed>  $data
     * @return array{status: int, body: mixed}
     */
    public function send(Request $from, string $method, string $path, array $query = [], array $data = []): array
    {
        $path = Str::after(trim($path, '/'), 'api/v1/');

        if (preg_match(self::ADDRESS, $path) !== 1) {
            return ['status' => 404, 'body' => ['message' => 'This is not an address of the API. Addresses look like "releases" or "releases/12/tracks"; search with the query, not in the address.']];
        }

        $method = Str::upper($method);
        $request = Request::create(
            url("api/v1/{$path}").($query === [] ? '' : '?'.http_build_query($query)),
            $method,
            server: [
                'HTTP_AUTHORIZATION' => 'Bearer '.$from->bearerToken(),
                'HTTP_ACCEPT' => 'application/json',
                'CONTENT_TYPE' => 'application/json',
                'REMOTE_ADDR' => $from->ip(),
            ],
            content: $method === 'GET' ? null : json_encode($data === [] ? (object) [] : $data, JSON_THROW_ON_ERROR),
        );

        // Signed in with a token, the session pages would take the token too: only what the API itself offers is passed on.
        try {
            $offered = Str::startsWith((string) Route::getRoutes()->match($request)->getName(), 'api.');
        } catch (HttpExceptionInterface) {
            $offered = false;
        }

        if (! $offered) {
            return ['status' => 404, 'body' => ['message' => "The API has no {$method} {$path}. Find what it offers with find_endpoints."]];
        }

        try {
            $response = $this->kernel->handle($request);
        } finally {
            // The request in between must not stay the one the application answers.
            app()->instance('request', $from);
            Facade::clearResolvedInstance('request');
        }

        $content = (string) $response->getContent();
        $body = json_decode($content, true);

        return [
            'status' => $response->getStatusCode(),
            'body' => $body ?? ($content === ''
                ? ['message' => 'The answer is a file or a stream, which this tool cannot pass on. Fetch it from the API itself: '.$request->fullUrl()]
                : Str::limit($content, 2000)),
        ];
    }
}
