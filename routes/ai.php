<?php

use App\Enums\ApiAccess;
use App\Mcp\Servers\LabelOfficeServer;
use Illuminate\Support\Facades\Route;
use Laravel\Mcp\Facades\Mcp;

/*
 * The MCP server, for AI assistants; see docs/53-api-and-mcp.md. It signs
 * in like the API, with an access token of Laravel Passport: one made
 * under Settings → API tokens, or one an assistant got when a person
 * connected it to their account through OAuth.
 */

Mcp::web('/mcp', LabelOfficeServer::class)
    ->middleware(['throttle:api', 'auth:api', 'label.token', ApiAccess::Read->middleware()])
    ->name('mcp');

// What an assistant reads to find out how to connect, and where it registers itself to ask a person for access.
Route::middleware('throttle:60,1')->group(fn () => Mcp::oauthRoutes());

// Registering asks for nothing, not even an account, and writes a row each time.
collect(Route::getRoutes()->getRoutes())
    ->first(fn (Illuminate\Routing\Route $route): bool => $route->uri() === 'oauth/register')
    ?->middleware('throttle:6,1');
