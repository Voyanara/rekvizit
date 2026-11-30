<?php

declare(strict_types=1);

return [
    /*
     * Where the downloaded Bank of Russia BIC directory is stored (a JSON file of about 1 MB).
     */
    'path' => env('REKVIZIT_DIRECTORY_PATH', storage_path('app/rekvizit/bik.json')),

    /*
     * Where the directory is downloaded from. The Bank of Russia redirects this address to the current file.
     */
    'source_url' => env('REKVIZIT_SOURCE_URL', 'https://www.cbr.ru/s/newbik'),

    /*
     * When "php artisan rekvizit:update" runs in the scheduler (cron expression), or null to disable.
     * The Bank of Russia publishes the directory for the next business day in the evening, Moscow time.
     */
    'schedule' => env('REKVIZIT_SCHEDULE', '30 21 * * *'),

    'schedule_timezone' => 'Europe/Moscow',

    /*
     * What the Bik::exists() and Bik::active() rules do when the directory has not been downloaded:
     * "exception" throws BankDirectoryNotInstalled, "format" checks only the BIK format.
     */
    'missing_directory' => env('REKVIZIT_MISSING_DIRECTORY', 'exception'),

    /*
     * Self-employed status check with the FNS service (SelfEmployed facade, php artisan rekvizit:self-employed).
     * The service allows 2 requests a minute from one IP address, so answers are cached.
     */
    'self_employed' => [
        'url' => env('REKVIZIT_SELF_EMPLOYED_URL', 'https://statusnpd.nalog.ru/api/v1/tracker/taxpayer_status'),

        // Seconds a "self-employed" answer is kept in the cache; 0 turns the cache off.
        'cache_ttl' => (int) env('REKVIZIT_SELF_EMPLOYED_CACHE_TTL', 21600),

        // Seconds a "not self-employed" answer is kept: the person may register right after; 0 does not cache it.
        'negative_cache_ttl' => (int) env('REKVIZIT_SELF_EMPLOYED_NEGATIVE_CACHE_TTL', 600),

        // Seconds to wait for the service (it asks for up to 60). Ignored when a PSR-18 client is bound in the container.
        'timeout' => (int) env('REKVIZIT_SELF_EMPLOYED_TIMEOUT', 65),

        // Cache store from config/cache.php; null means the default store.
        'cache_store' => env('REKVIZIT_SELF_EMPLOYED_CACHE_STORE'),
    ],
];
