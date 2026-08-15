<?php

return [
    'application_name' => env('APP_NAME', 'Pomobo'),
    'default_currency' => env('POMOBO_DEFAULT_CURRENCY', 'EUR'),
    'timezone' => env('APP_TIMEZONE', 'Europe/Vienna'),
    'persistent_login_days' => (int) env('POMOBO_PERSISTENT_LOGIN_DAYS', 180),
    'transactions_per_page' => (int) env('POMOBO_TRANSACTIONS_PER_PAGE', 25),
    'language' => env('APP_LOCALE', 'en'),
    'locales' => [
        'en' => 'English',
        'de' => 'Deutsch',
    ],
    'demo_passwords' => [
        'POMOBO_DEMO_ADMIN_PASSWORD' => env('POMOBO_DEMO_ADMIN_PASSWORD'),
        'POMOBO_DEMO_WRITER_PASSWORD' => env('POMOBO_DEMO_WRITER_PASSWORD'),
        'POMOBO_DEMO_READER_PASSWORD' => env('POMOBO_DEMO_READER_PASSWORD'),
    ],
    'scheduler_state_path' => env('POMOBO_SCHEDULER_STATE_PATH', storage_path('framework/cache')),
    'e2e_test_now' => env('POMOBO_E2E_TEST_NOW'),
    'release_manifest_path' => env('POMOBO_RELEASE_MANIFEST', base_path('pomobo-release.json')),
    'version' => 'development',
];
