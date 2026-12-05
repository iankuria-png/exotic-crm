<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'mailgun' => [
        'domain' => env('MAILGUN_DOMAIN'),
        'secret' => env('MAILGUN_SECRET'),
        'endpoint' => env('MAILGUN_ENDPOINT', 'api.mailgun.net'),
        'scheme' => 'https',
    ],

    'postmark' => [
        'token' => env('POSTMARK_TOKEN'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'google' => [
        'client_id' => env('GOOGLE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_CLIENT_SECRET'),
        'redirect' => env('GOOGLE_REDIRECT_URI'),
    ],

    'crm_auth' => [
        'password_login_enabled' => filter_var(env('CRM_PASSWORD_LOGIN_ENABLED', true), FILTER_VALIDATE_BOOL),
        'emergency_password_login' => filter_var(env('CRM_AUTH_EMERGENCY_PASSWORD_LOGIN', true), FILTER_VALIDATE_BOOL),
        'google_allowed_domains' => env('GOOGLE_ALLOWED_DOMAINS', ''),
        'google_allowed_emails' => env('GOOGLE_ALLOWED_EMAILS', ''),
    ],

    'cybersource' => [
        'access_key' => env('CYBERSOURCE_ACCESS_KEY'),
        'profile_id' => env('CYBERSOURCE_PROFILE_ID'),
        'secret_key' => env('CYBERSOURCE_SECRET_KEY'),
        'test_mode' => env('CYBERSOURCE_TEST_MODE', true),
    ],

    'kopokopo' => [
        'client_id' => env('KOPOKOPO_CLIENT_ID'),
        'client_secret' => env('KOPOKOPO_CLIENT_SECRET'),
        'api_key' => env('KOPOKOPO_API_KEY'),
        'base_url' => env('KOPOKOPO_BASE_URL'),
        'till_number' => env('KOPOKOPO_TILL_NUMBER'),
    ],

    'django' => [
        'base_url' => env('DJANGO_API_BASE', 'https://polytech.co.ke/payment_service/api/payments'),
        'callback_secret' => env('DJANGO_CALLBACK_SECRET'),
        'callback_previous_secret' => env('DJANGO_CALLBACK_PREVIOUS_SECRET'),
        'callback_clock_skew_seconds' => (int) env('DJANGO_CALLBACK_CLOCK_SKEW_SECONDS', 300),
        'callback_replay_ttl_seconds' => (int) env('DJANGO_CALLBACK_REPLAY_TTL_SECONDS', 600),
    ],

    'payment_link' => [
        'path' => env('PAYMENT_LINK_PATH', '/pay'),
    ],

    'sms' => [
        'enabled' => filter_var(env('SMS_ENABLED', false), FILTER_VALIDATE_BOOL),
        'active_provider' => env('SMS_ACTIVE_PROVIDER', 'legacy_gateway'),
        'fallback_provider' => env('SMS_FALLBACK_PROVIDER', 'none'),
        'gateway_url' => env('SMS_GATEWAY_URL'),
        'org_code' => env('SMS_ORG_CODE', '76'),
        'default_prefix' => env('SMS_DEFAULT_PREFIX', '254'),
    ],

    'support_board' => [
        'tenant_user_index_ttl_minutes' => (int) env('SUPPORT_BOARD_TENANT_USER_INDEX_TTL_MINUTES', 10),
        'tenant_user_index_max_pages' => (int) env('SUPPORT_BOARD_TENANT_USER_INDEX_MAX_PAGES', 25),
        'host_aliases' => [
            'exoticrwanda.com' => ['exoticrw.com'],
        ],
    ],

    'whatsapp' => [
        'meta_default_api_version' => env('WHATSAPP_META_API_VERSION', 'v25.0'),
        'stop_keywords' => array_filter(array_map(
            'trim',
            explode(',', env('WHATSAPP_STOP_KEYWORDS', 'stop,unsubscribe,cancel,end,quit,stopall'))
        )),
        'sidecar_url' => env('WHATSAPP_SIDECAR_URL', 'http://127.0.0.1:4080'),
        'sidecar_hmac_secret' => env('WHATSAPP_SIDECAR_HMAC_SECRET'),
        'sidecar_hmac_secret_previous' => env('WHATSAPP_SIDECAR_HMAC_SECRET_PREVIOUS'),
        'sidecar_laravel_hmac_secret' => env('WHATSAPP_SIDECAR_LARAVEL_HMAC_SECRET', env('WHATSAPP_SIDECAR_HMAC_SECRET')),
        'sidecar_laravel_hmac_secret_previous' => env('WHATSAPP_SIDECAR_LARAVEL_HMAC_SECRET_PREVIOUS', env('WHATSAPP_SIDECAR_HMAC_SECRET_PREVIOUS')),
        'sidecar_clock_skew_seconds' => (int) env('WHATSAPP_SIDECAR_CLOCK_SKEW_SECONDS', 300),
        'restore_token_ttl_seconds' => (int) env('WHATSAPP_SIDECAR_RESTORE_TOKEN_TTL_SECONDS', 120),
        'auth_blob_fetch_limit_per_hour' => (int) env('WHATSAPP_AUTH_BLOB_FETCH_LIMIT_PER_HOUR', 3),
        'baileys_mature_daily_limit' => (int) env('WHATSAPP_BAILEYS_MATURE_DAILY_LIMIT', 500),
    ],

    'exotic_crm_sync' => [
        'shared_key' => env('EXOTIC_CRM_SYNC_SHARED_KEY'),
        'shared_key_platform_ids' => env('EXOTIC_CRM_SYNC_SHARED_KEY_PLATFORM_IDS', ''),
        'health_gate_enabled' => filter_var(env('CRM_WP_SYNC_HEALTH_GATE_ENABLED', true), FILTER_VALIDATE_BOOL),
        'health_gate_ttl_seconds' => (int) env('CRM_WP_SYNC_HEALTH_GATE_TTL_SECONDS', 30),
        'health_gate_min_failures' => (int) env('CRM_WP_SYNC_HEALTH_GATE_MIN_FAILURES', 2),
        'catalogue_timeout_seconds' => (int) env('CRM_WP_SYNC_CATALOGUE_TIMEOUT_SECONDS', 10),
    ],

    'wp_service_auth' => [
        'platform_allowlist' => array_values(array_filter(array_map(
            'intval',
            explode(',', env('WP_SERVICE_AUTH_PLATFORM_ALLOWLIST', ''))
        ))),
    ],

    'contact_unlock' => [
        'enabled' => filter_var(env('CONTACT_UNLOCK_ENABLED', false), FILTER_VALIDATE_BOOL),
        'market_ids' => array_values(array_filter(array_map(
            'intval',
            explode(',', env('CONTACT_UNLOCK_MARKET_IDS', ''))
        ))),
        'sandbox_only' => filter_var(env('CONTACT_UNLOCK_SANDBOX_ONLY', env('APP_ENV', 'production') !== 'production'), FILTER_VALIDATE_BOOL),
        'session_idle_minutes' => (int) env('CONTACT_UNLOCK_SESSION_IDLE_MINUTES', 30),
        'session_absolute_hours' => (int) env('CONTACT_UNLOCK_SESSION_ABSOLUTE_HOURS', 24),
    ],

    'client_sync' => [
        'per_page' => (int) env('CRM_CLIENT_SYNC_PER_PAGE', 100),

        // A sync run is executed as a series of bounded slices. Each slice
        // stops at whichever limit it hits first, persists its cursor, and
        // re-queues itself, so no single market can occupy a queue worker for
        // longer than one slice. Keep `slice_seconds` well under the queue
        // connection's `retry_after`.
        'slice_seconds' => (int) env('CRM_CLIENT_SYNC_SLICE_SECONDS', 90),
        'slice_max_pages' => (int) env('CRM_CLIENT_SYNC_SLICE_MAX_PAGES', 25),

        // With slicing in place a delta pass over a quiet market is a single
        // short page, so the per-run market window can be much wider than the
        // 3 it had to be when one market could block the worker for 20 minutes.
        // 12 markets per half hour covers ~55 markets in a little over two hours.
        'delta_max_platforms_per_run' => (int) env('CRM_CLIENT_SYNC_DELTA_MAX_PLATFORMS', 12),
        'delta_stagger_seconds' => (int) env('CRM_CLIENT_SYNC_DELTA_STAGGER_SECONDS', 20),
        'reconcile_stagger_seconds' => (int) env('CRM_CLIENT_SYNC_RECONCILE_STAGGER_SECONDS', 60),
        'page_overrun_headroom_seconds' => (int) env('CRM_CLIENT_SYNC_PAGE_OVERRUN_HEADROOM_SECONDS', 300),
    ],

    'africastalking' => [
        'endpoint' => env('AFRICASTALKING_ENDPOINT', 'https://api.africastalking.com/version1/messaging'),
        'username' => env('AFRICASTALKING_USERNAME'),
        'api_key' => env('AFRICASTALKING_API_KEY'),
        'sender_id' => env('AFRICASTALKING_SENDER_ID'),
    ],

    // Regional SMS gateways (Tanzania, Uganda, Nigeria, Ghana). These provide
    // env-based defaults only; live credentials are stored per-market in the CRM
    // database (sms_provider_config) and edited from Settings → SMS Routing.
    'briq' => [
        'base_url' => env('BRIQ_BASE_URL', 'https://karibu.briq.tz'),
        'api_key' => env('BRIQ_API_KEY', ''),
        'sender_id' => env('BRIQ_SENDER_ID', ''),
    ],

    'uganda_bulk_sms' => [
        'base_url' => env('UGANDA_BULK_SMS_BASE_URL', 'http://bluesmsuganda.com/api-sub.php'),
        'username' => env('UGANDA_BULK_SMS_USERNAME', ''),
        'password' => env('UGANDA_BULK_SMS_PASSWORD', ''),
        'sender_id' => env('UGANDA_BULK_SMS_SENDER_ID', ''),
        'success_code' => env('UGANDA_BULK_SMS_SUCCESS_CODE', '1701'),
    ],

    'kullsms' => [
        'base_url' => env('KULLSMS_BASE_URL', 'https://kullsms.com/customer/api/'),
        'username' => env('KULLSMS_USERNAME', ''),
        'password' => env('KULLSMS_PASSWORD', ''),
        'sender_id' => env('KULLSMS_SENDER_ID', ''),
        'success_code' => env('KULLSMS_SUCCESS_CODE', '1701'),
    ],

    'ghana_bulk_sms' => [
        'base_url' => env('GHANA_BULK_SMS_BASE_URL', 'https://clientlogin.bulksmsgh.com/smsapi'),
        'api_key' => env('GHANA_BULK_SMS_API_KEY', ''),
        'sender_id' => env('GHANA_BULK_SMS_SENDER_ID', ''),
        'success_code' => env('GHANA_BULK_SMS_SUCCESS_CODE', '1000'),
    ],

    'sendgrid' => [
        'api_key' => env('SENDGRID_API_KEY'),
        'from' => env('SENDGRID_FROM', env('MAIL_FROM_ADDRESS')),
    ],

    'push_campaigns' => [
        'inline_dry_run_max_rows' => env('PUSH_UPLOAD_INLINE_DRY_RUN_MAX_ROWS'),
        'auto_match_enabled' => filter_var(env('PUSH_CAMPAIGNS_AUTO_MATCH_ENABLED', true), FILTER_VALIDATE_BOOL),
        'auto_match_min_score' => (int) env('PUSH_CAMPAIGNS_AUTO_MATCH_MIN_SCORE', 85),
        'auto_match_min_margin' => (int) env('PUSH_CAMPAIGNS_AUTO_MATCH_MIN_MARGIN', 15),
    ],

    'exotic_push' => [
        'base_url' => env('EXOTIC_PUSH_BASE_URL', 'https://push.exotic-online.com/api'),
    ],

    'seo_engine' => [
        'interactive' => [
            'deadline_seconds' => env('SEO_BIO_DEADLINE_SECONDS', 30),
            'attempt_seconds' => env('SEO_BIO_ATTEMPT_SECONDS', 12),
            'provider_sort' => env('SEO_BIO_PROVIDER_SORT', 'latency'),
        ],
        'enabled' => filter_var(env('SEO_ENGINE_ENABLED', false), FILTER_VALIDATE_BOOL),
        'providers' => array_filter(array_map(
            'trim',
            explode(',', env('SEO_PROVIDERS', 'openrouter,deepseek,gemini,claude,openai'))
        )),
        'platform_allowlist' => array_values(array_filter(array_map(
            'intval',
            explode(',', env('SEO_ENGINE_PLATFORM_ALLOWLIST', ''))
        ))),
        'claude' => [
            'api_key' => env('ANTHROPIC_API_KEY'),
            'model' => env('SEO_CLAUDE_MODEL'),
        ],
        'openai' => [
            'api_key' => env('OPENAI_API_KEY'),
            'model' => env('SEO_OPENAI_MODEL'),
        ],
        'gemini' => [
            'api_key' => env('GEMINI_API_KEY'),
            'model' => env('SEO_GEMINI_MODEL'),
        ],
        'deepseek' => [
            'api_key' => env('DEEPSEEK_API_KEY'),
            'model' => env('SEO_DEEPSEEK_MODEL', 'deepseek-v4-pro'),
            'fallback_models' => array_filter(array_map(
                'trim',
                explode(',', env('SEO_DEEPSEEK_FALLBACK_MODELS', 'deepseek-v4-flash'))
            )),
        ],
        'openrouter' => [
            'api_key' => env('OPENROUTER_API_KEY'),
            'model' => env('SEO_OPENROUTER_MODEL', 'google/gemini-3.8-flash'),
            'fallback_models' => array_filter(array_map(
                'trim',
                explode(',', env('SEO_OPENROUTER_FALLBACK_MODELS', 'deepseek/deepseek-v3.2,qwen/qwen3-max,mistralai/mistral-medium-3.1'))
            )),
            'site_url' => env('OPENROUTER_SITE_URL', env('APP_URL')),
            'app_name' => env('OPENROUTER_APP_NAME', env('APP_NAME', 'Exotic CRM')),
            'provider_sort' => env('SEO_OPENROUTER_PROVIDER_SORT'),
            'allow_fallbacks' => filter_var(env('SEO_OPENROUTER_ALLOW_FALLBACKS', true), FILTER_VALIDATE_BOOL),
            'data_collection' => env('SEO_OPENROUTER_DATA_COLLECTION', 'deny'),
        ],
        'scorer_weights' => [
            'word_count' => (int) env('SEO_WEIGHT_WORD_COUNT', 25),
            'links' => (int) env('SEO_WEIGHT_LINKS', 25),
            'completeness' => (int) env('SEO_WEIGHT_COMPLETENESS', 25),
            'media' => (int) env('SEO_WEIGHT_MEDIA', 25),
        ],
    ],

    'reporting_fx' => [
        'enabled' => filter_var(env('REPORTING_FX_ENABLED', false), FILTER_VALIDATE_BOOL),
        'default_currency' => env('REPORTING_CURRENCY', 'USD'),
        'provider' => env('REPORTING_FX_PROVIDER', 'currencyapi'),
        'api_key' => env('CURRENCYAPI_API_KEY'),
        'base_url' => env('CURRENCYAPI_BASE_URL', 'https://api.currencyapi.com/v3'),
        'allow_user_override' => filter_var(env('REPORTING_FX_ALLOW_USER_OVERRIDE', true), FILTER_VALIDATE_BOOL),
        'stale_days' => (int) env('REPORTING_FX_STALE_DAYS', 7),
        // Central bank rates for USD reporting. Earlier payments keep the rates already reported.
        'official' => [
            'base_url' => env('OFFICIAL_FX_BASE_URL', 'https://api.frankfurter.dev/v2'),
            'from' => '2026-12-01',
            'authorities' => [
                'AOA' => ['BNA', 'National Bank of Angola'],
                'BIF' => ['BRB', 'Bank of the Republic of Burundi'],
                'BWP' => ['BOB', 'Bank of Botswana'],
                'CDF' => ['BCCCD', 'Central Bank of the Congo'],
                'DZD' => ['BOA', 'Bank of Algeria'],
                'EGP' => ['CBE', 'Central Bank of Egypt'],
                'ETB' => ['NBE', 'National Bank of Ethiopia'],
                'GHS' => ['BOG', 'Bank of Ghana'],
                'GMD' => ['CBG', 'Central Bank of The Gambia'],
                'KES' => ['CBK', 'Central Bank of Kenya'],
                'MAD' => ['BAM', 'Bank Al-Maghrib'],
                'MGA' => ['BFM', 'Central Bank of Madagascar'],
                'MWK' => ['RBM', 'Reserve Bank of Malawi'],
                'MZN' => ['BM', 'Bank of Mozambique'],
                'NGN' => ['CBN', 'Central Bank of Nigeria'],
                'RWF' => ['BNRRW', 'National Bank of Rwanda'],
                'TND' => ['BCT', 'Central Bank of Tunisia'],
                'TZS' => ['BOTA', 'Bank of Tanzania'],
                'XOF' => ['BCEAO', 'Central Bank of West African States'],
                'ZMW' => ['BOZ', 'Bank of Zambia'],
            ],
        ],
    ],

    'nominatim' => [
        'base_url' => env('NOMINATIM_BASE_URL', 'https://nominatim.openstreetmap.org/search'),
        'user_agent' => env('NOMINATIM_USER_AGENT', trim(env('APP_NAME', 'Exotic CRM')).'/1.0'),
        'rate_per_minute' => (int) env('NOMINATIM_RATE_PER_MINUTE', 60),
        'scheduled_rate_per_minute' => (int) env('NOMINATIM_SCHEDULED_RATE_PER_MINUTE', 4),
        'batch_limit' => (int) env('NOMINATIM_BATCH_LIMIT', 50),
        // Cities resolved per self-chained batch of the on-demand "Map cities" button.
        // Kept small so each batch finishes within the job timeout at the bulk rate.
        'geocode_batch' => (int) env('NOMINATIM_GEOCODE_BATCH', 10),
    ],

];
