<?php

use App\Http\Controllers\AfricanCountryController;
use App\Http\Controllers\API\ActivityLogController;
use App\Http\Controllers\API\AuthController;
use App\Http\Controllers\API\BillingController;
use App\Http\Controllers\API\DashboardController;
use App\Http\Controllers\API\Kyc\BlobUploadController;
use App\Http\Controllers\API\Kyc\SiteAnnounceController;
use App\Http\Controllers\API\Kyc\UploadController as KycUploadController;
use App\Http\Controllers\API\PaymentController;
use App\Http\Controllers\API\PlatformController;
use App\Http\Controllers\API\ProductController;
use App\Http\Controllers\API\SmsLogController;
use App\Http\Controllers\API\WalletController;
use App\Http\Controllers\CRM\AgentTodoController;
use App\Http\Controllers\CRM\AiBriefingSettingsController;
use App\Http\Controllers\CRM\AiBriefingShareController;
use App\Http\Controllers\CRM\AiInsightsController;
use App\Http\Controllers\CRM\AuthController as CrmAuthController;
use App\Http\Controllers\CRM\AuthSettingsController;
use App\Http\Controllers\CRM\AutoPushPlanController;
use App\Http\Controllers\CRM\BannerAdController;
use App\Http\Controllers\CRM\BulkBioController;
use App\Http\Controllers\CRM\CeoDashboardController;
use App\Http\Controllers\CRM\ClientController;
use App\Http\Controllers\CRM\ClientStoryController;
use App\Http\Controllers\CRM\StoriesController;
use App\Http\Controllers\CRM\ClientErrorController;
use App\Http\Controllers\CRM\ClientLocationController;
use App\Http\Controllers\CRM\ClientWalletController;
use App\Http\Controllers\CRM\ComplianceController as CrmComplianceController;
use App\Http\Controllers\CRM\ContactUnlockAdminController;
use App\Http\Controllers\CRM\ContactUnlockExportController;
use App\Http\Controllers\CRM\ConversationController;
use App\Http\Controllers\CRM\CustomerSafetyAdminController;
use App\Http\Controllers\CRM\DashboardController as CrmDashboardController;
use App\Http\Controllers\CRM\DealController;
use App\Http\Controllers\CRM\ErrorLogController;
use App\Http\Controllers\CRM\Faq\ArticleController as FaqArticleController;
use App\Http\Controllers\CRM\Faq\CategoryController as FaqCategoryController;
use App\Http\Controllers\CRM\Faq\ContextController as FaqContextController;
use App\Http\Controllers\CRM\Faq\FeedbackCommentController as FaqFeedbackCommentController;
use App\Http\Controllers\CRM\Faq\FeedbackController as FaqFeedbackController;
use App\Http\Controllers\CRM\Faq\FeedbackVoteController as FaqFeedbackVoteController;
use App\Http\Controllers\CRM\Faq\MediaController as FaqMediaController;
use App\Http\Controllers\CRM\Faq\WalkthroughController as FaqWalkthroughController;
use App\Http\Controllers\CRM\FieldSalesController;
use App\Http\Controllers\CRM\ForecastController;
use App\Http\Controllers\CRM\ImageProxyController;
use App\Http\Controllers\CRM\Kyc\DocumentBlobController;
use App\Http\Controllers\CRM\Kyc\QueueController as KycQueueController;
use App\Http\Controllers\CRM\Kyc\ReviewController as KycReviewController;
use App\Http\Controllers\CRM\Kyc\SettingsController as KycSettingsController;
use App\Http\Controllers\CRM\LeadController;
use App\Http\Controllers\CRM\ScraperController;
use App\Http\Controllers\CRM\LifecycleRestoreController;
use App\Http\Controllers\CRM\LifecycleSmsController;
use App\Http\Controllers\CRM\ManualPaymentBundleController;
use App\Http\Controllers\CRM\McpActivityController;
use App\Http\Controllers\CRM\McpController;
use App\Http\Controllers\CRM\McpKnowledgeController;
use App\Http\Controllers\CRM\McpOAuthController;
use App\Http\Controllers\CRM\McpQualityController;
use App\Http\Controllers\CRM\McpSettingsController;
use App\Http\Controllers\CRM\McpStaffAliasController;
use App\Http\Controllers\CRM\McpTokenController;
use App\Http\Controllers\CRM\MessagingController;
use App\Http\Controllers\CRM\MessagingSidecarController;
use App\Http\Controllers\CRM\MessagingWebhookController;
use App\Http\Controllers\CRM\OperationsController;
use App\Http\Controllers\CRM\PaymentExportController;
use App\Http\Controllers\CRM\PaymentLinkProxyController;
use App\Http\Controllers\CRM\PaymentQueueController;
use App\Http\Controllers\CRM\PaymentReconciliationController;
use App\Http\Controllers\CRM\PbnSiteController;
use App\Http\Controllers\CRM\BioTextHealthController;
use App\Http\Controllers\CRM\ProfileUrlHealthController;
use App\Http\Controllers\CRM\PulseExportController;
use App\Http\Controllers\CRM\PushCampaignController;
use App\Http\Controllers\CRM\RenewalController;
use App\Http\Controllers\CRM\ReportController;
use App\Http\Controllers\CRM\ScorecardExportController;
use App\Http\Controllers\CRM\SeoBoostController;
use App\Http\Controllers\CRM\SeoController;
use App\Http\Controllers\CRM\SeoSettingsController;
use App\Http\Controllers\CRM\SettingsController;
use App\Http\Controllers\CRM\SetupController;
use App\Http\Controllers\CRM\SupportBoardController;
use App\Http\Controllers\CRM\SystemHealthUpdateController;
use App\Http\Controllers\CRM\TeamController;
use App\Http\Controllers\CRM\University\AnalyticsController as UniversityAnalyticsController;
use App\Http\Controllers\CRM\University\CertificateController as UniversityCertificateController;
use App\Http\Controllers\CRM\University\CertificationController as UniversityCertificationController;
use App\Http\Controllers\CRM\University\CertSettingsController as UniversityCertSettingsController;
use App\Http\Controllers\CRM\University\CourseController as UniversityCourseController;
use App\Http\Controllers\CRM\University\DailyDrillController as UniversityDailyDrillController;
use App\Http\Controllers\CRM\University\DailyQuoteController as UniversityDailyQuoteController;
use App\Http\Controllers\CRM\University\EngagementController as UniversityEngagementController;
use App\Http\Controllers\CRM\University\GlossaryController as UniversityGlossaryController;
use App\Http\Controllers\CRM\University\LessonController as UniversityLessonController;
use App\Http\Controllers\CRM\University\ModuleController as UniversityModuleController;
use App\Http\Controllers\CRM\University\ProgressController as UniversityProgressController;
use App\Http\Controllers\CRM\WeeklyPriorityController;
use App\Http\Controllers\Wp\ComplianceController as WpComplianceController;
use App\Http\Controllers\Wp\ContactUnlockController as WpContactUnlockController;
use App\Http\Controllers\Wp\CustomerProductController;
use App\Http\Controllers\Wp\WpSeoController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::post('/collection-events/v1/devices/{deviceId}', [\App\Http\Controllers\API\CollectionEventController::class, 'store'])->middleware('throttle:120,1');

require __DIR__.'/collection.php';
require __DIR__.'/ewms.php';

Route::get('/ping', function () {
    return response()->json(['message' => 'API is working!']);
});

// Signed site routes are limited per market by the `api` limiter. Do not add
// throttle:N,1 to them: it counts by IP, and markets share server IPs.

// ==================== SEO ENGINE — WP service routes (HMAC auth) ====================
Route::middleware(['wp.service.auth'])->prefix('wp-svc/seo')->group(function () {
    Route::post('/generate-bio', [WpSeoController::class, 'generateBio']);
});

Route::middleware(['wp.service.auth'])->prefix('wp-svc/compliance')->group(function () {
    Route::get('/creator-agreement/current', [WpComplianceController::class, 'currentAgreement']);
    Route::post('/creator-agreement/acceptances', [WpComplianceController::class, 'storeAgreementAcceptance']);
    Route::post('/content-declarations', [WpComplianceController::class, 'storeContentDeclaration']);
});

Route::middleware(['wp.service.auth'])->prefix('wp-svc/customer')->group(function () {
    Route::post('/sync', [CustomerProductController::class, 'sync']);
    Route::post('/saved', [CustomerProductController::class, 'savedIndex']);
    Route::post('/saved/add', [CustomerProductController::class, 'savedStore']);
    Route::post('/saved/remove', [CustomerProductController::class, 'savedDestroy']);
    Route::post('/saved/merge', [CustomerProductController::class, 'savedMerge']);
    Route::post('/recent', [CustomerProductController::class, 'recentIndex']);
    Route::post('/recent/record', [CustomerProductController::class, 'recentStore']);
    Route::post('/recent/clear', [CustomerProductController::class, 'recentClear']);
    Route::post('/compare', [CustomerProductController::class, 'compareIndex']);
    Route::post('/compare/add', [CustomerProductController::class, 'compareStore']);
    Route::post('/compare/remove', [CustomerProductController::class, 'compareDestroy']);
    Route::post('/compare/clear', [CustomerProductController::class, 'compareClear']);
    Route::post('/follows', [CustomerProductController::class, 'followsIndex']);
    Route::post('/follows/add', [CustomerProductController::class, 'followStore']);
    Route::post('/follows/remove', [CustomerProductController::class, 'followDestroy']);
    Route::post('/saved-searches', [CustomerProductController::class, 'savedSearchesIndex']);
    Route::post('/saved-searches/add', [CustomerProductController::class, 'savedSearchStore']);
    Route::post('/saved-searches/remove', [CustomerProductController::class, 'savedSearchDestroy']);
    Route::post('/preferences/signal', [CustomerProductController::class, 'preferenceSignal']);
    Route::post('/preferences', [CustomerProductController::class, 'preferences']);
    Route::post('/preferences/reset', [CustomerProductController::class, 'preferencesReset']);
    Route::post('/unlocks', [CustomerProductController::class, 'unlocksIndex']);
    Route::post('/unlocks/claim', [CustomerProductController::class, 'unlockClaim']);
    Route::post('/unlocks/reveal', [CustomerProductController::class, 'unlockReveal']);
    Route::post('/reachability', [CustomerProductController::class, 'reachabilityStore']);
    Route::post('/safety', [CustomerProductController::class, 'safetyIndex']);
    Route::post('/safety/report', [CustomerProductController::class, 'reportStore']);
    Route::post('/forget', [CustomerProductController::class, 'forget']);
});

Route::middleware(['wp.service.auth'])->prefix('wp-svc/contact-unlock')->group(function () {
    Route::post('/config', [WpContactUnlockController::class, 'config']);
    Route::post('/intents', [WpContactUnlockController::class, 'createIntent']);
    Route::post('/status', [WpContactUnlockController::class, 'status']);
    Route::post('/reveal', [WpContactUnlockController::class, 'reveal']);
    Route::post('/restore', [WpContactUnlockController::class, 'restore']);
    Route::post('/upgrade-quote', [WpContactUnlockController::class, 'upgradeQuote']);
    Route::post('/events', [WpContactUnlockController::class, 'event']);
});

// ==================== CRM ROUTES ====================

// CRM Auth (public)
Route::post('/crm/login', [CrmAuthController::class, 'login']);
Route::get('/crm/auth/config', [AuthSettingsController::class, 'publicConfig']);
Route::get('/billing/health', [BillingController::class, 'health']);
Route::get('/payments/link/{token}', [PaymentLinkProxyController::class, 'handle']);
Route::get('/crm/university/certificates/{code}/verify', [UniversityCertificateController::class, 'verify']);
Route::middleware(['verify.wordpress.shared_key'])->prefix('kyc')->group(function () {
    Route::post('/uploads/submit', [KycUploadController::class, 'submit']);
    Route::post('/uploads/initiate', [KycUploadController::class, 'initiate']);
    Route::post('/uploads/complete', [KycUploadController::class, 'complete']);
    Route::get('/subjects/by-wp/{platformId}/{wpUserId}', [KycUploadController::class, 'statusByWp']);
    Route::post('/site-announce', [SiteAnnounceController::class, 'announce']);
});
Route::middleware(['verify.kyc.upload'])->prefix('kyc')->group(function () {
    Route::post('/uploads/blob', [BlobUploadController::class, 'store']);
});

Route::get('/crm/messaging/webhook/meta', [MessagingWebhookController::class, 'verifyMeta']);
Route::post('/crm/messaging/webhook/meta', [MessagingWebhookController::class, 'receiveMeta']);
Route::middleware('whatsapp.sidecar.hmac')->group(function () {
    Route::post('/crm/messaging/sidecar/restore-sessions', [MessagingSidecarController::class, 'restoreSessions']);
    Route::get('/crm/messaging/sidecar/senders/{sender}/auth-blob', [MessagingSidecarController::class, 'authBlob']);
    Route::post('/crm/messaging/webhook/baileys', [MessagingSidecarController::class, 'baileysWebhook']);
});

// Image proxy — public but rate-limited; domain allowlist enforced server-side.
//
// The limit is sized against the PHP-FPM pool, not plucked from the air. Each
// proxied asset holds one worker for the whole upstream fetch, so a limit above
// (workers / hold time) cannot be honoured no matter what it says. At 120/min
// per IP and a multi-second fetch this permitted several times the pool's
// entire capacity from a single browser, which is how the 8-9 September 2026
// outages started. `image-proxy` is a named limiter (see AppServiceProvider)
// combining a per-IP allowance with a global ceiling.
Route::get('/crm/image-proxy', [ImageProxyController::class, 'show'])->middleware('throttle:image-proxy');
// Browser-capture bookmarklet posts here from the staff member's own tab; single-use token, no session.
Route::post('/crm/scraper/captures/receive', [\App\Http\Controllers\CRM\ScraperController::class, 'receiveCapture'])->middleware('throttle:20,1');

// Stateless MCP transport. McpAuthenticate records pre-auth refusals itself.
Route::post('/mcp', McpController::class)->middleware(['mcp.size', 'mcp.auth']);
Route::get('/.well-known/oauth-protected-resource', [McpOAuthController::class, 'protectedResource']);
Route::get('/.well-known/oauth-authorization-server', [McpOAuthController::class, 'metadata']);
Route::post('/mcp/oauth/register', [McpOAuthController::class, 'registerClient'])->middleware('throttle:10,1');
Route::get('/mcp/oauth/authorize', [McpOAuthController::class, 'consent'])->middleware('auth:sanctum');
Route::post('/mcp/oauth/token', [McpOAuthController::class, 'token'])->middleware('throttle:30,1');
Route::post('/mcp/oauth/revoke', [McpOAuthController::class, 'revoke'])->middleware('throttle:30,1');

Route::prefix('crm/setup')->middleware('throttle:5,1')->group(function () {
    Route::get('/status', [SetupController::class, 'status']);
    Route::post('/check-env', [SetupController::class, 'checkEnv']);
    Route::post('/check-database', [SetupController::class, 'checkDatabase']);
    Route::post('/run-migrations', [SetupController::class, 'runMigrations']);
    Route::post('/create-admin', [SetupController::class, 'createAdmin']);

    Route::middleware('auth:sanctum')->group(function () {
        Route::middleware('crm.session-token')->group(function () {
            Route::post('/check-platform', [SetupController::class, 'checkPlatform']);
            Route::post('/run-sync', [SetupController::class, 'runSync']);
            Route::post('/run-diagnostics', [SetupController::class, 'runDiagnostics']);
            Route::post('/complete', [SetupController::class, 'complete']);
        });
    });
});

