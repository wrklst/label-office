<?php

namespace App\Models;

use App\Enums\ApiAccess;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;
use Laravel\Passport\ClientRepository;
use Laravel\Passport\Passport;
use Laravel\Passport\Token;
use League\OAuth2\Server\AuthorizationServer;
use RuntimeException;

/**
 * An access token of Laravel Passport, with what this application adds
 * to it. A token made under Settings → API tokens opens one label and
 * acts as the admin who made it. A token an app got through OAuth, such
 * as an MCP client a person connected, belongs to no label: it works in
 * the label that person works in. Either way a token opens a label only
 * as long as its user runs it. The token itself is shown once, when it
 * is made; what is kept cannot be turned back into it.
 *
 * @property string $id
 * @property int|null $user_id
 * @property string $client_id
 * @property int|null $label_id
 * @property string|null $name
 * @property list<string> $scopes
 * @property bool $revoked
 * @property CarbonImmutable|null $expires_at
 * @property CarbonImmutable|null $last_used_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
class ApiToken extends Token
{
    /** How long a token lasts that was made without an end: it is shown as lasting for good. */
    public const int UNLIMITED_YEARS = 50;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'scopes' => 'array',
            'revoked' => 'bool',
            'expires_at' => 'immutable_datetime',
            'last_used_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<Label, $this>
     */
    public function label(): BelongsTo
    {
        return $this->belongsTo(Label::class);
    }

    /**
     * The admin who made the token and as whom it acts. Passport's own
     * "user" looks the model up through the client of each token, which
     * a list of tokens has not loaded; here there is one kind of user.
     *
     * @return BelongsTo<User, $this>
     */
    public function maker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * Make a token for a label that acts as the given admin. The second
     * value is the token to hand out: it cannot be read again afterwards.
     *
     * @return array{self, string}
     */
    public static function issue(Label $label, User $user, string $name, ApiAccess $access, ?CarbonInterface $expiresAt = null): array
    {
        $clients = app(ClientRepository::class);

        try {
            $clients->personalAccessClient('users');
        } catch (RuntimeException) {
            $clients->createPersonalAccessGrantClient(config('app.name').' API tokens', 'users');
        }

        // The lifetime is read when Passport's server is built, so it is built anew for this token.
        Passport::personalAccessTokensExpireIn($expiresAt ?? now()->addYears(self::UNLIMITED_YEARS));
        app()->forgetInstance(AuthorizationServer::class);

        // In one piece: a token that did not get its label must not exist.
        return DB::transaction(function () use ($label, $user, $name, $access): array {
            $result = $user->createToken($name, $access->scopes());
            $token = $result->getToken();

            if (! $token instanceof self) {
                throw new RuntimeException('The token was made but could not be found again.');
            }

            $token->forceFill(['label_id' => $label->id])->save();

            return [$token, $result->accessToken];
        });
    }

    /**
     * Take the token out of use, together with what would renew it.
     */
    public function withdraw(): void
    {
        $this->refreshToken?->revoke();
        $this->revoke();
    }

    /**
     * Remove the apps that registered themselves to be connected and are
     * not: registering asks for nothing, so anyone can fill the table.
     * An app that holds a token, or a code it is about to swap for one,
     * stays, and so does the client the tokens of the settings are made with.
     */
    public static function pruneUnusedApps(): int
    {
        return Passport::client()->newQuery()
            ->where('created_at', '<', now()->subDay())
            ->where('grant_types', 'not like', '%personal_access%')
            ->whereDoesntHave('tokens')
            ->whereDoesntHave('authCodes')
            ->delete();
    }

    /**
     * Whether the token was made to last for good.
     */
    public function isUnlimited(): bool
    {
        return $this->expires_at !== null && $this->created_at !== null
            && $this->expires_at->gt($this->created_at->addYears(self::UNLIMITED_YEARS - 1));
    }

    /**
     * Note that the token was used. Written once a minute at most, so a
     * website that asks often does not write on every request.
     */
    public function markUsed(): void
    {
        if ($this->last_used_at === null || $this->last_used_at->lt(now()->subMinute())) {
            $this->newQuery()->whereKey($this->id)->update(['last_used_at' => now()]);
        }
    }
}
