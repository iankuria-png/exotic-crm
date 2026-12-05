<?php

namespace App\Http;

use Illuminate\Foundation\Http\Kernel as HttpKernel;

class Kernel extends HttpKernel
{
    /**
     * The application's global HTTP middleware stack.
     *
     * These middleware are run during every request to your application.
     *
     * @var array<int, class-string|string>
     */
    protected $middleware = [
        // \App\Http\Middleware\TrustHosts::class,
        \App\Http\Middleware\TrustProxies::class,
        \Illuminate\Http\Middleware\HandleCors::class,
        \App\Http\Middleware\AuditEwmsV2Denials::class,
        \App\Http\Middleware\PreventRequestsDuringMaintenance::class,
        \Illuminate\Foundation\Http\Middleware\ValidatePostSize::class,
        \App\Http\Middleware\TrimStrings::class,
        \Illuminate\Foundation\Http\Middleware\ConvertEmptyStringsToNull::class,
    ];

    /**
     * The application's route middleware groups.
     *
     * @var array<string, array<int, class-string|string>>
     */
    protected $middlewareGroups = [
        'web' => [
            \App\Http\Middleware\EncryptCookies::class,
            \Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse::class,
            \Illuminate\Session\Middleware\StartSession::class,
            \Illuminate\View\Middleware\ShareErrorsFromSession::class,
            \App\Http\Middleware\VerifyCsrfToken::class,
            \Illuminate\Routing\Middleware\SubstituteBindings::class,
        ],

        'api' => [
            // NOTE: EnsureFrontendRequestsAreStateful is intentionally omitted.
            // The /api surface is bearer-token only (see config/sanctum.php
            // 'guard' => []). Dropping stateful mode decouples API auth from the
            // session lifetime and removes CSRF/419 failures on session expiry.
            // StartSession remains so the login/logout endpoints can still do
            // their session housekeeping, but it never authenticates /api.
            \App\Http\Middleware\AttachRequestId::class,
            \App\Http\Middleware\EncryptCookies::class,
            \Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse::class,
            \Illuminate\Session\Middleware\StartSession::class,
            \Illuminate\View\Middleware\ShareErrorsFromSession::class,
            \Illuminate\Routing\Middleware\ThrottleRequests::class.':api',
            \App\Http\Middleware\RejectEwmsTokenOutsideEndpoint::class,
            \App\Http\Middleware\RejectMcpTokenOutsideEndpoint::class,
            \App\Http\Middleware\EnsureCrmCapability::class,
            \Illuminate\Routing\Middleware\SubstituteBindings::class,
        ],

    ];

    /**
     * The application's middleware aliases.
     *
     * Aliases may be used to conveniently assign middleware to routes and groups.
     *
     * @var array<string, class-string|string>
     */
    // Keep Laravel's standard priority entries and authorize resources before binding.
    protected $middlewarePriority = [
        \Illuminate\Foundation\Http\Middleware\HandlePrecognitiveRequests::class,
        \Illuminate\Cookie\Middleware\EncryptCookies::class,
        \Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse::class,
        \Illuminate\Session\Middleware\StartSession::class,
        \Illuminate\View\Middleware\ShareErrorsFromSession::class,
        \Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests::class,
        \Illuminate\Routing\Middleware\ThrottleRequests::class,
        \Illuminate\Routing\Middleware\ThrottleRequestsWithRedis::class,
        \Illuminate\Contracts\Session\Middleware\AuthenticatesSessions::class,
        \App\Http\Middleware\EnsureCrmSessionToken::class,
        \App\Http\Middleware\EnsureCrmUserIsActive::class,
        \App\Http\Middleware\CrmImpersonationMiddleware::class,
        \App\Http\Middleware\EnsureCrmCapability::class,
        \Illuminate\Routing\Middleware\SubstituteBindings::class,
        \Illuminate\Auth\Middleware\Authorize::class,
    ];

    protected $middlewareAliases = [
        'auth' => \App\Http\Middleware\Authenticate::class,
        'auth.basic' => \Illuminate\Auth\Middleware\AuthenticateWithBasicAuth::class,
        'auth.session' => \Illuminate\Session\Middleware\AuthenticateSession::class,
        'cache.headers' => \Illuminate\Http\Middleware\SetCacheHeaders::class,
        'can' => \Illuminate\Auth\Middleware\Authorize::class,
        'guest' => \App\Http\Middleware\RedirectIfAuthenticated::class,
        'password.confirm' => \Illuminate\Auth\Middleware\RequirePassword::class,
        'signed' => \App\Http\Middleware\ValidateSignature::class,
        'throttle' => \Illuminate\Routing\Middleware\ThrottleRequests::class,
        'verified' => \Illuminate\Auth\Middleware\EnsureEmailIsVerified::class,
        'role' => \App\Http\Middleware\RoleMiddleware::class,
        'crm.active' => \App\Http\Middleware\EnsureCrmUserIsActive::class,
        'crm.ceo' => \App\Http\Middleware\EnsureCeoAccess::class,
        'crm.impersonation' => \App\Http\Middleware\CrmImpersonationMiddleware::class,
        'tours.auth' => \App\Http\Middleware\AuthenticateTourRequest::class,
        'wallet.auth' => \App\Http\Middleware\AuthenticateWalletRequest::class,
        'verify.wordpress.shared_key' => \App\Http\Middleware\VerifyWordPressSharedKey::class,
        'verify.kyc.upload' => \App\Http\Middleware\VerifyKycUploadToken::class,
        'wp.service.auth' => \App\Http\Middleware\WpServiceAuth::class,
        'whatsapp.sidecar.hmac' => \App\Http\Middleware\VerifyWhatsAppSidecarHmac::class,
        'legacy.payment.callback' => \App\Http\Middleware\VerifyLegacyPaymentCallback::class,
        'mcp.auth' => \App\Http\Middleware\McpAuthenticate::class,
        'mcp.size' => \App\Http\Middleware\McpRequestSize::class,
        'crm.session-token' => \App\Http\Middleware\EnsureCrmSessionToken::class,
    ];

    protected function schedule(Schedule $schedule)
    {
        $schedule->call(function () {
            $now = now();

            $expiredActivations = \App\Models\Activation::where('expires_at', '<=', $now)->get();

            foreach ($expiredActivations as $activation) {
                // 1. Set post to private
                WordpressPost::where('ID', $activation->post_id)->update(['post_status' => 'private']);

                // 2. Set notactive = 1
                \DB::connection('wordpress')->table('postmeta')
                    ->where('post_id', $activation->post_id)
                    ->where('meta_key', 'notactive')
                    ->update(['meta_value' => '1']);
            }
        })->daily();
    }
}