// CRM Protected Routes (Sanctum token required)
Route::prefix('wp-svc/flexible-amounts')->middleware('wallet.auth:access')->group(function () {
    Route::post('/catalogue', [\App\Http\Controllers\Wp\FlexibleAmountsController::class, 'catalogue']);
    Route::post('/quote', [\App\Http\Controllers\Wp\FlexibleAmountsController::class, 'quote']);
    Route::post('/checkout', [\App\Http\Controllers\Wp\FlexibleAmountsController::class, 'start']);
    Route::post('/status', [\App\Http\Controllers\Wp\FlexibleAmountsController::class, 'status']);
});
Route::prefix('wp-svc/pay-link')->middleware([\App\Http\Middleware\PayLinkPrivacy::class, 'wallet.auth:access'])->group(function () {
    Route::post('/resolve', [\App\Http\Controllers\Wp\PayLinkController::class, 'resolve']);
    Route::post('/quote', [\App\Http\Controllers\Wp\PayLinkController::class, 'quote']);
    Route::post('/charges', [\App\Http\Controllers\Wp\PayLinkController::class, 'start']);
    Route::post('/charges/{ref}/status', [\App\Http\Controllers\Wp\PayLinkController::class, 'status'])->whereUuid('ref');
    Route::post('/pair', [\App\Http\Controllers\Wp\PayLinkController::class, 'pair']);
});
Route::middleware(['auth:sanctum', 'crm.session-token', 'crm.active', 'crm.impersonation'])->prefix('crm')->group(function () {
    Route::get('/clients/{client}/pay-link', [\App\Http\Controllers\CRM\ClientPayLinkController::class, 'show']);
    Route::post('/clients/{client}/pay-link', [\App\Http\Controllers\CRM\ClientPayLinkController::class, 'mint']);
    Route::post('/clients/{client}/pay-link/suggestion', [\App\Http\Controllers\CRM\ClientPayLinkController::class, 'suggestion']);
    Route::post('/clients/{client}/pay-link/quote', [\App\Http\Controllers\CRM\ClientPayLinkController::class, 'quote']);
    Route::post('/clients/{client}/pay-link/rotate', [\App\Http\Controllers\CRM\ClientPayLinkController::class, 'rotate']);
    Route::post('/clients/{client}/pay-link/revoke', [\App\Http\Controllers\CRM\ClientPayLinkController::class, 'revoke']);
    Route::get('/settings/pay-link/{platform}', [\App\Http\Controllers\CRM\PayLinkSettingsController::class, 'show']);
    Route::put('/settings/pay-link/{platform}', [\App\Http\Controllers\CRM\PayLinkSettingsController::class, 'save']);
    Route::post('/settings/pay-link/{platform}/pairing', [\App\Http\Controllers\CRM\PayLinkSettingsController::class, 'pairing']);
    Route::post('/pay-link/charges/{charge}/recheck', [\App\Http\Controllers\CRM\PayLinkSettingsController::class, 'recheck']);
    Route::get('/reports/subscription-audit/{kind}', [\App\Http\Controllers\CRM\SubscriptionAuditController::class, 'show'])
        ->where('kind', 'summary|events|trace|coverage|profiles')->middleware('role:admin');
    Route::get('/settings/send-love/{platform}', [\App\Http\Controllers\CRM\SendLoveController::class, 'settings']);
    Route::put('/settings/send-love/{platform}', [\App\Http\Controllers\CRM\SendLoveController::class, 'save']);
    Route::post('/settings/send-love/{platform}/sync', [\App\Http\Controllers\CRM\SendLoveController::class, 'sync']);
    Route::put('/settings/send-love-system', [\App\Http\Controllers\CRM\SendLoveController::class, 'saveSystem']);
    Route::get('/monetization/love', [\App\Http\Controllers\CRM\SendLoveController::class, 'index']);
    Route::get('/monetization/love/export', [\App\Http\Controllers\CRM\SendLoveController::class, 'export']);
    Route::get('/monetization/love/overview', [\App\Http\Controllers\CRM\SendLoveController::class, 'overview']);
    Route::get('/monetization/love/notes', [\App\Http\Controllers\CRM\SendLoveController::class, 'notes']);
    Route::get('/monetization/love/markets', [\App\Http\Controllers\CRM\SendLoveController::class, 'markets']);
    Route::post('/monetization/love/{gift}/{action}', [\App\Http\Controllers\CRM\SendLoveController::class, 'action'])->where('action', 'refund|remove-note|clear-contact');
    Route::get('/settings/monetization', [\App\Http\Controllers\CRM\MonetizationController::class, 'settings']);
    Route::put('/settings/monetization/markets/{platform}', [\App\Http\Controllers\CRM\MonetizationController::class, 'saveSettings']);
    Route::put('/settings/monetization/system', [\App\Http\Controllers\CRM\MonetizationController::class, 'saveSystem']);
    Route::post('/settings/monetization/markets/{platform}/sync', [\App\Http\Controllers\CRM\MonetizationController::class, 'sync']);
    Route::post('/settings/monetization/markets/{platform}/setup/{action}', [\App\Http\Controllers\CRM\MonetizationController::class, 'setupAction'])->where('action', 'connect|canonical|activate');
    Route::post('/settings/monetization/markets/{platform}/automations/expired-content', [\App\Http\Controllers\CRM\MonetizationController::class, 'startExpiredBackfill']);
    Route::post('/settings/monetization/markets/{platform}/automations/free-passes', [\App\Http\Controllers\CRM\MonetizationController::class, 'startFreePasses']);
    Route::post('/settings/monetization/markets/{platform}/automations/video-previews', [\App\Http\Controllers\CRM\MonetizationController::class, 'startVideoPreviews']);
    Route::get('/settings/monetization/markets/{platform}/automations/runs', [\App\Http\Controllers\CRM\MonetizationController::class, 'automationRuns']);
    Route::post('/settings/monetization/markets/{platform}/automations/runs/{run}/retry', [\App\Http\Controllers\CRM\MonetizationController::class, 'retryRun']);
    Route::get('/monetization/creators/search', [\App\Http\Controllers\CRM\MonetizationController::class, 'creatorSearch']);
    Route::get('/monetization/content/bundle-candidates', [\App\Http\Controllers\CRM\MonetizationController::class, 'bundleCandidates']);
    Route::post('/monetization/content/bundles/preview', [\App\Http\Controllers\CRM\MonetizationController::class, 'bundlePreview']);
    Route::post('/monetization/content/bundles', [\App\Http\Controllers\CRM\MonetizationController::class, 'createBundle']);
    Route::put('/monetization/content/bundles/{offer}', [\App\Http\Controllers\CRM\MonetizationController::class, 'updateBundle']);
    Route::post('/clients/{client}/monetization/pass', [\App\Http\Controllers\CRM\MonetizationController::class, 'staffPass']);
    Route::post('/monetization/assets/{asset}/purge', [\App\Http\Controllers\CRM\MonetizationController::class, 'purgeAsset']);
    Route::post('/monetization/assets/{asset}/hold', [\App\Http\Controllers\CRM\MonetizationController::class, 'assetHold']);
    Route::get('/monetization/export', [\App\Http\Controllers\CRM\MonetizationController::class, 'export']);
    Route::get('/monetization/analytics', [\App\Http\Controllers\CRM\MonetizationController::class, 'analytics']);
    Route::get('/monetization/creators', [\App\Http\Controllers\CRM\MonetizationController::class, 'creators']);
    Route::get('/monetization/creators/export', [\App\Http\Controllers\CRM\MonetizationController::class, 'creatorsExport']);
    Route::get('/monetization/passes', [\App\Http\Controllers\CRM\MonetizationController::class, 'passes']);
    Route::get('/monetization/passes/export', [\App\Http\Controllers\CRM\MonetizationController::class, 'passesExport']);
    Route::get('/monetization', [\App\Http\Controllers\CRM\MonetizationController::class, 'index']);
    Route::post('/monetization/purchases/{purchase}/{action}', [\App\Http\Controllers\CRM\MonetizationController::class, 'purchaseAction'])->where('action', 'refund|release-review');
    Route::post('/monetization/offers/{offer}/hold', [\App\Http\Controllers\CRM\MonetizationController::class, 'hold']);
    Route::post('/monetization/assets/{asset}/staff-grant', [\App\Http\Controllers\CRM\MonetizationController::class, 'staffGrant']);

    // Auth
    require __DIR__.'/reconciliation.php';

    Route::get('/me', [CrmAuthController::class, 'me']);
    Route::post('/logout', [CrmAuthController::class, 'logout']);
    Route::post('/heartbeat', [TeamController::class, 'heartbeat']);
    Route::get('/team/me', [TeamController::class, 'myStats']);
    Route::get('/conversations/overview', \App\Http\Controllers\CRM\ConversationOverviewController::class)->middleware('role:admin,sub_admin,sales,field_sales');

    // Global error handling: browser-side error ingest + diagnostics helpers.
    // Available to every authenticated CRM user (not admin-only) and throttled
    // so a client crash loop can't flood the Error Logs store.
    Route::post('/client-errors', [ClientErrorController::class, 'store'])->middleware('throttle:60,1');
    Route::get('/whoami-ip', [ClientErrorController::class, 'whoamiIp']);

    Route::middleware('role:field_sales,admin')->prefix('field')->group(function () {
        Route::get('/home', [FieldSalesController::class, 'home']);
        Route::get('/commissions', [FieldSalesController::class, 'commissions']);
        Route::get('/clients/{client}/deposit-status', [FieldSalesController::class, 'depositStatus']);
        Route::post('/clients/{client}/activate-trial', [FieldSalesController::class, 'activateTrial'])->middleware(\App\Http\Middleware\TrialApprovalMiddleware::class.':field_trial');
    });

    Route::middleware('role:admin,sub_admin')->group(function () {
        Route::get('/admin/commissions', [FieldSalesController::class, 'adminCommissions']);
        Route::get('/admin/commissions/export', [FieldSalesController::class, 'exportCommissions']);
        Route::post('/admin/commissions/mark-paid', [FieldSalesController::class, 'markPaid']);
        Route::get('/reports/field-sales', [FieldSalesController::class, 'report']);
        Route::get('/settings/field-sales', [FieldSalesController::class, 'settings']);
        Route::put('/settings/field-sales', [FieldSalesController::class, 'updateSettings']);
    });

    // SEO Profile Optimization Engine
    Route::prefix('seo')->group(function () {
        Route::get('/provider-options', [SeoController::class, 'providerOptions']);
        Route::post('/generate-bio', [SeoController::class, 'generateBio']);
        Route::post('/translate-bio', [SeoController::class, 'translateBio']);
        Route::post('/feedback', [SeoController::class, 'feedback']);
        Route::get('/feedback/summary', [SeoController::class, 'feedbackSummary']);
        Route::get('/quality-audit', [SeoController::class, 'qualityAudit'])->middleware('role:admin,sub_admin');
        Route::get('/quality-repair-candidates', [SeoController::class, 'qualityRepairCandidates'])->middleware('role:admin,sub_admin');

        // Bulk bio generation
        Route::prefix('bulk')->group(function () {
            Route::post('/preview', [BulkBioController::class, 'preview']);
            Route::get('/', [BulkBioController::class, 'index']);
            Route::post('/', [BulkBioController::class, 'store']);
            Route::get('/{batch}', [BulkBioController::class, 'show']);
            Route::post('/{batch}/accept', [BulkBioController::class, 'accept']);
            Route::post('/{batch}/cancel', [BulkBioController::class, 'cancel']);
            Route::delete('/{batch}', [BulkBioController::class, 'destroy']);
        });
    });

    // Dashboard
    Route::get('/dashboard', [CrmDashboardController::class, 'summary']);
    Route::get('/dashboard/profile-movement', [CrmDashboardController::class, 'profileMovement'])->middleware('role:admin,sub_admin,sales,field_sales,marketing');
    Route::get('/dashboard/country-revenue', [CrmDashboardController::class, 'countryRevenue']);
    Route::get('/dashboard/country-performance/{platform}', [CrmDashboardController::class, 'countryPerformance']);
    Route::get('/dashboard/my-markets', [CrmDashboardController::class, 'myMarkets'])->middleware('role:admin,sub_admin,sales,field_sales,marketing');
    Route::middleware('crm.ceo')->prefix('dashboard/ceo')->group(function () {
        Route::get('/summary', [CeoDashboardController::class, 'summary']);
        Route::get('/product-revenue', [CeoDashboardController::class, 'productRevenue']);
        Route::get('/market-pie', [CeoDashboardController::class, 'marketPie']);
        Route::get('/revenue-trend', [CeoDashboardController::class, 'revenueTrend']);
        Route::get('/peak-hours', [CeoDashboardController::class, 'peakHours']);
        Route::get('/recent-payments', [CeoDashboardController::class, 'recentPayments']);
        Route::get('/agent-performance', [CeoDashboardController::class, 'agentPerformance']);
        Route::get('/market-health', [CeoDashboardController::class, 'marketHealth']);
        Route::post('/market-health/{platform}/check', [CeoDashboardController::class, 'checkMarketHealth']);
        Route::prefix('forecast')->group(function () {
            Route::get('/baseline', [ForecastController::class, 'baseline']);
            Route::get('/baseline/status', [ForecastController::class, 'baselineStatus']);
            Route::post('/compute', [ForecastController::class, 'compute']);
            Route::post('/solve', [ForecastController::class, 'solve']);
            Route::post('/narrate', [ForecastController::class, 'narrate']);
            Route::get('/scenarios', [ForecastController::class, 'scenarios']);
            Route::post('/scenarios', [ForecastController::class, 'saveScenario']);
            Route::get('/scenarios/{scenario}', [ForecastController::class, 'showScenario']);
            Route::patch('/scenarios/{scenario}', [ForecastController::class, 'renameScenario']);
            Route::delete('/scenarios/{scenario}', [ForecastController::class, 'deleteScenario']);
            Route::get('/scenarios/{scenario}/export', [ForecastController::class, 'exportScenario']);
        });
    });
    Route::get('/products', [CrmDashboardController::class, 'products']);
    Route::get('/settings/mcp', [McpSettingsController::class, 'show'])->middleware('role:admin,sub_admin');
    Route::put('/settings/mcp', [McpSettingsController::class, 'update'])->middleware('role:admin');
    Route::post('/settings/mcp/self-test', [McpSettingsController::class, 'selfTest'])->middleware('role:admin,sub_admin');
    Route::post('/settings/mcp/tools/{tool}/preview', [McpSettingsController::class, 'preview'])->middleware('role:admin,sub_admin');
    Route::get('/settings/mcp/tokens', [McpTokenController::class, 'index'])->middleware('role:admin');
    Route::get('/settings/mcp/tokens/options', [McpTokenController::class, 'options'])->middleware('role:admin');
    Route::post('/settings/mcp/tokens', [McpTokenController::class, 'store'])->middleware('role:admin');
    Route::patch('/settings/mcp/tokens/{token}', [McpTokenController::class, 'update'])->middleware('role:admin');
    Route::get('/settings/mcp/staff-aliases', [McpStaffAliasController::class, 'index'])->middleware('role:admin');
    Route::put('/settings/mcp/staff-aliases/{user}', [McpStaffAliasController::class, 'update'])->middleware('role:admin');
    Route::delete('/settings/mcp/tokens/{token}', [McpTokenController::class, 'destroy'])->middleware('role:admin');
    Route::get('/settings/mcp/knowledge', [McpKnowledgeController::class, 'index'])->middleware('role:admin,sub_admin');
    Route::get('/settings/mcp/knowledge/versions/{version}/review', [McpKnowledgeController::class, 'review'])->middleware('role:admin');
    Route::post('/settings/mcp/knowledge/bootstrap', [McpKnowledgeController::class, 'bootstrap'])->middleware('role:admin');
    Route::post('/settings/mcp/knowledge/stage', [McpKnowledgeController::class, 'stage'])->middleware('role:admin');
    Route::post('/settings/mcp/knowledge/versions/{version}/promote', [McpKnowledgeController::class, 'promote'])->middleware('role:admin');
    Route::post('/settings/mcp/knowledge/releases/{release}/rollback', [McpKnowledgeController::class, 'rollback'])->middleware('role:admin');
    Route::get('/settings/mcp/quality', [McpQualityController::class, 'index'])->middleware('role:admin,sub_admin');
    Route::post('/settings/mcp/quality/audit', [McpQualityController::class, 'audit'])->middleware('role:admin');
    Route::get('/settings/mcp/activity', [McpActivityController::class, 'index'])->middleware('role:admin,sub_admin');
    Route::post('/markets/{platform}/sync', [SettingsController::class, 'runSalesMarketSync'])->middleware('role:admin,sub_admin,sales,field_sales');
    Route::get('/markets/{platform}/sync/latest', [SettingsController::class, 'latestPlatformClientSync'])->middleware('role:admin,sub_admin,sales,field_sales');

    Route::middleware('role:admin,sub_admin,sales')->prefix('pbn')->group(function () {
        Route::get('/overview', [PbnSiteController::class, 'overview']);
        Route::get('/batches', [PbnSiteController::class, 'batches']);
        Route::get('/batches/{batch}', [PbnSiteController::class, 'batch']);
        Route::get('/batches/{batch}/revert-preview', [PbnSiteController::class, 'revertPreview']);
        Route::post('/batches/{batch}/revert', [PbnSiteController::class, 'revertBatch']);
        Route::post('/batches/{batch}/retry', [PbnSiteController::class, 'retryBatch']);
        Route::post('/batches/{batch}/cancel', [PbnSiteController::class, 'cancelBatch']);
        Route::post('/batches/{batch}/media/retry', [PbnSiteController::class, 'processBatchMedia']);
        Route::get('/batches/{batch}/profile-links', [PbnSiteController::class, 'inspectProfileLinks']);
        Route::post('/batches/{batch}/profile-links/repair', [PbnSiteController::class, 'repairProfileLinks']);
        Route::get('/watermark', [PbnSiteController::class, 'watermarkOverview']);
        Route::patch('/watermark/settings', [PbnSiteController::class, 'updateWatermarkSettings']);
        Route::post('/watermark/test', [PbnSiteController::class, 'testWatermark']);
        Route::get('/items', [PbnSiteController::class, 'items']);
        Route::get('/events', [PbnSiteController::class, 'events']);
    });

    Route::middleware('role:admin,sub_admin,sales,field_sales')->prefix('todos')->group(function () {
        Route::get('/', [AgentTodoController::class, 'index']);
        Route::post('/', [AgentTodoController::class, 'store']);
        Route::patch('/{todo}', [AgentTodoController::class, 'update']);
        Route::delete('/{todo}', [AgentTodoController::class, 'destroy']);
    });

    Route::middleware('role:admin,sub_admin,sales,field_sales')->prefix('priorities')->group(function () {
        Route::get('/', [WeeklyPriorityController::class, 'index']);
        Route::post('/', [WeeklyPriorityController::class, 'store']);
        Route::patch('/{priority}', [WeeklyPriorityController::class, 'update']);
        Route::delete('/{priority}', [WeeklyPriorityController::class, 'destroy']);
    });

    Route::post('/briefings/shared/{token}/priorities', [WeeklyPriorityController::class, 'storeFromBriefing']);

    Route::middleware('role:admin,sub_admin')->prefix('team')->group(function () {
        Route::get('/presence', [TeamController::class, 'presence']);
        Route::get('/leaderboard', [TeamController::class, 'leaderboard']);
        Route::get('/goals', [TeamController::class, 'goals']);
        Route::post('/goals/market-revenue-targets', [TeamController::class, 'setMarketRevenueTarget']);
        Route::delete('/goals/market-revenue-targets/{target}', [TeamController::class, 'deleteMarketRevenueTarget']);
        Route::post('/goals', [TeamController::class, 'setGoal']);
        Route::post('/goals/overrides', [TeamController::class, 'setGoalOverride']);
        Route::delete('/goals/overrides/{goalOverride}', [TeamController::class, 'deleteGoalOverride']);
        Route::delete('/goals/{goal}', [TeamController::class, 'deleteGoal']);
        Route::get('/{user}/stats', [TeamController::class, 'agentStats']);
        Route::get('/{user}/activity', [TeamController::class, 'activityFeed']);
    });

    // Push Campaigns (static routes before dynamic route-model binding segments)
    Route::middleware('role:marketing,admin,sub_admin')->prefix('push-campaigns')->group(function () {
        Route::get('/', [PushCampaignController::class, 'index']);
        Route::post('/', [PushCampaignController::class, 'store']);

        // Static routes
        Route::post('/upload', [PushCampaignController::class, 'upload']);
        Route::post('/upload/paste', [PushCampaignController::class, 'uploadPaste']);
        Route::get('/upload/limits', [PushCampaignController::class, 'uploadLimits']);
        Route::get('/upload/queue', [PushCampaignController::class, 'uploadQueue']);
        Route::get('/upload/{batchId}/status', [PushCampaignController::class, 'uploadStatus']);
        Route::post('/upload/{batchId}/create-from-dry-run', [PushCampaignController::class, 'createCampaignsFromDryRun']);
        Route::post('/upload/{batchId}/confirm', [PushCampaignController::class, 'confirmQueuedBatch']);
        Route::post('/upload/{batchId}/process-now', [PushCampaignController::class, 'processQueuedUploadNow']);
        Route::delete('/upload/{batchId}', [PushCampaignController::class, 'cancelQueuedUpload']);
        Route::get('/crm-profiles', [PushCampaignController::class, 'crmProfiles']);
        Route::post('/from-crm', [PushCampaignController::class, 'storeFromCrm']);
        Route::get('/dashboard', [PushCampaignController::class, 'dashboard']);
        Route::get('/subscribers', [PushCampaignController::class, 'subscribers']);
        Route::post('/subscribers/sync', [PushCampaignController::class, 'syncSubscribers']);
        Route::get('/presets', [PushCampaignController::class, 'listPresets']);
        Route::post('/presets', [PushCampaignController::class, 'storePreset']);
        Route::post('/presets/detect', [PushCampaignController::class, 'detectPreset']);
        Route::post('/presets/{preset}/test', [PushCampaignController::class, 'testPreset']);
        Route::patch('/presets/{preset}', [PushCampaignController::class, 'updatePreset'])->middleware('role:admin,sub_admin');

        // Dynamic routes
        Route::patch('/{pushCampaign}/items/{pushCampaignItem}', [PushCampaignController::class, 'updateItem']);
        Route::get('/{pushCampaign}/items/{pushCampaignItem}/match-candidates', [PushCampaignController::class, 'matchCandidates']);
        Route::post('/{pushCampaign}/items/{pushCampaignItem}/match-crm', [PushCampaignController::class, 'matchCrm']);
        Route::post('/{pushCampaign}/items/{pushCampaignItem}/hydrate-profile', [PushCampaignController::class, 'hydrateItemProfile']);
        Route::get('/{pushCampaign}/items/{pushCampaignItem}/media', [PushCampaignController::class, 'itemMedia']);
        Route::post('/{pushCampaign}/items/{pushCampaignItem}/media/select', [PushCampaignController::class, 'selectItemMedia']);
        Route::post('/{pushCampaign}/items/{pushCampaignItem}/media/upload', [PushCampaignController::class, 'uploadItemMedia']);
        Route::delete('/{pushCampaign}/items/{pushCampaignItem}', [PushCampaignController::class, 'removeItem']);
        Route::get('/{pushCampaign}/dispatch-readiness', [PushCampaignController::class, 'dispatchReadiness']);
        Route::get('/{pushCampaign}', [PushCampaignController::class, 'show']);
        Route::post('/{pushCampaign}/execute', [PushCampaignController::class, 'execute']);
        Route::post('/{pushCampaign}/schedule', [PushCampaignController::class, 'schedule']);
        Route::post('/{pushCampaign}/cancel', [PushCampaignController::class, 'cancel']);
        Route::get('/{pushCampaign}/analytics', [PushCampaignController::class, 'analytics']);
        Route::post('/{pushCampaign}/reschedule', [PushCampaignController::class, 'reschedule']);
        Route::delete('/{pushCampaign}', [PushCampaignController::class, 'destroy']);
    });

    Route::middleware('role:marketing,admin,sub_admin')->prefix('auto-push')->group(function () {
        Route::get('/plans', [AutoPushPlanController::class, 'index']);
        Route::post('/plans', [AutoPushPlanController::class, 'store']);
        Route::patch('/plans/{plan}', [AutoPushPlanController::class, 'update']);
        Route::delete('/plans/{plan}', [AutoPushPlanController::class, 'destroy']);
        Route::post('/plans/{plan}/clone', [AutoPushPlanController::class, 'clone']);
        Route::post('/plans/{plan}/toggle', [AutoPushPlanController::class, 'toggle']);
        Route::post('/plans/{plan}/autopilot', [AutoPushPlanController::class, 'autopilot']);
        Route::post('/plans/{plan}/preview', [AutoPushPlanController::class, 'preview']);
        Route::get('/plans/{plan}/draft-package', [AutoPushPlanController::class, 'draftPackage']);
        Route::put('/plans/{plan}/draft-package', [AutoPushPlanController::class, 'saveDraftPackage']);
        Route::post('/plans/{plan}/draft-package/shuffle', [AutoPushPlanController::class, 'shuffleDraftPackage']);
        Route::post('/plans/{plan}/draft-package/replace', [AutoPushPlanController::class, 'replaceDraftPackageItem']);
        Route::post('/plans/{plan}/run-now', [AutoPushPlanController::class, 'runNow']);
        Route::get('/runs', [AutoPushPlanController::class, 'runs']);
        Route::get('/alerts', [AutoPushPlanController::class, 'alerts']);
        Route::post('/alerts/{alert}/resolve', [AutoPushPlanController::class, 'resolveAlert']);
    });

    Route::middleware('role:admin,sub_admin,sales,field_sales,marketing')->prefix('banner-ads')->group(function () {
        Route::get('/markets', [BannerAdController::class, 'markets']);
        Route::get('/', [BannerAdController::class, 'index']);
        Route::post('/', [BannerAdController::class, 'store']);
        Route::patch('/settings', [BannerAdController::class, 'settings']);
        Route::post('/cta-overlay', [BannerAdController::class, 'ctaOverlay']);
        Route::get('/media', [BannerAdController::class, 'media']);
        Route::post('/media', [BannerAdController::class, 'uploadMedia']);
        Route::get('/destinations', [BannerAdController::class, 'destinations']);
        Route::get('/report', [BannerAdController::class, 'report']);
        Route::get('/{campaignId}', [BannerAdController::class, 'show']);
        Route::patch('/{campaignId}', [BannerAdController::class, 'update']);
        Route::post('/{campaignId}/status', [BannerAdController::class, 'status']);
        Route::delete('/{campaignId}', [BannerAdController::class, 'destroy']);
    });

    // Auto Optimize Engine — three permission tiers enforced inside the controller
    Route::middleware('role:marketing,admin,sub_admin,sales')->prefix('auto-optimize')->group(function () {
        Route::get('/plans', [\App\Http\Controllers\CRM\AutoOptimizeController::class, 'index']);
        Route::post('/plans', [\App\Http\Controllers\CRM\AutoOptimizeController::class, 'store']);
        Route::patch('/plans/{plan}', [\App\Http\Controllers\CRM\AutoOptimizeController::class, 'update']);
        Route::delete('/plans/{plan}', [\App\Http\Controllers\CRM\AutoOptimizeController::class, 'destroy']);
        Route::post('/plans/{plan}/clone', [\App\Http\Controllers\CRM\AutoOptimizeController::class, 'clone']);
        Route::post('/plans/{plan}/toggle', [\App\Http\Controllers\CRM\AutoOptimizeController::class, 'toggle']);
        Route::post('/plans/{plan}/autopilot', [\App\Http\Controllers\CRM\AutoOptimizeController::class, 'autopilot']);
        Route::post('/plans/{plan}/run-now', [\App\Http\Controllers\CRM\AutoOptimizeController::class, 'runNow']);
        Route::post('/quality-audit/run', [\App\Http\Controllers\CRM\AutoOptimizeController::class, 'runBioQualityRecovery']);
        Route::get('/items', [\App\Http\Controllers\CRM\AutoOptimizeController::class, 'items']);
        Route::get('/items/{item}', [\App\Http\Controllers\CRM\AutoOptimizeController::class, 'showItem']);
        Route::post('/items/{item}/approve', [\App\Http\Controllers\CRM\AutoOptimizeController::class, 'approve']);
        Route::post('/items/approve-all', [\App\Http\Controllers\CRM\AutoOptimizeController::class, 'approveAll']);
        Route::post('/items/{item}/revert', [\App\Http\Controllers\CRM\AutoOptimizeController::class, 'revert']);
        Route::post('/items/{item}/skip', [\App\Http\Controllers\CRM\AutoOptimizeController::class, 'skip']);
        Route::get('/runs', [\App\Http\Controllers\CRM\AutoOptimizeController::class, 'runs']);
        Route::get('/metrics', [\App\Http\Controllers\CRM\AutoOptimizeController::class, 'metrics']);
        Route::get('/alerts', [\App\Http\Controllers\CRM\AutoOptimizeController::class, 'alerts']);
        Route::post('/alerts/{alert}/resolve', [\App\Http\Controllers\CRM\AutoOptimizeController::class, 'resolveAlert']);
    });

    // Clients (marketing role has read-only access)
    Route::get('/clients', [ClientController::class, 'index'])->middleware('role:admin,sub_admin,sales,field_sales,marketing');
    Route::get('/clients/cities', [ClientController::class, 'cities'])->middleware('role:admin,sub_admin,sales,field_sales,marketing');
    Route::get('/platforms/{platform}/locations', [ClientController::class, 'platformLocations'])->middleware('role:admin,sub_admin,sales,field_sales,marketing');
    Route::get('/platforms/{platform}/currencies', [ClientController::class, 'platformCurrencies'])->middleware('role:admin,sub_admin,sales,field_sales,marketing');
    Route::get('/clients/locations', [ClientLocationController::class, 'index'])->middleware('role:admin,sub_admin,sales,field_sales,marketing');
    Route::post('/clients/locations/geocode', [ClientLocationController::class, 'geocode'])->middleware('role:admin,sub_admin,sales,field_sales');
    Route::middleware('role:admin,sub_admin,sales,field_sales')->prefix('seo-boost')->group(function () {
        Route::get('/batches', [SeoBoostController::class, 'index']);
        Route::post('/preview', [SeoBoostController::class, 'preview']);
        Route::post('/batches', [SeoBoostController::class, 'store'])->middleware(\App\Http\Middleware\TrialApprovalMiddleware::class.':seo_boost');
        Route::get('/batches/{batch}', [SeoBoostController::class, 'show']);
    });
    // SEO Recovery — republishes profiles the legacy sweep took offline.
    // Admin-only: this creates public content, so it is not open to sales.
    Route::middleware('role:admin,sub_admin')->prefix('lifecycle-restore')->group(function () {
        Route::get('/options', [LifecycleRestoreController::class, 'options']);
        Route::get('/eligibility', [LifecycleRestoreController::class, 'eligibility']);
        Route::get('/cohort', [LifecycleRestoreController::class, 'cohort']);
        Route::get('/offline-clients', [LifecycleRestoreController::class, 'offlineClients']);
        Route::get('/pacing', [LifecycleRestoreController::class, 'pacing']);
        Route::post('/pacing', [LifecycleRestoreController::class, 'updatePacing']);
        Route::get('/runs', [LifecycleRestoreController::class, 'index']);
        Route::post('/runs', [LifecycleRestoreController::class, 'store']);
        Route::get('/runs/{run}', [LifecycleRestoreController::class, 'show']);
        Route::post('/runs/{run}/revert', [LifecycleRestoreController::class, 'revert']);
        Route::post('/clients/{client}/revert', [LifecycleRestoreController::class, 'revertClient']);
    });
    // Bio text — bios with garbled accents, lost characters or AI leftovers,
    // checked per market and repaired in WordPress. Admins only.
    Route::middleware('role:admin,sub_admin')->prefix('bio-text-health')->group(function () {
        Route::get('/', [BioTextHealthController::class, 'show']);
        Route::post('/scans', [BioTextHealthController::class, 'store']);
        Route::get('/scans/{scan}', [BioTextHealthController::class, 'showScan']);
        Route::get('/scans/{scan}/findings', [BioTextHealthController::class, 'findings']);
        Route::post('/scans/{scan}/repair', [BioTextHealthController::class, 'repair']);
        Route::post('/scans/{scan}/restore', [BioTextHealthController::class, 'restore']);
        Route::get('/scans/{scan}/export', [BioTextHealthController::class, 'export']);
    });

    // Profile URLs — old profile addresses that redirect, or could redirect, to
    // the wrong profile. The repair edits WordPress data, so admins only.
    Route::middleware('role:admin,sub_admin')->prefix('profile-url-health')->group(function () {
        Route::get('/', [ProfileUrlHealthController::class, 'show']);
        Route::post('/runs', [ProfileUrlHealthController::class, 'store']);
        Route::get('/runs/{run}', [ProfileUrlHealthController::class, 'showRun']);
        Route::post('/runs/{run}/restore', [ProfileUrlHealthController::class, 'restore']);
        Route::get('/runs/{run}/backup', [ProfileUrlHealthController::class, 'backup']);
    });
    Route::post('/clients', [ClientController::class, 'store'])->middleware('role:admin,sub_admin,sales,field_sales');
    Route::post('/clients/upload-csv', [ClientController::class, 'uploadCsv'])->middleware('role:admin,sub_admin,sales,field_sales');
    Route::post('/clients/bulk-delete/preview', [ClientController::class, 'bulkDeletePreview'])->middleware('role:admin,sub_admin');
    Route::post('/clients/bulk-delete', [ClientController::class, 'bulkDelete'])->middleware('role:admin,sub_admin');
    Route::post('/clients/bulk-refresh-display-images', [ClientController::class, 'bulkRefreshDisplayImages'])->middleware('role:admin,sub_admin,sales,field_sales');
    // Metadata repair updates historical Media Library records; it is market-scoped,
    // queued, and deliberately restricted to operational administrators.
    Route::post('/clients/media-metadata-backfill/preview', [ClientController::class, 'profileMediaMetadataBackfillPreview'])->middleware('role:admin,sub_admin');
    Route::post('/clients/media-metadata-backfill/runs', [ClientController::class, 'startProfileMediaMetadataBackfill'])->middleware('role:admin,sub_admin');
    Route::get('/clients/media-metadata-backfill/runs/{run}', [ClientController::class, 'showProfileMediaMetadataBackfill'])->middleware('role:admin,sub_admin');
    Route::post('/clients/archive-recovery/preview', [ClientController::class, 'archiveRecoveryPreview'])->middleware('role:admin,sub_admin');
    Route::post('/clients/archive-recovery/runs', [ClientController::class, 'startArchiveRecovery'])->middleware('role:admin,sub_admin');
    Route::get('/clients/archive-recovery/runs/{run}', [ClientController::class, 'showArchiveRecovery'])->middleware('role:admin,sub_admin');
    // Close-case routes — static segments MUST sit before /clients/{client} or route-model binding swallows them.
    Route::get('/clients/close-reasons', [ClientController::class, 'closeReasons'])->middleware('role:admin,sub_admin,sales,field_sales');
    Route::get('/clients/closed-reasons-summary', [ClientController::class, 'closedReasonsSummary'])->middleware('role:admin,sub_admin,sales,field_sales,marketing');
    Route::get('/clients/conversion-queue', [ClientController::class, 'conversionQueue'])->middleware('role:admin,sub_admin,sales,field_sales');
    Route::get('/clients/churn-summary', [ClientController::class, 'churnSummary'])->middleware('role:admin,sub_admin,sales,marketing,field_sales');
    Route::get('/clients/churned', [ClientController::class, 'churned'])->middleware('role:admin,sub_admin,sales,marketing,field_sales');
    Route::post('/clients/bulk-close', [ClientController::class, 'bulkClose'])->middleware('role:admin,sub_admin,sales,field_sales');
    Route::post('/clients/bulk-expire', [ClientController::class, 'bulkExpire'])->middleware('role:admin,sub_admin,sales,field_sales');
    // Staff lock — hold profiles Expired (published, indexed, contacts hidden) with a reason.
    Route::get('/clients/lock-reasons', [\App\Http\Controllers\CRM\ClientProfileLockController::class, 'reasons'])->middleware('role:admin,sub_admin,sales,field_sales');
    Route::post('/clients/bulk-lock/preview', [\App\Http\Controllers\CRM\ClientProfileLockController::class, 'preview'])->middleware('role:admin,sub_admin,sales,field_sales');
    Route::post('/clients/bulk-lock', [\App\Http\Controllers\CRM\ClientProfileLockController::class, 'bulkLock'])->middleware('role:admin,sub_admin,sales,field_sales');
    Route::post('/clients/bulk-seo-placeholder-private', [ClientController::class, 'bulkTakeSeoPlaceholdersPrivate'])->middleware('role:admin,sub_admin');
    Route::get('/clients/{client}', [ClientController::class, 'show'])->middleware('role:admin,sub_admin,sales,field_sales,marketing');
    Route::get('/clients/{client}/contact-unlocks', [ClientController::class, 'contactUnlocks'])->middleware('role:admin,sub_admin,sales,field_sales,marketing');
    Route::get('/clients/{client}/quick-replies', [ClientController::class, 'quickReplies'])->middleware('role:admin,sub_admin,sales,field_sales,marketing');
    Route::patch('/clients/{client}', [ClientController::class, 'update'])->middleware('role:admin,sub_admin,sales,field_sales');
    Route::post('/clients/{client}/risk-state', [ClientController::class, 'updateRiskState'])->middleware('role:admin,sub_admin,sales,field_sales');
    Route::post('/clients/{client}/delete-preview', [ClientController::class, 'deletePreview'])->middleware('role:admin,sub_admin,sales');
    Route::delete('/clients/{client}', [ClientController::class, 'destroy'])->middleware('role:admin,sub_admin,sales');
    Route::get('/clients/{client}/timeline', [ClientController::class, 'timeline'])->middleware('role:admin,sub_admin,sales,field_sales,marketing');
    Route::post('/clients/{client}/notes', [ClientController::class, 'storeNote'])->middleware('role:admin,sub_admin,sales,field_sales');
    Route::post('/clients/{client}/sync', [ClientController::class, 'syncOne'])->middleware('role:admin,sub_admin,sales,field_sales');
    Route::post('/clients/{client}/managed-profiles', [ClientController::class, 'storeManagedProfile'])->middleware('role:admin,sub_admin,sales,field_sales');
    Route::post('/clients/{client}/deactivate-subscription', [ClientController::class, 'deactivateSubscription'])->middleware('role:admin,sub_admin,sales,field_sales');
    Route::post('/clients/{client}/revert', [ClientController::class, 'revertProfile'])->middleware('role:admin,sub_admin,sales,field_sales');
    Route::post('/clients/{client}/expire-now', [ClientController::class, 'expireNow'])->middleware('role:admin,sub_admin,sales,field_sales');
    Route::post('/clients/{client}/lock', [\App\Http\Controllers\CRM\ClientProfileLockController::class, 'lock'])->middleware('role:admin,sub_admin,sales,field_sales');
    Route::post('/clients/{client}/unlock', [\App\Http\Controllers\CRM\ClientProfileLockController::class, 'unlock'])->middleware('role:admin,sub_admin,sales,field_sales');
    Route::post('/clients/{client}/archive', [ClientController::class, 'archive'])->middleware('role:admin,sub_admin,sales,field_sales');
    Route::post('/clients/{client}/unarchive', [ClientController::class, 'unarchive'])->middleware('role:admin,sub_admin,sales,field_sales');
    Route::post('/clients/{client}/pause', [ClientController::class, 'pauseProfile'])->middleware('role:admin,sub_admin,sales');
    Route::post('/clients/{client}/resume', [ClientController::class, 'resumeProfile'])->middleware('role:admin,sub_admin,sales');
    Route::post('/clients/{client}/verified-status', [ClientController::class, 'updateVerifiedStatus'])->middleware('role:admin,sub_admin,sales,field_sales');
    Route::post('/clients/{client}/new-badge', [ClientController::class, 'updateNewBadge'])->middleware('role:admin,sub_admin,sales,field_sales');
    Route::post('/clients/{client}/boost', [ClientController::class, 'boost'])->middleware('role:admin,sub_admin,sales,field_sales');
    Route::delete('/clients/{client}/boost', [ClientController::class, 'unboost'])->middleware('role:admin,sub_admin,sales,field_sales');
    Route::post('/clients/{client}/online-now', [ClientController::class, 'markOnlineNow'])->middleware('role:admin,sub_admin,sales,field_sales');
    Route::get('/clients/{client}/tours', [ClientController::class, 'tours'])->middleware('role:admin,sub_admin,sales,field_sales,marketing');
    Route::post('/clients/{client}/tours', [ClientController::class, 'addTour'])->middleware('role:admin,sub_admin,sales,field_sales');
    Route::delete('/clients/{client}/tours/{tourId}', [ClientController::class, 'deleteTour'])->middleware('role:admin,sub_admin,sales,field_sales');
    Route::get('/clients/{client}/completeness', [ClientController::class, 'profileCompleteness'])->middleware('role:admin,sub_admin,sales,field_sales,marketing');
    Route::get('/clients/{client}/retention-insight', [ClientController::class, 'retentionInsight'])->middleware('role:admin,sub_admin,sales,field_sales,marketing');
    Route::get('/clients/{client}/retention-history', [ClientController::class, 'retentionHistory'])->middleware('role:admin,sub_admin,sales,field_sales,marketing');
    Route::post('/clients/{client}/close-case', [ClientController::class, 'closeCase'])->middleware('role:admin,sub_admin,sales,field_sales');
    Route::post('/clients/{client}/reopen', [ClientController::class, 'reopen'])->middleware('role:admin,sub_admin,sales,field_sales');
    Route::post('/clients/{client}/contacted', [ClientController::class, 'markContacted'])->middleware('role:admin,sub_admin,sales,field_sales');
    Route::post('/clients/{client}/mark-won-back', [ClientController::class, 'markWonBack'])->middleware('role:admin,sub_admin,sales,field_sales');
    Route::get('/clients/{client}/wp-profile', [ClientController::class, 'wpProfile'])->middleware('role:admin,sub_admin,sales,field_sales,marketing');
    Route::get('/clients/{client}/analytics', [ClientController::class, 'profileAnalytics'])->middleware('role:admin,sub_admin,sales,field_sales,marketing');
    Route::patch('/clients/{client}/wp-profile', [ClientController::class, 'updateWpProfile'])->middleware('role:admin,sub_admin,sales,field_sales');
    Route::post('/clients/{client}/repair-wp-link', [ClientController::class, 'repairWpLink'])->middleware('role:admin,sub_admin,sales,field_sales');
    Route::get('/clients/{client}/media', [ClientController::class, 'media'])->middleware('role:admin,sub_admin,sales,field_sales,marketing');
    Route::post('/clients/{client}/media', [ClientController::class, 'uploadMedia'])->middleware('role:admin,sub_admin,sales,field_sales');
    Route::get('/clients/{client}/media/conversions', [ClientController::class, 'mediaConversions'])->middleware('role:admin,sub_admin,sales,field_sales,marketing');
    Route::post('/clients/{client}/media/bulk-delete', [ClientController::class, 'bulkDeleteMedia'])->middleware('role:admin,sub_admin,sales,field_sales');
    Route::delete('/clients/{client}/media/{attachmentId}', [ClientController::class, 'deleteMedia'])->middleware('role:admin,sub_admin,sales,field_sales');
    Route::patch('/clients/{client}/media/{attachmentId}/set-main', [ClientController::class, 'setMainMedia'])->middleware('role:admin,sub_admin,sales,field_sales');
    // Market-wide Stories page (wp-admin → Stories equivalents).
    Route::prefix('/stories')->middleware('role:admin,sub_admin,sales')->group(function () {
        Route::get('/markets', [StoriesController::class, 'markets']);
        Route::get('/{platform}/overview', [StoriesController::class, 'overview']);
        Route::get('/{platform}/stories', [StoriesController::class, 'index']);
        Route::post('/{platform}/moderate', [StoriesController::class, 'moderate']);
        Route::get('/{platform}/hottest', [StoriesController::class, 'hottest']);
        Route::post('/{platform}/hottest/award', [StoriesController::class, 'award'])->middleware('role:admin');
        Route::post('/{platform}/hottest/revoke', [StoriesController::class, 'revoke'])->middleware('role:admin');
        Route::get('/{platform}/brand', [StoriesController::class, 'brand']);
        Route::post('/{platform}/brand', [StoriesController::class, 'storeBrand'])->middleware('role:admin,sub_admin');
        Route::post('/{platform}/brand/{storyId}/end', [StoriesController::class, 'endBrand'])->whereNumber('storyId')->middleware('role:admin,sub_admin');
        Route::post('/{platform}/brand/{storyId}/delete', [StoriesController::class, 'destroyBrand'])->whereNumber('storyId')->middleware('role:admin,sub_admin');
        Route::get('/{platform}/settings', [StoriesController::class, 'settings']);
        Route::post('/{platform}/settings', [StoriesController::class, 'saveSettings'])->middleware('role:admin');
    });
    Route::get('/clients/{client}/stories', [ClientStoryController::class, 'index'])->middleware('role:admin,sub_admin,sales,field_sales,marketing');
    Route::post('/clients/{client}/stories', [ClientStoryController::class, 'store'])->middleware('role:admin,sub_admin,sales');
    Route::post('/clients/{client}/stories/posting', [ClientStoryController::class, 'posting'])->middleware('role:admin,sub_admin,sales');
    Route::post('/clients/{client}/stories/{storyId}/moderate', [ClientStoryController::class, 'moderate'])->whereNumber('storyId')->middleware('role:admin,sub_admin,sales');
    Route::post('/clients/{client}/stories/{storyId}/expire', [ClientStoryController::class, 'expire'])->whereNumber('storyId')->middleware('role:admin,sub_admin,sales');
    Route::get('/clients/{client}/health', [ClientController::class, 'health'])->middleware('role:admin,sub_admin,sales,field_sales,marketing');
    Route::get('/clients/{client}/access-context', [ClientController::class, 'credentialAccessContext'])->middleware('role:admin,sub_admin,sales,field_sales,marketing');
    Route::get('/clients/{client}/wallet', [ClientWalletController::class, 'show'])->middleware('role:admin,sub_admin,sales,field_sales,marketing');
    Route::get('/clients/{client}/wallet/transactions', [ClientWalletController::class, 'transactions'])->middleware('role:admin,sub_admin,sales,field_sales,marketing');
    Route::post('/clients/{client}/wallet/topup', [ClientWalletController::class, 'topup'])->middleware('role:admin,sub_admin,sales,field_sales');
    Route::post('/clients/{client}/wallet/adjustment', [ClientWalletController::class, 'adjustment'])->middleware('role:admin,sub_admin,sales,field_sales');
    Route::post('/clients/{client}/health/resolve', [ClientController::class, 'resolveHealth'])->middleware('role:admin,sub_admin,sales,field_sales');
    Route::post('/clients/{client}/credentials/reset', [ClientController::class, 'resetCredentials'])->middleware('role:admin,sub_admin,sales,field_sales');
    Route::post('/clients/{client}/login-as-client', [ClientController::class, 'loginAsClient'])->middleware('role:admin,sub_admin,sales,field_sales');
    Route::post('/clients/{client}/login-as-client/debug', [ClientController::class, 'debugLoginAsClient'])->middleware('role:admin');
    Route::get('/clients/{client}/credentials/dispatches', [ClientController::class, 'credentialDispatches'])->middleware('role:admin,sub_admin,sales,field_sales,marketing');
    Route::post('/clients/{client}/credentials/dispatch', [ClientController::class, 'sendCredentials'])->middleware('role:admin,sub_admin,sales,field_sales');
    Route::post('/clients/{client}/credentials/dispatches/{dispatch}/retry', [ClientController::class, 'retryCredentialDispatch'])->middleware('role:admin,sub_admin,sales,field_sales');
    Route::get('/clients/{client}/support-board/status', [SupportBoardController::class, 'status'])->middleware('role:admin,sub_admin,sales,field_sales');
    Route::get('/clients/{client}/support-board/profile', [SupportBoardController::class, 'profile'])->middleware('role:admin,sub_admin,sales,field_sales');
    Route::post('/clients/{client}/support-board/profile-sync/preview', [SupportBoardController::class, 'previewProfileSync'])->middleware('role:admin,sub_admin,sales,field_sales');
    Route::post('/clients/{client}/support-board/profile-sync/apply', [SupportBoardController::class, 'applyProfileSync'])->middleware('role:admin,sub_admin,sales,field_sales');
    Route::get('/clients/{client}/support-board/conversations', [SupportBoardController::class, 'conversations'])->middleware('role:admin,sub_admin,sales,field_sales');
    Route::get('/clients/{client}/support-board/conversations/{conversationId}', [SupportBoardController::class, 'conversation'])->middleware('role:admin,sub_admin,sales,field_sales');
    Route::post('/clients/{client}/support-board/conversations/{conversationId}/reply', [SupportBoardController::class, 'reply'])->middleware('role:admin,sub_admin,sales,field_sales');
    Route::get('/reports/profile-engagement', [ReportController::class, 'profileEngagement'])->middleware('role:admin,sub_admin,sales,field_sales,marketing');

    Route::middleware('role:admin,sub_admin,sales,field_sales')->group(function () {
        // Deals
        Route::get('/deals', [DealController::class, 'index']);
        Route::post('/deals', [DealController::class, 'store']);
        Route::get('/deals/{deal}', [DealController::class, 'show']);
        Route::patch('/deals/{deal}', [DealController::class, 'update']);
        Route::delete('/deals/{deal}', [DealController::class, 'destroy']);
        Route::get('/deals/{deal}/activation-summary', [DealController::class, 'activationSummary']);
        Route::get('/deals/{deal}/subsidiary-trial-targets', [DealController::class, 'subsidiaryTrialTargets']);
        Route::get('/deals/{deal}/subsidiary-trial-preview', [DealController::class, 'subsidiaryTrialPreview']);
        Route::post('/deals/{deal}/subsidiary-trial-retry', [DealController::class, 'retrySubsidiaryTrial'])->middleware(\App\Http\Middleware\TrialApprovalMiddleware::class.':subsidiary_retry');
        Route::post('/deals/{deal}/activate', [DealController::class, 'activate'])->middleware(\App\Http\Middleware\TrialApprovalMiddleware::class.':activate');
        Route::post('/deals/{deal}/deactivate', [DealController::class, 'deactivate']);
        Route::post('/deals/{deal}/extend', [DealController::class, 'extend'])->middleware(\App\Http\Middleware\TrialApprovalMiddleware::class.':extend');
        Route::post('/deals/{deal}/renew', [DealController::class, 'renew'])->middleware(\App\Http\Middleware\TrialApprovalMiddleware::class.':renew');

        // Leads
        Route::post('/leads/bulk-convert/preview', [\App\Http\Controllers\CRM\BulkLeadConversionController::class, 'preview']);
        Route::post('/leads/{lead}/bulk-convert', [\App\Http\Controllers\CRM\BulkLeadConversionController::class, 'store']);
        Route::get('/leads', [LeadController::class, 'index']);
        Route::post('/leads', [LeadController::class, 'store']);
        Route::post('/leads/scrape-entry', [LeadController::class, 'scrapeEntry']);
        Route::post('/leads/scraper/preview', [LeadController::class, 'scrapePreview']);
        Route::post('/leads/scraper/preview/{previewId}/commit', [LeadController::class, 'commitScrapePreview']);
        Route::delete('/leads/scraper/preview/{previewId}', [LeadController::class, 'dismissScrapePreview']);

        // Lead Scraper workspace
        Route::get('/scraper/overview', [ScraperController::class, 'overview']);
        Route::get('/scraper/location-supply', [ScraperController::class, 'locationSupply']);
        Route::post('/scraper/batch-runs', [ScraperController::class, 'batchRuns'])->middleware('throttle:20,1');
        Route::post('/scraper/placements', [ScraperController::class, 'placements'])->middleware('throttle:60,1');
        Route::post('/scraper/probe', [ScraperController::class, 'probe'])->middleware('throttle:30,1');
        Route::post('/scraper/sites', [ScraperController::class, 'store']);
        Route::get('/scraper/sites/{scraperSource}', [ScraperController::class, 'show']);
        Route::patch('/scraper/sites/{scraperSource}', [ScraperController::class, 'update']);
        Route::post('/scraper/sites/{scraperSource}/probe', [ScraperController::class, 'probeSite'])->middleware('throttle:30,1');
        Route::get('/scraper/sites/{scraperSource}/runs', [ScraperController::class, 'runs']);
        Route::post('/scraper/sites/{scraperSource}/runs', [ScraperController::class, 'startRun']);
        Route::get('/scraper/sites/{scraperSource}/captures', [ScraperController::class, 'captures']);
        Route::post('/scraper/sites/{scraperSource}/captures', [ScraperController::class, 'createCapture']);
        Route::post('/scraper/sites/{scraperSource}/captures/upload', [ScraperController::class, 'uploadCapture']);
        Route::get('/scraper/captures/{scraperCapture}', [ScraperController::class, 'showCapture']);
        Route::get('/scraper/runs/{scraperRun}', [ScraperController::class, 'showRun']);
        Route::post('/scraper/runs/{scraperRun}/cancel', [ScraperController::class, 'cancelRun']);
        Route::post('/scraper/runs/{scraperRun}/import', [ScraperController::class, 'importRun']);
        Route::post('/leads/upload-csv', [LeadController::class, 'uploadCsv']);
        Route::get('/leads/pipeline', [LeadController::class, 'pipeline']);
        Route::post('/leads/import', [LeadController::class, 'import']);
        Route::get('/leads/{lead}', [LeadController::class, 'show']);
        Route::patch('/leads/{lead}/archive', [LeadController::class, 'archive']);
        Route::delete('/leads/{lead}', [LeadController::class, 'destroy']);
        Route::patch('/leads/{lead}/status', [LeadController::class, 'updateStatus']);
        Route::patch('/leads/{lead}/assign', [LeadController::class, 'assign']);
        Route::post('/leads/reconcile', [LeadController::class, 'batchReconcile']);
        Route::post('/leads/{lead}/reconcile', [LeadController::class, 'reconcile']);
        Route::post('/leads/{lead}/convert-to-client', [LeadController::class, 'convertToClient']);

        // Conversations
        Route::post('/conversations/clients/{client}/send', [ConversationController::class, 'send']);
        Route::post('/clients/{client}/payment-link', [ClientController::class, 'sendPaymentLink']);

        // Renewals
        Route::get('/renewals', [RenewalController::class, 'overview']);
        Route::get('/renewals/runs', [RenewalController::class, 'runs']);
        Route::post('/renewals/run', [RenewalController::class, 'run']);
        Route::post('/renewals/remind', [RenewalController::class, 'remind']);
        Route::post('/renewals/bulk-remind', [RenewalController::class, 'bulkRemind']);
        Route::post('/renewals/pause', [RenewalController::class, 'pause']);
        Route::post('/renewals/resume', [RenewalController::class, 'resume']);

        // Per-market reminder cadence configuration (admin-managed)
        Route::get('/renewals/cadence', [RenewalController::class, 'cadence']);
        Route::middleware('role:admin,sub_admin')->group(function () {
            Route::post('/renewals/campaigns', [RenewalController::class, 'storeCampaign']);
            Route::patch('/renewals/campaigns/{campaign}', [RenewalController::class, 'updateCampaign']);
            Route::delete('/renewals/campaigns/{campaign}', [RenewalController::class, 'destroyCampaign']);
            Route::post('/renewals/guard', [RenewalController::class, 'updateGuard']);
        });

        // Lifecycle SMS (onboarding / recovery / renewal links / reactivation)
        Route::get('/lifecycle-sms/analytics', [LifecycleSmsController::class, 'analytics']);
        Route::get('/lifecycle-sms/analytics/messages', [LifecycleSmsController::class, 'analyticsMessages']);
        Route::patch('/lifecycle-sms/analytics/settings', [LifecycleSmsController::class, 'updateAnalyticsSettings']);
        Route::get('/lifecycle-sms/config', [LifecycleSmsController::class, 'config']);
        Route::patch('/lifecycle-sms/config', [LifecycleSmsController::class, 'updateConfig']);
        Route::get('/lifecycle-sms/preview', [LifecycleSmsController::class, 'preview']);
        Route::post('/lifecycle-sms/test-send', [LifecycleSmsController::class, 'testSend']);
        Route::get('/lifecycle-sms/activity', [LifecycleSmsController::class, 'activity']);
        Route::post('/lifecycle-sms/run', [LifecycleSmsController::class, 'run']);
        Route::post('/lifecycle-sms/bulk', [LifecycleSmsController::class, 'bulkSend']);
        Route::post('/clients/{client}/lifecycle-sms', [LifecycleSmsController::class, 'sendToClient']);
        Route::get('/clients/{client}/lifecycle-sms/preview', [LifecycleSmsController::class, 'previewClient']);
        Route::get('/clients/{client}/lifecycle-sms/stats', [LifecycleSmsController::class, 'stats']);
        Route::get('/clients/{client}/lifecycle-sms/history', [LifecycleSmsController::class, 'history']);
        Route::post('/clients/{client}/lifecycle-sms/pause', [LifecycleSmsController::class, 'setPause']);
        Route::post('/payments/{payment}/lifecycle-recovery', [LifecycleSmsController::class, 'sendRecovery']);

        // Reports
        Route::get('/reports/summary', [ReportController::class, 'summary']);
        Route::get('/reports/intraday', \App\Http\Controllers\CRM\IntradayRevenueReportController::class)->middleware('throttle:20,1');
        Route::get('/reports/expiry-reconciliation', [ReportController::class, 'expiryReconciliation']);
        Route::get('/reports/scorecard/preview', [ScorecardExportController::class, 'weeklyScorecard']);
        Route::post('/reports/scorecard/export', [ScorecardExportController::class, 'exportScorecard']);

        // Payments
        Route::get('/payment-recovery-cases', [\App\Http\Controllers\CRM\PaymentRecoveryCaseController::class, 'index']);
        Route::patch('/payment-recovery-cases/{case}', [\App\Http\Controllers\CRM\PaymentRecoveryCaseController::class, 'update']);
        Route::get('/payments', [PaymentQueueController::class, 'index']);
        Route::post('/payments/export', [PaymentExportController::class, 'exportPayments']);
        Route::get('/payments/reference-check', [ManualPaymentBundleController::class, 'referenceCheck']);
        Route::get('/payments/recovery-report', [PaymentQueueController::class, 'recoveryReport']);
        Route::post('/payments/import/preview', [PaymentQueueController::class, 'importPreview']);
        Route::post('/payments/import/commit', [PaymentQueueController::class, 'importCommit']);
        Route::get('/payments/import/template', [PaymentQueueController::class, 'importTemplate']);
        Route::get('/payments/import/kpis', [PaymentQueueController::class, 'importKpis']);
        Route::get('/payments/import/candidates', [PaymentQueueController::class, 'importCandidates']);
        Route::post('/payments/import/row-match', [PaymentQueueController::class, 'updateImportRowMatch']);
        Route::middleware('role:admin,sub_admin')->group(function () {
            Route::post('/payments/reconcile/preview', [PaymentReconciliationController::class, 'preview']);
            Route::get('/payments/reconcile/batches', [PaymentReconciliationController::class, 'batches']);
            Route::get('/payments/reconcile/batches/{batch}', [PaymentReconciliationController::class, 'show']);
            Route::post('/payments/reconcile/batches/{batch}/close', [PaymentReconciliationController::class, 'close']);
            Route::post('/payments/reconcile/batches/{batch}/reopen', [PaymentReconciliationController::class, 'reopen']);
            Route::post('/payments/reconcile/batches/{batch}/bulk-review', [PaymentReconciliationController::class, 'bulkReview']);
            Route::post('/payments/reconcile/rows/{row}/review', [PaymentReconciliationController::class, 'review']);
            Route::post('/payments/reconcile/rows/{row}/link', [PaymentReconciliationController::class, 'link']);
            Route::get('/payments/reconcile/rows/{row}/candidates', [PaymentReconciliationController::class, 'candidates']);
            Route::get('/payments/reconcile/template', [PaymentReconciliationController::class, 'template']);
        });
        Route::get('/payments/{payment}/diagnostics', [PaymentQueueController::class, 'diagnostics']);
        Route::post('/payments/{payment}/check-provider-status', [PaymentQueueController::class, 'checkProviderStatus']);
        Route::post('/payments/{payment}/sandbox-reconcile', [PaymentQueueController::class, 'sandboxReconcile']);
        Route::post('/payments/{payment}/mark-test', [PaymentQueueController::class, 'markTest'])->middleware('role:admin');
        Route::delete('/payments/{payment}/delete-test', [PaymentQueueController::class, 'deleteTest'])->middleware('role:admin');
        Route::get('/payments/{payment}/candidates', [PaymentQueueController::class, 'candidates']);
        Route::post('/payments/{payment}/auto-match', [PaymentQueueController::class, 'autoMatch']);
        Route::post('/payments/{payment}/confirm-match', [PaymentQueueController::class, 'confirmMatch']);
        Route::post('/payments/{payment}/retry-stk', [PaymentQueueController::class, 'retryStk']);
        Route::post('/payments/{payment}/send-payment-link', [PaymentQueueController::class, 'sendPaymentLink']);
        Route::get('/payments/manual-submissions/{submission}/proof', [PaymentQueueController::class, 'manualSubmissionProof']);
        Route::post('/payments/{payment}/manual-approve', [PaymentQueueController::class, 'approveManualSubmission']);
        Route::post('/payments/{payment}/manual-verify', [PaymentQueueController::class, 'verifyManualSubmission']);
        Route::post('/payments/{payment}/manual-reject', [PaymentQueueController::class, 'rejectManualSubmission']);
        Route::post('/payments/{payment}/manual-close', [PaymentQueueController::class, 'manualClose']);
        Route::post('/payments/{payment}/review-state', [PaymentQueueController::class, 'updateReviewState']);
        Route::post('/payments/{payment}/create-subscription', [PaymentQueueController::class, 'createSubscription']);
        Route::post('/payments/batch-match', [PaymentQueueController::class, 'batchMatch']);
        Route::get('/payments/mpesa-review', [PaymentQueueController::class, 'mpesaReview']);
        Route::post('/payments/mpesa-confirm-subscriptions', [PaymentQueueController::class, 'mpesaConfirmSubscriptions']);

        // Shared manual payment bundles
        Route::post('/manual-payment-bundles/preview', [ManualPaymentBundleController::class, 'preview']);
        Route::post('/manual-payment-bundles/commit', [ManualPaymentBundleController::class, 'commit']);
        Route::get('/manual-payment-bundles/{bundle}', [ManualPaymentBundleController::class, 'show']);
        Route::post('/manual-payment-bundles/{bundle}/void', [ManualPaymentBundleController::class, 'void'])->middleware('role:admin');
        Route::post('/manual-payment-bundles/{bundle}/approve', [ManualPaymentBundleController::class, 'approve'])->middleware('role:admin');
    });

    Route::prefix('faq')->group(function () {
        Route::get('/categories', [FaqCategoryController::class, 'index']);
        Route::get('/context', [FaqContextController::class, 'index']);
        Route::get('/articles', [FaqArticleController::class, 'index']);
        Route::get('/articles/{article}', [FaqArticleController::class, 'show']);
        Route::get('/walkthroughs', [FaqWalkthroughController::class, 'index']);

        Route::get('/feedback', [FaqFeedbackController::class, 'index']);
        Route::get('/feedback/{feedback}', [FaqFeedbackController::class, 'show']);
        Route::post('/feedback', [FaqFeedbackController::class, 'store'])->middleware('role:admin,sub_admin,sales,field_sales,marketing');
        Route::post('/feedback/{feedback}/votes/toggle', [FaqFeedbackVoteController::class, 'toggle'])->middleware('role:admin,sub_admin,sales,field_sales,marketing');
        Route::get('/feedback/{feedback}/comments', [FaqFeedbackCommentController::class, 'index']);
        Route::post('/feedback/{feedback}/comments', [FaqFeedbackCommentController::class, 'store'])->middleware('role:admin,sub_admin,sales,field_sales,marketing');

        Route::middleware('role:admin,sub_admin')->group(function () {
            Route::post('/categories', [FaqCategoryController::class, 'store']);
            Route::patch('/categories/{category}', [FaqCategoryController::class, 'update']);
            Route::post('/categories/reorder', [FaqCategoryController::class, 'reorder']);
            Route::delete('/categories/{category}', [FaqCategoryController::class, 'destroy']);

            Route::post('/articles', [FaqArticleController::class, 'store']);
            Route::patch('/articles/{article}', [FaqArticleController::class, 'update']);
            Route::patch('/articles/{article}/draft', [FaqArticleController::class, 'saveDraft']);
            Route::post('/articles/{article}/publish', [FaqArticleController::class, 'publish']);
            Route::post('/articles/{article}/duplicate', [FaqArticleController::class, 'duplicate']);
            Route::post('/articles/reorder', [FaqArticleController::class, 'reorder']);
            Route::delete('/articles/{article}', [FaqArticleController::class, 'destroy']);

            Route::post('/articles/{article}/media', [FaqMediaController::class, 'store']);
            Route::delete('/articles/{article}/media/{media}', [FaqMediaController::class, 'destroy']);

            Route::post('/walkthroughs', [FaqWalkthroughController::class, 'store']);
            Route::get('/walkthroughs/{walkthrough}', [FaqWalkthroughController::class, 'show']);
            Route::patch('/walkthroughs/{walkthrough}', [FaqWalkthroughController::class, 'update']);
            Route::delete('/walkthroughs/{walkthrough}', [FaqWalkthroughController::class, 'destroy']);

            Route::patch('/feedback/{feedback}', [FaqFeedbackController::class, 'update']);
            Route::delete('/feedback/{feedback}', [FaqFeedbackController::class, 'destroy']);
            Route::delete('/feedback/{feedback}/comments/{comment}', [FaqFeedbackCommentController::class, 'destroy']);
        });
    });

    Route::prefix('university')->group(function () {
        Route::get('/daily-quote', [UniversityDailyQuoteController::class, 'show']);
        Route::post('/daily-quote/refresh', [UniversityDailyQuoteController::class, 'refresh']);
        Route::get('/courses', [UniversityCourseController::class, 'index']);
        Route::get('/courses/{slug}', [UniversityCourseController::class, 'show']);
        Route::post('/lessons/{lesson}/progress', [UniversityProgressController::class, 'store']);

        Route::get('/certifications', [UniversityCertificationController::class, 'index']);
        Route::get('/certifications/{certification}', [UniversityCertificationController::class, 'show']);
        Route::post('/certifications/{certification}/attempts', [UniversityCertificationController::class, 'startAttempt']);
        Route::post('/attempts/{attempt}/submit', [UniversityCertificationController::class, 'submitAttempt']);
        Route::get('/attempts/{attempt}/result', [UniversityCertificationController::class, 'result']);
        Route::get('/certificates/{code}.pdf', [UniversityCertificateController::class, 'download']);

        // Glossary (read for all roles)
        Route::get('/glossary', [UniversityGlossaryController::class, 'index']);
        Route::get('/glossary/{term:slug}', [UniversityGlossaryController::class, 'show']);

        // Daily drill + engagement
        Route::get('/daily-drill', [UniversityDailyDrillController::class, 'today']);
        Route::post('/daily-drill/{drill}/answer', [UniversityDailyDrillController::class, 'answer']);
        Route::get('/engagement/me', [UniversityEngagementController::class, 'me']);
        Route::get('/leaderboard', [UniversityEngagementController::class, 'leaderboard']);
        Route::post('/lessons/{lesson}/feedback', [UniversityEngagementController::class, 'lessonFeedback']);

        Route::middleware('role:admin,sub_admin')->group(function () {
            Route::post('/daily-quote/next-day', [UniversityDailyQuoteController::class, 'submitNextDay']);

            Route::post('/courses', [UniversityCourseController::class, 'store']);
            Route::patch('/courses/{course:id}', [UniversityCourseController::class, 'update']);
            Route::delete('/courses/{course:id}', [UniversityCourseController::class, 'destroy']);

            Route::post('/courses/{course:id}/modules', [UniversityModuleController::class, 'store']);
            Route::patch('/modules/{module}', [UniversityModuleController::class, 'update']);
            Route::delete('/modules/{module}', [UniversityModuleController::class, 'destroy']);

            Route::post('/modules/{module}/lessons', [UniversityLessonController::class, 'store']);
            Route::patch('/lessons/{lesson}', [UniversityLessonController::class, 'update']);
            Route::delete('/lessons/{lesson}', [UniversityLessonController::class, 'destroy']);
            Route::post('/lessons/{lesson}/media', [UniversityLessonController::class, 'uploadMedia']);
            Route::delete('/lessons/{lesson}/media/{mediaId}', [UniversityLessonController::class, 'destroyMedia']);

            Route::post('/certifications', [UniversityCertSettingsController::class, 'store']);
            Route::patch('/certifications/{certification}/settings', [UniversityCertSettingsController::class, 'update']);
            Route::get('/certifications/{certification}/questions', [UniversityCertSettingsController::class, 'questions']);
            Route::post('/certifications/{certification}/questions', [UniversityCertSettingsController::class, 'storeQuestion']);
            Route::patch('/questions/{question}', [UniversityCertSettingsController::class, 'updateQuestion']);
            Route::delete('/questions/{question}', [UniversityCertSettingsController::class, 'destroyQuestion']);
            Route::patch('/certificates/{certificate}/revoke', [UniversityCertificateController::class, 'revoke']);

            Route::get('/analytics/management-dashboard', [UniversityAnalyticsController::class, 'managementDashboard']);
            Route::get('/analytics/team', [UniversityAnalyticsController::class, 'team']);
            Route::get('/analytics/agents/{user}', [UniversityAnalyticsController::class, 'agent']);
            Route::get('/analytics/certifications/{certification}', [UniversityAnalyticsController::class, 'certification']);
            Route::get('/analytics/expiring', [UniversityAnalyticsController::class, 'expiring']);
            Route::get('/analytics/live-attempts', [UniversityAnalyticsController::class, 'liveAttempts']);
        });
    });

    // Settings
    Route::get('/settings/integrations', [SettingsController::class, 'integrations']);
    Route::get('/settings/auth', [AuthSettingsController::class, 'show'])->middleware('role:admin');
    Route::patch('/settings/auth', [AuthSettingsController::class, 'update'])->middleware('role:admin');
    Route::post('/settings/auth/google/test/start', [AuthSettingsController::class, 'startGoogleTest'])->middleware('role:admin');
    Route::post('/settings/auth/google/activate', [AuthSettingsController::class, 'activateGoogle'])->middleware('role:admin');
    Route::post('/settings/auth/rollback', [AuthSettingsController::class, 'rollback'])->middleware('role:admin');
    Route::get('/settings/reporting-currency', [SettingsController::class, 'reportingCurrency'])->middleware('role:admin,sub_admin,sales,field_sales,marketing');
    Route::patch('/settings/reporting-currency', [SettingsController::class, 'updateReportingCurrency'])->middleware('role:admin,sub_admin');
    Route::get('/settings/reporting-currency/test', [SettingsController::class, 'testReportingCurrencyProvider'])->middleware('role:admin,sub_admin');
    Route::post('/settings/reporting-currency/refresh', [SettingsController::class, 'refreshReportingFxRates'])->middleware('role:admin,sub_admin');
    Route::get('/settings/reporting-fx-rates', [SettingsController::class, 'listReportingFxRates'])->middleware('role:admin,sub_admin');
    Route::post('/settings/reporting-fx-rates', [SettingsController::class, 'createReportingFxRate'])->middleware('role:admin,sub_admin');
    Route::patch('/settings/reporting-fx-rates/{reportingFxRate}', [SettingsController::class, 'updateReportingFxRate'])->middleware('role:admin,sub_admin');
    Route::delete('/settings/reporting-fx-rates/{reportingFxRate}', [SettingsController::class, 'deleteReportingFxRate'])->middleware('role:admin,sub_admin');
    // My Exotic rollout: read/flip the customer-product flags that otherwise
    // need a WP-CLI or phpMyAdmin session on each market.
    Route::prefix('/tours')->middleware('role:admin,sub_admin')->group(function () {
        Route::get('/markets', [\App\Http\Controllers\CRM\TourSettingsController::class, 'markets']);
        Route::get('/{platform}/settings', [\App\Http\Controllers\CRM\TourSettingsController::class, 'show'])->whereNumber('platform');
        Route::put('/{platform}/settings', [\App\Http\Controllers\CRM\TourSettingsController::class, 'update'])->whereNumber('platform')->middleware('role:admin');
        Route::post('/{platform}/publish', [\App\Http\Controllers\CRM\TourSettingsController::class, 'publish'])->whereNumber('platform')->middleware('role:admin');
    });

    Route::get('/settings/customer-rollout', [SettingsController::class, 'customerRollout'])->middleware('role:admin,sub_admin');
    Route::patch('/settings/customer-rollout', [SettingsController::class, 'updateCustomerRollout'])->middleware('role:admin');
    Route::post('/settings/customer-rollout/provision', [SettingsController::class, 'provisionCustomerPages'])->middleware('role:admin');
    Route::get('/settings/lifecycle', [SettingsController::class, 'lifecycleSettings'])->middleware('role:admin,sub_admin');
    Route::patch('/settings/lifecycle', [SettingsController::class, 'updateLifecycleSettings'])->middleware('role:admin');
    Route::get('/settings/seo-engine', [SeoSettingsController::class, 'show'])->middleware('role:admin,sub_admin');
    Route::patch('/settings/seo-engine', [SeoSettingsController::class, 'update'])->middleware('role:admin');
    Route::post('/settings/seo-engine/test', [SeoSettingsController::class, 'test'])->middleware('role:admin');
    Route::get('/settings/seo-engine/models', [SeoSettingsController::class, 'models'])->middleware('role:admin,sub_admin');
    Route::get('/settings/seo-engine/balance', [SeoSettingsController::class, 'balance'])->middleware('role:admin,sub_admin');
    Route::get('/settings/sales-dashboard-widgets', [SettingsController::class, 'getSalesDashboardWidgets']);
    Route::patch('/settings/sales-dashboard-widgets', [SettingsController::class, 'updateSalesDashboardWidgets'])->middleware('role:admin,sub_admin');
    Route::get('/settings/billing/overview', [SettingsController::class, 'billingOverview']);
    Route::get('/settings/billing/system', [SettingsController::class, 'billingSystem']);
    Route::patch('/settings/billing/system/kill-switches', [SettingsController::class, 'updateBillingKillSwitches'])->middleware('role:admin');
    Route::get('/settings/billing/diagnostics-summary', [SettingsController::class, 'billingDiagnosticsSummary']);
    Route::get('/settings/billing/diagnostics-route-simulator', [SettingsController::class, 'billingDiagnosticsRouteSimulator']);
    Route::get('/settings/billing/providers-catalog', [SettingsController::class, 'providersCatalog']);
    Route::get('/settings/billing/provider-profiles', [SettingsController::class, 'providerProfiles']);
    Route::post('/settings/billing/provider-profiles', [SettingsController::class, 'storeProviderProfile']);
    Route::put('/settings/billing/provider-profiles/{profile}', [SettingsController::class, 'updateProviderProfile']);
    Route::get('/settings/billing/routing-rules/{market}', [SettingsController::class, 'billingRoutingRules']);
    Route::put('/settings/billing/routing-rules/{market}', [SettingsController::class, 'storeBillingRoutingRules']);
    Route::get('/settings/billing/rebates/{market}', [\App\Http\Controllers\CRM\RebateProgramController::class, 'show']);
    Route::put('/settings/billing/rebates/{market}', [\App\Http\Controllers\CRM\RebateProgramController::class, 'update']);
    Route::post('/settings/billing/rebates/{market}/publish', [\App\Http\Controllers\CRM\RebateProgramController::class, 'publish']);
    Route::post('/settings/billing/rebates/{market}/pause', [\App\Http\Controllers\CRM\RebateProgramController::class, 'pause']);
    Route::post('/settings/billing/rebates/{market}/simulate', [\App\Http\Controllers\CRM\RebateProgramController::class, 'simulate']);
    Route::post('/settings/billing/rebates/{market}/projection', [\App\Http\Controllers\CRM\RebateProgramController::class, 'projection']);
    Route::get('/settings/billing/rebates/{market}/performance', [\App\Http\Controllers\CRM\RebateProgramController::class, 'performance']);
    Route::get('/settings/billing/rebates/{market}/ledger', [\App\Http\Controllers\CRM\RebateProgramController::class, 'ledger']);
    Route::post('/rebates/{rebate}/reverse', [\App\Http\Controllers\CRM\RebateProgramController::class, 'reverse']);

    Route::get('/settings/billing/wallet-rules/{market}', [SettingsController::class, 'billingWalletRules']);
    Route::put('/settings/billing/wallet-rules/{market}', [SettingsController::class, 'storeBillingWalletRules']);
    Route::get('/settings/billing/subscription-rules/{market}/flexible-amounts', [\App\Http\Controllers\CRM\FlexibleAmountsController::class, 'show']);
    Route::post('/settings/billing/subscription-rules/{market}/flexible-amounts/preview', [\App\Http\Controllers\CRM\FlexibleAmountsController::class, 'preview']);
    Route::get('/settings/billing/subscription-rules/{market}', [SettingsController::class, 'billingSubscriptionRules']);
    Route::put('/settings/billing/subscription-rules/{market}', [SettingsController::class, 'storeBillingSubscriptionRules']);
    Route::get('/settings/billing/contact-unlock', [ContactUnlockAdminController::class, 'index'])->middleware('role:admin,sub_admin,sales');
    Route::get('/settings/billing/contact-unlock/pulse', [ContactUnlockAdminController::class, 'pulse'])->middleware('role:admin,sub_admin,sales');
    Route::get('/settings/billing/contact-unlock/analytics', [ContactUnlockAdminController::class, 'analytics'])->middleware('role:admin,sub_admin,sales');
    Route::get('/settings/billing/contact-unlock/demand-detail', [ContactUnlockAdminController::class, 'demandDetail'])->middleware('role:admin,sub_admin,sales');
    Route::post('/settings/billing/contact-unlock/export', [ContactUnlockExportController::class, 'export'])->middleware('role:admin,sub_admin,sales');
    Route::put('/settings/billing/contact-unlock', [ContactUnlockAdminController::class, 'update'])->middleware('role:admin,sub_admin');
    Route::post('/settings/billing/contact-unlock/readiness', [ContactUnlockAdminController::class, 'readiness'])->middleware('role:admin,sub_admin');
    Route::delete('/settings/billing/contact-unlock/rules/{rule}', [ContactUnlockAdminController::class, 'destroyRule'])->middleware('role:admin,sub_admin');

    // Safety slice of the existing Web Visitors workspace. Read is available to
    // the same roles that read the Unlocks tab; only a manager can move a
    // report's status, because that status is what a member sees.
    Route::get('/visitors/safety-reports', [CustomerSafetyAdminController::class, 'index'])->middleware('role:admin,sub_admin,sales');
    Route::put('/visitors/safety-reports/{report}', [CustomerSafetyAdminController::class, 'update'])->middleware('role:admin,sub_admin');
    Route::get('/settings/billing/manual-payment-methods/{market}', [SettingsController::class, 'billingManualPaymentMethods']);
    Route::put('/settings/billing/manual-payment-methods/{market}', [SettingsController::class, 'storeBillingManualPaymentMethods']);
    Route::get('/settings/system-health/updates', [SystemHealthUpdateController::class, 'show'])->middleware('role:admin,sub_admin');
    Route::get('/settings/system-health/updates/log', [SystemHealthUpdateController::class, 'log'])->middleware('role:admin,sub_admin');
    Route::get('/settings/system-health/updates/commits', [SystemHealthUpdateController::class, 'commitHistory'])->middleware('role:admin,sub_admin');
    Route::post('/settings/system-health/updates/deploy', [SystemHealthUpdateController::class, 'deploy'])->middleware('role:admin');
    Route::get('/settings/system-health/updates/history', [SystemHealthUpdateController::class, 'deploymentHistory'])->middleware('role:admin,sub_admin');
    Route::get('/settings/system-health/updates/backups', [SystemHealthUpdateController::class, 'backups'])->middleware('role:admin,sub_admin');
    Route::post('/settings/system-health/updates/upload-backup', [SystemHealthUpdateController::class, 'uploadBackup'])->middleware('role:admin');
    Route::post('/settings/system-health/updates/backups/bulk-delete', [SystemHealthUpdateController::class, 'deleteBackups'])->middleware('role:admin');
    Route::delete('/settings/system-health/updates/backups/{filename}', [SystemHealthUpdateController::class, 'deleteBackup'])->middleware('role:admin');
    Route::post('/settings/system-health/updates/rollback', [SystemHealthUpdateController::class, 'rollback'])->middleware('role:admin');
    Route::get('/settings/system-health/client-sync', [SystemHealthUpdateController::class, 'clientSyncStatus'])->middleware('role:admin,sub_admin');
    Route::get('/settings/system-health/queue-status', [SystemHealthUpdateController::class, 'queueStatus'])->middleware('role:admin,sub_admin');
    Route::post('/settings/system-health/queue-retry', [SystemHealthUpdateController::class, 'retryFailedJobs'])->middleware('role:admin');
    Route::post('/settings/system-health/queue-flush-failed', [SystemHealthUpdateController::class, 'flushFailedJobs'])->middleware('role:admin');
    Route::post('/settings/system-health/queue-clear-pending', [SystemHealthUpdateController::class, 'clearPendingJobs'])->middleware('role:admin');
    Route::post('/settings/system-health/queue-clear-all', [SystemHealthUpdateController::class, 'clearAllJobs'])->middleware('role:admin');
    Route::post('/settings/system-health/queue-nudge', [SystemHealthUpdateController::class, 'nudgeWorker'])->middleware('role:admin');

    // Settings → Operations. Sibling to the system-health block above: that one
    // reports whether each dependency is reachable, these report whether the
    // platform is under pressure. Reads are open to sub_admins; overriding the
    // shed and tuning the thresholds that govern it are admin-only.
    Route::get('/settings/system-health/vitals', [OperationsController::class, 'vitals'])->middleware('role:admin,sub_admin');
    Route::get('/settings/system-health/incidents', [OperationsController::class, 'incidents'])->middleware('role:admin,sub_admin');
    Route::get('/settings/system-health/operations-summary', [OperationsController::class, 'summary'])->middleware('role:admin,sub_admin');
    Route::post('/settings/system-health/degradation', [OperationsController::class, 'forceDegradation'])->middleware('role:admin');
    Route::delete('/settings/system-health/degradation', [OperationsController::class, 'releaseDegradation'])->middleware('role:admin');
    Route::get('/settings/system-health/operations-settings', [OperationsController::class, 'settings'])->middleware('role:admin,sub_admin');
    Route::put('/settings/system-health/operations-settings', [OperationsController::class, 'updateSettings'])->middleware('role:admin,sub_admin');
    Route::post('/settings/system-health/operations-settings/reset', [OperationsController::class, 'resetSetting'])->middleware('role:admin,sub_admin');
    Route::get('/settings/wallet', [SettingsController::class, 'wallet']);
    Route::patch('/settings/wallet', [SettingsController::class, 'updateWallet'])->middleware('role:admin');
    Route::patch('/settings/wallet/pin', [SettingsController::class, 'updateWalletPin'])->middleware('role:admin');
    Route::patch('/settings/free-trial/pin', [SettingsController::class, 'updateFreeTrialPin'])->middleware('role:admin');
    Route::patch('/settings/discounts/pin', [SettingsController::class, 'updateDiscountPin'])->middleware('role:admin');
    Route::patch('/settings/discounts/config', [SettingsController::class, 'updateDiscountConfig'])->middleware('role:admin');
    Route::post('/settings/wallet/test-email', [SettingsController::class, 'testWalletEmail'])->middleware('role:admin');
    Route::post('/settings/wallet/test-domain', [SettingsController::class, 'testWalletDomain'])->middleware('role:admin');
    Route::post('/settings/wallet/test-app', [SettingsController::class, 'testWalletApp'])->middleware('role:admin');
    Route::post('/settings/wallet/test-ssl', [SettingsController::class, 'testWalletSsl'])->middleware('role:admin');

    Route::prefix('kyc')->group(function () {
        Route::post('/subjects/{subject}/ai-review', [\App\Http\Controllers\CRM\Kyc\AiReviewController::class, 'run'])->middleware('role:admin,sub_admin,sales');
        Route::post('/subjects/{subject}/ai-feedback', [\App\Http\Controllers\CRM\Kyc\AiReviewController::class, 'feedback'])->middleware('role:admin,sub_admin,sales');
        Route::post('/ai-review/backlog', [\App\Http\Controllers\CRM\Kyc\AiReviewController::class, 'backlog'])->middleware('role:admin');
        Route::get('/ai-review/report', [\App\Http\Controllers\CRM\Kyc\AiReviewController::class, 'report'])->middleware('role:admin,sub_admin');
        Route::get('/queue', [KycQueueController::class, 'index'])->middleware('role:admin,sub_admin,sales,field_sales,marketing');
        Route::get('/queue-count', [KycQueueController::class, 'count'])->middleware('role:admin,sub_admin,sales,field_sales,marketing');
        Route::get('/subjects/{subject}', [KycReviewController::class, 'show'])->middleware('role:admin,sub_admin,sales,field_sales,marketing');
        Route::post('/subjects/{subject}/approve', [KycReviewController::class, 'approve'])->middleware('role:admin,sub_admin,sales,field_sales');
        Route::post('/subjects/{subject}/reject', [KycReviewController::class, 'reject'])->middleware('role:admin,sub_admin,sales,field_sales');
        Route::post('/subjects/{subject}/request-info', [KycReviewController::class, 'requestInfo'])->middleware('role:admin,sub_admin,sales,field_sales');
        Route::post('/subjects/{subject}/re-request', [KycReviewController::class, 'reRequest'])->middleware('role:admin,sub_admin,sales,field_sales');
        Route::post('/subjects/{subject}/documents', [KycReviewController::class, 'uploadDocument'])->middleware('role:admin,sub_admin,sales,field_sales');
        Route::post('/subjects/bulk-re-request', [KycReviewController::class, 'bulkReRequest'])->middleware('role:admin');
        Route::delete('/subjects/{subject}/documents/{document}', [KycReviewController::class, 'deleteDocument'])->middleware('role:admin,sub_admin,sales,field_sales');
        Route::get('/documents/{document}/blob', [DocumentBlobController::class, 'show'])
            ->middleware(['role:admin,sub_admin,sales,field_sales,marketing', 'signed'])
            ->name('api.crm.kyc.documents.blob');
        Route::get('/settings', [KycSettingsController::class, 'show'])->middleware('role:admin,sub_admin,sales,field_sales,marketing');
        Route::put('/settings', [KycSettingsController::class, 'update'])->middleware('role:admin,sub_admin');
        Route::post('/settings/test-s3', [KycSettingsController::class, 'testS3Connectivity'])->middleware('role:admin,sub_admin');
    });

    Route::get('/clients/{client}/compliance', [CrmComplianceController::class, 'show'])->middleware('role:admin,sub_admin,sales,field_sales,marketing');
    Route::post('/clients/{client}/compliance/evidence-pack', [CrmComplianceController::class, 'export'])->middleware('role:admin,sub_admin');
    Route::get('/compliance/evidence-exports/{export}', [CrmComplianceController::class, 'download'])
        ->middleware(['role:admin,sub_admin', 'signed'])
        ->name('api.crm.compliance.evidence-exports.show');

    Route::get('/settings/integrations/wp-shared-key', [SettingsController::class, 'showWpSharedKey'])->middleware('role:admin,sub_admin');
    Route::post('/settings/integrations/wp-shared-key/rotate', [SettingsController::class, 'rotateWpSharedKey'])->middleware('role:admin,sub_admin');
    Route::delete('/settings/integrations/wp-shared-key', [SettingsController::class, 'clearWpSharedKey'])->middleware('role:admin,sub_admin');
    Route::get('/settings/integrations/push-provider', [SettingsController::class, 'pushProviderConfig']);
    Route::patch('/settings/integrations/push-provider', [SettingsController::class, 'updatePushProvider'])->middleware('role:admin,sub_admin');
    Route::post('/settings/integrations/push-provider/test', [SettingsController::class, 'testPushProvider'])->middleware('role:admin,sub_admin');
    Route::get('/settings/integrations/sms-provider/balances', [SettingsController::class, 'smsProviderBalances'])->middleware('role:admin,sub_admin');
    Route::patch('/settings/integrations/sms-provider', [SettingsController::class, 'updateSmsProvider'])->middleware('role:admin');
    Route::post('/settings/integrations/sms-provider/test', [SettingsController::class, 'testSmsProvider'])->middleware('role:admin');
    Route::get('/settings/integrations/sms-logs', [SettingsController::class, 'smsLogs'])->middleware('role:admin');
    Route::get('/settings/integrations/sms-logs/export', [SettingsController::class, 'exportSmsLogs'])->middleware('role:admin');
    Route::post('/settings/integrations/platforms', [SettingsController::class, 'storeIntegrationPlatform'])->middleware('role:admin');
    Route::patch('/settings/integrations/platforms/{platform}', [SettingsController::class, 'updateIntegrationPlatform'])->middleware('role:admin,sub_admin');
    Route::post('/settings/integrations/platforms/{platform}/scrub-bios', [SettingsController::class, 'scrubMarketBios'])->middleware('role:admin,sub_admin');
    Route::patch('/settings/integrations/platforms/{platform}/packages', [SettingsController::class, 'updatePlatformPackages'])->middleware('role:admin,sub_admin');
    Route::patch('/settings/integrations/platforms/{platform}/payment-link-providers', [SettingsController::class, 'updatePaymentLinkProviders'])->middleware('role:admin,sub_admin');
    Route::patch('/settings/integrations/platforms/{platform}/wallet', [SettingsController::class, 'updatePlatformWallet'])->middleware('role:admin,sub_admin');
    Route::patch('/settings/integrations/platforms/{platform}/wallet/providers', [SettingsController::class, 'updatePlatformWalletProviders'])->middleware('role:admin,sub_admin');
    Route::post('/settings/integrations/platforms/{platform}/wallet/providers/test', [SettingsController::class, 'testPlatformWalletProvider'])->middleware('role:admin,sub_admin');
    Route::post('/settings/integrations/platforms/{platform}/wallet/wp-credentials/rotate', [SettingsController::class, 'rotatePlatformWalletWpCredentials'])->middleware('role:admin,sub_admin');
    Route::post('/settings/integrations/platforms/{platform}/wallet/wp-credentials/push', [SettingsController::class, 'pushPlatformWalletWpCredentials'])->middleware('role:admin,sub_admin');
    Route::post('/settings/integrations/platforms/{platform}/test-connection', [SettingsController::class, 'testPlatformConnection'])->middleware('role:admin,sub_admin');
    Route::post('/settings/integrations/platforms/{platform}/sync', [SettingsController::class, 'runPlatformSync'])->middleware('role:admin,sub_admin');
    Route::get('/settings/integrations/platforms/{platform}/sync/latest', [SettingsController::class, 'latestPlatformClientSync'])->middleware('role:admin,sub_admin,sales,field_sales');
    Route::post('/settings/integrations/platforms/{platform}/sync/reset-cursor', [SettingsController::class, 'resetPlatformClientSyncCursor'])->middleware('role:admin,sub_admin');
    Route::post('/settings/integrations/platforms/{platform}/capabilities/refresh', [SettingsController::class, 'refreshPlatformClientSyncCapabilities'])->middleware('role:admin,sub_admin');
    Route::post('/settings/integrations/platforms/{platform}/support-board/sync', [SettingsController::class, 'runPlatformSupportBoardSync'])->middleware('role:admin,sub_admin');
    Route::get('/settings/integrations/platforms/{platform}/support-board/sync/latest', [SettingsController::class, 'latestPlatformSupportBoardSync'])->middleware('role:admin,sub_admin');
    Route::post('/settings/integrations/platforms/{platform}/support-board/lead-import', [SettingsController::class, 'runSbLeadImport'])->middleware('role:admin,sub_admin');
    Route::get('/settings/integrations/platforms/{platform}/support-board/lead-import/latest', [SettingsController::class, 'latestSbLeadImportRun'])->middleware('role:admin,sub_admin');
    Route::get('/settings/integrations/pbn-sites', [PbnSiteController::class, 'index'])->middleware('role:admin,sub_admin,sales');
    Route::post('/settings/integrations/pbn-sites', [PbnSiteController::class, 'store'])->middleware('role:admin,sub_admin');
    Route::patch('/settings/integrations/pbn-sites/{pbnSite}', [PbnSiteController::class, 'update'])->middleware('role:admin,sub_admin');
    Route::post('/settings/integrations/pbn-sites/{pbnSite}/test-connection', [PbnSiteController::class, 'testConnection'])->middleware('role:admin,sub_admin');
    Route::get('/settings/integrations/pbn-sites/{pbnSite}/locations', [PbnSiteController::class, 'locations'])->middleware('role:admin,sub_admin,sales');
    Route::post('/settings/integrations/pbn-sites/{pbnSite}/preview', [PbnSiteController::class, 'preview'])->middleware('role:admin,sub_admin,sales');
    Route::post('/settings/integrations/pbn-sites/{pbnSite}/batches', [PbnSiteController::class, 'storeBatch'])->middleware('role:admin,sub_admin,sales');
    Route::get('/settings/integrations/pbn-seed-batches/{batch}', [PbnSiteController::class, 'showBatch'])->middleware('role:admin,sub_admin,sales');
    Route::post('/settings/integrations/pbn-seed-batches/{batch}/retry', [PbnSiteController::class, 'retryBatch'])->middleware('role:admin,sub_admin,sales');
    Route::post('/settings/integrations/scraper-sources', [SettingsController::class, 'storeScraperSource'])->middleware('role:admin,sub_admin');
    Route::patch('/settings/integrations/scraper-sources/{scraperSource}', [SettingsController::class, 'updateScraperSource'])->middleware('role:admin,sub_admin');
    Route::post('/settings/integrations/scraper-sources/{scraperSource}/run', [SettingsController::class, 'runScraperSource'])->middleware('role:admin,sub_admin');
    Route::get('/settings/owners', [SettingsController::class, 'owners']);
    Route::get('/settings/templates', [SettingsController::class, 'templates']);
    Route::post('/settings/templates', [SettingsController::class, 'storeTemplate'])->middleware('role:admin,sub_admin');
    Route::patch('/settings/templates/{template}', [SettingsController::class, 'updateTemplate'])->middleware('role:admin,sub_admin');
    Route::delete('/settings/templates/{template}', [SettingsController::class, 'destroyTemplate'])->middleware('role:admin,sub_admin');
    Route::get('/settings/webhook-logs', [SettingsController::class, 'webhookLogs']);

    Route::middleware('role:admin,sub_admin')->prefix('messaging')->group(function () {
        Route::get('/whatsapp/profiles', [MessagingController::class, 'profiles']);
        Route::post('/whatsapp/profiles', [MessagingController::class, 'storeProfile']);
        Route::put('/whatsapp/profiles/{profile}', [MessagingController::class, 'updateProfile']);
        Route::delete('/whatsapp/profiles/{profile}', [MessagingController::class, 'destroyProfile']);
        Route::post('/whatsapp/profiles/{profile}/test', [MessagingController::class, 'testProfile']);
        Route::post('/whatsapp/profiles/{profile}/kill-switch', [MessagingController::class, 'toggleKillSwitch']);
        Route::get('/whatsapp/senders', [MessagingController::class, 'senders']);
        Route::post('/whatsapp/profiles/{profile}/senders', [MessagingController::class, 'storeSender']);
        Route::post('/whatsapp/senders/{sender}/repair', [MessagingController::class, 'repairSender']);
        Route::post('/whatsapp/senders/{sender}/logout', [MessagingController::class, 'logoutSender']);
        Route::post('/whatsapp/senders/{sender}/retire', [MessagingController::class, 'retireSender']);
        Route::get('/whatsapp/routing/{market}/{messageType}', [MessagingController::class, 'showRouting']);
        Route::put('/whatsapp/routing/{market}/{messageType}', [MessagingController::class, 'updateRouting']);
        Route::get('/messages', [MessagingController::class, 'messages']);
        Route::get('/suppressions', [MessagingController::class, 'suppressions']);
        Route::post('/suppressions/{suppression}/revoke', [MessagingController::class, 'revokeSuppression']);
        Route::post('/test/send', [MessagingController::class, 'testSend']);
    });
    Route::middleware('role:admin')->group(function () {
        Route::get('/settings/error-logs', [ErrorLogController::class, 'index']);
        // Registered before the {group} binding so "export" is not read as an id.
        Route::get('/settings/error-logs/export', [ErrorLogController::class, 'export']);
        Route::get('/settings/pulse/export', [PulseExportController::class, 'export']);
        Route::get('/settings/error-logs/{group}', [ErrorLogController::class, 'show']);
        Route::post('/settings/error-logs/{group}/resolve', [ErrorLogController::class, 'resolve']);
        Route::post('/settings/error-logs/{group}/reopen', [ErrorLogController::class, 'reopen']);
    });
    Route::get('/settings/roles', [SettingsController::class, 'roles'])->middleware('role:admin');
    Route::get('/settings/roles/{user}/audit', [SettingsController::class, 'userAuditTrail'])->middleware('role:admin');
    Route::post('/settings/roles/users', [SettingsController::class, 'storeUser'])->middleware('role:admin');
    Route::patch('/settings/roles/{user}', [SettingsController::class, 'updateRole'])->middleware('role:admin');
    Route::post('/settings/roles/{user}/impersonation-link', [SettingsController::class, 'impersonationLink'])->middleware('role:admin');

    // AI weekly briefings — shared link resolution (recipient or admin/CEO override).
    Route::get('/briefings/shared/{token}', [AiBriefingShareController::class, 'show']);

    // AI workspace configuration (read/configure + dry-run and confirmed live sends).
    Route::middleware('role:admin,sub_admin')->prefix('settings/ai')->group(function () {
        Route::get('/', [AiBriefingSettingsController::class, 'show']);
        Route::patch('/briefings', [AiBriefingSettingsController::class, 'update']);
        Route::patch('/insights', [AiBriefingSettingsController::class, 'updateInsights']);
        Route::put('/recipients', [AiBriefingSettingsController::class, 'saveRecipients']);
        Route::post('/briefings/preview', [AiBriefingSettingsController::class, 'preview']);
        Route::post('/briefings/send', [AiBriefingSettingsController::class, 'send']);
        Route::get('/history', [AiBriefingSettingsController::class, 'history']);
        Route::get('/scorecards', [AiBriefingSettingsController::class, 'scorecards']);
        Route::post('/scorecards/generate', [AiBriefingSettingsController::class, 'generateScorecard']);
    });

    // Talk to Your Data + Project Intelligence (read / validate / summarize only).
    // Gated to admin + sub_admin (CEO is admin); sales/field receive 403.
    Route::middleware('role:admin,sub_admin')->prefix('ai')->group(function () {
        Route::get('/insights/health', [AiInsightsController::class, 'health']);
        Route::get('/insights/headline', [AiInsightsController::class, 'headline']);
        Route::post('/ask', [AiInsightsController::class, 'ask']);
    });
});

