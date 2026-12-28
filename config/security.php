<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Content-Security-Policy (CSP) Directives
    |--------------------------------------------------------------------------
    |
    | Define CSP directives for the Content-Security-Policy header. Set
    | CSP_DIRECTIVES in .env to override (use | to separate each directive).
    | Example: CSP_DIRECTIVES="default-src 'self'|script-src 'self' 'unsafe-inline'"
    |
    */

    'csp_directives' => env('CSP_DIRECTIVES')
        ? array_map('trim', explode('|', env('CSP_DIRECTIVES')))
        : [
            "default-src 'self'",
            "script-src 'self' 'unsafe-inline' 'unsafe-eval' https://cdn.jsdelivr.net https://unpkg.com".(env('APP_BRAND') === 'digikop' ? ' https://www.youtube.com https://s.ytimg.com' : '').' http://localhost:5173 http://127.0.0.1:5173',
            "worker-src 'self' blob:",
            "style-src 'self' 'unsafe-inline' https://fonts.googleapis.com https://cdn.jsdelivr.net https://fonts.bunny.net http://localhost:5173 http://127.0.0.1:5173",
            "font-src 'self' https://fonts.gstatic.com https://fonts.bunny.net data:",
            "img-src 'self' data: https: blob:",
            "connect-src 'self' https://fcm.googleapis.com https://firebaseinstallations.googleapis.com http://localhost:5173 http://127.0.0.1:5173 ws://localhost:5173 ws://127.0.0.1:5173",
            "frame-src 'self'".(env('APP_BRAND') === 'digikop' ? ' https://www.youtube.com https://www.youtube-nocookie.com' : ''),
            "object-src 'none'",
            "base-uri 'self'",
            "form-action 'self'",
            "frame-ancestors 'self'",
        ],

];
