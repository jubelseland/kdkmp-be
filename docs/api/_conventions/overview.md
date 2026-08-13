# API Overview

Kontrak dasar untuk semua endpoint aplikasi (bukan webhook BTN / SIMKOPDES inbound).

## Base URL

| Lingkungan | Base URL kanonik |
| --- | --- |
| Lokal | `http://127.0.0.1:8000/api/v1` |
| Legacy (deprecated) | `http://127.0.0.1:8000/api` |

Integrasi baru **wajib** memakai `/api/v1`. Alias `/api` masih hidup sementara; lihat [versioning.md](./versioning.md).

## Autentikasi

Kebanyakan endpoint memerlukan Bearer token Sanctum:

```http
Authorization: Bearer {access_token}
Content-Type: application/json
Accept: application/json
```

Endpoint publik (tanpa auth): login/register/OTP, lokasi registrasi, artikel, dan sebagian kecil lainnya — detail di dokumentasi modul.

Beberapa endpoint anggota juga membutuhkan data member aktif (`member.exists`). Jika user login tetapi belum punya member:

```json
{
  "success": false,
  "message": "Data anggota tidak ditemukan. Silakan lengkapi data anggota terlebih dahulu.",
  "code": "member_not_found"
}
```

## Envelope respons

Semua respons JSON memakai envelope seragam.

### Sukses

```json
{
  "success": true,
  "message": "Pesan manusiawi (boleh berubah)",
  "data": {}
}
```

- `data` boleh dihilangkan jika tidak ada payload (contoh logout).
- Untuk koleksi terpaginasi, tambah `meta` + `links` — lihat [pagination.md](./pagination.md).

### Gagal

```json
{
  "success": false,
  "message": "Pesan manusiawi",
  "code": "domain.error_code"
}
```

- Client **harus** memakai `code` sebagai discriminator, bukan teks `message`.
- Field `errors` hanya untuk kegagalan validasi (422).
- Detail lengkap: [error-handling.md](./error-handling.md).

## Format tanggal

| Jenis | Contoh field | Format |
| --- | --- | --- |
| Tanggal tanpa waktu | `paid_off_date`, `transaction_date`, `request_date`, `completed_date` | `Y-m-d` (string) |
| Timestamp | `created_at`, `updated_at` | ISO 8601 UTC berakhiran `Z` |

## Rate limiting

Mutasi sensitif memakai throttle khusus (contoh: `transactions`, `checkout`, `auth`, `geocoding`). Jika terlampaui:

```json
{
  "success": false,
  "message": "Too many requests. Please try again later.",
  "code": "too_many_requests"
}
```

Status HTTP: `429`.

## Idempotency

Mutasi finansial di `/api/v1` mewajibkan header `Idempotency-Key`. Detail: [idempotency.md](./idempotency.md).

## Modul terkait

Setelah fondasi ini, lanjut ke dokumentasi per modul di [../README.md](../README.md).