// ==================== ALL ROUTES ARE PUBLIC (No authentication required) ====================

// Authentication routes (public)
Route::post('/register', [AuthController::class, 'register'])->middleware(['auth:sanctum', 'crm.session-token', 'crm.active', 'crm.impersonation']);
Route::post('/login', [AuthController::class, 'login']);
Route::post('/logout', [AuthController::class, 'logout']); // Even logout is public now
Route::get('/auth/google/redirect', [AuthController::class, 'redirectToGoogle']);
Route::get('/auth/google/callback', [AuthController::class, 'handleGoogleCallback']);

// User management routes (public)
Route::put('/users/{id}', [AuthController::class, 'updateUser'])->middleware(['auth:sanctum', 'crm.session-token', 'crm.active', 'crm.impersonation']);
Route::get('/users', [AuthController::class, 'getUsers'])->middleware(['auth:sanctum', 'crm.session-token', 'crm.active', 'crm.impersonation']);

// Platform routes
Route::get('/platforms', [PlatformController::class, 'platform']);
// Database Observatory (market database scanner). Every route passes the full
// CRM middleware chain; per-action permissions and market scope are enforced in
// the controllers (view: admin/sub-admin on assigned markets; operate and
// configure: admin). Mutations are rate limited per user.
Route::middleware(['auth:sanctum', 'crm.session-token', 'crm.active', 'crm.impersonation'])
    ->prefix('crm/db-observatory')
    ->group(function () {
        $observatory = \App\Http\Controllers\CRM\DbObservatory\DbObservatoryController::class;
        $findings = \App\Http\Controllers\CRM\DbObservatory\DbObservatoryFindingController::class;
        $passes = \App\Http\Controllers\CRM\DbObservatory\DbObservatoryPassController::class;
        $config = \App\Http\Controllers\CRM\DbObservatory\DbObservatoryConfigController::class;

        $containment = \App\Http\Controllers\CRM\DbObservatory\DbContainmentController::class;
        Route::get('/actions', [$containment, 'index']);
        Route::get('/findings/{finding}/actions', [$containment, 'availability'])->whereNumber('finding');
        Route::get('/actions/campaign/{campaign}', [$containment, 'campaignShow'])->whereUuid('campaign');
        Route::get('/actions/{operation}', [$containment, 'show'])->whereUuid('operation');
        Route::get('/markets/{platform}/filesystem', [$containment, 'files'])->whereNumber('platform');
        Route::middleware('throttle:10,1')->group(function () use ($containment) {
            Route::post('/findings/{finding}/actions/preview', [$containment, 'preview'])->whereNumber('finding');
            Route::post('/actions/campaign/preview', [$containment, 'campaignPreview']);
            Route::post('/actions/campaign/{campaign}/confirm', [$containment, 'campaignConfirm'])->whereUuid('campaign');
            Route::post('/actions/campaign/{campaign}/cancel', [$containment, 'campaignCancel'])->whereUuid('campaign');
            Route::post('/actions/{operation}/confirm', [$containment, 'confirm'])->whereUuid('operation');
            Route::post('/actions/{operation}/restore/preview', [$containment, 'restorePreview'])->whereUuid('operation');
            Route::post('/actions/{operation}/restore/confirm', [$containment, 'confirm'])->whereUuid('operation');
            Route::post('/actions/{operation}/cancel', [$containment, 'cancel'])->whereUuid('operation');
            Route::post('/actions/{operation}/verify', [$containment, 'retryVerification'])->whereUuid('operation');
            Route::post('/actions/{operation}/backups/purge', [$containment, 'purge'])->whereUuid('operation');
            Route::post('/markets/{platform}/staff-sessions/preview', [$containment, 'staffPreview'])->whereNumber('platform');
            Route::post('/markets/{platform}/filesystem/diagnose', [$containment, 'diagnose'])->whereNumber('platform');
            Route::post('/filesystem/{observation}/quarantine/preview', [$containment, 'quarantinePreview'])->whereUuid('observation');
        });

        Route::get('/overview', [$observatory, 'overview']);
        Route::get('/markets', [$observatory, 'markets']);
        Route::get('/markets/{platform}/inventory', [$observatory, 'inventory'])->whereNumber('platform');
        Route::get('/passes', [$observatory, 'passes']);
        Route::get('/passes/{pass}', [$observatory, 'pass'])->whereNumber('pass');
        Route::get('/market-runs/{run}', [$observatory, 'run'])->whereNumber('run');
        Route::get('/market-runs/{run}/events', [$observatory, 'events'])->whereNumber('run');
        Route::get('/market-runs/{run}/coverage', [$observatory, 'coverage'])->whereNumber('run');
        Route::get('/audit', [$observatory, 'audit']);

        Route::get('/findings', [$findings, 'index']);
        Route::get('/findings/export', [$findings, 'export'])->middleware('throttle:10,1');
        Route::get('/findings/{finding}', [$findings, 'show'])->whereNumber('finding');
        Route::patch('/findings/{finding}', [$findings, 'update'])->whereNumber('finding')->middleware('throttle:60,1');
        Route::post('/findings/{finding}/suppressions', [$findings, 'suppress'])->whereNumber('finding')->middleware('throttle:10,1');
        Route::delete('/suppressions/{suppression}', [$findings, 'revokeSuppression'])->whereNumber('suppression')->middleware('throttle:10,1');

        Route::get('/rules', [$config, 'rules']);
        Route::get('/lists', [$config, 'lists']);
        Route::get('/schedules', [$config, 'schedules']);
        Route::get('/settings', [$config, 'settings']);
        Route::get('/connections', [$config, 'connections']);

        Route::middleware('throttle:10,1')->group(function () use ($passes, $config) {
            Route::post('/passes', [$passes, 'store']);
            Route::post('/passes/{pass}/pause', [$passes, 'pause'])->whereNumber('pass');
            Route::post('/passes/{pass}/resume', [$passes, 'resume'])->whereNumber('pass');
            Route::post('/passes/{pass}/stop', [$passes, 'stop'])->whereNumber('pass');
            Route::post('/rules/{rule}/test', [$passes, 'testRule']);
            Route::put('/rules/{rule}', [$config, 'updateRule']);
            Route::put('/lists/{list}', [$config, 'updateList']);
            Route::post('/schedules', [$config, 'storeSchedule']);
            Route::patch('/schedules/{schedule}', [$config, 'updateSchedule'])->whereNumber('schedule');
            Route::delete('/schedules/{schedule}', [$config, 'destroySchedule'])->whereNumber('schedule');
            Route::put('/settings', [$config, 'updateSettings']);
            Route::put('/connections/{platform}', [$config, 'updateConnection'])->whereNumber('platform');
            Route::post('/connections/{platform}/preflight', [$config, 'preflight'])->whereNumber('platform');
        });
    });

