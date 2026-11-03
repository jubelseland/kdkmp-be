<?php

use App\Models\Activity;

return [
    'activity_model' => Activity::class,

    /*
     * Dipakai oleh migrasi activity_log. Config v5 bawaan Spatie tidak lagi
     * menyediakan key ini, sedangkan migrasi lama masih membacanya.
     */
    'table_name' => 'activity_log',
    'database_connection' => env('ACTIVITY_LOGGER_DB_CONNECTION'),
];
