<?php

return [
    /**
     * Batas stok "hampir habis" (unit) untuk peringatan di POS dan penanda produk.
     */
    'low_stock_threshold' => (int) env('POS_LOW_STOCK_THRESHOLD', 5),

    /**
     * Nama printer thermal (Windows share) untuk cetak struk langsung.
     */
    'printer_name' => env('POS_PRINTER_NAME', 'POS-PRINTER'),
];
