# UAT Multi Satuan POS (Master Produk -> Pembelian -> Transaksi)

Dokumen ini dipakai untuk UAT bertahap fitur multi satuan, dari setup data master sampai transaksi POS.

## Tujuan UAT

- Memastikan produk single-unit dan multi-unit sama-sama bisa dipakai.
- Memastikan konversi `conversion_factor` berjalan benar saat stok berkurang.
- Memastikan tier harga grosir aktif saat qty memenuhi syarat.
- Memastikan snapshot unit transaksi tersimpan (`product_unit_id`, `unit_label`, `conversion_factor`).
- Memastikan hasil akhir sesuai ekspektasi bisnis user kasir dan admin.

## Prasyarat

- Sudah login ke panel koperasi UAT.
- Ada 1 toko official aktif.
- Menu berikut bisa diakses: `Produk`, `Inventory`, `POS`.
- Metode pembayaran `Tunai` aktif.
- Gunakan data uji terpisah (jangan campur data produksi).

## Data Master Minimum

### 1) Toko

- Nama: `Toko Utama UAT`
- `is_official = true`
- `is_active = true`

### 2) Kategori

- `Sembako`
- `Minuman`

### 3) Metode Pembayaran

- `Tunai` (`code = CASH`, `type = cash`, aktif)

## Data Produk Sample

Gunakan 3 produk saja agar sederhana namun mencakup semua skenario.

### Produk A (Single Unit - Baseline)

- Nama: `Gula Pasir 1kg`
- SKU: `UAT-GULA-01`
- Tipe: `Sembako`
- Kategori: `Sembako`
- Satuan dasar: `pcs`
- Harga beli: `12000`
- Harga jual: `15000`
- `Gunakan Multi Satuan? = OFF`

Expected:
- Tidak perlu isi tab `Satuan & Harga`.
- Sistem auto membuat 1 satuan default (`Pcs`, factor 1).

### Produk B (Multi Unit + Tier)

- Nama: `Air Mineral 600ml`
- SKU: `UAT-AIR-01`
- Tipe: `Sembako`
- Kategori: `Minuman`
- Satuan dasar: `pcs`
- Harga beli: `2000`
- Harga jual dasar: `4000`
- `Gunakan Multi Satuan? = ON`

Isi tab `Satuan & Harga`:

1. Satuan `Pcs`
   - label: `Pcs`
   - unit: `pcs`
   - conversion_factor: `1`
   - selling_price: `4000`
   - is_default: ON
   - is_active: ON

2. Satuan `Dus (24 Pcs)`
   - label: `Dus (24 Pcs)`
   - unit: `dus`
   - conversion_factor: `24`
   - selling_price: `84000`
   - is_default: OFF
   - is_active: ON

Tier di satuan `Dus (24 Pcs)`:
- min_quantity: `2`
- price: `80000`

### Produk C (Negative Stock Test)

- Nama: `Teh Celup 25s`
- SKU: `UAT-TEH-01`
- Tipe: `Sembako`
- Kategori: `Minuman`
- Satuan dasar: `pcs`
- Harga beli: `7000`
- Harga jual dasar: `12000`
- `Gunakan Multi Satuan? = ON`

Isi tab `Satuan & Harga`:

1. `Pcs` -> factor `1`, price `12000`, default ON
2. `Box (10 Pcs)` -> factor `10`, price `110000`, default OFF

## Input Pembelian Stok (Inventory In)

Masuk ke menu `Inventory` -> tipe `Masuk`.

### Transaksi In #1

- Produk A (`UAT-GULA-01`): qty `100`, cost `12000`
- Produk B (`UAT-AIR-01`): qty `48`, cost `2000`
- Produk C (`UAT-TEH-01`): qty `5`, cost `7000`

### Transaksi In #2 (Layer FIFO tambahan untuk Produk B)

- Produk B (`UAT-AIR-01`): qty `24`, cost `2500`

Expected stok setelah pembelian:

- Produk A = `100`
- Produk B = `72` (48 + 24)
- Produk C = `5`

## Skenario UAT POS

## S1 - Baseline Single Unit

Langkah:
1. Buka POS.
2. Tambahkan Produk A (`UAT-GULA-01`) 2 pcs.

Expected:
- Masuk 1 baris item.
- Harga per unit `15000`.
- Tidak ada isu pemilihan satuan.

## S2 - Tampil Tombol Multi Satuan

Langkah:
1. Cari Produk B (`UAT-AIR-01`) di grid POS.

Expected:
- Tombol satuan terlihat: `Pcs` dan `Dus (24 Pcs)`.

## S3 - Tambah Produk B dengan Satuan Pcs

Langkah:
1. Klik tombol `Pcs` untuk Produk B.

Expected:
- Item masuk dengan harga `4000`.
- `conversion_factor` item = `1`.

## S4 - Tambah Produk B dengan Satuan Dus

Langkah:
1. Klik tombol `Dus (24 Pcs)` untuk Produk B.

Expected:
- Item dus jadi baris terpisah dari baris pcs.
- Harga unit dus `84000`.
- `conversion_factor` item = `24`.

## S5 - Tier Grosir Aktif

Langkah:
1. Pada baris Produk B satuan dus, naikkan qty menjadi 2.

Expected:
- Harga unit dus berubah dari `84000` ke `80000`.

## S6 - Validasi Stok Berbasis Base Unit

Data awal Produk B: stok 72 base unit.

Langkah:
1. Coba order 3 dus (3 x 24 = 72) -> harus boleh.
2. Tambah 1 pcs lagi -> harus ditolak stok.

Expected:
- Validasi stok menghitung base unit, bukan qty tampilan.

## S7 - Checkout POS + Snapshot Unit

Langkah:
1. Checkout item Produk B satuan dus qty 1.
2. Bayar tunai pas.

Expected:
- Stok Produk B berkurang `24`.
- Tabel `pos_transaction_details` terisi:
  - `product_unit_id` tidak null
  - `unit_label = Dus (24 Pcs)`
  - `conversion_factor = 24`
  - `quantity = 1`

## S8 - Negative Test Produk C (Stok Tipis)

Data Produk C stok 5 base unit.

Langkah:
1. Coba jual 1 box (`10` base unit).

Expected:
- Ditolak karena stok tidak cukup.

## SQL Verifikasi (Opsional)

Gunakan query berikut untuk cek snapshot unit transaksi POS terbaru:

```sql
SELECT
  id,
  pos_transaction_id,
  product_id,
  product_unit_id,
  unit_label,
  conversion_factor,
  quantity,
  unit_price,
  subtotal
FROM pos_transaction_details
ORDER BY id DESC
LIMIT 20;
```

## Checklist UAT (PASS/FAIL)

- [ ] Produk single-unit bisa disimpan tanpa isi tab `Satuan & Harga`.
- [ ] Produk multi-unit menampilkan tombol satuan di POS.
- [ ] Item produk sama dengan satuan beda menjadi baris terpisah.
- [ ] Tier grosir aktif otomatis saat qty memenuhi syarat.
- [ ] Validasi stok memakai base unit (`qty * conversion_factor`).
- [ ] Checkout POS menyimpan snapshot unit di detail transaksi.
- [ ] Stok berkurang sesuai konversi base unit.
- [ ] Negative test stok tipis tertolak sesuai ekspektasi.

## Catatan Bug UAT

Gunakan template ini saat menemukan issue:

- Waktu:
- User:
- Skenario:
- Data input:
- Hasil aktual:
- Hasil seharusnya:
- Screenshot/video:
- Severity:

