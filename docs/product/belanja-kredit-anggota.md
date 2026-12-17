# Belanja Kredit Anggota (Fase 1, 2, dan 3)

Anggota berbelanja di kasir dan membayar belakangan, dalam batas limit yang ditetapkan koperasi.

Sumber: PRD *Handoff: belanja kredit anggota* (17 Des 2026).

**Status:** fase 1, 2 (potong simpanan sukarela), dan 3 (potong gaji) sudah diimplementasikan. Fase 3 memakai usulan A10 (ekspor daftar tagihan, impor hasil potongan) karena pemberi kerja dan format datanya belum diputuskan; bila pengurus memilih cara lain, ubah `MemberCreditPayrollService`.

> ⚠️ Kolom **Keputusan** di PRD masih kosong. Implementasi ini memakai **usulan** PRD (A1–A13). Bila pengurus atau bendahara memutuskan lain, lihat [Titik penyesuaian](#titik-penyesuaian).

---

## Alur singkat

```
Kasir pilih anggota ─► metode "Kredit anggota" ─► cek limit (server, baris anggota dikunci)
        │                                              │
        │                               cukup ─────────┴───────── tidak cukup
        │                                 │                            │
        │                         Tagihan terbuka              Ditolak, atau disetujui
        │                         (jatuh tempo tgl tetap       pengurus toko dengan alasan
        │                          bulan berikutnya)
        │                                 │
        │            ┌────────────────────┼─────────────────────┐
        │       lewat jatuh tempo     dibayar (tertua dulu)   keputusan pengurus
        │            ▼                    ▼                     ▼
        │        Menunggak  ──dibayar──►  Lunas             Dihapus buku (bendahara)
        │
        └─ Retur ─► tagihan dibatalkan, stok & limit kembali;
                    bila sudah dibayar sebagian, kelebihan dipakai untuk tagihan lain
                    atau dikembalikan tunai dari laci shift
```

| Kejadian | Tagihan | Kas shift | Jurnal (draft) |
|---|---|---|---|
| Belanja kredit | Tagihan baru, sisa limit berkurang | Tetap | D 1103 Piutang · K 4101 Penjualan, ditambah HPP/Persediaan |
| Pelunasan tunai | Berkurang, tagihan tertua dulu | **Bertambah** | D 1101 Kas · K 1103 |
| Pelunasan transfer | Menunggu konfirmasi, berkurang setelah dikonfirmasi | Tetap | D 1102 Bank · K 1103 |
| Retur, belum dibayar | Dibatalkan | Tetap | Kebalikan jurnal belanja, **bertanggal hari retur** |
| Retur, sudah dibayar sebagian | Dibatalkan; kelebihan bayar dikembalikan | Berkurang | Pembalikan belanja + D 1103 · K 1101 |
| Pembayaran dibatalkan (salah input) | Sisa tagihan kembali, jejak tetap ada | Dikoreksi | Pembalikan jurnal pelunasan |
| Hapus buku | Status *Dihapus buku* | Tetap | D akun beban pilihan bendahara · K 1103 |
| **Fase 2** Potong simpanan sukarela | Berkurang, tertua dulu | **Tetap** (tidak ada uang tunai) | D 2101 Simpanan Sukarela · K 1103 |
| **Fase 2** Pembatalan potong simpanan | Sisa tagihan kembali, saldo simpanan dikembalikan | Tetap | Pembalikan jurnal potong simpanan |
| **Fase 3** Hasil potong gaji diimpor | Berkurang, tertua dulu | **Tetap** | D 1102 Bank · K 1103 |
| **Fase 2** Retur setelah dibayar potong simpanan | Tagihan dibatalkan; kelebihan **kembali ke Simpanan Sukarela**, bukan tunai | Tetap | D 1103 · K 2101 |

Toko pertanian (`logistik`, `hasil_pertanian`) memakai akun piutang **1104**, serta akun penjualan dan persediaan pertanian.

---

## Alur fase 2: potong simpanan sukarela

```
Pengurus catat persetujuan tertulis anggota ─► (opsional) atur saldo minimal yang disisakan
                  │
Terima pelunasan, metode "Potong simpanan sukarela"
                  │
   ada persetujuan aktif? ──tidak──► ditolak
                  │ ya
   saldo − jumlah ≥ saldo minimal? ──tidak──► ditolak (pesan menyebut batas maksimal)
                  │ ya
   rekening dikunci, saldo berkurang, tagihan tertua berkurang, jurnal D 2101 / K 1103
```

- **Persetujuan tertulis (A8):** berkas fisik disimpan koperasi; aplikasi mencatat nomor/keterangan dokumennya, tanggal, dan pencatatnya. Hanya satu persetujuan aktif per anggota; persetujuan baru menggantikan yang lama. Pencabutan butuh alasan dan hanya berlaku untuk potongan berikutnya.
- **Saldo minimal (A9):** satu angka per koperasi, diatur pengurus lewat tombol **Saldo minimal simpanan** di halaman Limit anggota. Bawaan Rp0.
- Jurnal bawaan transaksi simpanan (Debit Simpanan, Kredit **Kas**) sengaja dilewati untuk potongan ini, karena tidak ada uang keluar. Jurnalnya dibuat oleh `MemberCreditJournalService`.

## Alur fase 3: potong gaji

```
Buat daftar tagihan (pemberi kerja + "jatuh tempo sampai")
        │  hanya tagihan jatuh tempo; anggota yang masih ada di daftar lain yang menunggu hasil dilewati
Unduh daftar Excel ─► kirim ke pemberi kerja ─► pemberi kerja mengisi kolom "Dipotong"
        │
Impor hasil potongan
        │  semua baris diperiksa dulu: nomor anggota ada di daftar, tidak dobel, angka valid,
        │  tidak melebihi yang ditagih dan tidak melebihi sisa tagihan saat ini
        │  ada satu yang salah ─► tidak ada yang dicatat, pesan menyebut barisnya
        ▼
Tiap potongan = pelunasan "Potong gaji" (langsung berlaku, tagihan tertua dulu, jurnal D 1102 / K 1103)
```

- Satu daftar hanya bisa diimpor **sekali**. Daftar yang belum diisi hasilnya boleh dibatalkan (alasan wajib).
- Salah potong dikoreksi dengan **membatalkan pelunasannya** di menu Pelunasan Kredit (izin Bendahara), bukan mengimpor ulang.
- Menu: *Piutang Anggota → Potong gaji*. Izin `ManagePayroll:MemberCredit`, bawaan untuk Bendahara.
- Kolom berkas impor: **Nomor Anggota** dan **Dipotong** (kosong atau 0 = tidak terpotong). Angka boleh `250000` atau `250.000`.

## Cara pakai

1. **Aktifkan metode:** *Pengaturan → Metode Pembayaran → Tambah*, jenis **Kredit anggota (bayar belakangan)**.
2. **Isi limit:** *Toko & Penjualan → Piutang Anggota → Limit anggota*. Limit bisa diubah per anggota atau banyak sekaligus, dan alasan wajib diisi. Limit awal Rp0.
   Untuk potong simpanan, klik **Catat persetujuan potong simpanan** pada anggota yang bersangkutan, dan atur **Saldo minimal simpanan** bila perlu.
3. **Jual:** di kasir, pilih anggota lalu pilih metode **Kredit anggota**. Layar menampilkan limit, terpakai, sisa, dan jatuh tempo. Struk mencetak **KREDIT**, jatuh tempo, dan total piutang.
4. **Terima pelunasan:** lewat tombol **Pelunasan kredit** di kasir (uang tunai masuk laci shift), atau lewat *Piutang Anggota → Terima pelunasan*. Metode: Tunai, Transfer bank, atau **Potong simpanan sukarela**. Bukti pelunasan langsung dicetak.
5. **Pantau:** gunakan *Piutang Anggota* (daftar tagihan dan ringkasan), *Kartu piutang* (riwayat dengan saldo berjalan, bisa diekspor), dan *Umur piutang* (belum jatuh tempo, 1–30, 31–60, >60 hari, bisa diekspor).

## Hak akses

Izin baru ada di *Peran (Shield)*. Seeder [`MemberCreditPermissionSeeder`](../../database/seeders/MemberCreditPermissionSeeder.php) memetakannya ke peran yang ada:

| Izin | Tindakan PRD | Peran bawaan |
|---|---|---|
| `SellOnCredit:MemberCredit` | Menjual kredit dalam limit | Ketua, WK Usaha, WK Anggota, Sekretaris |
| `ApproveOverLimit:MemberCredit` | Menyetujui penjualan lewat limit | Ketua, WK Usaha |
| `ManageLimit:MemberCredit` | Mengatur limit, mencatat/mencabut persetujuan potong simpanan, mengatur saldo minimal | Ketua, WK Usaha |
| `ReceivePayment:MemberCredit` | Menerima pelunasan | Semua peran di atas + Bendahara |
| `CancelPayment:MemberCredit` | Membatalkan pelunasan | Bendahara |
| `WriteOff:MemberCredit` | Menghapus buku piutang | Bendahara |
| `ViewReport:MemberCredit` | Melihat laporan piutang | Ketua, WK Usaha, Bendahara |

Semua pengguna kasir bisa melihat sisa limit saat menjual. Tagihan dan pembayaran tidak punya aksi hapus; keduanya hanya bisa dibatalkan, dengan pelaku, waktu, dan alasan tercatat.

---

## Letak perubahan

### Baru

| Berkas | Isi |
|---|---|
| [`database/migrations/2026_12_17_000002_create_member_credit_tables.php`](../../database/migrations/2026_12_17_000002_create_member_credit_tables.php) | Enum `member_credit`, kolom limit di `members`, tabel `member_receivables`, `member_receivable_payments`, `member_receivable_allocations`, `member_credit_limit_changes` |
| [`app/Services/MemberCreditService.php`](../../app/Services/MemberCreditService.php) | Inti: ringkasan limit, catat belanja kredit, pelunasan (idempoten, tertua dulu), konfirmasi, batal, retur, hapus buku, limit, kartu piutang, penahanan pengunduran diri |
| [`app/Services/MemberCreditJournalService.php`](../../app/Services/MemberCreditJournalService.php) | Jurnal pelunasan, pengembalian, pembatalan, hapus buku |
| [`app/Services/MemberReceivablePaymentReceiptBuilder.php`](../../app/Services/MemberReceivablePaymentReceiptBuilder.php) | Bukti pelunasan untuk printer thermal |
| [`app/Models/MemberReceivable.php`](../../app/Models/MemberReceivable.php), [`MemberReceivablePayment.php`](../../app/Models/MemberReceivablePayment.php), [`MemberReceivableAllocation.php`](../../app/Models/MemberReceivableAllocation.php), [`MemberCreditLimitChange.php`](../../app/Models/MemberCreditLimitChange.php) | Model tagihan, pembayaran, alokasi, jejak limit |
| [`app/Filament/Resources/MemberReceivables/`](../../app/Filament/Resources/MemberReceivables/) | Menu **Piutang Anggota**: daftar tagihan, detail, Limit anggota, Kartu piutang, Umur piutang, aksi Terima pelunasan dan Hapus buku |
| [`app/Filament/Resources/MemberReceivablePayments/`](../../app/Filament/Resources/MemberReceivablePayments/) | Menu **Pelunasan Kredit**: konfirmasi transfer, batal, cetak bukti |
| [`app/Policies/MemberReceivablePolicy.php`](../../app/Policies/MemberReceivablePolicy.php), [`MemberReceivablePaymentPolicy.php`](../../app/Policies/MemberReceivablePaymentPolicy.php) | Aturan akses, dibatasi per koperasi |
| [`app/Exports/MemberCreditSheetExport.php`](../../app/Exports/MemberCreditSheetExport.php) | Ekspor Excel kartu dan umur piutang |
| [`resources/views/filament/member-credit/`](../../resources/views/filament/member-credit/) | Tampilan kartu piutang, daftar tagihan terbuka, dan halaman tabel |
| [`database/seeders/MemberCreditPermissionSeeder.php`](../../database/seeders/MemberCreditPermissionSeeder.php) | Pemetaan izin ke peran |
| [`tests/Feature/MemberCreditTest.php`](../../tests/Feature/MemberCreditTest.php) | Tes kriteria terima fase 1 (17 tes) |
| [`tests/Feature/Filament/MemberCreditPagesTest.php`](../../tests/Feature/Filament/MemberCreditPagesTest.php) | Tes layar panel: tagihan, limit, kartu, umur piutang, pelunasan, isolasi koperasi |

#### Fase 2

| Berkas | Isi |
|---|---|
| [`database/migrations/2026_12_17_000003_add_savings_deduction_to_member_credit.php`](../../database/migrations/2026_12_17_000003_add_savings_deduction_to_member_credit.php) | Kolom `member_credit_min_savings_balance` di `cooperatives`, tabel `member_credit_consents`, kolom `saving_transaction_id` di pelunasan |
| [`app/Models/MemberCreditConsent.php`](../../app/Models/MemberCreditConsent.php) | Persetujuan tertulis potong simpanan (dicabut, tidak dihapus) |
| [`app/Services/MemberCreditService.php`](../../app/Services/MemberCreditService.php) | `deductVoluntarySavings()`, `creditBackToSavings()`, `recordConsent()`, `revokeConsent()`, `minimumSavingsBalance()`, `savingsDeductionInfo()`; pembatalan dan retur mengembalikan saldo |
| [`app/Services/MemberCreditJournalService.php`](../../app/Services/MemberCreditJournalService.php), [`AutoJournalService.php`](../../app/Services/AutoJournalService.php) | Jurnal D 2101 / K 1103; transaksi simpanan bertanda `[MEMBER_CREDIT_OFFSET]` tidak dijurnal sebagai penarikan |
| [`ManageCreditLimits.php`](../../app/Filament/Resources/MemberReceivables/Pages/ManageCreditLimits.php), [`ReceivePaymentAction.php`](../../app/Filament/Resources/MemberReceivables/Actions/ReceivePaymentAction.php) | Aksi persetujuan, saldo minimal, dan info saldo di form pelunasan |
| [`tests/Feature/MemberCreditSavingsTest.php`](../../tests/Feature/MemberCreditSavingsTest.php) | 9 tes fase 2 |

#### Fase 3

| Berkas | Isi |
|---|---|
| [`database/migrations/2026_12_17_000004_create_member_credit_payroll_tables.php`](../../database/migrations/2026_12_17_000004_create_member_credit_payroll_tables.php) | Tabel daftar (`member_credit_payroll_batches`) dan isinya per anggota (`member_credit_payroll_items`) |
| [`app/Models/MemberCreditPayrollBatch.php`](../../app/Models/MemberCreditPayrollBatch.php), [`MemberCreditPayrollItem.php`](../../app/Models/MemberCreditPayrollItem.php) | Model daftar dan isinya |
| [`app/Services/MemberCreditPayrollService.php`](../../app/Services/MemberCreditPayrollService.php) | `createBatch()`, `exportRows()`, `importResults()`, `cancelBatch()` |
| [`app/Imports/MemberCreditPayrollImport.php`](../../app/Imports/MemberCreditPayrollImport.php) | Pembaca berkas hasil potongan |
| [`app/Filament/Resources/MemberReceivables/Pages/ManagePayrollDeductions.php`](../../app/Filament/Resources/MemberReceivables/Pages/ManagePayrollDeductions.php) | Layar daftar, unduh, impor, batalkan |
| [`tests/Feature/MemberCreditPayrollTest.php`](../../tests/Feature/MemberCreditPayrollTest.php) | 9 tes fase 3 |

### Diubah (fase 1)

| Berkas | Perubahan |
|---|---|
| [`app/Livewire/Pos.php`](../../app/Livewire/Pos.php), [`resources/views/livewire/pos.blade.php`](../../resources/views/livewire/pos.blade.php) | Metode kredit hanya untuk anggota yang memenuhi syarat; panel limit; persetujuan lewat limit; kredit tidak dianggap uang masuk; tombol Pelunasan kredit |
| [`app/Services/AutoJournalService.php`](../../app/Services/AutoJournalService.php) | Penjualan kredit didebit ke piutang (1103/1104), tidak ke Kas; pembalikan jurnal kredit bertanggal hari retur |
| [`app/Observers/PosTransactionObserver.php`](../../app/Observers/PosTransactionObserver.php), [`app/Services/PosRefundService.php`](../../app/Services/PosRefundService.php), [`RefundPosTransactionAction.php`](../../app/Filament/Resources/PosTransactions/Actions/RefundPosTransactionAction.php) | Retur, batal, atau hapus membatalkan tagihan; transaksi yang dipulihkan membuka tagihannya lagi; retur tagihan yang sudah dihapus buku ditolak; retur belanja kredit yang sudah dilunasi tunai meminta laci sumber uang |
| [`app/Services/PosShiftService.php`](../../app/Services/PosShiftService.php), [`PosShiftReportBuilder.php`](../../app/Services/PosShiftReportBuilder.php), [`close-shift-summary.blade.php`](../../resources/views/filament/pos/close-shift-summary.blade.php), [`PosShiftInfolist.php`](../../app/Filament/Resources/PosShifts/Schemas/PosShiftInfolist.php) | Rekap tutup kasir memisahkan penjualan kredit dan pelunasan tunai; uang laci menghitung pelunasan tunai dikurangi pengembalian |
| [`app/Services/PosOfflineCatalogBuilder.php`](../../app/Services/PosOfflineCatalogBuilder.php), [`PosOfflineSyncService.php`](../../app/Services/PosOfflineSyncService.php) | Kredit dikecualikan dari katalog offline dan ditolak server |
| [`app/Services/MemberResignationService.php`](../../app/Services/MemberResignationService.php) | Pengunduran diri ditahan selama masih ada tagihan |
| [`app/Services/PosReceiptPayloadBuilder.php`](../../app/Services/PosReceiptPayloadBuilder.php), [`public/js/printer-thermal.js`](../../public/js/printer-thermal.js) | Struk mencetak KREDIT, jatuh tempo, dan total piutang |
| [`app/Models/PaymentMethod.php`](../../app/Models/PaymentMethod.php), [`Member.php`](../../app/Models/Member.php), [`PosTransaction.php`](../../app/Models/PosTransaction.php) | `TYPE_MEMBER_CREDIT`, scope `exceptMemberCredit`, relasi tagihan |
| [`PaymentMethodRepository`](../../app/Repositories/PaymentMethodRepository.php), [`CacheService`](../../app/Services/CacheService.php), pilihan metode di pinjaman dan simpanan | Kredit anggota disembunyikan dari aplikasi anggota, pesanan online, simpanan, dan pinjaman |
| [`PaymentMethodForm`](../../app/Filament/Resources/PaymentMethods/Schemas/PaymentMethodForm.php), [`PaymentMethodsTable`](../../app/Filament/Resources/PaymentMethods/Tables/PaymentMethodsTable.php) | Pilihan jenis **Kredit anggota** |
| [`config/pos.php`](../../config/pos.php) | `member_credit.due_day` (env `POS_MEMBER_CREDIT_DUE_DAY`, bawaan 25) |
| [`config/filament-shield.php`](../../config/filament-shield.php), [`CooperativeMenu.php`](../../app/Filament/Navigation/CooperativeMenu.php), [`DatabaseSeeder.php`](../../database/seeders/DatabaseSeeder.php) | Izin, menu, dan seeder |

---

## Titik penyesuaian

| Keputusan PRD | Usulan yang dipakai | Tempat mengubah |
|---|---|---|
| A1 Siapa yang berhak | Anggota aktif, limit > 0, tanpa tunggakan | `MemberCreditService::summary()` |
| A2 Limit | Per anggota, awal Rp0 | Halaman Limit anggota |
| A3 Jatuh tempo | Tanggal tetap di bulan berikutnya (bawaan tanggal 25) | `config/pos.php` → `member_credit.due_day` |
| A4 Denda/jasa | Tidak ada | — |
| A5 Bayar sebagian | Boleh, tagihan tertua dulu | `MemberCreditService::allocate()` |
| A6 Lewat limit | Hanya dengan persetujuan pengurus toko dan alasan | Izin `ApproveOverLimit:MemberCredit` |
| A7 Campur tunai + kredit | Tidak | — |
| A8 Potong simpanan | Dengan persetujuan tertulis anggota | `MemberCreditService::deductVoluntarySavings()` |
| A9 Saldo minimal | Diatur pengurus per koperasi, bawaan Rp0 | Tombol *Saldo minimal simpanan* |
| A10 Potong gaji | Ekspor daftar tagihan, impor hasil potongan | `MemberCreditPayrollService` |
| A11 Anggota keluar | Ditahan sampai lunas | `assertNoOutstandingReceivable()` |
| A12 SHU | Dihitung saat belanja (tidak ada perubahan; penjualan POS selesai sudah dihitung) | `ShuDistributionService` |
| A13 Hapus buku | Hanya bendahara, dengan nomor keputusan pengurus | Izin `WriteOff:MemberCredit` |

## Catatan teknis

- **Konkurensi:** limit dicek di dalam transaksi checkout dengan `lockForUpdate()` pada baris anggota. Dua kasir yang menjual ke anggota yang sama diproses berurutan.
- **Idempoten:** form pelunasan membawa kunci unik (`idempotency_key`, unik per koperasi). Kiriman ganda mengembalikan pembayaran yang sudah ada.
- **Jurnal** dibuat berstatus *draft*, sama seperti jurnal otomatis lain. Kegagalan jurnal dicatat ke log dan tidak membatalkan transaksinya.
- **Potong simpanan memakai transaksi simpanan yang sudah ada** (`SavingTransaction` jenis `penarikan`, dengan `lockForUpdate()` pada rekening, seperti pencairan penarikan). Metode bayar transaksi simpanan memakai metode kredit anggota koperasi, atau metode aktif pertama.
- **Shift yang sudah ditutup:** rekapnya tersimpan apa adanya. Pembatalan pelunasan sesudah shift ditutup tidak mengubah rekap itu.
- **Dependensi:** perbaikan retur dan hapus transaksi POS yang sudah ada di staging (`PosRefundService`, migrasi `2026_12_17_160021_add_refund_columns_to_pos_transactions_table`). Fitur ini memasang kaitan kredit ke sana, tidak membuat retur sendiri.

## Menjalankan

```bash
php artisan migrate
php artisan db:seed --class=MemberCreditPermissionSeeder
php artisan test --compact tests/Feature/MemberCreditTest.php tests/Feature/MemberCreditSavingsTest.php tests/Feature/MemberCreditPayrollTest.php tests/Feature/Filament/MemberCreditPagesTest.php
```