Route::middleware(['auth:sanctum', 'crm.session-token', 'crm.active', 'crm.impersonation', 'role:admin'])->group(function () {
    Route::post('/platforms', [PlatformController::class, 'store']);
    Route::put('/platforms/{id}', [PlatformController::class, 'update']);
    Route::delete('/platforms/{id}', [PlatformController::class, 'destroy']);
});

// Sales user specific routes (public)
Route::get('/my-platforms', [AuthController::class, 'getMyPlatforms']);

// Dashboard routes (public)
Route::post('/dashboard-summary', [DashboardController::class, 'summary'])->middleware(['auth:sanctum', 'crm.session-token', 'crm.active', 'crm.impersonation']);
Route::post('/summary', [DashboardController::class, 'summary'])->middleware(['auth:sanctum', 'crm.session-token', 'crm.active', 'crm.impersonation']);
Route::post('/escort-posts', [DashboardController::class, 'escortPosts']);
Route::get('/recent-users', [DashboardController::class, 'recentUsers']);

// Product routes
Route::get('/products', [ProductController::class, 'index']);
Route::middleware(['auth:sanctum', 'crm.session-token', 'crm.active', 'crm.impersonation', 'role:admin,sub_admin'])->group(function () {
    Route::post('/products', [ProductController::class, 'store']);
    Route::put('/products/{id}', [ProductController::class, 'update']);
    Route::delete('/products/{id}', [ProductController::class, 'destroy']);
});

