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

## Environment

| File | `base_url` | `base_url_inbound` |
| --- | --- | --- |
| Environment Local | `http://127.0.0.1:8000/api/v1` | `http://127.0.0.1:8000/api` |
| SIMKOPDES Inbound Local | `/api` | `/api` |
| Environment Staging Kominfo | `.../api/v1` | `.../api` |
| Env Production | `.../api/v1` | `.../api` |
| Simkopdes Dev | API Merah Putih (outbound) | — |

Variable: `token` (auto dari Login), `gateway_session_id` (dari response `payment.session_id`).

## Fixtures upload

Folder `fixtures/` berisi file contoh untuk request multipart (PNG/PDF minimal). Path relatif dari root collection, mis. `fixtures/sample.png`. Ganti dengan file uji Anda jika perlu.

## Struktur modul

| Folder | Docs |
| --- | --- |
| `auth/` (+ `locations/`, `profile/`, `password-reset/`, `member-verification/`) | [auth](../docs/api/auth/README.md) |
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

1. **Environment Local** → **auth/Login**
2. Modul bisnis — query params list endpoint disabled by default (enable saat uji)
3. Mutasi finansial: **`Idempotency-Key: {{$uuid}}`**
4. Payment automatic: **payment/methods** → transaksi → **payment/gateway/Poll Session**

## Changelog

| Tanggal | Perubahan |
| --- | --- |
| 2026-07-22 | Kosmetik: subfolder kebab-case, fixtures upload, runtime vars ID, hapus Content-Type di GET, PATCH cart/bank-account, GET /user |
| 2026-07-22 | Penamaan seragam: folder kebab-case + file `{Action} {Resource}.yml` |
| 2026-07-22 | Fase 3: struktur = docs/api, query params lengkap |
| 2026-07-22 | Fase 1–2: path fix, Idempotency-Key, modul baru |
