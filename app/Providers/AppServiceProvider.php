<?php

namespace App\Providers;

use App\Enums\ApiAccess;
use App\Models\ApiToken;
use App\Services\Api\ApiRoutes;
use App\Services\Imports\ImporterRegistry;
use App\Support\ClampedPaginator;
use App\Support\CurrentLabel;
use App\Support\InstallationSettings;
use App\Support\OAuthConsent;
use App\Support\OAuthKeys;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterval;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Laravel\Passport\AccessToken;
use Laravel\Passport\Passport;
use League\OAuth2\Server\AuthorizationServer;
use League\OAuth2\Server\ResourceServer;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->scoped(CurrentLabel::class);
        $this->app->singleton(ImporterRegistry::class);
        $this->app->bind(LengthAwarePaginator::class, ClampedPaginator::class);

        ApiRoutes::registerAliases();

        // Passport reads this when it sets up its routes, which is before this provider boots.
        Passport::$deviceCodeGrantEnabled = false;
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        InstallationSettings::apply();

        $this->configureDefaults();
        $this->configureApiAccess();
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }

    /**
     * How programs sign in: with access tokens of Laravel Passport, for
     * the API and for the MCP server alike. Only what is used is switched
     * on: tokens made under Settings → API tokens, and apps a person
     * connects through OAuth with a code and PKCE.
     */
    protected function configureApiAccess(): void
    {
        // The keys are fetched when a token is signed or checked, and for nothing else.
        $this->app->beforeResolving(AuthorizationServer::class, fn () => OAuthKeys::ensure());
        $this->app->beforeResolving(ResourceServer::class, fn () => OAuthKeys::ensure());

        Passport::useTokenModel(ApiToken::class);

        Passport::tokensCan([
            ...array_combine(
                array_map(fn (ApiAccess $access): string => $access->value, ApiAccess::cases()),
                array_map(fn (ApiAccess $access): string => $access->description(), ApiAccess::cases()),
            ),
            ApiAccess::CONNECTED_APP => 'Read and change everything you can in the labels you run.',
        ]);

        // OAuth is only for connecting an app: one that names no scope asks for that of a connected app.
        Passport::setDefaultScope(ApiAccess::CONNECTED_APP);

        // A connected app renews its access by itself; what it holds at one time does not last long.
        Passport::tokensExpireIn(CarbonInterval::day());
        Passport::refreshTokensExpireIn(CarbonInterval::days(90));

        Passport::authorizationView(OAuthConsent::page(...));

        // A website asks from the browser of each of its visitors, who share one token; everything else is counted per token.
        RateLimiter::for('api', function (Request $request): Limit {
            $token = $request->user()?->currentAccessToken();
            $ofOneProgram = $token instanceof AccessToken && ($token->can(ApiAccess::Read->value) || $token->can(ApiAccess::CONNECTED_APP));

            return Limit::perMinute(300)->by($ofOneProgram ? 'token:'.$token->oauth_access_token_id : (string) $request->ip());
        });
    }
}