// Payment routes (public)
Route::post('/initiate-stk-payment', [PaymentController::class, 'initiate']);
Route::post('/initiate-payment', [PaymentController::class, 'initiatePayment']);
Route::post('/self-checkout', [PaymentController::class, 'selfCheckout']);
Route::post('/manual-payment-submissions', [PaymentController::class, 'submitManualPayment']);
Route::post('/initiate-card-payment', [PaymentController::class, 'initiateCardPayment']);
Route::post('/cybersource/initiate-payment', [PaymentController::class, 'initiateCardPayment']);
Route::middleware('wallet.auth:read')->group(function () {
    Route::get('/wallet/balance', [WalletController::class, 'balance']);
    Route::get('/wallet/transactions', [WalletController::class, 'transactions']);
});
Route::middleware('wallet.auth:write')->group(function () {
    Route::post('/wallet/subscribe', [WalletController::class, 'subscribe']);
    Route::post('/billing/initiate', [BillingController::class, 'initiate']);
    Route::post('/billing/retry-stk', [BillingController::class, 'retryStk']);
});
Route::get('/payments', [PaymentController::class, 'list'])->middleware(['auth:sanctum', 'crm.session-token', 'crm.active', 'crm.impersonation']);
Route::get('/payments/{user_id}', [PaymentController::class, 'getPayments'])->name('payment.history')->middleware(['auth:sanctum', 'crm.session-token', 'crm.active', 'crm.impersonation']);

