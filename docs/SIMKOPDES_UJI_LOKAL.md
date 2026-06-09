# Panduan Uji Lokal — Integrasi SIMKOPDES

Dokumen ini panduan **uji manual dari nol** di mesin development (Laragon / `php artisan serve`), untuk API yang **sudah terintegrasi** di KDMP. Untuk spesifikasi resmi dan arsitektur, lihat [SIMKOPDES_INTEGRASI.md](./SIMKOPDES_INTEGRASI.md).

**Belum dicakup di uji ini:** transaksi produk harian, simpanan POST, laporan keuangan SAK.

---

## Daftar isi

1. [Prasyarat](#1-prasyarat)
2. [Siapkan environment](#2-siapkan-environment)
3. [Jalankan aplikasi lokal](#3-jalankan-aplikasi-lokal)
4. [Data uji di KDMP](#4-data-uji-di-kdmp)
5. [Fase A — Outbound ke SIMKOPDES (pusat)](#5-fase-a--outbound-ke-simkopdes-pusat)
6. [Fase B — Inbound ke KDMP (§6)](#6-fase-b--inbound-ke-kdmp-6)
7. [Fase C — UI & produk nasional](#7-fase-c--ui--produk-nasional)
8. [Tes otomatis (Pest)](#8-tes-otomatis-pest)
9. [Troubleshooting lokal](#9-troubleshooting-lokal)
10. [Checklist sebelum naik ke dev/staging](#10-checklist-sebelum-naik-ke-devstaging)

---

## 1. Prasyarat

| Item | Keterangan |
|------|------------|
| PHP 8.3, Composer, Node (opsional untuk asset) | Sudah terpasang di Laragon |
| MySQL / DB lokal | Migrasi terbaru sudah dijalankan |
| **Redis** | Wajib untuk token cache outbound + token inbound |
| Kredensial SIMKOPDES | `CIN`, `SECRET_KEY`, `SECRET_KEY_IV` dari tim SIMKOPDES (environment **dev API**) |
| Koperasi pilot | NIKOP uji (contoh: `6300000000220` — Rancailat) + **kode partnership** + PDF kerjasama |
| Akun superadmin platform | `cooperative_id` null — untuk panel `/superadmin` |

---

## 2. Siapkan environment

### 2.1 Variabel `.env`

Salin dari `.env.example` lalu isi (nilai contoh — ganti dengan milik Anda):

```env
APP_URL=http://127.0.0.1:8000

CACHE_STORE=redis
QUEUE_CONNECTION=redis
REDIS_HOST=127.0.0.1
REDIS_PORT=6379

SIMKOPDES_ENABLED=true
SIMKOPDES_BASE_URL=https://dev.api.merahputih.kop.id
SIMKOPDES_CIN=JHI45KLWF7H
SIMKOPDES_SECRET_KEY=...
SIMKOPDES_SECRET_KEY_IV=...
SIMKOPDES_SOURCE_IDENTIFICATION_NUMBER=550e8400-e29b-41d4-a716-446655440000
SIMKOPDES_AUTO_SYNC_ON_SAVE=false
```

**Catatan:**

- `SIMKOPDES_SOURCE_IDENTIFICATION_NUMBER` = **SIN** yang Anda buat (UUID per environment). Dipakai saat uji inbound §6 ke KDMP lokal.
- `SIMKOPDES_CIN` = untuk auth **outbound** ke `dev.api.merahputih.kop.id` (bukan SIN).
- Pastikan `SECRET_KEY_IV` tepat **16 karakter**, tanpa karakter sampah di akhir baris.

### 2.2 Migrasi & cache config

```bash
cd C:\laragon\www\kdmp
php artisan migrate
php artisan config:clear
```

### 2.3 Tes koneksi dasar

```bash
php artisan simkopdes:test-auth
```

**Lulus jika:**

```
Auth OK.
AES OK.
```

Jika gagal: cek CIN, key/IV, Redis, dan koneksi internet ke `SIMKOPDES_BASE_URL`.

---

## 3. Jalankan aplikasi lokal

Antrian SIMKOPDES memakai **queue**. Tanpa worker, status antrian akan **Menunggu** selamanya.

**Disarankan (satu terminal):**

```bash
composer run dev
```

Ini menjalankan `php artisan serve`, `queue:listen`, dan Vite bersamaan.

**Alternatif (3 terminal terpisah):**

```bash
php artisan serve
php artisan queue:listen --tries=5
npm run dev
```

**URL penting:**

| Halaman | URL |
|---------|-----|
| Landing | http://127.0.0.1:8000 |
| Superadmin | http://127.0.0.1:8000/superadmin |
| Antrian SIMKOPDES | http://127.0.0.1:8000/superadmin/simkopdes-outboxes |
| API inbound §6 | http://127.0.0.1:8000/api/technology-provider-member/... |

---

## 4. Data uji di KDMP

Sebelum uji sync / anggota:

1. Login **superadmin** → menu **Data Koperasi**.
2. Buat atau edit koperasi pilot:
   - **NIK** = NIKOP (mis. `6300000000220`)
   - Nama, desa, dll. boleh minimal — akan diisi sebagian dari sync.
3. (Opsional §8) Tambah beberapa **anggota** status `active` dengan **NIK** terisi di koperasi yang sama.

---

## 5. Fase A — Outbound ke SIMKOPDES (pusat)

Base URL pusat: `https://dev.api.merahputih.kop.id`  
Prefix: `/api/technology-provider-member`

### A1 — Auth + AES

Sudah di Fase 2.3 (`simkopdes:test-auth`).

### A2 — Partnership (sekali per NIKOP)

**Prasyarat:** PDF kerjasama + kode partnership dari SIMKOPDES.

**Via UI (disarankan):**

1. Login **superadmin** → **Data Koperasi** → buka detail koperasi (NIKOP terisi).
2. Tombol **Verifikasi partnership** → isi **Kode partnership** + unggah **PDF**.
3. Notifikasi sukses → lanjut sync.

**Via CLI (opsional):**

```bash
php artisan simkopdes:submit-partnership 6300000000220 KODE_PARTNERSHIP "C:\path\ke\dokumen_kerjasama.pdf"
```

**Via Bruno/Postman:**

1. Auth outbound — `POST {BASE_URL}/api/technology-provider-member/auth`  
   Body: `{ "customer_identification_number": "<CIN>" }`  
   → simpan `token`.

2. Enkripsi field:

   ```bash
   php artisan simkopdes:encrypt-fields 6300000000220 KODE_PARTNERSHIP
   ```

3. `POST .../cooperative-provider-partnership/institution-partnership-verification`  
   - Header: `Authorization: Bearer {token}`  
   - Multipart: `nikop` (ciphertext), `partnership_code` (ciphertext), `dokumen_kerjasama` (file PDF)

**Lulus jika:** respons sukses (`Success` / `Verification successful`). Tanpa partnership, sync koperasi biasanya gagal (*partnership not found*).

### A3 — Sync koperasi GET

**Via CLI + antrian:**

```bash
php artisan simkopdes:sync-cooperative 6300000000220
php artisan simkopdes:process-outbox
```

**Via UI:**

1. Superadmin → **Integrasi SIMKOPDES → Antrian SIMKOPDES**
2. **Sync koperasi** → pilih koperasi pilot  
   atau buka **Data Koperasi** → detail → **Sync SIMKOPDES**
3. Pastikan **queue** jalan; atau klik **Proses antrian menunggu**

**Lulus jika:**

| Cek | Harapan |
|-----|---------|
| Antrian | Status **Berhasil**, HTTP 200 |
| Detail antrian | `data` terdekripsi (JSON koperasi) |
| Data Koperasi | Nama, nomor SK, alamat/RT/RW (jika kosong), tab **Pengurus** & **KBLI** |
| Anggota di JSON sync | `anggota: []` — **normal**, bukan error |

### A4 — Produk nasional GET

```bash
php artisan simkopdes:sync-national-products --search=beras --max-pages=1
```

**Lulus jika:** command sukses; ada baris di tabel `simkopdes_national_products` (cek DB atau form produk).

**Opsional decrypt file respons Bruno:**

```bash
php artisan simkopdes:decrypt-file path/ke/file-ciphertext.txt --limit=2
```

### A5 — Aktivasi awal anggota §8 (bulk ke pusat)

**Prasyarat:** Partnership OK; anggota `active` punya NIK di KDMP.

```bash
php artisan simkopdes:sync-initial-activation-members 6300000000220 --dry-run
php artisan simkopdes:sync-initial-activation-members 6300000000220
php artisan simkopdes:process-outbox
```

**Lulus jika:** antrian POST `sync-initial-activation-cooperative-member` status **Berhasil** (koordinasi SIMKOPDES jika perlu konfirmasi di sisi pusat).

---

## 6. Fase B — Inbound ke KDMP (§6)

Simulasi **SIMKOPDES memanggil KDMP** (bukan ke merahputih).

**Prasyarat:**

- `SIMKOPDES_ENABLED=true`
- `SIMKOPDES_SOURCE_IDENTIFICATION_NUMBER` terisi
- Koperasi di KDMP dengan **NIK** = `nikop` di payload anggota
- Aplikasi + Redis + queue jalan (untuk konsistensi; inbound tidak pakai outbox)

### B1 — Auth inbound

**Request:**

```http
POST http://127.0.0.1:8000/api/technology-provider-member/auth
Content-Type: application/json

{
  "source_identification_number": "550e8400-e29b-41d4-a716-446655440000"
}
```

(Ganti dengan nilai `SIMKOPDES_SOURCE_IDENTIFICATION_NUMBER` Anda.)

**Lulus jika:** `200`, `{ "message": "Success", "token": "..." }`  
**Gagal umum:** `503` jika SIN kosong di `.env`; `401` jika SIN salah.

### B2 — Siapkan payload terenkripsi

```bash
php artisan simkopdes:encrypt-member-payload 6300000000220 1611050102890001 "NAMA UJI" --phone=6281234567890 --email=test@example.com
```

Salin string panjang ke field `data` (bukan plaintext).

### B3 — Sync anggota inbound

```http
POST http://127.0.0.1:8000/api/technology-provider-member/sync-cooperative-member
Authorization: Bearer {token_dari_B1}
Content-Type: application/json

{
  "data": "<paste ciphertext>"
}
```

**Lulus jika:**

- HTTP `200`, `{ "message": "Success", "data": [] }` (array kosong normal)
- Di admin koperasi → **Anggota**: record upsert by `nikop` + `nik`

**Uji ulang:** kirim payload sama → update, bukan duplikat anggota.

---

## 7. Fase C — UI & produk nasional

Login **admin koperasi** (tenant = koperasi pilot):

1. **Produk** → buat/edit produk.
2. Field **Produk Nasional** muncul jika `SIMKOPDES_ENABLED=true`.
3. Ketik min. 2 huruf (mis. `kopi`) → opsi dari cache/API.
4. Simpan dengan `simkopdes_product_code`.

**Lulus jika:** produk tersimpan; nama bisa terisi otomatis dari pilihan nasional.

---

## 8. Tes otomatis (Pest)

Jalankan sebelum push ke dev:

```bash
php artisan test --compact --filter=Simkopdes
```

Suite yang relevan:

- `tests/Unit/SimkopdesCryptoTest.php`
- `tests/Unit/SimkopdesHttpClientTest.php`
- `tests/Feature/SimkopdesCooperativeSyncTest.php`
- `tests/Feature/SimkopdesOutboxServiceTest.php`
- `tests/Feature/SimkopdesEncryptFieldsCommandTest.php`
- `tests/Feature/SimkopdesNationalProductSyncTest.php`
- `tests/Feature/SimkopdesInboundMemberTest.php`

---

## 9. Troubleshooting lokal

| Gejala | Penyebab | Solusi |
|--------|----------|--------|
| Antrian **Menunggu** lama | Queue tidak jalan | `composer run dev` atau `queue:listen` |
| `simkopdes:test-auth` gagal | CIN/key/IV/Redis | Cek `.env`, `config:clear`, Redis Laragon aktif |
| Sync: partnership not found | Belum A2 | Submit partnership dulu |
| Sync: cooperative not found (partnership) | Field plaintext | Pakai `encrypt-fields` untuk multipart |
| 404 endpoint | URL salah | Pakai prefix `technology-provider-member` |
| Inbound 503 | SIN kosong | Isi `SIMKOPDES_SOURCE_IDENTIFICATION_NUMBER` |
| Inbound 401 | SIN tidak cocok | Samakan body auth dengan `.env` |
| Desa tidak terisi setelah sync | Kode kelurahan tidak ada di master | Samakan `villages.code` dengan JSON pusat |
| PowerShell: error kutipan artisan | Parsing shell | Pakai command `encrypt-member-payload` / `encrypt-fields` |
| Token outbound panjang vs inbound pendek | Beda sistem | Panjang = merahputih (CIN); pendek = KDMP inbound (SIN) |

Log aplikasi: `storage/logs/laravel.log`

---

## 10. Checklist sebelum naik ke dev/staging

Centang setelah uji lokal:

- [ ] `php artisan simkopdes:test-auth` → Auth OK + AES OK
- [ ] Partnership 1 NIKOP sukses
- [ ] Sync koperasi → antrian **Berhasil**, pengurus & KBLI terisi
- [ ] `sync-national-products` atau live search produk OK
- [ ] (Opsional) §8 dry-run + 1 chunk terkirim
- [ ] Inbound §6: auth + 1 anggota masuk ke KDMP
- [ ] `php artisan test --filter=Simkopdes` lulus
- [ ] `.env` staging: SIN **baru** (beda dari lokal), CIN/key sama environment dev API
- [ ] Tim server: worker + schedule (Supervisor) setelah deploy Docker

---

## Ringkasan arah API

```
OUTBOUND (KDMP → dev.api.merahputih.kop.id)
  Auth (CIN) → Partnership → Sync koperasi GET → Produk nasional GET → §8 bulk anggota

INBOUND (Bruno → KDMP lokal)
  Auth (SIN) → sync-cooperative-member (data terenkripsi)

BELUM DIUJI DI DOKUMEN INI
  Transaksi produk POST | Simpanan POST | Laporan keuangan POST
```

---

_Dokumen uji lokal — integrasi SIMKOPDES KDMP. Perbarui jika ada endpoint/command baru._
