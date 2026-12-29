# Konsinyasi (barang titipan)

Supplier, baik anggota maupun bukan, menitipkan barang untuk dijual di toko koperasi. Barangnya tetap milik penitip, dan penitip hanya dibayar untuk yang terjual setelah sisanya dihitung.

Sumber: PRD *Konsinyasi* (rev 167) dan arahan PM, termasuk revisi 2026-12-29 (supplier, bagi hasil, barang titipan di menu Produk). **Status:** tahap 1 (kasir toko) selesai dibuat. Belum termasuk: aplikasi anggota, notifikasi WhatsApp, penjualan titipan di toko daring.

> ⚠️ Baris jurnal bertanda **Usulan** di bawah menunggu persetujuan bendahara.

## Menyalakan

1. `php artisan migrate`. Izin untuk peran bawaan ikut dipasang; penitip lama dipindahkan menjadi supplier yang tertaut ke anggotanya.
2. Super admin (atau dinas yang boleh mengubah data koperasi) membuka **Data Koperasi → Nyalakan Konsinyasi**, satu per satu koperasi.

Koperasi harus punya toko resmi dan akun 1101, 1102, 2101, 2107, 4110, dan 5401. Fitur tidak bisa dimatikan selama masih ada barang titipan, retur yang belum diambil, atau hak yang belum dibayar.

## Menu

- **Produk → Barang Titipan**: mendaftarkan barang, harga, dan bagian penitip. Formulirnya sama dengan barang toko; yang membedakan pilihan *Barang toko (jual putus)* atau *Barang titipan (konsinyasi)*. Jenis dan penitipnya tidak bisa diganti setelah disimpan.
- **Konsinyasi**: titip masuk, hitung sisa, retur, bayar penitip, laporan, dan daftar supplier.

## Alur

```
Daftarkan barang ─► Titip masuk ─► Terjual di kasir ─► Hitung sisa ─► Bayar penitip
 (harga, bagi hasil)  (nota, label)   (hak dikunci)     │
                                                        └─► Retur Konsinyasi ─► diambil / dikeluarkan
```

| Kejadian | Jurnal (draft) |
|---|---|
| Titip masuk, retur ke penitip | Tidak ada |
| Terjual | D Kas/Bank/Piutang · K 2107 hak penitip · K 4110 bagian koperasi |
| Hilang atau rusak karena toko | D 5401 · K 2107 (**Usulan**) |
| Kelebihan saat dihitung | D 2107 · K 5401 (**Usulan**) |
| Penitip dibayar | D 2107 · K 1101 Kas, 1102 Bank, atau 2101 Simpanan Sukarela |
| Retur pembeli, pembayaran dibatalkan | Pembalikan jurnalnya |

## Aturan utama

- **Penitip adalah supplier**, perorangan (No. KTP 16 angka) atau badan usaha (NIB 13 angka dan email PIC). Satu barang satu supplier.
- **Tanda Anggota atau Bukan anggota** mengikuti data anggota yang tertaut; hanya perorangan yang bisa anggota: centang *Supplier ini anggota koperasi*, lalu pilih anggotanya. Perorangan yang No. KTP-nya sama dengan anggota aktif ditautkan otomatis. Hanya anggota aktif yang bisa dibayar ke Simpanan Sukarela.
- **Bagi hasil:** isian *Harga jual*, *Bagian penitip*, dan *Bagian koperasi* saling melengkapi; cukup isi dua, yang satu lagi terhitung. Bila harga jual sudah terisi, mengubah salah satu bagian menyesuaikan bagian yang lain. Yang disimpan tetap harga jual dan bagian penitip. Kesepakatan komisi lama tetap berlaku sampai harganya diubah, dan ditampilkan sebagai bagian penitip yang senilai.
- **Hak penitip dikunci saat terjual** dan tidak pernah berkurang karena diskon, harga anggota, atau harga bertingkat. Diskon yang memakan hak itu ditolak, juga di kasir offline.
- **Kedaluwarsa dicatat per titipan.** Yang terdekat dijual dulu; yang lewat tanggal tidak bisa dijual.
- **Hitung sisa sebelum bayar.** Makanan basah tiap hari, makanan kemasan dan hasil tani tiap minggu, kerajinan tiap bulan. Pada akhir periode semua sisa menjadi Retur Konsinyasi. Bila penitip mengambil uang lebih awal, sisanya tetap dijual.
- **Kedaluwarsa dan rusak wajar ditanggung penitip**; hilang atau rusak karena toko diganti koperasi.
- **Barang yang tidak diambil** boleh dikeluarkan setelah 14 hari sejak penitip diberi tahu (hari ke-14 masih boleh diambil); makanan basah setelah toko tutup hari itu.
- **Retur pembeli atas hak yang sudah dibayar** memotong pembayaran berikutnya. Retur sebagian menghasilkan struk pengganti bernomor `…-R1`.
- **Tagihan kredit toko penitip** hanya ditampilkan saat membayar, tidak dipotong.

## Hak akses

| Izin | Peran bawaan |
|---|---|
| `Receive:Consignment`, `Return:Consignment` | Ketua, Wakil Ketua Bidang Usaha, Wakil Ketua Bidang Anggota, Sekretaris |
| `ManageTerms:Consignment` | Ketua, Wakil Ketua Bidang Usaha |
| `Settle:Consignment`, `CancelSettlement:Consignment` | Bendahara |
| `ViewReport:Consignment` | Ketua, Wakil Ketua Bidang Usaha, Bendahara, Ketua Pengawas, Anggota Pengawas |

Bisa disesuaikan di menu Peran, bagian *Piutang anggota dan barang titipan*.

## Letak kode

- Aturan bisnis: `app/Services/Consignment/`, hitungan harga di `app/Support/ConsignmentPricing.php`
- Layar: `app/Filament/Clusters/Konsinyasi/`, `app/Filament/Resources/Consignments/`, `app/Filament/Pages/Consignment/`; barangnya di `app/Filament/Resources/Products/` (`ConsignedProductsTable`, `ConsignedProductForm`)
- Kasir: `app/Livewire/Concerns/SellsConsignedGoods.php`; offline: `public/js/pos-offline-math.js` (harus sama dengan server, dijaga `PosOfflineMathTest`)
- Barang timbangan disimpan dalam **gram**; tampilkan selalu lewat `App\Support\ConsignmentQuantity`
