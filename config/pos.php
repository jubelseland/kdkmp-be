<?php

return [
    /**
     * Batas stok "hampir habis" (unit) untuk peringatan di POS dan penanda produk.
     */
    'low_stock_threshold' => (int) env('POS_LOW_STOCK_THRESHOLD', 5),

    /**
     * Kembalian terbesar yang masih diterima kasir (Rp). Nominal bayar di atas total + nilai ini
     * dianggap salah ketik.
     */
    'max_change_amount' => (int) env('POS_MAX_CHANGE_AMOUNT', 10_000_000),

    'member_credit' => [
        /**
         * Tanggal jatuh tempo tagihan belanja kredit (keputusan A3): satu tagihan bulanan dengan tanggal tetap.
         * Belanja bulan ini jatuh tempo pada tanggal ini di bulan berikutnya.
         */
        'due_day' => (int) env('POS_MEMBER_CREDIT_DUE_DAY', 25),
    ],
];
