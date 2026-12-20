# Bruno Collection — KDMP API

Collection uji manual API, selaras dengan [docs/api/](../docs/api/).

**Base URL kanonik:** `{{base_url}}` = `.../api/v1`

## Buka collection

Bruno → **Open Collection** → folder `bruno/` di root repo.

> Tutup collection lama di OneDrive sebelum buka path repo agar tidak lock file (Windows).

## Konvensi penamaan

| Level | Pola | Contoh |
| --- | --- | --- |
| Modul | slug = `docs/api/{modul}` | `auth/`, `savings/`, `program-tabungan/` |
| Subfolder | kebab-case, resource API | `bank-accounts/`, `password-reset/` |
| File request | `{Action} {Resource}.yml` | `List Accounts.yml`, `Create Deposit.yml` |
| Aksi standar | `List`, `Show`, `Create`, `Update`, `Delete`, `Cancel` | `Show Profile.yml`, `List Orders.yml` |

Tanpa prefix HTTP (`GET`/`POST`), tanpa nomor urut (`1.1`, `2.3`), tanpa suffix `by ID` / `by Slug`.

## Body request

- **JSON** untuk semua request yang tidak mengunggah file.
- **Multipart** hanya untuk endpoint yang menerima file (`transfer_proof`, `prescription_file`, foto, dokumen). Field file opsional dibiarkan `disabled` agar mudah dipakai untuk metode VA.
- Endpoint transaksi wajib header `Idempotency-Key: {{$randomUUID}}` (nilai baru setiap Send).

## Environment

| File | `base_url` | `base_url_inbound` |
| --- | --- | --- |
| Local | `http://127.0.0.1:8000/api/v1` | `http://127.0.0.1:8000/api` |
| Staging Jubelse | `https://dev-kdkmp.jubelse.com/api/v1` | `.../api` |
| Staging Kominfo | `.../api/v1` | `.../api` |
| Production | `.../api/v1` | `.../api` |
| SIMKOPDES Inbound Local | `/api` | `/api` |
| SIMKOPDES Dev | API Merah Putih (outbound) | — |

Nilai `user_*` dan `gateway_*` sengaja kosong di file; terisi otomatis saat dipakai.

Variable:

| Variable | Sumber |
| --- | --- |
| `token` (secret) | Otomatis dari **auth/Login** |
| `gateway_session_id`, `gateway_va_number`, `gateway_amount` | Otomatis dari response create transaksi VA (savings, loan, checkout, program) dan **payment/gateway/Poll Session** |
| `gateway_trx_id` | Manual dari server (lihat Docs **Simulate BTN Callback**) |
| `btn_api_secret` (secret) | Manual: `BTN_API_SECRET` server tujuan, hanya Local/Staging |

## Uji VA BTN

1. Buat transaksi dengan metode bayar `payment_mode: automatic` → VA tersimpan ke env.
2. **payment/gateway/Poll Session** untuk cek status (`pending` / `paid` / `expired` / `failed`).
3. **payment/gateway/Simulate BTN Callback** untuk mensimulasikan pembayaran tanpa menunggu BTN (signature HMAC dihitung otomatis).

## Fixtures upload

Folder `fixtures/` berisi file contoh untuk request multipart (PNG/PDF minimal). Path relatif dari root collection, mis. `fixtures/sample.png`. Ganti dengan file uji Anda jika perlu.

## Struktur modul

| Folder | Docs |
| --- | --- |
| `auth/` (+ `locations/`, `profile/`, `password-reset/`, `phone-verification/`, `member-verification/`) | [auth](../docs/api/auth/README.md) |
| `savings/` | [savings](../docs/api/savings/README.md) |
| `program-tabungan/` | [program-tabungan](../docs/api/program-tabungan/README.md) |
| `marketplace/` | [marketplace](../docs/api/marketplace/README.md) |
| `loan/` | [loan](../docs/api/loan/README.md) |
| `member/` | [member](../docs/api/member/README.md) |
| `report/` | [report](../docs/api/report/README.md) |
| `courier/` | [courier](../docs/api/courier/README.md) |
| `article/` | [article](../docs/api/article/README.md) |
| `geocoding/` | [geocoding](../docs/api/geocoding/README.md) |
| `payment/` | [payment](../docs/api/payment/README.md) |
| `integrations/simkopdes/` | [SIMKOPDES](../docs/integrations/simkopdes/README.md) |

## Urutan uji

0. Akun baru: **auth/registration/Send Registration OTP** → **Verify Registration OTP** → **auth/Register**
1. **Local** → **auth/Login** (`login`: email, nomor HP, atau nomor anggota)
   - Akun lama wajib verifikasi nomor untuk keanggotaan, keuangan, dan kurir: **auth/phone-verification/Send Phone OTP** → **Verify Phone**. Tanpa itu membalas `403 auth.phone_unverified`; belanja tetap terbuka.
   - Uji lokal tanpa WhatsApp: set `AUTH_PHONE_VERIFICATION=false` di `.env`.
   - Layanan anggota mengikuti status (`403 member.not_active` / `member.suspended`), lihat [auth](../docs/api/auth/README.md).
2. Modul bisnis — query params list endpoint disabled by default (enable saat uji)
3. Mutasi finansial: **`Idempotency-Key: {{$randomUUID}}`**
4. Payment automatic: **payment/methods** → transaksi → **payment/gateway/Poll Session**

## Changelog

| Tanggal | Perubahan |
| --- | --- |
| 2026-12-20 | Marketplace: folder favorites (List, Add, Remove Favorite) |
| 2026-12-16 | Login `login`, daftar wajib `phone`, verifikasi nomor HP, reset lewat WhatsApp, Update Email wajib `current_password`, field Checkout yang tidak dipakai dihapus |
| 2026-07-22 | Kosmetik: subfolder kebab-case, fixtures upload, runtime vars ID, hapus Content-Type di GET, PATCH cart/bank-account, GET /user |
| 2026-07-22 | Penamaan seragam: folder kebab-case + file `{Action} {Resource}.yml` |
| 2026-07-22 | Fase 3: struktur = docs/api, query params lengkap |
| 2026-07-22 | Fase 1–2: path fix, Idempotency-Key, modul baru |
