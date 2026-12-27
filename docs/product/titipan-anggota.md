# Titipan Anggota (konsinyasi)

Anggota menitipkan barang untuk dijual di toko koperasi. Barangnya tetap milik penitip, dan penitip hanya dibayar untuk yang terjual setelah sisanya dihitung.

Sumber: PRD *Konsinyasi* (rev 167) dan arahan PM. **Status:** tahap 1 (kasir toko) selesai dibuat. Belum termasuk: aplikasi anggota, notifikasi WhatsApp, penjualan titipan di toko daring.

> ⚠️ Baris jurnal bertanda **Usulan** di bawah menunggu persetujuan bendahara.

## Menyalakan

1. `php artisan migrate`
2. `php artisan db:seed --class=ConsignmentPermissionSeeder`
3. Super admin (atau dinas yang boleh mengubah data koperasi) membuka **Data Koperasi → Nyalakan Titipan Anggota**, satu per satu koperasi.

Koperasi harus punya toko resmi dan akun 1101, 1102, 2101, 2107, 4110, dan 5401. Fitur tidak bisa dimatikan selama masih ada barang titipan, retur yang belum diambil, atau hak yang belum dibayar.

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

- **Penitip harus anggota aktif.** UMKM mitra didaftarkan sebagai anggota dulu.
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

Bisa disesuaikan di menu Peran, bagian *Piutang anggota dan titipan anggota*.

## Letak kode

- Aturan bisnis: `app/Services/Consignment/`, hitungan harga di `app/Support/ConsignmentPricing.php`
- Layar: `app/Filament/Clusters/TitipanAnggota/`, `app/Filament/Resources/Consignments/`, `app/Filament/Pages/Consignment/`
- Kasir: `app/Livewire/Concerns/SellsConsignedGoods.php`; offline: `public/js/pos-offline-math.js` (harus sama dengan server, dijaga `PosOfflineMathTest`)
- Barang timbangan disimpan dalam **gram**; tampilkan selalu lewat `App\Support\ConsignmentQuantity`
