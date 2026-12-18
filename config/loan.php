<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Kolektibilitas Pinjaman
    |--------------------------------------------------------------------------
    |
    | Tingkat kualitas pinjaman berdasarkan hari keterlambatan angsuran tertua yang
    | belum lunas. `max_days_late` null berarti tanpa batas atas. `provision_rate`
    | adalah persentase penyisihan penghapusan piutang (PPAP) dari sisa pokok,
    | mengikuti persentase pada KKPKK (0,5% / 10% / 50% / 100%). Batas hari adalah
    | nilai bawaan dan mengikuti bucket keterlambatan KKPKK (1-30, 31-60, 61-90,
    | >90 hari); sesuaikan dengan pedoman pembina koperasi bila berbeda.
    |
    */
    'collectibility' => [
        ['key' => 'lancar', 'label' => 'Lancar', 'max_days_late' => 30, 'provision_rate' => 0.5],
        ['key' => 'kurang_lancar', 'label' => 'Kurang Lancar', 'max_days_late' => 60, 'provision_rate' => 10],
        ['key' => 'diragukan', 'label' => 'Diragukan', 'max_days_late' => 90, 'provision_rate' => 50],
        ['key' => 'macet', 'label' => 'Macet', 'max_days_late' => null, 'provision_rate' => 100],
    ],

];
