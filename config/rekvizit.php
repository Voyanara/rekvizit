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
];
