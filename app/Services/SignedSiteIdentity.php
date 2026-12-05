<?php

namespace App\Services;

use App\Models\Platform;
use App\Models\TourMarketSetting;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Names the market behind a signed site request, so rate limits can be kept per market.
 * Throttling runs before route middleware, which still does the real authorization.
 */
class SignedSiteIdentity
{
    private const MAX_SKEW_SECONDS = 300;

    public function __construct(
        private readonly WordPressSyncKeyService $syncKeys,
        private readonly WalletSettingsService $wallet,
    ) {}

    /** Null unless the route expects a signed site and the signature is genuine. */
    public function platformId(Request $request): ?int
    {
        $platformId = (int) $request->header('X-Exotic-Platform-Id');
        $timestamp = (string) $request->header('X-Exotic-Timestamp');
        $signature = (string) $request->header('X-Exotic-Signature');

        if ($platformId <= 0 || $signature === '' || ! ctype_digit($timestamp)
            || abs(now()->timestamp - (int) $timestamp) > self::MAX_SKEW_SECONDS) {
            return null;
        }

        foreach ($request->route()?->gatherMiddleware() ?? [] as $middleware) {
            $genuine = match (is_string($middleware) ? Str::before($middleware, ':') : '') {
                'wp.service.auth' => $this->signedWithSharedKey($request, $platformId, $timestamp, $signature),
                'wallet.auth' => $this->signedWithMarketSecret($request, $platformId, $timestamp, $signature, ['production', 'sandbox']),
                'tours.auth' => $this->signedWithMarketSecret($request, $platformId, $timestamp, $signature, [$this->toursEnvironment($platformId)]),
                default => false,
            };

            if ($genuine) {
                return $platformId;
            }
        }

        return null;
    }

    private function signedWithSharedKey(Request $request, int $platformId, string $timestamp, string $signature): bool
    {
        $key = $this->syncKeys->currentRaw() ?? trim((string) config('services.exotic_crm_sync.shared_key', ''));

        return $key !== ''
            && hash_equals($key, trim((string) $request->header('X-Exotic-CRM-Sync-Key')))
            && hash_equals(hash_hmac('sha256', $timestamp.'.'.$request->getContent(), $key), $signature)
            && Platform::whereKey($platformId)->exists();
    }

    /** @param list<string> $environments */
    private function signedWithMarketSecret(Request $request, int $platformId, string $timestamp, string $signature, array $environments): bool
    {
        $platform = Platform::find($platformId);
        if (! $platform) {
            return false;
        }

        $payload = implode("\n", [
            $timestamp,
            strtoupper($request->method()),
            '/'.ltrim($request->path(), '/'),
            (string) $platformId,
            trim((string) $request->header('X-Idempotency-Key')),
            hash('sha256', $request->getContent()),
        ]);

        foreach ($environments as $environment) {
            $secret = $this->wallet->wpToCrmHmacSecret($platform, $environment);
            if ($secret !== '' && hash_equals(hash_hmac('sha256', $payload, $secret), $signature)) {
                return true;
            }
        }

        return false;
    }

    /** Tours accepts only the secret for the market's own Tours mode. */
    private function toursEnvironment(int $platformId): string
    {
        return TourMarketSetting::where('platform_id', $platformId)->first()?->settings['environment'] ?? 'sandbox';
    }
}
