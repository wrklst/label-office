<?php

namespace Tests;

use App\Support\OAuthKeys;
use App\Support\PublicAddress;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Laravel\Fortify\Features;

abstract class TestCase extends BaseTestCase
{
    /** @var array{private: string, public: string}|null */
    private static ?array $oauthKeys = null;

    /**
     * No test may reach the stored files of the real application: test
     * records reuse the ids of real labels and releases, so code that
     * cleans up after them would remove real masters.
     */
    protected function setUp(): void
    {
        parent::setUp();

        // Real masters live on both: no test may ever reach the server's disk or the bucket.
        Storage::fake('local');
        Storage::fake('s3');
        Storage::fake('public');

        // One pair of keys for access tokens per run, as if given in the environment: making a pair takes a moment.
        self::$oauthKeys ??= OAuthKeys::pair(2048);
        config(['passport.private_key' => self::$oauthKeys['private'], 'passport.public_key' => self::$oauthKeys['public']]);

        // No test may call an outside service: one that needs an answer fakes it.
        Http::preventStrayRequests();

        // Nor look a name up: every host counts as public unless a test says otherwise.
        PublicAddress::resolveUsing(fn (string $host): array => ['203.0.114.10']);
    }

    protected function skipUnlessFortifyHas(string $feature, ?string $message = null): void
    {
        if (! Features::enabled($feature)) {
            $this->markTestSkipped($message ?? "Fortify feature [{$feature}] is not enabled.");
        }
    }
}
