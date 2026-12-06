<?php

namespace App\Services\Api;

use App\Enums\ApiAccess;
use App\Http\Middleware\RespondAsApi;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as Router;
use Illuminate\Support\Str;

/**
 * Which pages and actions of the app the API serves. The API has no
 * actions of its own for the label's records: it serves the ones the
 * pages use, under /api/v1 and signed in with a token, so the app and
 * the API can never do different things with the same request. Reading
 * needs a token that reads, everything else one that changes.
 */
class ApiRoutes
{
    /** What signs a browser in and scopes it to a label: the API does both from the token. */
    private const array REPLACED = ['web', 'auth', 'verified', 'label', 'label.admin'];

    /**
     * The only settings a token reaches. The others hold logins of other
     * services, the people of the label, its tokens, its backups and the
     * version of the installation: a token that leaked must not reach them.
     */
    private const array OPEN_SETTINGS = ['settings/label', 'settings/territories'];

    /** What only a person at a screen has a use for. */
    private const array NOT_OFFERED = ['handbook'];

    /** Where a payee is paid: a token that leaked must reach no bank account. */
    private const string PAYMENT_DETAILS = '/payment-details';

    /**
     * The name a controller goes by in the routes of the API: its own with
     * this in front, which PHP is told is the same class. Wayfinder writes
     * the helpers of the interface per controller and action as the routes
     * name them, and breaks every one whose action has two routes. Under
     * its other name the twin of the API is no second route of that action.
     */
    private const string ALIAS = 'Api\\';

    /**
     * Whether a route of the app is also a route of the API: everything
     * an admin of a label does in it, apart from the settings above and
     * from where its payees are paid.
     */
    public static function offers(Route $route): bool
    {
        $uri = $route->uri();

        return in_array('label.admin', $route->middleware(), true)
            && ! Str::startsWith($uri, self::NOT_OFFERED)
            && ! Str::contains($uri, self::PAYMENT_DETAILS)
            && (! Str::startsWith($uri, 'settings') || Str::startsWith($uri, self::OPEN_SETTINGS));
    }

    /**
     * Teach PHP the other names of the controllers. A name is only looked
     * up when a route of the API is used, so nothing is loaded ahead.
     */
    public static function registerAliases(): void
    {
        spl_autoload_register(static function (string $class): void {
            if (str_starts_with($class, self::ALIAS) && class_exists($original = substr($class, strlen(self::ALIAS)))) {
                class_alias($original, $class);
            }
        });
    }

    /**
     * Give every route the API offers its twin. Called where the API's
     * routes are defined, after the routes of the app.
     */
    public static function mirror(): void
    {
        foreach (Router::getRoutes()->getRoutes() as $route) {
            if (! self::offers($route)) {
                continue;
            }

            $access = in_array('GET', $route->methods(), true) ? ApiAccess::Read : ApiAccess::Write;

            $uses = $route->getAction('uses');

            $twin = Router::match($route->methods(), $route->uri(), is_string($uses) ? self::ALIAS.ltrim($uses, '\\') : $uses)
                ->middleware([RespondAsApi::class, $access->middleware(), ...array_values(array_diff($route->middleware(), self::REPLACED))])
                ->where($route->wheres)
                ->setDefaults($route->defaults)
                ->withTrashed($route->allowsTrashedBindings());

            $twin->setBindingFields($route->bindingFields());

            if ($route->getName() !== null) {
                $twin->name($route->getName());
            }
        }
    }
}
