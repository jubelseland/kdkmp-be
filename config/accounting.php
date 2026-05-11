<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Akun beban pajak (PHU / penutupan)
    |--------------------------------------------------------------------------
    |
    | Nominal pajak penghasilan di laporan diambil dari saldo periode akun ini
    | bila sudah ada jurnal yang di-posting. Selaras dengan jurnal akrual:
    | Beban Pajak (D), Utang Pajak / Kas (K).
    |
    */
    'tax_expense_account_codes' => ['5210'],

    /*
    |--------------------------------------------------------------------------
    | Estimasi pajak bila Beban Pajak belum berjurnal
    |--------------------------------------------------------------------------
    |
    | Hanya dipakai ketika tidak ada beban pajak tercatat di akun di atas.
    | Setelah jurnal pajak di-posting ke 5210, laporan memakai angka buku.
    |
    */
    'fallback_tax_rate_on_revenue' => (float) env('ACCOUNTING_FALLBACK_TAX_RATE', 0.005),

];
