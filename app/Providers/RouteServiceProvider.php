<?php

namespace App\Providers;

use App\Services\SignedSiteIdentity;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Foundation\Support\Providers\RouteServiceProvider as ServiceProvider;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;

class RouteServiceProvider extends ServiceProvider
{
    /**
     * The path to the "home" route for your application.
     *
     * Typically, users are redirected here after authentication.
     *
     * @var string
     */
    public const HOME = '/home';

    /** Signed calls a market site makes on every profile view. */
    private const SITE_PAGE_VIEW_CALLS = [
        'api/wp-svc/contact-unlock/config',
        'api/wp-svc/contact-unlock/events',
        'api/wp-svc/premium-content/catalog',
        'api/wp-svc/premium-content/entitlements',
        'api/wp-svc/send-love/config',
    ];

    /**
     * Define your route model bindings, pattern filters, and other route configuration.
     */
    public function boot(): void
    {
        $this->configureRateLimiting();

        $this->routes(function () {
            Route::middleware('api')
                ->prefix('api')
                ->group(base_path('routes/api.php'));

            Route::middleware('web')
                ->group(base_path('routes/web.php'));
        });
    }

    /**
     * Configure the rate limiters for the application.
     */
    protected function configureRateLimiting(): void
    {
        // Image proxy. Every proxied asset holds one PHP-FPM child for the whole
        // upstream fetch, so this limiter is sized against the pool rather than
        // against what a browser would like to send. A client gallery HEADs and
        // GETs each asset, so a page of media is already 2 requests per item;
        // the per-IP allowance covers a generous page, the global ceiling stops
        // several operators from collectively draining the pool.
        RateLimiter::for('image-proxy', function (Request $request) {
            return [
                Limit::perMinute((int) config('crm.image_proxy.per_ip_per_minute', 40))
                    ->by('image-proxy-ip:' . $request->ip()),
                Limit::perMinute((int) config('crm.image_proxy.global_per_minute', 120))
                    ->by('image-proxy-global'),
            ];
        });

        RateLimiter::for('api', function (Request $request) {
            // Resolve the CRM user via the bearer-token guard explicitly: the
            // default guard is `web`, which is unused on the token-first /api
            // surface, so $request->user() would always be null here.
            $user = $request->user('sanctum');

            if ($user) {
                // Authenticated app traffic legitimately bursts well past 60/min:
                // dashboard + sidebar + team pollers (15-60s each) plus the 60s
                // heartbeat. Key per user so one busy operator cannot throttle
                // teammates sharing an office IP.
                return Limit::perMinute(300)->by('crm-user:' . $user->getAuthIdentifier());
            }

            // Several market sites share one server IP, so signed site traffic is
            // limited per market. The per-market limit is checked first: requests it
            // refuses must not use up the server ceiling the other markets rely on.
            // That ceiling also stops a shared-key holder rotating platform ids.
            if ($platformId = app(SignedSiteIdentity::class)->platformId($request)) {
                // Fallbacks cover a deploy whose config cache is not rebuilt yet; 0 would refuse everyone.
                $kind = $request->is(self::SITE_PAGE_VIEW_CALLS) ? 'page' : 'action';

                return [
                    Limit::perMinute((int) config("crm.site_api.{$kind}_per_minute", 120))
                        ->by("site-{$kind}:{$platformId}:{$request->ip()}"),
                    Limit::perMinute((int) config('crm.site_api.server_per_minute', 1200))
                        ->by('site-server:'.$request->ip()),
                ];
            }

            // Unauthenticated requests (login screen bootstrap: setup status,
            // auth config) are keyed by IP. Raised from 60 so a team behind a
            // single NAT cannot exhaust the bucket and break "Continue with
            // Google" for everyone.
            return Limit::perMinute(120)->by('ip:' . $request->ip());
        });
    }
}
