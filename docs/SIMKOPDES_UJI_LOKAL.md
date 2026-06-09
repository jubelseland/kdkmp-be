# Panduan Uji Lokal — Integrasi SIMKOPDES (Awal sampai Akhir)

Dokumen ini panduan **uji internal lengkap** di mesin development (Laragon / `php artisan serve`), dari persiapan environment hingga semua modul integrasi yang sudah diimplementasikan di KDMP.

**Gunakan dokumen ini sebelum UAT** bersama tim SIMKOPDES. Setelah semua langkah di sini lulus, lanjut ke [SIMKOPDES_UAT_PERSIAPAN.md](./SIMKOPDES_UAT_PERSIAPAN.md).

**Dokumen terkait:**

- [SIMKOPDES_INTEGRASI.md](./SIMKOPDES_INTEGRASI.md) — spesifikasi API, status implementasi, arsitektur
- [SIMKOPDES_UAT_PERSIAPAN.md](./SIMKOPDES_UAT_PERSIAPAN.md) — persiapan UAT formal (staging / GMeet)

---

## Daftar isi

1. [Tujuan & urutan uji](#1-tujuan--urutan-uji)
2. [Prasyarat](#2-prasyarat)
3. [Langkah 0 — Siapkan environment](#3-langkah-0--siapkan-environment)
4. [Langkah 1 — Jalankan aplikasi](#4-langkah-1--jalankan-aplikasi)
5. [Langkah 2 — Siapkan data uji](#5-langkah-2--siapkan-data-uji)
6. [Langkah 3 — Auth & enkripsi (SSO API)](#6-langkah-3--auth--enkripsi-sso-api)
7. [Langkah 4 — Partnership koperasi (Dok. 5.a)](#7-langkah-4--partnership-koperasi-dok-5a)
8. [Langkah 5 — Sync kelengkapan data koperasi (Dok. 5.b)](#8-langkah-5--sync-kelengkapan-data-koperasi-dok-5b)
9. [Langkah 6 — Inbound anggota SIMKOPDES → KDMP (Dok. 6)](#9-langkah-6--inbound-anggota-simkopdes--kdmp-dok-6)
10. [Langkah 7 — Aktivasi anggota awal (Dok. 8)](#10-langkah-7--aktivasi-anggota-awal-dok-8)
11. [Langkah 8 — Produk nasional (Dok. 9)](#11-langkah-8--produk-nasional-dok-9)
12. [Langkah 9 — Transaksi produk harian (Dok. 10)](#12-langkah-9--transaksi-produk-harian-dok-10)
13. [Langkah 10 — Simpanan anggota (Dok. 11)](#13-langkah-10--simpanan-anggota-dok-11)
14. [Langkah 11 — Laporan keuangan KDKMP (Dok. 7)](#14-langkah-11--laporan-keuangan-kdkmp-dok-7)
15. [Verifikasi di Antrian SIMKOPDES](#15-verifikasi-di-antrian-simkopdes)
16. [Tes otomatis (Pest)](#16-tes-otomatis-pest)
17. [Troubleshooting](#17-troubleshooting)
18. [Checklist sebelum UAT / staging](#18-checklist-sebelum-uat--staging)

---

## 1. Tujuan & urutan uji

Uji internal mengikuti **dependensi teknis** (bukan urutan nomor dokumen SIMKOPDES):

```
0. Environment + migrasi + seed
1. Auth outbound (CIN) + inbound (SIN)
2. Partnership 5.a          ← wajib sebelum sync outbound lainnya
3. Sync koperasi 5.b
4. Inbound anggota §6       ← simulasi SIMKOPDES memanggil KDMP
5. Aktivasi awal §8         ← anggota pra-integrasi ke pusat
6. Produk nasional §9
7. Transaksi produk §10
8. Simpanan §11
9. Laporan keuangan §7
```

**Konstanta uji** (ganti jika pakai NIKOP lain):

| Variabel | Contoh |
|----------|--------|
| `NIKOP` | `6300000000220` |
| `NIK_ANGGOTA` | `1611050102890001` |
| Base URL pusat | `https://dev.api.merahputih.kop.id` |
| Base URL lokal | `http://127.0.0.1:8000` |

---

## 2. Prasyarat

| Item | Keterangan |
|------|------------|
| PHP 8.3, Composer | Terpasang (Laragon) |
| MySQL | DB lokal aktif |
| **Redis** | Wajib — cache token outbound & inbound |
| Kredensial SIMKOPDES | `CIN`, `SECRET_KEY`, `SECRET_KEY_IV` (environment dev API) |
| Kode partnership + PDF | Per NIKOP, dari tim SIMKOPDES |
| Akun superadmin | `cooperative_id` null → `/superadmin` |
| Akun admin koperasi | Tenant = koperasi pilot (untuk POS, produk, simpanan) |

---

## 3. Langkah 0 — Siapkan environment

### 3.1 Variabel `.env`

```env
APP_URL=http://127.0.0.1:8000

CACHE_STORE=redis
QUEUE_CONNECTION=redis
REDIS_HOST=127.0.0.1
REDIS_PORT=6379

SIMKOPDES_ENABLED=true
SIMKOPDES_BASE_URL=https://dev.api.merahputih.kop.id
SIMKOPDES_CIN=                    # dari SIMKOPDES — auth outbound
SIMKOPDES_SECRET_KEY=             # AES-256-CBC
SIMKOPDES_SECRET_KEY_IV=            # tepat 16 karakter
SIMKOPDES_SOURCE_IDENTIFICATION_NUMBER=   # UUID buatan Anda — auth inbound §6
SIMKOPDES_AUTO_SYNC_ON_SAVE=false
```

**Penting:**

- `SIMKOPDES_CIN` = outbound ke merahputih (bukan SIN).
- `SIMKOPDES_SOURCE_IDENTIFICATION_NUMBER` = **SIN** untuk uji inbound; buat UUID baru per environment.
- `SECRET_KEY_IV` harus **16 karakter** persis, tanpa spasi/karakter sampah di akhir baris.

### 3.2 Migrasi, seed, cache

```bash
cd C:\laragon\www\kdmp
php artisan migrate
php artisan db:seed --class=SimkopdesFinancialAccountSeeder
php artisan config:clear
```

Seeder terakhir mengisi template akun laporan keuangan KDKMP + pemetaan COA global (untuk Langkah 11).

### 3.3 Tes koneksi dasar

```bash
php artisan simkopdes:test-auth
```

**Lulus jika:**

```
Auth OK.
AES OK.
```

Jika gagal: cek CIN, key/IV, Redis aktif, dan koneksi ke `SIMKOPDES_BASE_URL`.

---

## 4. Langkah 1 — Jalankan aplikasi

Antrian SIMKOPDES memakai **queue**. Tanpa worker, status antrian tetap **Menunggu**.

**Disarankan (satu terminal):**

```bash
composer run dev
```

Menjalankan `serve` + `queue:listen` + Vite bersamaan.

**Alternatif (3 terminal):**

```bash
php artisan serve
php artisan queue:listen --tries=5
npm run dev
```

| Halaman | URL |
|---------|-----|
| Superadmin | http://127.0.0.1:8000/superadmin |
| Admin koperasi (tenant) | http://127.0.0.1:8000/koperasi/{slug-koperasi} |
| Daftar anggota (§8 via UI) | http://127.0.0.1:8000/koperasi/{slug-koperasi}/members |
| Antrian SIMKOPDES | http://127.0.0.1:8000/superadmin/simkopdes-outboxes |
| Pemetaan laporan keuangan | http://127.0.0.1:8000/superadmin/simkopdes-financial-accounts |
| API inbound §6 | http://127.0.0.1:8000/api/technology-provider-member/... |

**Tips:** buka tab Antrian SIMKOPDES sejak awal; refresh otomatis tiap 10 detik.

---

## 5. Langkah 2 — Siapkan data uji

Lakukan **sekali** sebelum uji modul-modul berikutnya.

### 5.1 Koperasi pilot

1. Login **superadmin** → **Data Koperasi**.
2. Buat atau edit koperasi:
   - **NIK** = `6300000000220` (atau NIKOP Anda)
   - Nama/desain boleh minimal — sebagian terisi dari sync.

### 5.2 Anggota (untuk §6, §8, §11)

Di panel **admin koperasi** (tenant = koperasi pilot):

- Minimal **2 anggota** status `active` dengan **NIK** terisi.
- Catat NIK untuk uji inbound: mis. `1611050102890001`.

### 5.3 Produk & POS (untuk §9, §10)

- Buat **1 produk** dengan kode produk nasional (Langkah 8) atau fallback `SKU999999999`.
- Buat **1 transaksi POS** status `completed` pada tanggal yang akan Anda uji (mis. **kemarin**).
- Pastikan transaksi punya detail baris (quantity, subtotal).

### 5.4 Jurnal akuntansi (untuk §7)

Agar laporan keuangan tidak semua `amount: 0`:

- Buat beberapa **jurnal posted** di koperasi pilot, misalnya:
  - Kas vs Simpanan Pokok (neraca)
  - Penjualan vs Kas (laba rugi)
  - HPP vs Kas (laba rugi)
- Periode jurnal harus masuk dalam rentang uji (mis. Q1 2026).

### 5.5 Simpanan (untuk §11)

- Pastikan ada **akun simpanan** aktif (Pokok / Wajib / Sukarela).
- Siapkan 1 pembayaran simpanan yang akan **dikonfirmasi** di Langkah 10.

### 5.6 Ringkasan data sheet

| Data | Siap? |
|------|-------|
| Koperasi + NIKOP | ☐ |
| PDF partnership + kode | ☐ |
| 2+ anggota active + NIK | ☐ |
| 1 produk + kode nasional | ☐ |
| 1 POS completed (tanggal uji) | ☐ |
| Jurnal posted (periode uji) | ☐ |
| Akun simpanan + transaksi siap konfirmasi | ☐ |

---

## 6. Langkah 3 — Auth & enkripsi (SSO API)

KDMP memakai **dua skema auth API** (bukan SSO login pengguna):

| Arah | Credential | Endpoint |
|------|------------|----------|
| Outbound | CIN | `POST {BASE_URL}/api/technology-provider-member/auth` |
| Inbound | SIN | `POST {APP_URL}/api/technology-provider-member/auth` |

### 3a. Outbound — sudah di Langkah 0.3

```bash
php artisan simkopdes:test-auth
```

### 3b. Inbound — uji manual (Bruno/Postman)

```http
POST http://127.0.0.1:8000/api/technology-provider-member/auth
Content-Type: application/json

{
  "source_identification_number": "<SIMKOPDES_SOURCE_IDENTIFICATION_NUMBER>"
}
```

**Lulus jika:** HTTP 200, `{ "message": "Success", "token": "..." }`.

| Gagal | Penyebab |
|-------|----------|
| 503 | SIN kosong di `.env` |
| 401 | SIN tidak cocok |

---

## 7. Langkah 4 — Partnership koperasi (Dok. 5.a)

**Prasyarat:** PDF kerjasama + kode partnership dari SIMKOPDES.

### Via UI (disarankan)

1. Superadmin → **Data Koperasi** → detail koperasi pilot.
2. **Verifikasi partnership** → isi kode + upload PDF.
3. Notifikasi sukses; field `simkopdes_partnership_verified_at` terisi.

### Via CLI

```bash
php artisan simkopdes:submit-partnership 6300000000220 KODE_PARTNERSHIP "C:\path\ke\dokumen_kerjasama.pdf"
```

### Via Bruno (opsional)

```bash
php artisan simkopdes:encrypt-fields 6300000000220 KODE_PARTNERSHIP
```

`POST .../cooperative-provider-partnership/institution-partnership-verification`  
Multipart: `nikop` (ciphertext), `partnership_code` (ciphertext), `dokumen_kerjasama` (PDF).

**Lulus jika:** `Success` / `Verification successful`.

**Tanpa partnership**, sync koperasi dan modul outbound lainnya gagal (*partnership not found*).

---

## 8. Langkah 5 — Sync kelengkapan data koperasi (Dok. 5.b)

**Prasyarat:** Langkah 4 sukses.

### Via CLI

```bash
php artisan simkopdes:sync-cooperative 6300000000220
php artisan simkopdes:process-outbox
```

### Via UI

1. Superadmin → **Antrian SIMKOPDES** → **Sync koperasi** → pilih koperasi  
   **atau** detail koperasi → **Sync SIMKOPDES**.
2. Pastikan queue jalan; atau klik **Proses antrian menunggu**.

**Lulus jika:**

| Cek | Harapan |
|-----|---------|
| Antrian | Status **Berhasil**, HTTP 200 |
| Detail antrian | Payload respons terdekripsi (JSON koperasi) |
| Data Koperasi | Nama, nomor SK, alamat/RT/RW (jika kosong) |
| Tab Pengurus | Terisi dari `pengawas_pengurus` |
| Tab KBLI | Terisi dari `aktivitas_usaha` |
| `anggota: []` di JSON | **Normal** — anggota masuk lewat §6, bukan sync GET |

---

## 9. Langkah 6 — Inbound anggota SIMKOPDES → KDMP (Dok. 6)

Simulasi **SIMKOPDES memanggil KDMP** (arah terbalik dari Langkah 5).

**Prasyarat:** SIN terisi; koperasi pilot ada dengan NIK = `nikop` di payload.

### 6.1 Auth inbound

Gunakan request di [Langkah 3b](#3b-inbound--uji-manual-brunopostman). Simpan `token`.

### 6.2 Buat ciphertext anggota

```bash
php artisan simkopdes:encrypt-member-payload 6300000000220 1611050102890001 "NAMA UJI" --phone=6281234567890 --email=test@example.com
```

Salin output ke field `data` (bukan plaintext).

### 6.3 POST sync anggota

```http
POST http://127.0.0.1:8000/api/technology-provider-member/sync-cooperative-member
Authorization: Bearer {token}
Content-Type: application/json

{
  "data": "<paste ciphertext>"
}
```

**Lulus jika:**

- HTTP 200, `{ "message": "Success", "data": [] }`
- Admin koperasi → **Anggota**: record upsert (by `nikop` + `nik`)
- Kirim ulang payload sama → **update**, bukan duplikat

---

## 10. Langkah 7 — Aktivasi anggota awal (Dok. 8)

Untuk anggota yang **sudah ada di KDMP sebelum integrasi** — bulk ke pusat SIMKOPDES.

**Prasyarat:** Partnership OK (Langkah 4); minimal 1 anggota **Aktif** dengan **NIK** terisi.

**Bedakan dengan Langkah 6 (§6):**

| | Langkah 6 (§6) | Langkah 7 (§8) |
|--|----------------|----------------|
| Arah | SIMKOPDES → KDMP (inbound) | KDMP → SIMKOPDES (outbound) |
| Cara kerja | Pusat memanggil API KDMP | KDMP mengirim bulk anggota ke pusat |
| Demo UAT | Butuh tim SIMKOPDES trigger | **Bisa demo mandiri lewat UI** |

> **Untuk demo UAT/GMeet, gunakan Via UI** di bawah. Command CLI tetap ada sebagai cadangan teknis.

### Via UI (disarankan — demo ke tim SIMKOPDES)

1. Login **admin koperasi** (tenant = koperasi pilot), **bukan** superadmin platform.  
   Contoh: `ketuakoperasi@kdkmp.co.id` → panel `http://127.0.0.1:8000/koperasi/{slug-koperasi}`.

2. Buka menu **Anggota** (`/koperasi/{slug-koperasi}/members`).

3. Di header halaman, cari tombol **Sync Data SIMKOPDES** (ikon upload cloud).

   Tombol **hanya muncul** jika semua ini terpenuhi:

   | Syarat | Cek |
   |--------|-----|
   | `SIMKOPDES_ENABLED=true` | `.env` |
   | Koperasi punya **NIKOP** | Field NIK di data koperasi |
   | **Partnership terverifikasi** | Langkah 4 sudah sukses |
   | Ada anggota **Aktif** + **NIK** | Minimal 1 di daftar anggota |

   Jika tombol tidak muncul, perbaiki prasyarat di atas dulu.

4. Klik **Sync Data SIMKOPDES** → modal **Kirim ke SIMKOPDES?** menampilkan jumlah anggota yang akan dikirim (mis. *"Kirim 3 anggota aktif ke pusat SIMKOPDES..."*).

5. Klik **Kirim** → notifikasi hijau **Sedang dikirim** (jumlah anggota).

6. Buka tab **Antrian SIMKOPDES** (login superadmin) → cari item POST `sync-initial-activation-cooperative-member` → tunggu status **Berhasil** (pastikan `composer run dev` / queue jalan).

7. **Tunjukkan ke reviewer:** buka detail antrian → `payload_json` berisi `nikop` + array `anggota`; respons terdekripsi HTTP 200.

**Uji ulang:** klik **Sync Data SIMKOPDES** lagi → modal tetap menampilkan anggota yang sama; di pusat data **diperbarui**, bukan diduplikasi.

### Via CLI (cadangan / batch tanpa UI)

Berguna untuk debug atau jika perlu `--dry-run` sebelum kirim:

```bash
php artisan simkopdes:sync-initial-activation-members 6300000000220 --dry-run
php artisan simkopdes:sync-initial-activation-members 6300000000220
php artisan simkopdes:process-outbox
```

`--dry-run` hanya menampilkan rencana (jumlah anggota & chunk), **tanpa** mengantre outbox.

### Verifikasi hasil

| Tempat | Yang dicek |
|--------|------------|
| UI Anggota | Notifikasi sukses setelah klik Kirim |
| **Antrian SIMKOPDES** | Status **Berhasil**, endpoint `sync-initial-activation-cooperative-member` |
| Detail antrian | `nikop` + array `anggota` (maks. 50 anggota per antrian / chunk) |

**Lulus jika:** antrian status **Berhasil** (HTTP 200 dari pusat).

Jika antrian **Menunggu** lama: pastikan queue worker jalan, atau jalankan `php artisan simkopdes:process-outbox`.

---

## 11. Langkah 8 — Produk nasional (Dok. 9)

### 8.1 Command (backfill cache)

```bash
php artisan simkopdes:sync-national-products --search=beras --max-pages=1
```

**Lulus jika:** command sukses; ada baris di tabel `simkopdes_national_products`.

### 8.2 Live search (UI admin koperasi)

1. Login admin koperasi pilot → **Produk** → buat/edit.
2. Field **Produk Nasional** muncul jika `SIMKOPDES_ENABLED=true`.
3. Ketik min. 2 huruf (mis. `kopi`) → opsi dari cache/API.
4. Simpan; `simkopdes_product_code` terisi.

**Catatan:** katalog ~2,4 juta item — uji pakai `--search=`, jangan full sync.

**Opsional debug decrypt:**

```bash
php artisan simkopdes:decrypt-file path/ke/ciphertext.txt --limit=2
```

---

## 12. Langkah 9 — Transaksi produk harian (Dok. 10)

**Prasyarat:** Minimal 1 transaksi POS `completed` di tanggal periode uji; produk punya `simkopdes_product_code` (atau fallback `SKU999999999`).

### Dry-run (lihat rencana tanpa antre)

```bash
php artisan simkopdes:sync-product-transactions 6300000000220 --date=2026-06-08 --dry-run
```

Ganti tanggal sesuai transaksi POS Anda (default command: **kemarin**).

### Kirim ke antrian

```bash
php artisan simkopdes:sync-product-transactions 6300000000220 --date=2026-06-08
php artisan simkopdes:process-outbox
```

**Lulus jika** (cek detail antrian, payload terdekripsi):

| Field | Harapan |
|-------|---------|
| `nikop` | NIKOP koperasi |
| `periode_transaksi_mulai` / `_akhir` | Rentang tanggal uji |
| `nilai_transaksi_produk` | SUM subtotal per produk |
| `volume_transaksi_produk` | SUM quantity × conversion_factor |
| `kode_produk_terstandarisasi` | Kode nasional atau `SKU999999999` |

**Production:** dijadwalkan harian pukul **03:00** untuk hari sebelumnya (`routes/console.php`).

---

## 13. Langkah 10 — Simpanan anggota (Dok. 11)

**Trigger otomatis** — tidak ada command terpisah. Outbox terbentuk saat transaksi simpanan **`confirmation_status = confirmed`**.

### Alur uji

1. Login admin koperasi → modul **Simpanan**.
2. Buat atau buka transaksi simpanan (Pokok / Wajib / Sukarela).
3. **Konfirmasi** pembayaran (status → `confirmed`).
4. Buka **Antrian SIMKOPDES** (superadmin) → cari POST `sync-technology-provider-cooperative-saving`.
5. Jika belum terproses: `php artisan simkopdes:process-outbox`.

**Lulus jika** (payload terdekripsi):

| Field | Harapan |
|-------|---------|
| `nikop` | NIKOP koperasi |
| `tanggal_pengiriman` | `Y-m-d` dari `transaction_date` atau `""` |
| `pembayaran_simpanan[0].nik` | NIK anggota |
| `pembayaran_simpanan[0].type_simpanan` | Simpanan Pokok / Wajib / Sukarela |
| `pembayaran_simpanan[0].periode` | Bulan untuk Wajib/Sukarela; **`""`** untuk Pokok |
| `pembayaran_simpanan[0].nominal_pembayaran` | Integer nominal |

**Catatan:** transaksi yang langsung dibuat dengan status `confirmed` juga memicu antrian (observer `created`).

---

## 14. Langkah 11 — Laporan keuangan KDKMP (Dok. 7)

**Prasyarat:**

- Langkah 0.2: `SimkopdesFinancialAccountSeeder` sudah dijalankan.
- Jurnal `posted` di periode uji (Langkah 5.4).
- (Opsional) Review pemetaan COA: Superadmin → **Pemetaan Laporan Keuangan**.

### Dry-run

```bash
php artisan simkopdes:sync-financial-report 6300000000220 --quarter=1 --year=2026 --dry-run
```

### Kirim ke antrian

```bash
php artisan simkopdes:sync-financial-report 6300000000220 --quarter=1 --year=2026
php artisan simkopdes:process-outbox
```

**Rentang custom (opsional):**

```bash
php artisan simkopdes:sync-financial-report 6300000000220 --from=2026-01-01 --to=2026-03-31
```

**Lulus jika** (payload terdekripsi):

| Cek | Harapan |
|-----|---------|
| `laporan_keuangan_sakep` / `emkm` | Array kosong |
| `laporan_posisi_keuangan_kdkmp` | Struktur template KDKMP + `amount` pada baris nilai |
| `laporan_laba_rugi_kdkmp` | Mutasi periode; jurnal `closing` tidak mengurangi pendapatan |
| Beberapa `amount` | ≠ 0 jika ada jurnal posted + mapping COA |

**Contoh verifikasi manual:**

- BS `1101` (Kas) = saldo kumulatif kas s.d. tanggal akhir.
- IS `4111` (Pendapatan Sembako) = mutasi penjualan dalam periode.

**Production:** dijadwalkan awal kuartal (1 Jan / Apr / Jul / Okt pukul 04:00).

---

## 15. Verifikasi di Antrian SIMKOPDES

Semua modul outbound (Langkah 5, 7, 9–11) diverifikasi di satu tempat:

**Superadmin → Integrasi SIMKOPDES → Antrian SIMKOPDES**

| Kolom / aksi | Kegunaan |
|--------------|----------|
| Status | **Berhasil** = HTTP sukses dari pusat |
| Endpoint | Identifikasi modul (sync-cooperative, saving, product-transaction, financial-report, dll.) |
| Detail (view) | `payload_json` plaintext + `last_response_json` terdekripsi |
| **Proses ulang** | Retry jika gagal sementara |
| **Proses antrian menunggu** | Dispatch batch pending ke worker |

**Command darurat jika antrian stuck Menunggu:**

```bash
php artisan simkopdes:process-outbox
php artisan simkopdes:process-outbox --limit=100
```

---

## 16. Tes otomatis (Pest)

> **Hanya lokal atau CI — bukan di container staging/production.**  
> Image Docker staging (`deploy/Dockerfile`) tidak menyertakan folder `tests/` (di-exclude lewat `.dockerignore`) dan `composer install --no-dev` tanpa Pest/PHPUnit.  
> Di Portainer/console staging, `php artisan test` akan gagal: *The test directory does not exist* — ini **normal**, bukan bug deploy.  
> Verifikasi di staging: `simkopdes:test-auth` + uji manual (Langkah 3–11) + Antrian SIMKOPDES.

Jalankan di **mesin development** (atau pipeline CI) setelah uji manual atau sebagai regresi cepat:

```bash
php artisan test --compact --filter=Simkopdes
```

Suite utama:

| File | Cakupan |
|------|---------|
| `SimkopdesCryptoTest` | AES roundtrip |
| `SimkopdesHttpClientTest` | HTTP client |
| `SimkopdesCooperativeSyncTest` | Sync koperasi |
| `SimkopdesOutboxServiceTest` | Outbox enqueue/retry |
| `SimkopdesEncryptFieldsCommandTest` | Enkripsi partnership |
| `SimkopdesInboundMemberTest` | Inbound §6 |
| `SimkopdesNationalProductSyncTest` | Produk nasional |
| `SimkopdesInitialActivationMembersTest` | §8 bulk |
| `SimkopdesCooperativeSavingTest` | §11 simpanan |
| `SimkopdesProductTransactionTest` | §10 transaksi |
| `SimkopdesFinancialReportTest` | §7 laporan keuangan |
| `SimkopdesFinancialMappingDbTest` | Pemetaan COA DB |

---

## 17. Troubleshooting

| Gejala | Penyebab | Solusi |
|--------|----------|--------|
| Antrian **Menunggu** lama | Queue tidak jalan | `composer run dev` atau `queue:listen` |
| `test-auth` gagal | CIN/key/IV/Redis | Cek `.env`, `config:clear`, Redis aktif |
| Partnership not found | Belum Langkah 4 | Submit partnership dulu |
| Cooperative not found (partnership) | Field plaintext | `encrypt-fields` untuk multipart |
| 404 endpoint | URL salah | Prefix `technology-provider-member` |
| Inbound 503 | SIN kosong | Isi `SIMKOPDES_SOURCE_IDENTIFICATION_NUMBER` |
| Inbound 401 | SIN salah | Samakan body auth dengan `.env` |
| Desa tidak terisi setelah sync | Kode kelurahan tidak ada | Samakan `villages.code` dengan JSON pusat |
| Transaksi produk amount 0 | Tidak ada POS `completed` di tanggal uji | Buat transaksi atau sesuaikan `--date` |
| Simpanan tidak masuk antrian | Belum `confirmed` / NIK kosong | Konfirmasi transaksi; cek NIK anggota |
| Laporan keuangan semua 0 | Tidak ada jurnal posted / mapping kosong | Buat jurnal; cek UI pemetaan COA |
| PowerShell error kutipan | Parsing shell | Pakai command `encrypt-*` tanpa kutipan rumit |
| `test` di staging: *tests/ does not exist* | Folder `tests/` tidak ada di image Docker | Jalankan Pest di **lokal/CI**; di staging pakai `simkopdes:test-auth` + checklist manual |

Log: `storage/logs/laravel.log`

---

## 18. Checklist sebelum UAT / staging

Centang setelah **seluruh langkah 0–11** lulus di lokal:

### Infrastruktur

- [ ] `php artisan simkopdes:test-auth` → Auth OK + AES OK (**lokal & staging**)
- [ ] `php artisan migrate` + `SimkopdesFinancialAccountSeeder`
- [ ] Queue worker jalan selama uji
- [ ] `php artisan test --filter=Simkopdes` lulus (**hanya lokal atau CI**, bukan di container Docker staging)

### Modul (sesuai plan UAT)

- [ ] **3** Auth outbound (CIN) + inbound (SIN)
- [ ] **4** Partnership 5.a sukses
- [ ] **5** Sync koperasi 5.b → pengurus & KBLI terisi
- [ ] **6** Inbound §6 → 1 anggota masuk KDMP
- [ ] **7** §8 aktivasi awal → tombol **Sync Data SIMKOPDES** (Anggota) atau CLI → antrian Berhasil
- [ ] **8** §9 produk nasional (command atau live search)
- [ ] **9** §10 transaksi produk → payload agregasi benar
- [ ] **10** §11 simpanan → `tanggal_pengiriman` + `periode` benar
- [ ] **11** §7 laporan keuangan KDKMP → amount masuk akal

### Sebelum naik staging

- [ ] `.env` staging: **SIN baru** (beda dari lokal)
- [ ] CIN + key/IV sesuai environment dev API
- [ ] Worker + scheduler aktif di server
- [ ] Baca [SIMKOPDES_UAT_PERSIAPAN.md](./SIMKOPDES_UAT_PERSIAPAN.md) untuk data sheet & koordinasi tim SIMKOPDES

---

## Ringkasan arah API

```
OUTBOUND (KDMP → dev.api.merahputih.kop.id, auth CIN)
  Partnership 5.a
  → Sync koperasi GET 5.b
  → Aktivasi awal §8
  → Produk nasional GET §9
  → Transaksi produk POST §10
  → Simpanan POST §11 (trigger: konfirmasi transaksi)
  → Laporan keuangan POST §7

INBOUND (SIMKOPDES/Bruno → KDMP lokal, auth SIN)
  → Sync anggota POST §6
```

---

_Dokumen uji lokal — integrasi SIMKOPDES KDMP. Perbarui jika ada endpoint/command baru._
