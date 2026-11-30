<?php

namespace App\Services\Stripe;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Reads the label's Stripe account, through which Subvert and Bandcamp
 * pay out. Only restricted keys are taken: a secret key can move money.
 */
class StripeClient
{
    public const string API_URL = 'https://api.stripe.com/v1/';

    /**
     * Prove that Stripe takes the key and lets it read the balance.
     *
     * @throws RuntimeException naming why not, in Stripe's words where it gives any
     */
    public function prove(string $key): void
    {
        try {
            $response = Http::withToken($key)->acceptJson()->connectTimeout(10)->timeout(20)->get(self::API_URL.'balance_transactions', ['limit' => 1]);
        } catch (ConnectionException $exception) {
            throw new RuntimeException(__('Stripe could not be reached.'), previous: $exception);
        }

        if ($response->status() === 401) {
            throw new RuntimeException(__('Stripe does not accept this key.'));
        }

        // A key without the permission is refused with a message naming the one it lacks.
        if (! $response->successful()) {
            throw new RuntimeException(__('Stripe refused the key: :reason', ['reason' => $response->json('error.message') ?? $response->status()]));
        }
    }
}
