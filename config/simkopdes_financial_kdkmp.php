<?php

/*
|--------------------------------------------------------------------------
| Template Laporan Keuangan SIMKOPDES (standar KDKMP)
|--------------------------------------------------------------------------
|
| CATATAN SUMBER DATA: Sejak pemetaan dipindah ke database, file ini berperan
| sebagai (1) sumber SEED awal — diimpor oleh SimkopdesFinancialAccountSeeder
| ke tabel `simkopdes_financial_accounts` & `simkopdes_financial_account_mappings`,
| dan (2) FALLBACK bila tabel template masih kosong. Pemetaan harian dikelola
| superadmin lewat UI (Integrasi SIMKOPDES → Pemetaan Laporan Keuangan), bukan
| dengan mengedit file ini. Jalankan ulang seeder hanya untuk menyetel ulang
| pemetaan global default sesuai file ini (override per koperasi tidak terhapus).
|
| Struktur tetap sesuai dokumentasi SIMKOPDES §7 (sakkdmp). Urutan, kode,
| dan nama akun WAJIB sama persis dengan template pusat.
|
| Setiap baris:
| - 'code'    : kode akun SIMKOPDES (BUKAN kode COA KDMP)
| - 'name'    : nama akun sesuai template SIMKOPDES
| - 'section' : 'bs' (posisi keuangan / saldo kumulatif s.d. tanggal akhir)
|               'is' (laba rugi / mutasi sepanjang periode, exclude jurnal closing)
| - 'amount'  : true bila baris membawa field "amount" (baris nilai),
|               false bila baris header/kelompok (tanpa "amount")
| - 'normal'  : sisi normal nilai positif untuk baris ini ('debit'/'credit').
|               Dipakai untuk roll-up: amount = normal=='debit'
|               ? (debit - kredit) : (kredit - debit), dijumlah lintas akun KDMP.
| - 'map'     : daftar kode COA KDMP yang dijumlahkan ke baris ini.
|               Kosong = belum dipetakan / tidak ada padanan → amount 0.
|
| CATATAN: pemetaan COA KDMP → SIMKOPDES di bawah adalah asumsi terbaik dan
| PERLU divalidasi tim akuntansi/koperasi. Sektor SIMKOPDES (Sembako, Apotek,
| Klinik Desa, Sarana Logistik, Gudangan) tidak selalu 1:1 dengan sektor KDMP
| (Gerai, Pertanian, Perikanan, Perkebunan). Sesuaikan array 'map' sesuai
| kebijakan koperasi tanpa mengubah struktur template.
|
*/

