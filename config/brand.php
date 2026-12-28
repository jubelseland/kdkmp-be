<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Brand Aktif
    |--------------------------------------------------------------------------
    |
    | Ditentukan per server lewat APP_BRAND. Kosong berarti tampilan bawaan
    | SIMERAHPUTIH. Nilai kunci yang tidak diisi sebuah brand (null) membuat
    | tiap panel memakai logo dan warna bawaannya sendiri.
    |
    */

    'current' => env('APP_BRAND', 'default'),

    'brands' => [
        'default' => [
            'views' => null,
            'panel_logo' => null,
            'favicon' => 'assets/icons/favicon-maskot-32.png',
            'primary_color' => null,
            'shell_color' => null,
            'simkopdes_badge' => true,
        ],

        'digikop' => [
            'views' => 'brands/digikop/views',
            'panel_logo' => 'assets/logos/logo-digikop-mark-putih.svg',
            'favicon' => 'assets/icons/favicon-digikop-32.png',
            'primary_color' => '#0b3a6e',
            'shell_color' => '#072845',
            'simkopdes_badge' => false,
        ],
    ],

];
