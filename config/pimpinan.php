<?php

return [
    /**
     * Tahun pertama periode pelaporan (triwulan) dibuat otomatis.
     */
    'first_period_year' => (int) env('PIMPINAN_FIRST_PERIOD_YEAR', 2026),

    /**
     * Masa tenggang (hari) setelah triwulan berakhir sebelum periode di-snapshot dan dikunci otomatis.
     * Memberi waktu dinas menyelesaikan input monitoring/BA LHP triwulan tersebut.
     */
    'period_lock_grace_days' => (int) env('PIMPINAN_PERIOD_LOCK_GRACE_DAYS', 30),
];
