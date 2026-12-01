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

    /**
     * Nama printer thermal (Windows share) untuk cetak struk langsung.
     */
    'printer_name' => env('POS_PRINTER_NAME', 'POS-PRINTER'),
];
