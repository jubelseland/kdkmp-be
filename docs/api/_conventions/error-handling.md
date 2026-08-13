# Error Handling

Panduan seragam untuk respons gagal API aplikasi. **Satu-satunya sumber** untuk kontrak error — jangan pakai dokumen flat lama.

## Aturan utama

1. Setiap respons gagal punya `success: false`, `message`, dan **`code`** (string stabil).
2. Client memutuskan alur berdasarkan **`code`**, bukan teks `message`.
3. Field `errors` hanya muncul pada kegagalan validasi (`422` / `validation_failed`).
4. Jangan mengandalkan `message` untuk branching (teks bisa berubah / diterjemahkan).

## Bentuk respons

### Error umum

```json
{
  "success": false,
  "message": "Resource not found",
  "code": "not_found"
}
```

### Validasi gagal (422)

```json
{
  "success": false,
  "message": "Validation failed",
  "code": "validation_failed",
  "errors": {
    "email": ["The email field is required."],
    "amount": ["The amount must be at least 10000."]
  }
}
```

## HTTP status yang dipakai

| Status | Arti singkat | Contoh |
| --- | --- | --- |
| `200` / `201` | Sukses (bukan error) | Baca / create |
| `400` | Bad request bisnis | `courier.insufficient_balance`, `resignation.pending_exists` |
| `401` | Tidak terautentikasi | Token hilang / invalid |
| `403` | Dilarang | Tidak punya akses |
| `404` | Tidak ditemukan | Resource / endpoint |
| `409` | Konflik | `idempotency_key_conflict` |
| `422` | Validasi / unprocessable | Form Request, aturan domain |
| `429` | Rate limit | Throttle |
| `500` | Server error | Exception tak tertangani |

## HTTP status ↔ code bawaan

Jika domain tidak mengirim `code` eksplisit, server memakai default berikut:

| HTTP | `code` default |
| --- | --- |
| 401 | `unauthenticated` |
| 403 | `forbidden` |
| 404 | `not_found` |
| 405 | `method_not_allowed` |
| 422 | `unprocessable` (atau `validation_failed` untuk Form Request) |
| 429 | `too_many_requests` |
| 500 | `server_error` |

Endpoint yang tidak ada:

| HTTP | `code` |
| --- | --- |
| 404 | `endpoint_not_found` |

## Code domain (contoh)

Pola: `{domain}.{alasan}` (snake_case).

| Modul | Contoh `code` |
| --- | --- |
| Auth | `auth.invalid_credentials`, `auth.otp_invalid`, `auth.email_unchanged` |
| Savings | `saving.account_not_found`, … |
| Order | `order.not_found`, `order.cannot_cancel`, `order.cannot_confirm_delivery` |
| Member | `member_not_found`, `notification.not_found` |
| Geocoding | `geocoding.address_not_found`, `geocoding.coordinates_not_found` |
| Payment | `payment_method.not_found`, `payment_gateway.session_not_found` |
| Idempotency | `idempotency_key_required`, `idempotency_key_conflict`, `idempotency_in_progress` |

Daftar lengkap per endpoint ada di dokumentasi modul masing-masing.

## Panduan client (mobile)

```text
if (!response.success) {
  switch (response.code) {
    case 'unauthenticated':
      // refresh token / ke layar login
      break;
    case 'validation_failed':
      // tampilkan errors per field
      break;
    case 'idempotency_key_conflict':
      // key sama, payload beda → buat key baru
      break;
    default:
      // tampilkan message sebagai fallback UI
  }
}
```

Jangan branch dari HTTP status saja untuk kasus bisnis (banyak domain memakai `404`/`422` dengan `code` berbeda).

## Yang tidak boleh dilakukan

- Branching hanya dari `message` ("Email atau password salah").
- Menganggap semua 404 sama — cek `code` (`not_found` vs `endpoint_not_found` vs `saving.account_not_found`).
- Mengirim ulang mutasi finansial tanpa `Idempotency-Key` di `/api/v1`.
- Memakai konstanta error lama bergaya `UNAUTHORIZED` / `VALIDATION_FAILED` — kontrak resmi adalah string `code` di JSON.
