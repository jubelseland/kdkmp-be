# Integrasi SIMKOPDES (KDMP Kab. Tangerang)

Dokumen ini merangkum spesifikasi API, status implementasi di codebase KDMP, urutan pengembangan, dan panduan testing integrasi dengan sistem pusat **SIMKOPDES** / Merah Putih (`merahputih.kop.id`).

**Dokumen terkait:**

- [SIMKOPDES_UJI_LOKAL.md](./SIMKOPDES_UJI_LOKAL.md) — uji internal lengkap (awal sampai akhir) di mesin development, sebelum UAT
- [SIMKOPDES_UAT_PERSIAPAN.md](./SIMKOPDES_UAT_PERSIAPAN.md) — checklist persiapan UAT bersama tim teknis SIMKOPDES (staging / GMeet)

> **Catatan:** Semua endpoint memakai prefix `technology-provider-member`, bukan `/technology-provider/`.

---

## Daftar isi

1. [Ringkasan arsitektur](#ringkasan-arsitektur)
2. [Konfigurasi environment](#konfigurasi-environment)
3. [Autentikasi & enkripsi](#autentikasi--enkripsi)
4. [Daftar API (dokumen resmi)](#daftar-api-dokumen-resmi)
5. [Status implementasi di KDMP](#status-implementasi-di-kdmp)
6. [Urutan integrasi yang disarankan](#urutan-integrasi-yang-disarankan)
7. [Panduan testing](#panduan-testing)
8. [UI Superadmin (antrian)](#ui-superadmin-antrian)
9. [Struktur kode](#struktur-kode)
10. [Troubleshooting](#troubleshooting)
11. [Riwayat keputusan teknis](#riwayat-keputusan-teknis)

---

## Kebijakan merge data koperasi

Saat sync dari SIMKOPDES, sistem membedakan field **identitas resmi** vs **data operasional** yang mungkin sudah diisi admin koperasi:

| Field                                              | Perilaku sync                                   |
| -------------------------------------------------- | ----------------------------------------------- |
| `nik`, `legal_number`, `name`                      | **Selalu** diperbarui dari pusat (sumber hukum) |
| `address`, `rt`, `rw`, `postal_code`, `village_id` | Hanya diisi jika masih **kosong** di KDMP       |
| `phone`, `email`, logo, koordinat                  | Tidak disentuh sync (bukan bagian mapper)       |
| Pengurus & KBLI                                    | Replace data yang pernah di-sync dari SIMKOPDES |

**Sync otomatis saat admin simpan koperasi:** default **mati** (`SIMKOPDES_AUTO_SYNC_ON_SAVE=false`).  
Gunakan tombol **Sync SIMKOPDES** (superadmin), command `simkopdes:sync-cooperative`, atau batch untuk 274 koperasi.

---

## Ringkasan arsitektur

```
[KDMP] ──event/queue──► [simkopdes_outboxes] ──job──► [SimkopdesHttpClient]
                              │                              │
                              │                              ├── Auth (Bearer token, cache Redis)
                              │                              ├── AES-256-CBC encrypt/decrypt
                              │                              └── Retry + audit (last_error, last_response_json)
                              ▼
                    [API SIMKOPDES dev/prod]
```

- **Outbox pattern:** request diantre di tabel `simkopdes_outboxes`, diproses job `ProcessSimkopdesOutbox` (tidak melempar error ke UI admin).
- **Partnership wajib** per NIKOP sebelum `GET sync-cooperative`.
- **Scheduler:** `simkopdes:process-outbox` setiap 5 menit (`routes/console.php`).

---

## Konfigurasi environment

Tambahkan ke `.env`:

```env
SIMKOPDES_ENABLED=true
SIMKOPDES_BASE_URL=https://dev.api.merahputih.kop.id
SIMKOPDES_CIN=                    # Customer Identification Number dari SIMKOPDES
SIMKOPDES_SECRET_KEY=             # Key AES-256-CBC
SIMKOPDES_SECRET_KEY_IV=           # IV (16 byte)

# Opsional (ada default di config/simkopdes.php)
SIMKOPDES_TIMEOUT_SECONDS=20
SIMKOPDES_CONNECT_TIMEOUT_SECONDS=10
SIMKOPDES_RETRY_DELAYS_MS=200,500,1000
SIMKOPDES_TOKEN_TTL_SECONDS=3300
SIMKOPDES_TOKEN_CACHE_KEY=simkopdes:token

# Opsional: sync otomatis tiap simpan koperasi (default false — disarankan false untuk 274 koperasi)
SIMKOPDES_AUTO_SYNC_ON_SAVE=false

# Inbound (SIMKOPDES → KDMP, §6) — SIN dibuat oleh KDMP, didaftarkan ke SIMKOPDES
SIMKOPDES_SOURCE_IDENTIFICATION_NUMBER=
SIMKOPDES_INBOUND_TOKEN_TTL_SECONDS=3300
```

Setelah ubah `.env`:

```bash
php artisan config:clear
```

**Prasyarat infrastruktur:**

- `CACHE_STORE=redis` (token auth)
- `QUEUE_CONNECTION=redis` (atau `sync` di local)
- Worker jalan: `composer run dev` (sudah include `queue:listen`) atau `php artisan queue:listen`

Endpoint API **tidak** di `.env`; didefinisikan di `config/simkopdes.php`.

---

## Autentikasi & enkripsi

### Auth

| Item                | Nilai                                                 |
| ------------------- | ----------------------------------------------------- |
| URL                 | `POST {BASE_URL}/api/technology-provider-member/auth` |
| Body                | `{ "customer_identification_number": "<CIN>" }`       |
| Response            | `{ "message": "Success", "token": "..." }`            |
| Header request lain | `Authorization: Bearer {token}`                       |

### Enkripsi AES-256-CBC

- Key + IV dari SIMKOPDES (hanya di `.env`).
- Output OpenSSL default: **base64**.
- Implementasi: `App\Services\Simkopdes\SimkopdesCrypto`

| Konteks                                             | Format data                                        |
| --------------------------------------------------- | -------------------------------------------------- |
| Partnership `nikop`, `partnership_code`             | Enkripsi **per field** (multipart)                 |
| `GET sync-cooperative` — NIKOP di URL               | **Plaintext** di path                              |
| `GET sync-cooperative` — response `data`            | **Terenkripsi** → decrypt → JSON                   |
| `POST` umum (anggota, transaksi, simpanan, laporan) | Body `{ "data": "<ciphertext base64 dari JSON>" }` |

---

## Daftar API (dokumen resmi)

Base URL dev: `https://dev.api.merahputih.kop.id`

### a. Permohonan verifikasi koperasi

| #   | Method | Endpoint                                                                                                | Keterangan                                                                                         |
| --- | ------ | ------------------------------------------------------------------------------------------------------- | -------------------------------------------------------------------------------------------------- |
| 1   | POST   | `/api/technology-provider-member/auth`                                                                  | CIN → token                                                                                        |
| 2   | POST   | `/api/technology-provider-member/cooperative-provider-partnership/institution-partnership-verification` | Multipart: `nikop` (encrypted), `partnership_code` (encrypted), `dokumen_kerjasama` (PDF max 25MB) |

Response sukses partnership: `{ "message": "Success", "data": [] }` atau `"Verification successful"`.

### b. Kelengkapan data koperasi

| #   | Method | Endpoint                                                          | Keterangan                                              |
| --- | ------ | ----------------------------------------------------------------- | ------------------------------------------------------- |
| 1   | POST   | `/api/technology-provider-member/auth`                            | Sama                                                    |
| 2   | GET    | `/api/technology-provider-member/sync-cooperative/by-nik/{nikop}` | NIKOP **plaintext** di URL; response `data` terenkripsi |

**Contoh struktur JSON setelah decrypt** (dari testing Rancailat, 2026):

```json
{
    "koperasi": {
        "nik": 6300000000220,
        "nama_sk": "KOPERASI DESA MERAH PUTIH RANCAILAT",
        "nomor_sk": "AHU-0000220.AH.01.01.TAHUN 2026",
        "nama_koperasi": "KOPERASI DESA MERAH PUTIH RANCAILAT"
    },
    "kedudukan": {
        "rt": "004",
        "rw": "001",
        "alamat": "RANCAILAT",
        "kode_pos": "70247",
        "provinsi": "36",
        "kabupaten": "36.03",
        "kecamatan": "36.03.06",
        "kelurahan": "36.03.06.2003",
        "provinsi_name": "BANTEN",
        "kabupaten_name": "KAB. TANGERANG",
        "kecamatan_name": "Kresek",
        "kelurahan_name": "Rancailat"
    },
    "anggota": [],
    "aktivitas_usaha": [
        { "kode": "...", "judul": "...", "jenis_usaha": "Utama" }
    ],
    "pengawas_pengurus": [
        {
            "nik": "...",
            "nama": "...",
            "jabatan": "KETUA",
            "status": "PENGURUS"
        }
    ]
}
```

### 6. Pertukaran data koperasi dan anggota

| Method | Endpoint                                                  | Body                                               |
| ------ | --------------------------------------------------------- | -------------------------------------------------- |
| POST   | `/api/technology-provider-member/sync-cooperative-member` | `{ "data": encrypted }` — satu anggota per request |

Struktur anggota (sebelum encrypt): `nama`, `jenis_kelamin`, `jabatan`, `posisi`, `niak`, `nik`, `phone`, `email`, `nikop`.

### Aktivasi anggota awal (koperasi yang sudah punya anggota sebelum integrasi SIMKOPDES)

| Method | Endpoint                                                                     | Body                                                     |
| ------ | ---------------------------------------------------------------------------- | -------------------------------------------------------- |
| POST   | `/api/technology-provider-member/sync-initial-activation-cooperative-member` | `{ "data": encrypted }` — bulk `nikop` + array `anggota` |

### 7. Laporan keuangan

| Method | Endpoint                                                                    | Body                    |
| ------ | --------------------------------------------------------------------------- | ----------------------- |
| POST   | `/api/technology-provider-member/sync-technology-provider-financial-report` | `{ "data": encrypted }` |

Referensi SAK: https://s.simkopdes.go.id/sakkdmp  
Periode: Kuartal 1–4 + Tahunan.

### 9–10. Standarisasi produk nasional

| Method | Endpoint                                                               | Keterangan                             |
| ------ | ---------------------------------------------------------------------- | -------------------------------------- |
| GET    | `/api/technology-provider-member/sync-national-product?search=&page=4` | Response paginated, `data` terenkripsi |

**Struktur respons (teruji 2026):**

- Root: `message`, `status`, `data` (ciphertext), `pagination` (plaintext).
- Setelah decrypt `data`: array langsung `[{ "kode_produk", "nama_produk", "barcode_produk" }, ...]`.
- `pagination`: `current_page`, `last_page`, `per_page`, `total`, `has_more`, `next_cursor`.
- Katalog sangat besar (~2,4 juta item) — gunakan `--search=` dan `--max-pages` kecil, hindari full sync.

**Cache lokal:** tabel `simkopdes_national_products`, fallback `SKU999999999` / BARANG LAINNYA.

**Form produk (admin koperasi):** field **Produk Nasional** (`simkopdes_product_code`) muncul jika `SIMKOPDES_ENABLED=true`. Ketik di select (min. 2 huruf, mis. `kopi`) → sistem **otomatis** GET ke SIMKOPDES, cache ke DB, tampilkan opsi. Tidak perlu jalankan command manual untuk tiap pencarian. Command `sync-national-products` hanya untuk backfill/opsional.

Env live search (default aktif): `SIMKOPDES_NATIONAL_PRODUCTS_LIVE_SEARCH`, `..._MIN_CHARS=2`, `..._MAX_PAGES=2`, `..._CACHE_MINUTES=10`.

```bash
php artisan simkopdes:sync-national-products --page=1 --max-pages=1
php artisan simkopdes:sync-national-products --search=beras --max-pages=5
php artisan simkopdes:decrypt-file simkopdes-national-product-page1.txt --limit=2
```

### 10. Transaksi produk (harian)

| Method | Endpoint                                                                       | Body                    |
| ------ | ------------------------------------------------------------------------------ | ----------------------- |
| POST   | `/api/technology-provider-member/sync-technology-provider-product-transaction` | `{ "data": encrypted }` |

- Cut-off pengiriman: **03:00** untuk periode hari sebelumnya.
- Produk tidak standar → `kode_produk_terstandarisasi`: `SKU999999999` (Barang Lainnya).
- Agregasi per produk dari POS `completed`: `nilai_transaksi_produk` = `SUM(subtotal)`, `volume_transaksi_produk` = `SUM(quantity × conversion_factor)` (base unit).
- `internal_tp_kode_produk` = barcode produk, `internal_tp_nama_produk` = nama produk.
- Command: `php artisan simkopdes:sync-product-transactions {nikop?} [--date=Y-m-d] [--from= --to=] [--dry-run]` (default: kemarin). Dijadwalkan harian 03:00.

### 11. Simpanan anggota

| Method | Endpoint                                                                      | Body                    |
| ------ | ----------------------------------------------------------------------------- | ----------------------- |
| POST   | `/api/technology-provider-member/sync-technology-provider-cooperative-saving` | `{ "data": encrypted }` |

Tipe: Simpanan Pokok, Simpanan Wajib, Simpanan Sukarela.

### 7. Laporan keuangan (standar KDKMP)

| Method | Endpoint                                                                       | Body                    |
| ------ | ------------------------------------------------------------------------------ | ----------------------- |
| POST   | `/api/technology-provider-member/sync-technology-provider-financial-report`    | `{ "data": encrypted }` |

- KDMP memakai standar **KDKMP**; blok `laporan_keuangan_sakep` & `laporan_keuangan_emkm` dikirim **kosong**.
- Periode: kuartalan (Q1–Q4) atau tahunan.
- **Posisi keuangan** (`laporan_posisi_keuangan_kdkmp`): saldo **kumulatif** s.d. tanggal akhir periode.
- **Laba rugi** (`laporan_laba_rugi_kdkmp`): **mutasi** sepanjang periode, jurnal `closing` **dikecualikan**.
- Hanya jurnal `status = posted` per `cooperative_id` yang dihitung.
- **Sumber template + pemetaan COA = database** (sejak versi ini). Tabel `simkopdes_financial_accounts` (struktur akun KDKMP) + `simkopdes_financial_account_mappings` (kode COA KDMP per akun). Superadmin mengelola pemetaan lewat UI: **Integrasi SIMKOPDES → Pemetaan Laporan Keuangan** (`SimkopdesFinancialAccountResource`). `config/simkopdes_financial_kdkmp.php` kini menjadi sumber **seed** (`SimkopdesFinancialAccountSeeder`) sekaligus **fallback** bila tabel kosong. Tiap baris bernilai punya `normal` (debit/credit) + daftar kode COA. Roll-up: `amount = normal=='debit' ? (debit-kredit) : (kredit-debit)`, dijumlah lintas akun.
- **Pemetaan per koperasi**: mapping default bersifat **global** (`cooperative_id = null`, berlaku semua koperasi). Superadmin dapat menambah **override per koperasi**; bila ada override untuk suatu akun, override menggantikan mapping global untuk koperasi tersebut.
- ⚠️ **Pemetaan COA KDMP → SIMKOPDES adalah asumsi** dan perlu divalidasi tim akuntansi (sektor SIMKOPDES: Sembako/Apotek/Klinik/Logistik/Gudangan ≠ sektor KDMP: Gerai/Pertanian/Perikanan/Perkebunan). Akun tanpa padanan = `amount` 0.
- **COA kustom koperasi**: koperasi boleh menambah akun sendiri (mis. "Bank BCA"). Agar saldonya ikut terhitung, **buat sebagai sub-akun** (`parent_id`) dari akun global yang sudah dipetakan (mis. induk "1102 Bank"). Mapper otomatis me-roll-up seluruh turunan akun yang dipetakan ke kode SIMKOPDES induknya. Akun kustom **tanpa induk** dan dengan kode di luar `map` tidak akan terhitung.
- Command: `php artisan simkopdes:sync-financial-report {nikop?} [--quarter=1-4] [--year=] [--annual] [--from= --to=] [--dry-run]` (default: kuartal yang baru selesai). Dijadwalkan tiap awal kuartal (1 Jan/Apr/Jul/Okt 04:00).

---

## Status implementasi di KDMP

| Modul API                       | Status | Catatan                                                                           |
| ------------------------------- | ------ | --------------------------------------------------------------------------------- |
| Auth + token cache              | ✅     | `SimkopdesTokenManager`                                                           |
| AES encrypt/decrypt             | ✅     | `SimkopdesCrypto`                                                                 |
| Partnership verification        | ✅     | Command + HTTP multipart                                                          |
| Sync koperasi GET               | ✅     | Observer + outbox + decrypt                                                       |
| Mapper inbound koperasi         | ✅     | `nik`, `legal_number`, `name`, `address`, `rt`, `rw`, `postal_code`, `village_id` |
| `pengawas_pengurus`             | ✅     | Tabel `cooperative_officials` (replace on resync)                                 |
| `aktivitas_usaha` (KBLI)        | ✅     | Tabel `cooperative_business_activities` (replace on resync)                       |
| Sync anggota (§6 inbound TPM)   | ✅     | `POST /api/technology-provider-member/auth` + `sync-cooperative-member`           |
| Initial activation anggota (§8) | ✅     | `simkopdes:sync-initial-activation-members` + outbox POST                         |
| Produk nasional GET             | ✅     | Cache `simkopdes_national_products` + command sync                                |
| Form produk → Produk Nasional   | ✅     | `products.simkopdes_product_code` + auto-fill nama                                |
| Transaksi produk POST (§10)     | ✅     | Command `simkopdes:sync-product-transactions` + `SimkopdesProductTransactionPayloadMapper` + schedule 03:00 |
| Simpanan POST (§11)             | ✅     | Observer + `SimkopdesSavingPayloadMapper` + outbox saat transaksi dikonfirmasi      |
| Laporan keuangan POST (§7)      | ✅     | Command `simkopdes:sync-financial-report` + `SimkopdesFinancialReportPayloadMapper` (standar KDKMP) + schedule kuartalan |
| UI antrian Superadmin           | ✅     | `SimkopdesOutboxResource` — developer/superadmin saja                             |
| UI pemetaan laporan keuangan    | ✅     | `SimkopdesFinancialAccountResource` + DB (`simkopdes_financial_accounts` & `_mappings`) — superadmin atur mapping/override per koperasi |

---

## Urutan integrasi yang disarankan

```
[SELESAI] 1. Auth + Enkripsi
[SELESAI] 2. Partnership per NIKOP
[SELESAI] 3. Sync koperasi GET (dasar)
[SELESAI] 4. Mapper: pengurus, aktivitas usaha, kedudukan (RT/RW/kode pos)
    ↓
[SELESAI] 5a. Initial activation anggota (bulk §8) — `php artisan simkopdes:sync-initial-activation-members {nikop}`
[SELESAI] 5b. Sync anggota inbound (§6 POST ke domain TPM / sync-cooperative-member)
    ↓
6. Master produk nasional (GET sync-national-product) — **cache lokal + fallback SKU999999999**
    ↓
[SELESAI] 7. Transaksi produk harian (POST, agregasi POS)
    ↓
[SELESAI] 8. Simpanan anggota (POST, dari modul simpanan)
    ↓
[SELESAI] 9. Laporan keuangan (POST, paling kompleks — standar KDKMP)
```

**Prioritas bisnis:** Fase 4 → 5 → 6 → 7 → 8 → 9.

---

## Panduan testing

Untuk **uji internal lengkap** (Langkah 0–11, semua modul), lihat [SIMKOPDES_UJI_LOKAL.md](./SIMKOPDES_UJI_LOKAL.md).  
Untuk **persiapan UAT formal** bersama tim SIMKOPDES (9 poin plan, data sheet, urutan GMeet), lihat [SIMKOPDES_UAT_PERSIAPAN.md](./SIMKOPDES_UAT_PERSIAPAN.md).

### 1. Tes koneksi (CLI)

```bash
php artisan config:clear
php artisan simkopdes:test-auth
```

Harus: `Auth OK` + `AES OK`.

### 2. Enkripsi field partnership (Bruno/Postman)

```bash
php artisan simkopdes:encrypt-fields "6300000000220" "KODE_PARTNERSHIP"
```

Paste output ke multipart `nikop` dan `partnership_code` (bukan plaintext).

### 3. Partnership (sekali per koperasi)

- Bruno: `POST .../institution-partnership-verification`
- Atau: `php artisan simkopdes:submit-partnership {nikop} {code} {path/pdf}`

### 4. Sync koperasi

- Bruno: `GET .../sync-cooperative/by-nik/6300000000220` + Bearer token
- KDMP UI: Superadmin → **Sync koperasi** (tombol di Antrian SIMKOPDES)
- KDMP otomatis: simpan koperasi yang punya NIKOP → `CooperativeObserver`
- CLI: `php artisan simkopdes:sync-cooperative "6300000000220"`

### 5. Aktivasi awal anggota (§8, bulk ke merahputih)

Prasyarat: partnership OK, anggota **active** punya NIK.

```bash
php artisan simkopdes:sync-initial-activation-members "6300000000220" --dry-run
php artisan simkopdes:sync-initial-activation-members "6300000000220"
php artisan simkopdes:process-outbox
```

Env opsional: `SIMKOPDES_INITIAL_ACTIVATION_CHUNK_SIZE=50`, `SIMKOPDES_INITIAL_ACTIVATION_STATUSES=active`.

### 6. Inbound anggota dari SIMKOPDES (§6)

SIMKOPDES memanggil KDMP (bukan sebaliknya). Daftarkan URL + `SIMKOPDES_SOURCE_IDENTIFICATION_NUMBER` ke tim SIMKOPDES.

| Endpoint     | URL relatif                                                                                                                             |
| ------------ | --------------------------------------------------------------------------------------------------------------------------------------- |
| Auth         | `POST /api/technology-provider-member/auth` body `{ "source_identification_number": "..." }`                                            |
| Sync anggota | `POST /api/technology-provider-member/sync-cooperative-member` header `Authorization: Bearer {token}`, body `{ "data": "<encrypted>" }` |

Contoh base URL production: `https://simerahputihdiskum.tangerangkab.go.id`  
Staging (subfolder): `https://dev.tangerangkab.my.id/kdkmp-cms`

### 7. Verifikasi hasil

| Tempat                             | Yang dicek                                                  |
| ---------------------------------- | ----------------------------------------------------------- |
| **Antrian SIMKOPDES** (superadmin) | Status **Berhasil**, JSON respons terdekripsi               |
| **Data Koperasi**                  | Nama, NIK, nomor SK, alamat, desa (jika kode wilayah cocok) |

### Checklist testing selesai

- [ ] `simkopdes:test-auth` sukses
- [ ] Partnership sukses untuk NIKOP uji
- [ ] Sync dari UI/command → status Berhasil
- [ ] Field koperasi di admin ter-update sesuai JSON pusat

---

## UI Superadmin (antrian)

| Item               | Detail                                                                                                |
| ------------------ | ----------------------------------------------------------------------------------------------------- |
| URL panel          | `/superadmin`                                                                                         |
| Menu               | **Integrasi SIMKOPDES → Antrian SIMKOPDES**                                                           |
| Akses              | Hanya **superadmin platform** (`cooperative_id` null) — untuk developer/ops teknis                    |
| Fitur              | Daftar antrian, filter status, view JSON, proses ulang, proses antrian menunggu, sync koperasi manual |
| Auto-refresh tabel | 10 detik                                                                                              |

Admin koperasi **tidak** melihat menu ini; operasional cukup lewat **Data Koperasi**.

---

## Struktur kode

| Path                                                             | Fungsi                                               |
| ---------------------------------------------------------------- | ---------------------------------------------------- |
| `config/simkopdes.php`                                           | Config & endpoint hardcoded                          |
| `app/Services/Simkopdes/SimkopdesCrypto.php`                     | AES-256-CBC                                          |
| `app/Services/Simkopdes/SimkopdesTokenManager.php`               | Auth + cache token                                   |
| `app/Services/Simkopdes/SimkopdesHttpClient.php`                 | HTTP GET/POST + multipart partnership                |
| `app/Services/Simkopdes/SimkopdesOutboxService.php`              | Enqueue, retry, dispatch pending                     |
| `app/Services/Simkopdes/SimkopdesResponseDecoder.php`            | Decrypt field `data`                                 |
| `app/Services/Simkopdes/SimkopdesCooperativeSyncService.php`     | Map JSON → `Cooperative`, officials, KBLI            |
| `app/Services/Simkopdes/SimkopdesNationalProductSyncService.php` | Pull cache produk nasional                           |
| `app/Models/SimkopdesNationalProduct.php`                        | Master produk nasional (global)                      |
| `app/Models/CooperativeOfficial.php`                             | Pengurus/pengawas dari SIMKOPDES                     |
| `app/Models/CooperativeBusinessActivity.php`                     | Aktivitas usaha (KBLI)                               |
| `app/Services/Simkopdes/SimkopdesPayloadMapper.php`              | Map outbound (laporan simpanan, dll.)                |
| `app/Models/SimkopdesOutbox.php`                                 | Model outbox                                         |
| `app/Jobs/ProcessSimkopdesOutbox.php`                            | Proses antrian                                       |
| `app/Observers/CooperativeObserver.php`                          | Trigger sync saat koperasi disimpan                  |
| `app/Observers/SavingTransactionObserver.php`                    | Antre laporan simpanan (jika endpoint dikonfigurasi) |
| `app/Filament/Superadmin/Resources/SimkopdesOutboxes/`           | UI antrian                                           |

### Artisan commands

| Command                                               | Fungsi                                                           |
| ----------------------------------------------------- | ---------------------------------------------------------------- |
| `simkopdes:test-auth`                                 | Tes CIN + AES roundtrip                                          |
| `simkopdes:encrypt-fields {nikop} {partnership_code}` | Ciphertext untuk Bruno                                           |
| `simkopdes:submit-partnership {nikop} {code} {pdf}`   | Submit partnership                                               |
| `simkopdes:sync-cooperative {nikop?}`                 | Antre sync satu/semua koperasi                                   |
| `simkopdes:process-outbox`                            | Dispatch pending (scheduler tiap 5 menit)                        |
| `simkopdes:sync-national-products`                    | Pull cache produk nasional (`--page`, `--max-pages`, `--search`) |
| `simkopdes:decrypt-file {path}`                       | Decrypt ciphertext file (debug Bruno)                            |

### Tes otomatis

- `tests/Unit/SimkopdesCryptoTest.php`
- `tests/Unit/SimkopdesHttpClientTest.php`
- `tests/Feature/SimkopdesCooperativeSyncTest.php`
- `tests/Feature/SimkopdesOutboxServiceTest.php`
- `tests/Feature/SimkopdesEncryptFieldsCommandTest.php`
- `tests/Feature/SimkopdesNationalProductSyncTest.php`

---

## Troubleshooting

| Gejala                              | Penyebab umum                               | Solusi                                                          |
| ----------------------------------- | ------------------------------------------- | --------------------------------------------------------------- |
| 404 Resource not found (sync)       | Endpoint/auth salah                         | Pakai `technology-provider-member`, bukan `technology-provider` |
| Partnership not found (sync)        | Belum partnership                           | Submit verification dulu                                        |
| Cooperative not found (partnership) | `nikop`/`partnership_code` plaintext        | Enkripsi per field                                              |
| 422 CIN invalid                     | URL auth salah                              | `POST .../technology-provider-member/auth`                      |
| UI tidak update                     | Queue mati                                  | `composer run dev` atau `queue:listen`                          |
| Desa tidak terisi                   | Kode kelurahan tidak ada di `villages.code` | Samakan master wilayah (contoh: `36.03.06.2003`)                |
| Menu antrian tidak muncul           | Bukan superadmin platform                   | Login akun tanpa `cooperative_id`                               |

---

## Riwayat keputusan teknis

| Tanggal | Keputusan                                                                                                    |
| ------- | ------------------------------------------------------------------------------------------------------------ |
| 2026-02 | Refactor penamaan Merah Putih → **SIMKOPDES** (`config/simkopdes.php`, tabel `simkopdes_outboxes`)           |
| 2026-02 | Auth default: **`technology-provider-member/auth`** + body `customer_identification_number`                  |
| 2026-02 | Sync koperasi: **GET** (bukan POST terenkripsi); NIKOP plaintext di URL                                      |
| 2026-02 | Partnership: field terenkripsi terpisah; PDF multipart                                                       |
| 2026-02 | Job outbox **tidak re-throw** ke UI (aman saat `SyncQueue` / edit koperasi)                                  |
| 2026-02 | Endpoint tidak di `.env` (hardcode di config)                                                                |
| 2026-02 | UI **Antrian SIMKOPDES** hanya Superadmin — bukan admin koperasi                                             |
| 2026-02 | Testing sukses: NIKOP `6300000000220`, Koperasi Desa Merah Putih Rancailat — partnership + sync + decrypt OK |
| 2026-05 | Fase 2: `cooperative_officials`, `cooperative_business_activities`, kolom `rt`/`rw`/`postal_code`            |
| 2026-05 | Merge aman: fill-only-empty + auto sync on save default off                                                  |

---

## Referensi

- PDF integrasi di root repo (jika ada): `[1 Februari 2026] Integrasi Data Koperasi Desa_Kelurahan Merah Putih...pdf`
- SAK laporan keuangan: https://s.simkopdes.go.id/sakkdmp
- Environment dev API: `https://dev.api.merahputih.kop.id`

---

_Terakhir diperbarui: Mei 2026 — sesuai implementasi branch integrasi SIMKOPDES KDMP._