// Payment callbacks/webhooks (public)
Route::post('/payment-callback', [PaymentController::class, 'callback'])
    ->middleware('legacy.payment.callback');
Route::post('/callback', [PaymentController::class, 'paybillCallback']);
Route::post('/cybersource/notifications', [PaymentController::class, 'handleNotification']);
Route::post('/payment/notification', [PaymentController::class, 'handleNotification'])->name('payment.notification');
Route::post('/billing/paystack/webhook', [BillingController::class, 'paystackWebhook']);
Route::match(['get', 'post'], '/billing/pesapal/ipn', [BillingController::class, 'pesapalIpn']);
Route::post('/billing/mpesa/callback', [BillingController::class, 'mpesaCallback']);
Route::post('/billing/pawapay/callback', [BillingController::class, 'pawaPayCallback']);
Route::post('/billing/clickpesa/callback', \App\Http\Controllers\API\ClickPesaWebhookController::class)
    ->middleware('throttle:120,1');

// SMS logs (public)
Route::get('/sms-logs', [SmsLogController::class, 'messages'])
    ->middleware(['auth:sanctum', 'crm.session-token', 'crm.active', 'crm.impersonation', 'role:admin,sub_admin']);

// Profile activation/deactivation (staff only)
Route::middleware(['auth:sanctum', 'crm.session-token', 'crm.active', 'crm.impersonation', 'role:admin,sub_admin'])->group(function () {
    Route::post('/activate-profile', [PaymentController::class, 'manualActivate']);
    Route::post('/deactivate-profile', [PaymentController::class, 'manualDeactivate']);
});

