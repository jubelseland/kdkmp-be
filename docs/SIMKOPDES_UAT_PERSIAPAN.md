# Persiapan UAT Integrasi TP (JUBELSE) ke SIMKOPDES

Dokumen ini panduan **persiapan User Acceptance Testing (UAT)** bersama tim teknis SIMKOPDES. Gunakan sebagai runbook sebelum sesi GMeet / uji bersama di environment staging.

**Dokumen terkait:**

- [SIMKOPDES_INTEGRASI.md](./SIMKOPDES_INTEGRASI.md) — spesifikasi API, status implementasi, arsitektur
- [SIMKOPDES_UJI_LOKAL.md](./SIMKOPDES_UJI_LOKAL.md) — uji manual dari nol di mesin development

---

## Daftar isi

1. [Ringkasan plan UAT](#1-ringkasan-plan-uat)
2. [Checklist infrastruktur staging](#2-checklist-infrastruktur-staging)
3. [Kredensial & data sheet](#3-kredensial--data-sheet)
4. [Persiapan per poin UAT](#4-persiapan-per-poin-uat)
5. [Urutan uji di sesi GMeet](#5-urutan-uji-di-sesi-gmeet)
6. [Materi yang dibawa ke GMeet](#6-materi-yang-dibawa-ke-gmeet)
7. [Pertanyaan untuk tim SIMKOPDES (H-1)](#7-pertanyaan-untuk-tim-simkopdes-h-1)
8. [Risiko & mitigasi](#8-risiko--mitigasi)
9. [Checklist akhir sebelum GMeet](#9-checklist-akhir-sebelum-gmeet)

---

## 1. Ringkasan plan UAT

| # | Poin UAT | Dok. resmi | Arah API | Status KDMP | Command / trigger utama |
|---|----------|------------|----------|-------------|-------------------------|
| 1 | Skema SSO | — | Dua arah | ✅ Auth API | `simkopdes:test-auth` |
| 2 | Verifikasi koperasi di TP | 5.a | Outbound | ✅ | UI **Verifikasi partnership** / `simkopdes:submit-partnership` |
| 3 | Sync kelengkapan data koperasi | 5.b | Outbound GET | ✅ | `simkopdes:sync-cooperative` |
| 4 | Anggota setelah verifikasi SIMKOPDES → TP | 6 | **Inbound** | ✅ | SIMKOPDES memanggil KDMP (`sync-cooperative-member`) |
| 5 | Laporan keuangan KDKMP | 7 | Outbound POST | ✅ | `simkopdes:sync-financial-report` (kuartalan) |
| 6 | Transaksi produk harian | 10 | Outbound POST | ✅ | `simkopdes:sync-product-transactions` (cron 03:00) |
| 7 | Aktivasi anggota awal (pra-integrasi) | 8 | Outbound POST | ✅ | `simkopdes:sync-initial-activation-members` |
| 8 | Simpanan anggota | 11 | Outbound POST | ✅ | Otomatis saat transaksi simpanan dikonfirmasi |
| 9 | Produk terstandarisasi nasional | 9 | Outbound GET | ✅ | Live search form produk / `simkopdes:sync-national-products` |

**Catatan arah API:**

- **Outbound** = KDMP memanggil `dev.api.merahputih.kop.id` (auth pakai **CIN**).
- **Inbound** = SIMKOPDES memanggil URL staging KDMP (auth pakai **SIN**).

---

## 2. Checklist infrastruktur staging

### 2.1 Variabel `.env` staging

```env
APP_URL=https://<url-staging-kdmp>

CACHE_STORE=redis
QUEUE_CONNECTION=redis
REDIS_HOST=127.0.0.1
REDIS_PORT=6379

SIMKOPDES_ENABLED=true
SIMKOPDES_BASE_URL=https://dev.api.merahputih.kop.id
SIMKOPDES_CIN=                    # dari tim SIMKOPDES
SIMKOPDES_SECRET_KEY=             # AES-256-CBC
SIMKOPDES_SECRET_KEY_IV=          # tepat 16 karakter
SIMKOPDES_SOURCE_IDENTIFICATION_NUMBER=   # SIN staging (UUID, beda dari lokal)
SIMKOPDES_AUTO_SYNC_ON_SAVE=false
```

### 2.2 Post-deploy (sekali setelah merge ke staging)

```bash
php artisan migrate
php artisan db:seed --class=SimkopdesFinancialAccountSeeder
php artisan config:clear
```

### 2.3 Verifikasi sebelum GMeet

**Di container staging** (Portainer / SSH):

```bash
php artisan simkopdes:test-auth
```

Harus: `Auth OK` + `AES OK`.

**Tes Pest (`php artisan test`) — hanya lokal atau CI**, bukan di staging. Image Docker tidak menyertakan folder `tests/` (`.dockerignore`) dan dependency dev (Pest). Jika di staging muncul *The test directory does not exist*, itu expected. Gate regresi otomatis jalankan di mesin dev sebelum deploy:

```bash
# Lokal / pipeline CI — bukan di container staging
php artisan test --compact --filter=Simkopdes
```

### 2.4 Proses yang harus aktif di server

| Proses | Fungsi |
|--------|--------|
| **Queue worker** | Memproses antrian `simkopdes_outboxes` |
| **Laravel scheduler** | `simkopdes:process-outbox` tiap 5 menit; transaksi produk 03:00; laporan keuangan awal kuartal 04:00 |
| **Redis** | Cache token outbound + inbound |

Tanpa queue worker, status antrian akan **Menunggu** selamanya.

### 2.5 URL penting staging

| Halaman | Path |
|---------|------|
| Superadmin | `/superadmin` |
| Antrian SIMKOPDES | `/superadmin/simkopdes-outboxes` |
| Pemetaan laporan keuangan | `/superadmin/simkopdes-financial-accounts` |
| API inbound §6 | `/api/technology-provider-member/...` |

---

## 3. Kredensial & data sheet

Isi template ini **H-1** sebelum GMeet. Bagikan ke tim SIMKOPDES (tanpa secret key di channel publik).

### 3.1 Koperasi pilot

| Field | Nilai uji | Keterangan |
|-------|-----------|------------|
| NIKOP | `6300000000220` | Contoh teruji: Koperasi Desa Merah Putih Rancailat — ganti jika disepakati lain |
| Nama koperasi | | |
| Kode partnership | | Dari tim SIMKOPDES, per NIKOP |
| PDF kerjasama | | File siap upload (max 25 MB) |
| Partnership terverifikasi | ☐ Ya / ☐ Belum | Field `simkopdes_partnership_verified_at` terisi |

### 3.2 Infrastruktur integrasi

| Field | Nilai |
|-------|-------|
| URL staging KDMP | |
| CIN (outbound) | |
| SIN (inbound) | UUID unik staging |
| Base URL SIMKOPDES | `https://dev.api.merahputih.kop.id` |

### 3.3 Data transaksi uji

| Item | Nilai |
|------|-------|
| NIK anggota uji (§6 & §8) | 2–3 NIK aktif |
| Tanggal transaksi POS (§10) | Mis. kemarin |
| Periode laporan keuangan (§7) | Mis. Q1 2026 (`2026-01-01` s/d `2026-03-31`) |
| Jenis simpanan uji (§11) | Pokok / Wajib / Sukarela (minimal 1) |

---

## 4. Persiapan per poin UAT

### 4.1 Skema SSO

Di codebase KDMP **belum ada SSO login pengguna** (OAuth/SAML). Yang diimplementasikan adalah **autentikasi API**:

| Arah | Endpoint auth | Body |
|------|---------------|------|
| Outbound (KDMP → SIMKOPDES) | `POST {BASE_URL}/api/technology-provider-member/auth` | `{ "customer_identification_number": "<CIN>" }` |
| Inbound (SIMKOPDES → KDMP) | `POST {APP_URL}/api/technology-provider-member/auth` | `{ "source_identification_number": "<SIN>" }` |

**Siapkan:**

- Konfirmasi ke SIMKOPDES: poin "Skema SSO" = SIN inbound, atau SSO login terpisah?
- SIN staging didaftarkan ke mereka.
- URL staging dapat diakses dari jaringan mereka (whitelist IP jika perlu).
- Bukti uji: screenshot/Bruno auth CIN + auth SIN sukses.

```bash
php artisan simkopdes:test-auth
```

---

### 4.2 Verifikasi koperasi di TP (Dok. 5.a)

**Prasyarat dari SIMKOPDES:** NIKOP, kode partnership, PDF kerjasama.

**Siapkan di KDMP:**

- Koperasi pilot di **Data Koperasi** dengan NIK terisi.
- Akun superadmin untuk demo.
- File PDF kerjasama.

**Alur demo (UI):**

1. Superadmin → **Data Koperasi** → detail koperasi.
2. Tombol **Verifikasi partnership** → isi kode + upload PDF.
3. Tunjukkan notifikasi sukses + `simkopdes_partnership_verified_at` terisi.

**Backup CLI:**

```bash
php artisan simkopdes:submit-partnership {nikop} {kode_partnership} "path/ke/dokumen.pdf"
```

**Catatan enkripsi:** field `nikop` dan `partnership_code` di multipart harus **terenkripsi per field**.

```bash
php artisan simkopdes:encrypt-fields {nikop} {kode_partnership}
```

**Lulus jika:** respons `Success` / `Verification successful`. Tanpa ini, sync koperasi gagal (*partnership not found*).

---

### 4.3 Sync kelengkapan data koperasi (Dok. 5.b)

**Prasyarat:** partnership sukses (poin 4.2).

**Alur demo:**

```bash
php artisan simkopdes:sync-cooperative {nikop}
php artisan simkopdes:process-outbox
```

Atau UI: **Sync SIMKOPDES** di detail koperasi / **Sync koperasi** di Antrian SIMKOPDES.

**Bukti sukses:**

| Cek | Harapan |
|-----|---------|
| Antrian | Status **Berhasil**, HTTP 200 |
| Data koperasi | `nik`, `legal_number`, `name` ter-update |
| Kedudukan | `address`, `rt`, `rw`, `postal_code`, `village_id` (jika kosong) |
| Tab Pengurus | `cooperative_officials` terisi |
| Tab KBLI | `cooperative_business_activities` terisi |

**Catatan:** `anggota: []` di JSON sync GET adalah **normal** — anggota masuk lewat §6 inbound, bukan dari sync ini.

Siapkan sample JSON hasil decrypt dari detail antrian untuk diskusi mapping field.

---

### 4.4 Pengiriman anggota SIMKOPDES → TP (Dok. 6)

**Arah: inbound** — SIMKOPDES memanggil KDMP.

**Endpoint KDMP:**

```
POST {APP_URL}/api/technology-provider-member/auth
POST {APP_URL}/api/technology-provider-member/sync-cooperative-member
```

**Payload anggota (plaintext sebelum encrypt):** `nama`, `jenis_kelamin`, `jabatan`, `posisi`, `niak`, `nik`, `phone`, `email`, `nikop`.

**Siapkan:**

| Pihak | Tugas |
|-------|-------|
| JUBELSE | SIN, URL API, koperasi dengan NIKOP cocok |
| SIMKOPDES | Trigger kirim anggota setelah verifikasi di sisi mereka |

**Uji mandiri sebelum GMeet:**

```bash
php artisan simkopdes:encrypt-member-payload {nikop} {nik_anggota} "NAMA UJI" --phone=6281234567890 --email=test@example.com
```

POST ciphertext ke `sync-cooperative-member` dengan Bearer token dari auth SIN.

**Lulus jika:** HTTP 200; anggota upsert di menu **Anggota** (by `nikop` + `nik`); kirim ulang payload sama → update, bukan duplikat.

**Koordinasi live:** jadwalkan poin ini saat tim SIMKOPDES siap trigger §6.

---

### 4.5 Laporan keuangan KDKMP (Dok. 7)

**Prasyarat:**

- Migrasi + seed pemetaan COA sudah jalan di staging.
- Jurnal `posted` di koperasi pilot (kas, simpanan, penjualan, HPP, dll.).
- Pemetaan COA sudah di-review superadmin (menu **Pemetaan Laporan Keuangan**).

**Alur demo:**

```bash
php artisan simkopdes:sync-financial-report {nikop} --quarter=1 --year=2026 --dry-run
php artisan simkopdes:sync-financial-report {nikop} --quarter=1 --year=2026
php artisan simkopdes:process-outbox
```

**Komunikasikan ke SIMKOPDES:**

- Hanya standar **KDKMP** (`laporan_keuangan_sakep` & `laporan_keuangan_emkm` kosong).
- Posisi keuangan = saldo kumulatif s.d. tanggal akhir periode.
- Laba rugi = mutasi periode; jurnal `closing` dikecualikan.
- Pemetaan COA dikelola superadmin via database + UI.

**Minta validasi:** beberapa baris `amount` (mis. `1101` Kas, `4111` Pendapatan) masuk akal di dashboard mereka.

**Scheduler:** awal kuartal (1 Jan / Apr / Jul / Okt pukul 04:00).

---

### 4.6 Transaksi produk (Dok. 10)

**Prasyarat:**

- Minimal 1 transaksi POS `completed` di periode uji (default: **kemarin**).
- Produk punya `simkopdes_product_code` atau fallback `SKU999999999`.

**Alur demo (tanpa tunggu cron):**

```bash
php artisan simkopdes:sync-product-transactions {nikop} --date=2026-06-08 --dry-run
php artisan simkopdes:sync-product-transactions {nikop} --date=2026-06-08
php artisan simkopdes:process-outbox
```

**Tunjukkan di antrian:** `nilai_transaksi_produk`, `volume_transaksi_produk`, `kode_produk_terstandarisasi`, `internal_tp_kode_produk`, `internal_tp_nama_produk`.

**Scheduler:** harian pukul **03:00** untuk periode hari sebelumnya (sesuai dokumentasi cut-off).

---

### 4.7 Aktivasi anggota awal (Dok. 8)

Untuk anggota yang **sudah ada di KDMP sebelum integrasi SIMKOPDES**.

**Prasyarat:** partnership OK; anggota `active` dengan NIK terisi.

**Demo GMeet — Via UI (disarankan):**

1. Login **admin koperasi** pilot → menu **Anggota**.
2. Klik tombol **Sync Data SIMKOPDES** (header) → konfirmasi **Kirim**.
3. Superadmin tunjukkan **Antrian SIMKOPDES** → status **Berhasil** + payload `nikop` + `anggota`.

Tombol hanya muncul jika NIKOP terisi dan partnership sudah terverifikasi. Detail lengkap: [SIMKOPDES_UJI_LOKAL.md §10](./SIMKOPDES_UJI_LOKAL.md#10-langkah-7--aktivasi-anggota-awal-dok-8).

**Cadangan CLI:**

```bash
php artisan simkopdes:sync-initial-activation-members {nikop} --dry-run
php artisan simkopdes:sync-initial-activation-members {nikop}
php artisan simkopdes:process-outbox
```

**Siapkan:** 2–3 anggota aktif dengan NIK valid.

**Lulus jika:** antrian POST `sync-initial-activation-cooperative-member` status **Berhasil**.

---

### 4.8 Simpanan anggota (Dok. 11)

**Trigger:** otomatis saat transaksi simpanan **dikonfirmasi** (observer → outbox), bukan cron.

**Siapkan:**

- Akun simpanan aktif (Pokok / Wajib / Sukarela).
- Lakukan 1 transaksi simpanan uji dan konfirmasi pembayaran.

**Field penting payload:**

- `tanggal_pengiriman` di root (string `Y-m-d` atau `""`).
- `periode` Simpanan Pokok = `""` (string kosong, bukan null).

**Demo:** konfirmasi 1 pembayaran simpanan → cek Antrian SIMKOPDES → `process-outbox` → HTTP 200.

---

### 4.9 Produk terstandarisasi nasional (Dok. 9)

**Dua cara demo:**

1. **Live search** — admin koperasi → form **Produk** → field **Produk Nasional** (min. 2 huruf).
2. **Command backfill:**

```bash
php artisan simkopdes:sync-national-products --search=beras --max-pages=1
```

**Tunjukkan:**

- Baris di tabel `simkopdes_national_products`.
- Produk koperasi dengan `simkopdes_product_code`.
- Fallback `SKU999999999` / BARANG LAINNYA untuk produk non-standar.

**Catatan:** katalog sangat besar (~2,4 juta item) — demo pakai `--search=`, hindari full sync.

---

## 5. Urutan uji di sesi GMeet

Ikuti dependensi teknis:

```
1. SSO / Auth (CIN outbound + SIN inbound)
2. Partnership 5.a
3. Sync koperasi 5.b
4. §6 inbound anggota (SIMKOPDES → KDMP)     ← koordinasi live dengan tim SIMKOPDES
5. §8 aktivasi awal anggota (KDMP → SIMKOPDES)
6. §9 produk nasional GET
7. §10 transaksi produk POST
8. §11 simpanan POST
9. §7 laporan keuangan KDKMP
```

Poin 4 sebaiknya dijadwalkan saat tim SIMKOPDES dapat trigger kirim anggota secara live.

---

## 6. Materi yang dibawa ke GMeet

### 6.1 Dokumen

- Plan UAT 9 poin (dokumen ini).
- [SIMKOPDES_INTEGRASI.md](./SIMKOPDES_INTEGRASI.md) — status implementasi.
- Data sheet koperasi pilot (bagian 3).
- Sample payload terdekripsi (dari detail antrian) untuk poin yang relevan.

### 6.2 Akses & browser

| Role | Untuk |
|------|-------|
| Superadmin platform | Partnership, sync, antrian, pemetaan COA |
| Admin koperasi pilot | Produk, POS, simpanan |

Tab browser siap:

- Antrian SIMKOPDES
- Data Koperasi (detail pilot)
- Anggota
- Produk

### 6.3 Command darurat (jika antrian stuck)

```bash
php artisan simkopdes:process-outbox
php artisan simkopdes:process-outbox --limit=100
```

---

## 7. Pertanyaan untuk tim SIMKOPDES (H-1)

| # | Pertanyaan |
|---|------------|
| 1 | Definisi "Skema SSO" — SIN inbound atau login SSO terpisah? |
| 2 | CIN + Secret Key + IV untuk environment uji sudah aktif? |
| 3 | Kode partnership + NIKOP mana yang sudah di-whitelist? |
| 4 | Siapa yang trigger §6 inbound dan kapan (setelah verifikasi)? |
| 5 | NIK anggota uji yang akan dikirim SIMKOPDES → KDMP? |
| 6 | Apakah IP staging KDMP perlu di-whitelist? |
| 7 | Kriteria "lulus" per poin (HTTP, struktur response, validasi dashboard pusat)? |
| 8 | Review pemetaan COA KDKMP — sektor Sembako/Logistik vs Gerai KDMP? |

---

## 8. Risiko & mitigasi

| Risiko | Gejala | Mitigasi |
|--------|--------|----------|
| Queue tidak jalan | Antrian **Menunggu** lama | Cek worker sebelum GMeet; `process-outbox` manual |
| Partnership belum OK | Sync gagal *partnership not found* | Selesaikan poin 4.2 di H-1 |
| Desa tidak terisi | `village_id` kosong setelah sync | Samakan `villages.code` dengan kode kelurahan SIMKOPDES |
| Amount laporan 0 | Payload §7 semua nol | Jurnal posted + mapping COA di UI superadmin |
| §6 inbound gagal | 401 / 503 | Cek SIN di `.env`; NIKOP koperasi cocok; format encrypt |
| SSO belum jelas | Salah ekspektasi di sesi | Klarifikasi poin 7 no. 1 di awal GMeet |
| Field partnership plaintext | Error cooperative not found | Pakai `encrypt-fields` untuk multipart |

Log aplikasi: `storage/logs/laravel.log`

---

## 9. Checklist akhir sebelum GMeet

Centang **H-1**:

- [ ] Staging deploy terbaru (`dev-ade` / branch yang disepakati)
- [ ] `php artisan migrate` + `SimkopdesFinancialAccountSeeder` di staging
- [ ] `php artisan simkopdes:test-auth` → Auth OK + AES OK
- [ ] Queue worker + scheduler aktif
- [ ] Partnership 1 NIKOP sukses (atau rencana submit live di sesi)
- [ ] Koperasi pilot + 2–3 anggota + data POS/jurnal/simpanan uji
- [ ] SIN staging + URL API dikirim ke tim SIMKOPDES
- [ ] Data sheet (bagian 3) terisi
- [ ] `php artisan test --filter=Simkopdes` lulus di **lokal/CI** (bukan wajib di container staging)
- [ ] Akun superadmin + admin koperasi siap login
- [ ] Pertanyaan H-1 (bagian 7) dikirim ke tim SIMKOPDES

---

_Dokumen persiapan UAT — integrasi SIMKOPDES KDMP (JUBELSE). Perbarui jika plan UAT atau endpoint berubah._
