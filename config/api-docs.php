<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Akses dokumentasi API (/docs/api dan /docs/api.json)
    |--------------------------------------------------------------------------
    |
    | Bila `enabled` tidak diisi, dokumentasi hanya aktif di environment local.
    | Di luar local, dokumentasi tetap tertutup selama username dan password
    | belum diisi.
    |
    */

    'enabled' => env('API_DOCS_ENABLED'),

    'username' => env('API_DOCS_USERNAME'),

    'password' => env('API_DOCS_PASSWORD'),

];