// Activity logs (public)
Route::get('/activity-logs', [ActivityLogController::class, 'activityLogs'])
    ->middleware(['auth:sanctum', 'crm.session-token', 'crm.active', 'crm.impersonation', 'role:admin,sub_admin']);

// Profile lists (public)
Route::get('/activated-profiles', [PaymentController::class, 'listActivatedProfiles']);
Route::get('/deactivated-profiles', [PaymentController::class, 'listDeactivatedProfiles']);

Route::post('/payment/update', [PaymentController::class, 'updatePaymentStatus'])
    ->middleware('legacy.payment.callback');
Route::middleware(['auth:sanctum', 'crm.session-token', 'crm.active', 'crm.impersonation', 'role:admin,sub_admin'])->group(function () {
    Route::post('/manual-stk-push', [PaymentController::class, 'manualStkPush']);
    Route::post('/manual-update', [PaymentController::class, 'manuallyUpdatePaymentStatus']);
});

// African countries routes (public)
Route::get('/african-countries', [AfricanCountryController::class, 'index']);
Route::get('/african-countries/currency/{currencyCode}', [AfricanCountryController::class, 'getByCurrencyCode']);
Route::get('/african-countries/search', [AfricanCountryController::class, 'search']);

// Payment status and protected diagnostics
Route::post('/check-payment-status', [PaymentController::class, 'checkStatus']);
Route::middleware(['auth:sanctum', 'crm.session-token', 'crm.active', 'crm.impersonation', 'role:admin,sub_admin'])->group(function () {
    Route::get('/debug-kopokopo', [PaymentController::class, 'debugKopokopo']);
    Route::post('/clear-pending-payments', [PaymentController::class, 'clearPendingPayments']);
    Route::any('/test-webhook', [PaymentController::class, 'testWebhook']);
    Route::post('/subscribe-webhooks', [PaymentController::class, 'subscribeToWebhooks']);
    Route::get('/webhook-info', function () {
        return response()->json([
            'webhook_url' => url('/api/billing/mpesa/callback'),
            'legacy_webhook_url' => url('/api/payment-callback'),
            'test_webhook_url' => url('/api/test-webhook'),
            'server_info' => [
                'https' => request()->isSecure(),
                'host' => request()->getHost(),
                'full_url' => request()->fullUrl(),
                'server_ip' => $_SERVER['SERVER_ADDR'] ?? 'unknown',
                'php_version' => PHP_VERSION,
                'timestamp' => now()->toDateTimeString(),
            ],
            'kopokopo_config' => [
                'base_url' => config('kopokopo.base_url'),
                'till_number' => config('kopokopo.till_number'),
                'is_production' => config('kopokopo.base_url') === 'https://api.kopokopo.com',
            ],
        ]);
    });

    Route::post('/simulate-webhook', function (Request $request) {
        if (! config('app.debug')) {
            return response()->json(['error' => 'Debug mode required'], 403);
        }

        $paymentId = $request->input('payment_id');
        $eventType = $request->input('event_type', 'buygoods_transaction_received');

        if (! $paymentId) {
            return response()->json(['error' => 'payment_id required'], 400);
        }

        $payment = \App\Models\Payment::find($paymentId);
        if (! $payment) {
            return response()->json(['error' => 'Payment not found'], 404);
        }

        $webhookPayload = [
            'event_type' => $eventType,
            'resource' => [
                'id' => 'test_'.time(),
                'reference' => 'TEST_REF_'.$paymentId,
                'origination_time' => now()->toISOString(),
                'sender_phone_number' => $payment->phone,
                'amount' => $payment->amount,
                'currency' => 'KES',
                'metadata' => [
                    'payment_id' => $paymentId,
                    'platform_id' => $payment->platform_id,
                    'product_id' => $payment->product_id,
                    'user_id' => $payment->user_id,
                    'duration' => $payment->duration,
                ],
            ],
            'timestamp' => now()->toISOString(),
        ];

        return response()->json([
            'status' => 'success',
            'message' => 'Webhook payload generated; no payment mutation was performed.',
            'payload' => $webhookPayload,
        ]);
    });
});

