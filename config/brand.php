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
            'hero_logo' => 'assets/logos/logo-maskot.webp',
            'hero_logo_alt' => 'Maskot Koperasi',
            'favicon' => 'assets/icons/favicon-maskot-32.png',
            'primary_color' => null,
            'shell_color' => null,
            'simkopdes_badge' => true,
            'closed_panels' => [],
            'platform_menu_in_ops' => false,
        ],

        'digikop' => [
            'views' => 'brands/digikop/views',
            'panel_logo' => 'assets/logos/logo-digikop-mark-putih.svg',
            'hero_logo' => 'assets/logos/logo-digikop-mark-putih.svg',
            'hero_logo_alt' => 'DIGIKOP KORPRI Banten',
            'favicon' => 'assets/icons/favicon-digikop-32.png',
            'primary_color' => '#0b3a6e',
            'shell_color' => '#072845',
            'simkopdes_badge' => false,
            'closed_panels' => ['admin', 'superadmin', 'superadmin-umum', 'pimpinan'],
            // Menu yang biasanya di panel dinas (koperasi, berita, data master, wilayah, log) pindah ke panel ops.
            'platform_menu_in_ops' => true,
        ],
    ],

];
