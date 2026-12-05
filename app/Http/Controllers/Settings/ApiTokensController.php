<?php

namespace App\Http\Controllers\Settings;

use App\Enums\ApiAccess;
use App\Http\Controllers\Controller;
use App\Http\Requests\ApiTokenRequest;
use App\Models\ApiToken;
use App\Support\CurrentLabel;
use App\Support\OAuthConsent;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The tokens programs use to reach the label through the API and the MCP
 * server, and the apps the signed-in admin connected to their account.
 */
class ApiTokensController extends Controller
{
    public function index(Request $request, CurrentLabel $currentLabel): Response
    {
        return Inertia::render('settings/api-tokens', [
            'tokens' => ApiToken::query()
                ->where('label_id', $currentLabel->id())
                ->where('revoked', false)
                ->with('maker:id,name')
                ->latest()
                ->get()
                ->map(fn (ApiToken $token): array => [
                    'id' => $token->id,
                    'name' => $token->name,
                    'access' => ApiAccess::of($token->scopes)?->label(),
                    'made_by' => $token->maker?->name,
                    'created_at' => $token->created_at?->toIso8601String(),
                    'last_used_at' => $token->last_used_at?->toIso8601String(),
                    'expires_at' => $token->isUnlimited() ? null : $token->expires_at?->toIso8601String(),
                    'expired' => (bool) $token->expires_at?->isPast(),
                ]),
            'apps' => $this->connectedApps($request)
                ->with('client')
                ->get()
                ->groupBy('client_id')
                ->map(fn (Collection $tokens, string $client): array => [
                    'id' => $client,
                    'name' => $tokens->first()->client?->name,
                    'sent_to' => OAuthConsent::sentTo((string) ($tokens->first()->client->redirect_uris[0] ?? '')) ?: null,
                    'connected_at' => $tokens->min('created_at')?->toIso8601String(),
                    'last_used_at' => $tokens->max('last_used_at')?->toIso8601String(),
                ])
                ->values(),
            'levels' => array_map(fn (ApiAccess $access): array => [
                'id' => $access->value,
                'name' => $access->label(),
                'description' => $access->description(),
            ], ApiAccess::cases()),
            'days' => ApiTokenRequest::DAYS,
            'apiUrl' => url('api/v1'),
            'mcpUrl' => url('mcp'),
        ]);
    }

    /**
     * Make a token for the label. It acts as the admin who makes it and is
     * handed to the page once: only that admin, in that answer, reads it.
     */
    public function store(ApiTokenRequest $request, CurrentLabel $currentLabel): RedirectResponse
    {
        [$token, $plain] = ApiToken::issue(
            $currentLabel->get(),
            $request->user(),
            $request->validated('name'),
            $request->access(),
            $request->expiresAt(),
        );

        Inertia::flash('apiToken', ['name' => $token->name, 'token' => $plain]);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Token made. Copy it now: it is not shown again.')]);

        return back();
    }

    /**
     * Take a token of the label out of use, whoever of its admins made it.
     */
    public function destroy(string $token, CurrentLabel $currentLabel): RedirectResponse
    {
        ApiToken::query()->where('label_id', $currentLabel->id())->findOrFail($token)->withdraw();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Token deleted. It stopped working.')]);

        return back();
    }

    /**
     * Disconnect an app from the account of the signed-in admin: what it
     * holds stops working, and so does what would renew it.
     */
    public function disconnect(Request $request, string $client): RedirectResponse
    {
        $tokens = $this->connectedApps($request)->where('client_id', $client)->get();

        abort_if($tokens->isEmpty(), 404);

        $tokens->each->withdraw();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('App disconnected.')]);

        return back();
    }

    /**
     * The tokens of apps the signed-in person connected through OAuth that
     * still work or can still be renewed. They belong to the person, not
     * to a label, so each admin sees and disconnects only their own.
     *
     * @return Builder<ApiToken>
     */
    private function connectedApps(Request $request): Builder
    {
        return ApiToken::query()
            ->where('user_id', $request->user()->id)
            ->whereNull('label_id')
            ->where('revoked', false)
            ->where(fn (Builder $query) => $query
                ->where('expires_at', '>', now())
                ->orWhereHas('refreshToken', fn (Builder $refresh) => $refresh->where('revoked', false)->where('expires_at', '>', now())));
    }
}