// Every premium route verifies the calling market's HMAC, including buyer access while selling is paused.
Route::prefix('wp-svc/premium-content')->middleware('wallet.auth:write')->group(function () {
    $controller = \App\Http\Controllers\Wp\PremiumContentController::class;
    foreach (['config' => 'config', 'owner-state' => 'ownerState', 'assets' => 'registerAsset', 'offers' => 'saveOffer', 'catalog' => 'catalog', 'intents' => 'intent', 'lifecycle' => 'lifecycle', 'owner-stats' => 'ownerState'] as $path => $method) Route::post($path, [$controller, $method]);
    Route::post('offers/{id}', [$controller, 'saveOffer']);
    Route::post('assets/{id}/visibility', [$controller, 'visibility']);
});
Route::prefix('wp-svc/premium-content')->middleware('wallet.auth:access')->group(function () {
    $controller = \App\Http\Controllers\Wp\PremiumContentController::class;
    foreach (['entitlements' => 'entitlements', 'restore' => 'restore', 'devices/forget' => 'forget', 'reports' => 'report', 'access-grant' => 'grant'] as $path => $method) Route::post($path, [$controller, $method]);
    Route::post('purchases/{ref}/status', [$controller, 'status']);
    Route::post('purchases/{ref}/simulate', [$controller, 'simulate']);
});
Route::middleware('wallet.auth:write')->prefix('wallet/monetization')->group(function () {
    Route::post('quote', [\App\Http\Controllers\Wp\PremiumContentController::class, 'quote']);
    Route::post('activate', [\App\Http\Controllers\Wp\PremiumContentController::class, 'activate']);
});

Route::prefix('wp-svc/send-love')->middleware('wallet.auth:access')->group(function () {
    $c = \App\Http\Controllers\Wp\SendLoveController::class;
    foreach (['config'=>'config','intents'=>'intent','owner-summary'=>'summary','gifts/seen'=>'seen','visibility'=>'visibility'] as $path=>$method) Route::post($path,[$c,$method]);
    Route::post('gifts/{ref}/status',[$c,'status']);
    Route::post('gifts/{ref}/resend',[$c,'resend']);
    Route::post('gifts/{ref}/hide',[$c,'hide']);
    Route::post('gifts/{ref}/report',[$c,'report']);
    Route::post('gifts/{ref}/simulate',[$c,'simulate']);
});

Route::middleware('wp.service.auth')->group(function () {
    Route::post('/payment-recovery/status', [\App\Http\Controllers\API\PaymentRecoveryStatusController::class,'status']);
    Route::post('/payment-recovery/checkout', [\App\Http\Controllers\API\PaymentRecoveryStatusController::class,'checkout']);
});

// Advertiser Tours have their own server-owned environment and signed identity.
Route::prefix('wp-svc/tours')->middleware('tours.auth')->group(function () {
    $controller = \App\Http\Controllers\Wp\TourController::class;
    Route::post('config', [$controller, 'config']);
    Route::post('catalog', [$controller, 'catalog']);
    Route::post('quote', [$controller, 'quote']);
    Route::post('intents', [$controller, 'intent']);
    Route::post('orders/{ref}/status', [$controller, 'status']);
    Route::post('orders/{ref}/cancel', [$controller, 'cancel']);
});
