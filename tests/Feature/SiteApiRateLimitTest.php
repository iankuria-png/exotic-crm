<?php

namespace Tests\Feature;

use App\Models\Platform;
use App\Services\WalletSettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Market sites call the CRM server to server and several share one server IP,
 * so every request here comes from the same address.
 */
class SiteApiRateLimitTest extends TestCase
{
    use RefreshDatabase;

    private const SHARED_KEY = 'site-rate-limit-key';

    private const ANONYMOUS_PER_MINUTE = 120;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.exotic_crm_sync.shared_key' => self::SHARED_KEY,
            'services.wp_service_auth.platform_allowlist' => [],
            'crm.site_api.page_per_minute' => 4,
            'crm.site_api.action_per_minute' => 2,
            'crm.site_api.server_per_minute' => 7,
        ]);
    }

    public function test_a_busy_market_does_not_use_up_another_markets_allowance(): void
    {
        [$busy, $quiet] = Platform::factory()->count(2)->create()->modelKeys();

        // Refused requests must not eat into the shared server ceiling either.
        for ($i = 0; $i < 12; $i++) {
            $this->assertSame($i >= 4, $this->unlockConfig($busy)->status() === 429, "request {$i}");
        }

        $this->assertNotSame(429, $this->unlockConfig($quiet)->status());
        $this->getJson('/api/crm/auth/config')->assertOk();
    }

    public function test_a_valid_key_cannot_multiply_its_allowance_by_changing_platform_id(): void
    {
        $allowed = Platform::factory()->count(5)->create()
            ->flatMap(fn (Platform $platform) => [$this->unlockConfig($platform->id), $this->unlockConfig($platform->id)])
            ->reject(fn (TestResponse $response) => $response->status() === 429);

        $this->assertCount(7, $allowed);
    }

    public function test_forged_site_headers_stay_on_the_anonymous_ip_limit(): void
    {
        $platforms = Platform::factory()->count(3)->create()->modelKeys();
        $this->useUpAnonymousLimit();

        foreach ([...$platforms, 999999] as $platformId) {
            $this->unlockConfig($platformId, 'wrong-key')->assertStatus(429);
            $this->entitlements($platformId, 'bearer', 'wrong-secret')->assertStatus(429);
        }
        // A real key with an unknown market is not a market either.
        $this->unlockConfig(999999)->assertStatus(429);
        $this->assertNotSame(429, $this->unlockConfig($platforms[0])->status());
    }

    public function test_a_market_secret_cannot_claim_another_markets_allowance(): void
    {
        [$own, $other] = Platform::factory()->count(2)->create()->all();
        $pair = $this->walletCredentials($own);
        $this->walletCredentials($other);
        $this->useUpAnonymousLimit();

        $this->assertNotSame(429, $this->entitlements($own->id, $pair['bearer_key'], $pair['hmac_secret'])->status());
        $this->entitlements($other->id, $pair['bearer_key'], $pair['hmac_secret'])->assertStatus(429);
    }

    public function test_signed_headers_do_not_lift_the_limit_on_login(): void
    {
        $platform = Platform::factory()->create();
        $this->useUpAnonymousLimit();

        $this->signedPost('/api/crm/login', ['email' => 'a@example.test', 'password' => 'x'], $platform->id)->assertStatus(429);
    }

    public function test_private_content_page_views_are_limited_per_market_not_per_server(): void
    {
        config(['crm.site_api.page_per_minute' => 150, 'crm.site_api.server_per_minute' => 400]);
        [$busy, $quiet] = Platform::factory()->count(2)->create()->all();
        $busyPair = $this->walletCredentials($busy);
        $quietPair = $this->walletCredentials($quiet);

        // Past the old 120 a minute that every market on the server shared.
        for ($i = 0; $i < 130; $i++) {
            $this->assertNotSame(429, $this->entitlements($busy->id, $busyPair['bearer_key'], $busyPair['hmac_secret'])->status(), "request {$i}");
        }
        $this->assertNotSame(429, $this->entitlements($quiet->id, $quietPair['bearer_key'], $quietPair['hmac_secret'])->status());
    }

    public function test_starting_payments_keeps_the_lower_limit_and_page_views_do_not_use_it(): void
    {
        $platform = Platform::factory()->create();
        $this->unlockConfig($platform->id);
        $this->unlockConfig($platform->id);

        $intent = fn () => $this->signedPost('/api/wp-svc/contact-unlock/intents', ['wp_post_id' => 1], $platform->id)->status();

        $this->assertNotSame(429, $intent());
        $this->assertNotSame(429, $intent());
        $this->assertSame(429, $intent());
    }

    private function useUpAnonymousLimit(): void
    {
        for ($i = 0; $i < self::ANONYMOUS_PER_MINUTE; $i++) {
            $this->getJson('/api/ping')->assertOk();
        }
        $this->getJson('/api/ping')->assertStatus(429);
    }

    private function unlockConfig(int $platformId, string $key = self::SHARED_KEY): TestResponse
    {
        return $this->signedPost('/api/wp-svc/contact-unlock/config', ['wp_post_id' => 1], $platformId, $key);
    }

    private function signedPost(string $path, array $body, int $platformId, string $key = self::SHARED_KEY): TestResponse
    {
        $time = (string) time();

        return $this->postJson($path, $body, [
            'X-Exotic-CRM-Sync-Key' => $key,
            'X-Exotic-Platform-Id' => (string) $platformId,
            'X-Exotic-Timestamp' => $time,
            'X-Exotic-Signature' => hash_hmac('sha256', $time.'.'.json_encode($body), $key),
        ]);
    }

    private function entitlements(int $platformId, string $bearer, string $secret): TestResponse
    {
        $path = '/api/wp-svc/premium-content/entitlements';
        $body = ['session_proof' => str_repeat('a', 64)];
        $time = (string) time();
        $attempt = (string) Str::uuid();

        return $this->postJson($path, $body, [
            'Authorization' => 'Bearer '.$bearer,
            'X-Exotic-Platform-Id' => (string) $platformId,
            'X-Exotic-Timestamp' => $time,
            'X-Idempotency-Key' => $attempt,
            'X-Exotic-Signature' => hash_hmac('sha256', implode("\n", [$time, 'POST', $path, (string) $platformId, $attempt, hash('sha256', json_encode($body))]), $secret),
        ]);
    }

    /** @return array{bearer_key: string, hmac_secret: string} */
    private function walletCredentials(Platform $platform): array
    {
        $wallet = app(WalletSettingsService::class);
        $wallet->rotateWpCredentials($platform, 'sandbox', 'both');

        return $wallet->wpToCrmCredentialPair($platform, 'sandbox');
    }
}
