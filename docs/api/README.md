# Dokumentasi API

Index dokumentasi API aplikasi koperasi setelah standarisasi kontrak.

## Mulai di sini (fondasi)

Baca berurutan sebelum modul bisnis:

1. [Overview](./_conventions/overview.md) — base URL, auth, envelope
2. [Error handling](./_conventions/error-handling.md) — field `code`, validasi
3. [Pagination](./_conventions/pagination.md) — `meta.pagination` + `links`
4. [Versioning](./_conventions/versioning.md) — `/api/v1` vs legacy `/api`
5. [Idempotency](./_conventions/idempotency.md) — header `Idempotency-Key`

## Base URL

```text
http://127.0.0.1:8000/api/v1
```

Legacy (deprecated): `http://127.0.0.1:8000/api`

## Auth ringkas

```http
Authorization: Bearer {access_token}
Accept: application/json
```

## Roadmap dokumentasi modul

Urutan penulisan mengikuti migrasi API. Status: fondasi selesai; modul menyusul.

| Urutan | Modul | Target path | Status |
| --- | --- | --- | --- |
| 1 | Auth | [`auth/README.md`](./auth/README.md) | ✅ Selesai |
| 2 | Savings | `savings/README.md` | Menyusul ([savings.md](./savings.md) lama) |
| 3 | Program Tabungan | `program-tabungan/README.md` | Belum ada |
| 4 | Marketplace / Order / Cart | `marketplace/README.md` | Menyusul ([marketplace.md](./marketplace.md) lama) |
| 5 | Loan | `loan/README.md` | Menyusul (file `loan-*.md` lama) |
| 6 | Member | `member/` | Menyusul (alamat, bank, resign, SHU, notifikasi) |
| 7 | Report | `report/README.md` | Belum ada |
| 8 | Courier | `courier/README.md` | Menyusul ([API_COURIER_ENDPOINTS.md](./API_COURIER_ENDPOINTS.md) lama) |
| 9 | Article | `article/README.md` | Belum ada |
| 10 | Geocoding | `geocoding/README.md` | Menyusul ([GEOCODING_API.md](./GEOCODING_API.md) lama) |
| 11 | Payment | `payment/` | Menyusul (methods + gateway lama) |

## Modul siap pakai

- [Auth](./auth/README.md) — login, register, profil, OTP, verifikasi anggota, lokasi/koperasi
- [_conventions/](./_conventions/overview.md) — kontrak envelope, error `code`, pagination, versioning, idempotency

## File modul lama (masih ada)

File flat di folder ini (`savings.md`, `marketplace.md`, dll.) masih tersedia sebagai referensi historis, tetapi **belum** sepenuhnya diselaraskan dengan `/api/v1`, `code`, `meta.pagination`, dan idempotency. Modul diganti bertahap ke struktur folder (Auth sudah dipindah; `authentication.md` & `API_FORGOT_PASSWORD.md` dihapus).

## Integrasi eksternal (di luar `/api/v1`)

- [Payment Gateway / VA BTN](./payment-gateway.md)
- [SIMKOPDES](../SIMKOPDES_INTEGRASI.md)

## Changelog

Perubahan dokumentasi: [../CHANGELOG.md](../CHANGELOG.md)

---

**Last updated:** 22 Juli 2026  
**API kanonik:** `/api/v1`
