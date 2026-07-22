<?php

// Xendit's current Owned sub-account matrix supports Indonesia virtual
// accounts broadly, but excludes BCA Virtual Account specifically.
$ownedSessionAllowedPaymentChannels = [
    'QRIS',
    'BNI_VIRTUAL_ACCOUNT',
    'BRI_VIRTUAL_ACCOUNT',
    'BSI_VIRTUAL_ACCOUNT',
    'MANDIRI_VIRTUAL_ACCOUNT',
    'PERMATA_VIRTUAL_ACCOUNT',
    'BRI_DIRECT_DEBIT',
    'DANA',
    'SHOPEEPAY',
];

$ownedPaymentRequestChannels = [
    'QRIS',
    'BNI_VIRTUAL_ACCOUNT',
    'BRI_VIRTUAL_ACCOUNT',
    'BSI_VIRTUAL_ACCOUNT',
    'MANDIRI_VIRTUAL_ACCOUNT',
    'PERMATA_VIRTUAL_ACCOUNT',
];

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

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
        'base_url' => env('RESEND_BASE_URL', 'https://api.resend.com'),
        'webhook_secret' => env('RESEND_WEBHOOK_SECRET'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'xendit' => [
        'base_url' => env('XENDIT_BASE_URL', 'https://api.xendit.co'),
        'secret_key' => env('XENDIT_SECRET_KEY'),
        'webhook_token' => env('XENDIT_WEBHOOK_TOKEN'),
        'country' => env('XENDIT_COUNTRY', 'ID'),
        'master_display_name' => env('XENDIT_MASTER_DISPLAY_NAME', env('APP_NAME', 'Shopindy')),
        'platform_destination_account_id' => env(
            'XENDIT_PLATFORM_DESTINATION_ACCOUNT_ID',
            env('XENDIT_MERCHANT_ID'),
        ),
        'subaccount_type' => env('XENDIT_SUBACCOUNT_TYPE', 'OWNED'),
        'provider_environment_key' => env('XENDIT_PROVIDER_ENVIRONMENT_KEY'),
        'session_locale' => env('XENDIT_SESSION_LOCALE', 'en'),
        'payment_request_api_version' => env('XENDIT_PAYMENT_REQUEST_API_VERSION', '2024-11-11'),
        'owned_session_allowed_payment_channels' => $ownedSessionAllowedPaymentChannels,
        'owned_payment_request_channels' => $ownedPaymentRequestChannels,
        'owned_payment_method_codes' => array_values(array_unique(array_merge(
            $ownedSessionAllowedPaymentChannels,
            $ownedPaymentRequestChannels,
        ))),
        'non_production_fallback' => env('APP_ENV') === 'testing'
            ? true
            : filter_var(env('XENDIT_NON_PRODUCTION_FALLBACK', true), FILTER_VALIDATE_BOOL),
    ],

    'resellercamp' => [
        'base_url' => env('RESELLERCAMP_BASE_URL', 'https://api.liqu.id/v1'),
        'reseller_id' => env('RESELLERCAMP_RESELLER_ID'),
        'api_key' => env('RESELLERCAMP_API_KEY'),
        'warning_balance' => (int) env('RESELLERCAMP_WARNING_BALANCE', 5000000),
        'critical_balance' => (int) env('RESELLERCAMP_CRITICAL_BALANCE', 1500000),
        'price_multiplier' => (int) env('RESELLERCAMP_PRICE_MULTIPLIER', 1000),
        'price_cache_ttl_minutes' => (int) env('RESELLERCAMP_PRICE_CACHE_TTL_MINUTES', 60),
        'search_extensions' => array_values(array_filter(array_map(
            static fn (string $value): string => ltrim(strtolower(trim($value)), '.'),
            explode(',', (string) env('RESELLERCAMP_SEARCH_EXTENSIONS', 'com,id,co.id,my.id'))
        ))),
    ],

    'domain_claims' => [
        'pending_ttl_minutes' => (int) env('DOMAIN_PENDING_CLAIM_TTL_MINUTES', 120),
    ],

    'caddy' => [
        'ask_token' => env('CADDY_ASK_TOKEN'),
    ],

    'rajaongkir' => [
        'base_url' => env('RAJAONGKIR_BASE_URL', 'https://rajaongkir.komerce.id/api/v1'),
        'api_key' => env('RAJAONGKIR_API_KEY'),
        'default_couriers' => array_values(array_filter(array_map(
            static fn (string $value): string => trim($value),
            explode(',', (string) env('RAJAONGKIR_DEFAULT_COURIERS', 'jne,sicepat,jnt'))
        ))),
        'destination_search_limit' => (int) env('RAJAONGKIR_DESTINATION_SEARCH_LIMIT', 5),
    ],

    'rajaongkir_delivery' => [
        'environment' => env('RAJAONGKIR_DELIVERY_ENVIRONMENT', 'sandbox'),
        'sandbox_base_url' => env('RAJAONGKIR_DELIVERY_SANDBOX_BASE_URL', 'https://api-sandbox.collaborator.komerce.id'),
        'production_base_url' => env('RAJAONGKIR_DELIVERY_PRODUCTION_BASE_URL', 'https://api.collaborator.komerce.id'),
        'api_key' => env('RAJAONGKIR_DELIVERY_API_KEY'),
        'enabled' => filter_var(env('RAJAONGKIR_DELIVERY_ENABLED', false), FILTER_VALIDATE_BOOL),
        'approved_couriers' => ['jne', 'idexpress', 'sicepat', 'jnt', 'ninja'],
        'quote_ttl_minutes' => (int) env('RAJAONGKIR_DELIVERY_QUOTE_TTL_MINUTES', 10),
        'connect_timeout_seconds' => (int) env('RAJAONGKIR_DELIVERY_CONNECT_TIMEOUT_SECONDS', 5),
        'timeout_seconds' => (int) env('RAJAONGKIR_DELIVERY_TIMEOUT_SECONDS', 20),
        'max_label_bytes' => (int) env('RAJAONGKIR_DELIVERY_MAX_LABEL_BYTES', 10485760),
        'webhook_enabled' => filter_var(env('RAJAONGKIR_DELIVERY_WEBHOOK_ENABLED', false), FILTER_VALIDATE_BOOL),
        'webhook_secret' => env('RAJAONGKIR_DELIVERY_WEBHOOK_SECRET'),
    ],

    'fonnte' => [
        'base_url' => env('FONNTE_BASE_URL', 'https://api.fonnte.com'),
        'token' => env('FONNTE_TOKEN'),
        'local_fake' => env('APP_ENV') === 'testing'
            ? true
            : filter_var(env('FONNTE_LOCAL_FAKE', false), FILTER_VALIDATE_BOOL),
    ],

    'google' => [
        'client_id' => env('GOOGLE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_CLIENT_SECRET'),
        'redirect' => env('GOOGLE_REDIRECT_URI', '/merchant/auth/google/callback'),
    ],

];
