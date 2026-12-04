<?php

namespace App\Http\Middleware;

use App\Enums\ApiAccess;
use App\Enums\LabelRole;
use App\Models\ApiToken;
use App\Models\User;
use App\Support\CurrentLabel;
use Closure;
use Illuminate\Http\Request;
use Laravel\Passport\AccessToken;
use Symfony\Component\HttpFoundation\Response;

/**
 * Scopes a request that signed in with an access token to one label,
 * as SetCurrentLabel does for a browser: the label the token was made
 * for, or for an app connected through OAuth the label its user works
 * in. A label is only ever opened to someone who runs it, so a token
 * stops working when its user leaves the label or is made a payee.
 */
class UseTokenLabel
{
    public function __construct(private readonly CurrentLabel $currentLabel) {}

    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $accessToken = $user instanceof User ? $user->currentAccessToken() : null;

        // Only a token that is in the table counts: nothing else says which label it opens.
        $token = $accessToken instanceof AccessToken ? ApiToken::query()->find($accessToken->oauth_access_token_id) : null;

        if (! $user instanceof User || $token === null || $token->revoked || $token->expires_at?->isPast()) {
            return response()->json(['message' => 'Unauthenticated.'], 401);
        }

        // Only a connected app goes without a label of its own. Any other token without one is refused.
        if ($token->label_id === null && ! $token->can(ApiAccess::CONNECTED_APP)) {
            return response()->json(['message' => 'Unauthenticated.'], 401);
        }

        $labels = $user->labels()->wherePivot('role', LabelRole::Admin->value)->orderBy('name')->get();
        $label = $token->label_id !== null
            ? $labels->firstWhere('id', $token->label_id)
            : ($labels->firstWhere('id', $user->current_label_id) ?? $labels->first());

        if ($label === null) {
            return response()->json(['message' => 'This token opens no label: its user does not run one.'], 403);
        }

        $token->markUsed();
        $this->currentLabel->set($label, LabelRole::Admin);

        return $next($request);
    }
}