return [
    'laporan_posisi_keuangan_kdkmp' => [
        ['code' => '1000', 'name' => 'ASET', 'section' => 'bs', 'amount' => false],
        ['code' => '1101', 'name' => 'Kas dan Setara Kas', 'section' => 'bs', 'amount' => true, 'normal' => 'debit', 'map' => ['1101']],
        ['code' => '1102', 'name' => 'Giro', 'section' => 'bs', 'amount' => true, 'normal' => 'debit', 'map' => ['1102']],
        ['code' => '1103', 'name' => 'Deposito', 'section' => 'bs', 'amount' => true, 'normal' => 'debit', 'map' => []],
        ['code' => '1200', 'name' => 'Piutang Usaha', 'section' => 'bs', 'amount' => false],
        ['code' => '1201', 'name' => 'Sembako', 'section' => 'bs', 'amount' => true, 'normal' => 'debit', 'map' => ['1103']],
        ['code' => '1202', 'name' => 'Apotek/ Obat Murah', 'section' => 'bs', 'amount' => true, 'normal' => 'debit', 'map' => []],
        ['code' => '1203', 'name' => 'Klinik Desa', 'section' => 'bs', 'amount' => true, 'normal' => 'debit', 'map' => []],
        ['code' => '1204', 'name' => 'Sarana Logistik', 'section' => 'bs', 'amount' => true, 'normal' => 'debit', 'map' => []],
        ['code' => '1205', 'name' => 'Gudangan (cold storage)', 'section' => 'bs', 'amount' => true, 'normal' => 'debit', 'map' => []],
        ['code' => '1206', 'name' => 'Simpan Pinjam', 'section' => 'bs', 'amount' => true, 'normal' => 'debit', 'map' => ['1108', '1109']],
        ['code' => '1207', 'name' => 'Penyisihan Piutang Usaha', 'section' => 'bs', 'amount' => true, 'normal' => 'credit', 'map' => ['1110']],
        ['code' => '1208', 'name' => 'Usaha Lainnya', 'section' => 'bs', 'amount' => true, 'normal' => 'debit', 'map' => ['1104', '1105', '1106']],
        ['code' => '1301', 'name' => 'Piutang Lainnya', 'section' => 'bs', 'amount' => true, 'normal' => 'debit', 'map' => ['1107']],
        ['code' => '1400', 'name' => 'Investasi', 'section' => 'bs', 'amount' => true, 'normal' => 'debit', 'map' => ['1116', '1117']],
        ['code' => '1500', 'name' => 'Persediaan', 'section' => 'bs', 'amount' => false],
        ['code' => '1501', 'name' => 'Sembako', 'section' => 'bs', 'amount' => true, 'normal' => 'debit', 'map' => ['1111']],
        ['code' => '1502', 'name' => 'Apotek/ Obat Murah', 'section' => 'bs', 'amount' => true, 'normal' => 'debit', 'map' => []],
        ['code' => '1503', 'name' => 'Klinik Desa', 'section' => 'bs', 'amount' => true, 'normal' => 'debit', 'map' => []],
        ['code' => '1504', 'name' => 'Sarana Logistik', 'section' => 'bs', 'amount' => true, 'normal' => 'debit', 'map' => []],
        ['code' => '1505', 'name' => 'Gudangan (cold storage)', 'section' => 'bs', 'amount' => true, 'normal' => 'debit', 'map' => []],
        ['code' => '1506', 'name' => 'Usaha Lainnya', 'section' => 'bs', 'amount' => true, 'normal' => 'debit', 'map' => ['1112', '1113', '1114', '1115']],
        ['code' => '1507', 'name' => 'Beban dibayar di muka', 'section' => 'bs', 'amount' => true, 'normal' => 'debit', 'map' => ['1119']],
        ['code' => '1600', 'name' => 'Aset Tetap', 'section' => 'bs', 'amount' => false],
        ['code' => '1601', 'name' => 'Kendaraan', 'section' => 'bs', 'amount' => true, 'normal' => 'debit', 'map' => ['1205']],
        ['code' => '1602', 'name' => 'Tanah dan Bangunan', 'section' => 'bs', 'amount' => true, 'normal' => 'debit', 'map' => ['1207', '1209']],
        ['code' => '1603', 'name' => 'Mesin/Peralatan', 'section' => 'bs', 'amount' => true, 'normal' => 'debit', 'map' => ['1201', '1203']],
        ['code' => '1604', 'name' => 'Akumulasi Penyusutan', 'section' => 'bs', 'amount' => true, 'normal' => 'credit', 'map' => ['1202', '1204', '1206', '1208', '1211']],
        ['code' => '1605', 'name' => 'Aset takberwujud', 'section' => 'bs', 'amount' => true, 'normal' => 'debit', 'map' => ['1301']],
        ['code' => '1606', 'name' => 'Akumulasi amortisasi', 'section' => 'bs', 'amount' => true, 'normal' => 'credit', 'map' => ['1302']],
        ['code' => '1607', 'name' => 'Aset lain', 'section' => 'bs', 'amount' => true, 'normal' => 'debit', 'map' => ['1210']],
        ['code' => '2000', 'name' => 'LIABILITAS', 'section' => 'bs', 'amount' => true, 'normal' => 'credit', 'map' => []],
        ['code' => '2100', 'name' => 'Utang Lancar', 'section' => 'bs', 'amount' => false],
        ['code' => '2101', 'name' => 'Utang Usaha', 'section' => 'bs', 'amount' => false],
        ['code' => '2102', 'name' => 'Sembako', 'section' => 'bs', 'amount' => true, 'normal' => 'credit', 'map' => ['2102']],
        ['code' => '2103', 'name' => 'Apotek/ Obat Murah', 'section' => 'bs', 'amount' => true, 'normal' => 'credit', 'map' => []],
        ['code' => '2104', 'name' => 'Klinik Desa', 'section' => 'bs', 'amount' => true, 'normal' => 'credit', 'map' => []],
        ['code' => '2105', 'name' => 'Sarana Logistik', 'section' => 'bs', 'amount' => true, 'normal' => 'credit', 'map' => []],
        ['code' => '2106', 'name' => 'Gudangan (cold storage)', 'section' => 'bs', 'amount' => true, 'normal' => 'credit', 'map' => []],
        ['code' => '2107', 'name' => 'Simpanan Anggota', 'section' => 'bs', 'amount' => true, 'normal' => 'credit', 'map' => ['2101']],
        ['code' => '2108', 'name' => 'Usaha Lainnya', 'section' => 'bs', 'amount' => true, 'normal' => 'credit', 'map' => ['2103', '2104', '2105']],
        ['code' => '2109', 'name' => 'Utang Lancar Lainnya', 'section' => 'bs', 'amount' => true, 'normal' => 'credit', 'map' => ['2106', '2107', '2108', '2109', '2111', '2112', '2113', '2114', '2115', '2116']],
        ['code' => '2200', 'name' => 'Utang Jangka Panjang', 'section' => 'bs', 'amount' => false],
        ['code' => '2209', 'name' => 'Utang Bank', 'section' => 'bs', 'amount' => true, 'normal' => 'credit', 'map' => ['2203']],
        ['code' => '2210', 'name' => 'Utang Pajak', 'section' => 'bs', 'amount' => true, 'normal' => 'credit', 'map' => ['2110']],
        ['code' => '2211', 'name' => 'Utang pihak ketiga', 'section' => 'bs', 'amount' => true, 'normal' => 'credit', 'map' => []],
        ['code' => '2212', 'name' => 'Liabilitas imbalan kerja', 'section' => 'bs', 'amount' => true, 'normal' => 'credit', 'map' => ['2204']],
        ['code' => '2213', 'name' => 'Modal Penyertaan (pihak ketiga)', 'section' => 'bs', 'amount' => true, 'normal' => 'credit', 'map' => ['2206']],
        ['code' => '2214', 'name' => 'Liabilitas lain', 'section' => 'bs', 'amount' => true, 'normal' => 'credit', 'map' => ['2201', '2202', '2205']],
        ['code' => '3000', 'name' => 'EKUITAS', 'section' => 'bs', 'amount' => false],
        ['code' => '3101', 'name' => 'Simpanan Pokok', 'section' => 'bs', 'amount' => true, 'normal' => 'credit', 'map' => ['3101']],
        ['code' => '3102', 'name' => 'Simpanan Wajib', 'section' => 'bs', 'amount' => true, 'normal' => 'credit', 'map' => ['3102']],
        ['code' => '3103', 'name' => 'Dana Cadangan', 'section' => 'bs', 'amount' => true, 'normal' => 'credit', 'map' => ['3104', '3105']],
        ['code' => '3104', 'name' => 'Hibah', 'section' => 'bs', 'amount' => true, 'normal' => 'credit', 'map' => ['3103']],
        ['code' => '3105', 'name' => 'SHU Sebelumnya', 'section' => 'bs', 'amount' => true, 'normal' => 'credit', 'map' => []],
        ['code' => '3106', 'name' => 'SHU Tahun berjalan', 'section' => 'bs', 'amount' => true, 'normal' => 'credit', 'map' => ['3106']],
        ['code' => '3107', 'name' => 'Ekuitas lain', 'section' => 'bs', 'amount' => true, 'normal' => 'credit', 'map' => ['3107', '3108']],
    ],

    'laporan_laba_rugi_kdkmp' => [
        ['code' => '4000', 'name' => 'PENDAPATAN', 'section' => 'is', 'amount' => false],
        ['code' => '4100', 'name' => 'PENDAPATAN PARTISIPASI ANGGOTA', 'section' => 'is', 'amount' => false],
        ['code' => '4110', 'name' => 'Pendapatan Operasional Sembako', 'section' => 'is', 'amount' => false],
        ['code' => '4111', 'name' => 'Pendapatan', 'section' => 'is', 'amount' => true, 'normal' => 'credit', 'map' => ['4101']],
        ['code' => '4112', 'name' => 'Pendapatan Lain-Lain', 'section' => 'is', 'amount' => true, 'normal' => 'credit', 'map' => []],
        ['code' => '4113', 'name' => 'HPP Sembako', 'section' => 'is', 'amount' => true, 'normal' => 'debit', 'map' => ['5101']],
        ['code' => '4120', 'name' => 'Pendapatan Operasional Apotek Desa', 'section' => 'is', 'amount' => false],
        ['code' => '4121', 'name' => 'Pendapatan', 'section' => 'is', 'amount' => true, 'normal' => 'credit', 'map' => []],
        ['code' => '4122', 'name' => 'Pendapatan Lain-Lain', 'section' => 'is', 'amount' => true, 'normal' => 'credit', 'map' => []],
        ['code' => '4123', 'name' => 'HPP Apotek/ Obat Murah', 'section' => 'is', 'amount' => true, 'normal' => 'debit', 'map' => []],
        ['code' => '4130', 'name' => 'Pendapatan Operasional Klinik Desa', 'section' => 'is', 'amount' => false],
        ['code' => '4131', 'name' => 'Pendapatan', 'section' => 'is', 'amount' => true, 'normal' => 'credit', 'map' => []],
        ['code' => '4132', 'name' => 'Pendapatan Lain-Lain', 'section' => 'is', 'amount' => true, 'normal' => 'credit', 'map' => []],
        ['code' => '4133', 'name' => 'HPP Klinik Desa', 'section' => 'is', 'amount' => true, 'normal' => 'debit', 'map' => []],
        ['code' => '4140', 'name' => 'Pendapatan Operasional Logistik', 'section' => 'is', 'amount' => false],
        ['code' => '4141', 'name' => 'Pendapatan', 'section' => 'is', 'amount' => true, 'normal' => 'credit', 'map' => []],
        ['code' => '4142', 'name' => 'Pendapatan Lain-Lain', 'section' => 'is', 'amount' => true, 'normal' => 'credit', 'map' => []],
        ['code' => '4143', 'name' => 'HPP Sarana Logistik', 'section' => 'is', 'amount' => true, 'normal' => 'debit', 'map' => []],
        ['code' => '4150', 'name' => 'Pendapatan Operasional Pergudangan/Storage', 'section' => 'is', 'amount' => false],
        ['code' => '4151', 'name' => 'Pendapatan', 'section' => 'is', 'amount' => true, 'normal' => 'credit', 'map' => []],
        ['code' => '4152', 'name' => 'Pendapatan Lain-Lain', 'section' => 'is', 'amount' => true, 'normal' => 'credit', 'map' => []],
        ['code' => '4153', 'name' => 'HPP Gudangan (cold storage)', 'section' => 'is', 'amount' => true, 'normal' => 'debit', 'map' => []],
        ['code' => '4154', 'name' => 'Pendapatan Operasional Usaha Lainnya', 'section' => 'is', 'amount' => false],
        ['code' => '4155', 'name' => 'Pendapatan', 'section' => 'is', 'amount' => true, 'normal' => 'credit', 'map' => ['4103', '4105', '4107']],
        ['code' => '4156', 'name' => 'Pendapatan Lain-Lain', 'section' => 'is', 'amount' => true, 'normal' => 'credit', 'map' => ['4110']],
        ['code' => '4157', 'name' => 'HPP Usaha Lainnya', 'section' => 'is', 'amount' => true, 'normal' => 'debit', 'map' => ['5102', '5103', '5104', '5105']],
        ['code' => '4160', 'name' => 'Pendapatan Operasional Simpan Pinjam', 'section' => 'is', 'amount' => false],
        ['code' => '4161', 'name' => 'Pendapatan', 'section' => 'is', 'amount' => true, 'normal' => 'credit', 'map' => ['4109']],
        ['code' => '4162', 'name' => 'Pendapatan Lain-Lain', 'section' => 'is', 'amount' => true, 'normal' => 'credit', 'map' => []],
        ['code' => '4200', 'name' => 'PENDAPATAN PARTISIPASI NON ANGGOTA', 'section' => 'is', 'amount' => false],
        ['code' => '4210', 'name' => 'Pendapatan Operasional Sembako', 'section' => 'is', 'amount' => false],
        ['code' => '4211', 'name' => 'Pendapatan', 'section' => 'is', 'amount' => true, 'normal' => 'credit', 'map' => ['4102']],
        ['code' => '4212', 'name' => 'Pendapatan Lain-Lain', 'section' => 'is', 'amount' => true, 'normal' => 'credit', 'map' => []],
        ['code' => '4213', 'name' => 'HPP Sembako', 'section' => 'is', 'amount' => true, 'normal' => 'debit', 'map' => []],
        ['code' => '4214', 'name' => 'Pendapatan Operasional Apotek Desa', 'section' => 'is', 'amount' => false],
        ['code' => '4215', 'name' => 'Pendapatan', 'section' => 'is', 'amount' => true, 'normal' => 'credit', 'map' => []],
        ['code' => '4216', 'name' => 'Pendapatan Lain-Lain', 'section' => 'is', 'amount' => true, 'normal' => 'credit', 'map' => []],
        ['code' => '4217', 'name' => 'HPP Apotek/ Obat Murah', 'section' => 'is', 'amount' => true, 'normal' => 'debit', 'map' => []],
        ['code' => '4218', 'name' => 'Pendapatan Operasional Klinik Desa', 'section' => 'is', 'amount' => false],
        ['code' => '4219', 'name' => 'Pendapatan', 'section' => 'is', 'amount' => true, 'normal' => 'credit', 'map' => []],
        ['code' => '4220', 'name' => 'Pendapatan Lain-Lain', 'section' => 'is', 'amount' => true, 'normal' => 'credit', 'map' => []],
        ['code' => '4221', 'name' => 'HPP Klinik Desa', 'section' => 'is', 'amount' => true, 'normal' => 'debit', 'map' => []],
        ['code' => '4222', 'name' => 'Pendapatan Operasional Logistik', 'section' => 'is', 'amount' => false],
        ['code' => '4223', 'name' => 'Pendapatan', 'section' => 'is', 'amount' => true, 'normal' => 'credit', 'map' => []],
        ['code' => '4224', 'name' => 'Pendapatan Lain-Lain', 'section' => 'is', 'amount' => true, 'normal' => 'credit', 'map' => []],
        ['code' => '4225', 'name' => 'HPP Sarana Logistik', 'section' => 'is', 'amount' => true, 'normal' => 'debit', 'map' => []],
        ['code' => '4226', 'name' => 'Pendapatan Operasional Pergudangan/Storage', 'section' => 'is', 'amount' => false],
        ['code' => '4227', 'name' => 'Pendapatan', 'section' => 'is', 'amount' => true, 'normal' => 'credit', 'map' => []],
        ['code' => '4228', 'name' => 'Pendapatan Lain-Lain', 'section' => 'is', 'amount' => true, 'normal' => 'credit', 'map' => []],
        ['code' => '4229', 'name' => 'HPP Gudangan (cold storage)', 'section' => 'is', 'amount' => true, 'normal' => 'debit', 'map' => []],
        ['code' => '4230', 'name' => 'Pendapatan Operasional Usaha Lainnya', 'section' => 'is', 'amount' => false],
        ['code' => '4231', 'name' => 'Pendapatan', 'section' => 'is', 'amount' => true, 'normal' => 'credit', 'map' => ['4104', '4106', '4108']],
        ['code' => '4232', 'name' => 'Pendapatan Lain-Lain', 'section' => 'is', 'amount' => true, 'normal' => 'credit', 'map' => ['4111', '4201', '4202', '4204', '4205']],
        ['code' => '4233', 'name' => 'HPP Usaha Lainnya', 'section' => 'is', 'amount' => true, 'normal' => 'debit', 'map' => []],
        ['code' => '4234', 'name' => 'Hasil investasi', 'section' => 'is', 'amount' => true, 'normal' => 'credit', 'map' => ['4203']],
        ['code' => '6000', 'name' => 'BEBAN', 'section' => 'is', 'amount' => false],
        ['code' => '6100', 'name' => 'Beban Usaha', 'section' => 'is', 'amount' => false],
        ['code' => '6101', 'name' => 'Beban Usaha Sembako', 'section' => 'is', 'amount' => true, 'normal' => 'debit', 'map' => []],
        ['code' => '6102', 'name' => 'Beban Usaha Apotek/ Obat Murah', 'section' => 'is', 'amount' => true, 'normal' => 'debit', 'map' => []],
        ['code' => '6103', 'name' => 'Beban Usaha Klinik Desa', 'section' => 'is', 'amount' => true, 'normal' => 'debit', 'map' => []],
        ['code' => '6104', 'name' => 'Beban Usaha Sarana Logistik', 'section' => 'is', 'amount' => true, 'normal' => 'debit', 'map' => []],
        ['code' => '6105', 'name' => 'Beban Usaha Gudangan (cold storage)', 'section' => 'is', 'amount' => true, 'normal' => 'debit', 'map' => []],
        ['code' => '6107', 'name' => 'Beban Usaha Simpan Pinjam', 'section' => 'is', 'amount' => true, 'normal' => 'debit', 'map' => ['5201', '5202']],
        ['code' => '6108', 'name' => 'Beban Usaha Lainnya', 'section' => 'is', 'amount' => true, 'normal' => 'debit', 'map' => ['5223', '5224']],
        ['code' => '6201', 'name' => 'Beban Kepegawaian', 'section' => 'is', 'amount' => true, 'normal' => 'debit', 'map' => ['5204']],
        ['code' => '6202', 'name' => 'Beban Administrasi dan umum', 'section' => 'is', 'amount' => true, 'normal' => 'debit', 'map' => ['5205', '5206', '5207', '5208', '5209', '5211', '5212', '5213', '5222']],
        ['code' => '6203', 'name' => 'Beban penyusutan dan amortisasi', 'section' => 'is', 'amount' => true, 'normal' => 'debit', 'map' => ['5216', '5217', '5218', '5219', '5220', '5221']],
        ['code' => '6204', 'name' => 'Beban Ops. Lain-Lain', 'section' => 'is', 'amount' => true, 'normal' => 'debit', 'map' => ['5214', '5215']],
        ['code' => '6205', 'name' => 'Beban Perkoperasian', 'section' => 'is', 'amount' => false],
        ['code' => '6206', 'name' => 'Beban Gaji Pengurus/Pengawas', 'section' => 'is', 'amount' => true, 'normal' => 'debit', 'map' => ['5301']],
        ['code' => '6207', 'name' => 'Beban Rapat Anggota', 'section' => 'is', 'amount' => true, 'normal' => 'debit', 'map' => ['5303']],
        ['code' => '6208', 'name' => 'Beban Pelatihan', 'section' => 'is', 'amount' => true, 'normal' => 'debit', 'map' => ['5302']],
        ['code' => '6209', 'name' => 'Beban Non Operasional', 'section' => 'is', 'amount' => false],
        ['code' => '6210', 'name' => 'Beban Bunga Pinjaman', 'section' => 'is', 'amount' => true, 'normal' => 'debit', 'map' => ['5203']],
        ['code' => '6211', 'name' => 'Beban Beban Non Ops. Lain-Lain', 'section' => 'is', 'amount' => true, 'normal' => 'debit', 'map' => ['5401']],
        ['code' => '9991', 'name' => 'Beban Pajak Penghasilan', 'section' => 'is', 'amount' => true, 'normal' => 'debit', 'map' => ['5210']],
        ['code' => '9992', 'name' => 'Penghasilan Komprehensif Lain', 'section' => 'is', 'amount' => true, 'normal' => 'credit', 'map' => []],
    ],
];
