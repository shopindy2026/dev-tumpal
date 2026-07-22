<?php

return [
    'checkout_payment_readiness_bypass' => env('APP_ENV') === 'testing'
        ? false
        : filter_var(env('CHECKOUT_PAYMENT_READINESS_BYPASS', false), FILTER_VALIDATE_BOOL),
    'provider_mode' => env('APP_ENV') === 'testing'
        ? 'xendit'
        : env('PAYMENT_PROVIDER_MODE', 'xendit'),
];
