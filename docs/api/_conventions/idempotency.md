# Idempotency

Mencegah double-submit pada mutasi finansial (setoran, pembayaran, checkout, penarikan, dll.).

## Header

```http
Idempotency-Key: {string unik per operasi logis}
```

| Aturan | Nilai |
| --- | --- |
| Panjang maksimal | 100 karakter |
| Disarankan | UUID v4 / ULID per aksi user (satu tap = satu key) |
| Scope | Per user (actor) + nama operasi + key |

## Kebijakan per versi

| Base | Mode |
| --- | --- |
| `/api/v1/...` | **Required** — tanpa header → `422` + `code: idempotency_key_required` |
| `/api/...` (legacy) | **Optional** — tanpa header tetap diproses; jika header ada, ledger aktif |

## Endpoint yang dilindungi

| Operasi (internal) | Method + path (relatif) |
| --- | --- |
| `savings.deposit` | `POST /savings/deposit` |
| `savings.obligations.pay` | `POST /savings/obligations/pay` |
| `savings.withdrawals.store` | `POST /savings/withdrawals` |
| `loans.payments.store` | `POST /loans/{loan_id}/payments` |
| `orders.checkout` | `POST /orders/checkout` |
| `program.transactions.deposit` | `POST /program-accounts/{account_id}/transactions/deposit` |
| `courier.wallet.withdraw` | `POST /courier/wallet/withdraw` |

## Perilaku

| Situasi | HTTP | `code` | Perilaku |
| --- | --- | --- | --- |
| Key belum pernah dipakai | 2xx/4xx sesuai bisnis | — | Diproses; hasil disimpan di ledger |
| Key sama + payload sama (hash sama) | sama seperti respons pertama | — | **Replay** body tersimpan; header `Idempotency-Replayed: true` |
| Key sama + payload beda | 409 | `idempotency_key_conflict` | Ditolak |
| Request sebelumnya masih `processing` | 409 | `idempotency_in_progress` | Tunggu / retry nanti |
| Tanpa key di `/api/v1` | 422 | `idempotency_key_required` | Ditolak |
| Server error 5xx pada attempt | — | — | Klaim dilepas agar retry dengan key yang sama diizinkan |

Retensi ledger: sekitar **7 hari** (`expires_at`).

## Contoh

### Request sukses pertama

```http
POST /api/v1/savings/deposit HTTP/1.1
Authorization: Bearer {token}
Idempotency-Key: 550e8400-e29b-41d4-a716-446655440000
Content-Type: application/json

{
  "saving_account_id": 1,
  "amount": 50000,
  "payment_method_id": 2
}
```

### Retry dengan key + body yang sama

Server mengembalikan respons tersimpan (bukan membuat transaksi kedua), dengan:

```http
Idempotency-Replayed: true
```

### Conflict

```json
{
  "success": false,
  "message": "Idempotency-Key sudah dipakai dengan payload berbeda.",
  "code": "idempotency_key_conflict"
}
```

## Tips client

1. Generate key **sebelum** request, simpan sampai UI mendapat sukses final / user batalkan aksi.
2. Jangan reuse key untuk aksi berbeda (jumlah beda, akun beda).
3. Pada `idempotency_in_progress`, backoff singkat lalu GET resource terkait atau retry GET status — jangan ganti key kecuali user memang memulai aksi baru.
4. Webhook bank/SIMKOPDES punya mekanisme sendiri; jangan campur dengan header ini.
