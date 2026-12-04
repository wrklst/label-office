<?php

namespace App\Support;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * The pair of keys Laravel Passport signs access tokens with and checks
 * them against. They are made the first time a token is made or shown
 * and kept with the installation's settings: encrypted in the database,
 * not as files. So no install has to run a command for them, every
 * server of an installation has the same pair, and they come along with
 * the database when it is backed up, restored or moved; like everything
 * stored encrypted they need the APP_KEY they were stored with. Keys
 * given in the environment (PASSPORT_PRIVATE_KEY, PASSPORT_PUBLIC_KEY)
 * are used as they are.
 */
class OAuthKeys
{
    private const string SETTING = 'oauth_keys';

    /**
     * Hand Passport the keys, the way it takes them from the environment.
     * Called just before Passport builds what signs or checks a token,
     * so a request that uses no token reads and decrypts nothing.
     */
    public static function ensure(): void
    {
        if (filled(config('passport.private_key')) && filled(config('passport.public_key'))) {
            return;
        }

        $keys = self::stored() ?? self::make();

        config(['passport.private_key' => $keys['private'], 'passport.public_key' => $keys['public']]);
    }

    /**
     * Make a pair and store it under a name that belongs to the APP_KEY
     * in use. Of two requests that both find none, the first to store
     * its pair wins and both use that one, so no token is signed with a
     * key that is gone a moment later. A pair stored with another
     * APP_KEY is never written over: see stored().
     *
     * @return array{private: string, public: string}
     */
    private static function make(): array
    {
        DB::table('installation_settings')->insertOrIgnore([
            'key' => self::SETTING.':'.substr(hash_hmac('sha256', self::SETTING, (string) config('app.key')), 0, 16),
            'value' => Crypt::encryptString(json_encode(self::pair(4096), JSON_THROW_ON_ERROR)),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return self::stored() ?? throw new RuntimeException('The keys for access tokens could not be stored.');
    }

    /**
     * A new pair of RSA keys of the given length, as PEM.
     *
     * @return array{private: string, public: string}
     */
    public static function pair(int $bits): array
    {
        $key = openssl_pkey_new(['private_key_bits' => $bits, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);

        $details = $key === false ? false : openssl_pkey_get_details($key);

        if ($key === false || $details === false || ! openssl_pkey_export($key, $private)) {
            throw new RuntimeException('The keys for access tokens could not be made: '.openssl_error_string());
        }

        return ['private' => $private, 'public' => $details['key']];
    }

    /**
     * The oldest pair that can be read. One that cannot, because it was
     * stored with another APP_KEY, is left as it is: an installation
     * that ran with a wrong key for an hour finds its pair, and with it
     * every token it handed out, when the right key is back. A key named
     * in APP_PREVIOUS_KEYS still reads its pair.
     *
     * @return array{private: string, public: string}|null
     */
    private static function stored(): ?array
    {
        try {
            $values = DB::table('installation_settings')->where('key', 'like', self::SETTING.':%')->orderBy('created_at')->orderBy('key')->pluck('value');
        } catch (QueryException) {
            // Before the first migration there is no table yet.
            return null;
        }

        foreach ($values as $value) {
            try {
                $keys = json_decode(Crypt::decryptString($value), true);
            } catch (DecryptException) {
                continue;
            }

            if (is_string($keys['private'] ?? null) && is_string($keys['public'] ?? null)) {
                return $keys;
            }
        }

        return null;
    }
}
