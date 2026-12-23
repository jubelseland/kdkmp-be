# Payment API

Metode pembayaran koperasi dan sesi gateway (VA BTN). Detail integrasi VA untuk FE: [gateway.md](./gateway.md). Bayar dengan saldo simpanan + PIN: [saving-balance.md](./saving-balance.md).

Fondasi: [overview](../_conventions/overview.md) · [error handling](../_conventions/error-handling.md) · [idempotency](../_conventions/idempotency.md)

## Base path

```text
/api/v1
```

## Auth & middleware

| Endpoint | Auth |
| --- | --- |
| `GET /payment-methods`, `GET /payment-methods/{id}` | Sanctum (**tanpa** `member.exists`) |
| `GET /payments/gateway/sessions/{session}` | Sanctum + `member.exists` |

## Daftar endpoint

| Method | Path | Keterangan |
| --- | --- | --- |
| GET | `/payment-methods` | Daftar metode aktif |
| GET | `/payment-methods/{id}` | Detail metode |
| GET | `/payments/gateway/sessions/{session}` | Polling status VA |

Callback bank (bukan FE): `POST /api/snap/v1/transfer-va/payment` — hanya di prefix legacy `/api`, bukan `/api/v1`.

---

## 1. Metode pembayaran

### List

`GET /api/v1/payment-methods`

- User dengan `cooperative_id` → metode aktif koperasi (cache).
- Tanpa koperasi → semua metode aktif global.

**200** — **tidak** paginated.

```json
{
  "data": {
    "payment_methods": [
      {
        "id": 1,
        "name": "Transfer BRI",
        "type": "bank_transfer",
        "payment_mode": "manual",
        "description": "Transfer manual",
        "account_details": {},
        "requires_proof": true,
        "icon": null,
        "allowed_transaction_types": ["savings", "orders"]
      }
    ],
    "total": 1
  }
}
```

| Field | Catatan |
| --- | --- |
| `type` | mis. `bank_transfer`, `virtual_account`, `qris`, `cash` |
| `payment_mode` | `manual` \| `automatic` |
| `requires_proof` | Upload bukti untuk mode manual |
| `account_details` | Bergantung tipe (rekening, VA provider, QR, dll.) |
| `allowed_transaction_types` | Filter di client sesuai konteks transaksi |

Hanya metode `is_active = true` yang muncul.

Metode internal **tidak** muncul di daftar ini: *Kredit anggota* (hanya kasir) dan *Saldo simpanan*. Untuk membayar dengan saldo simpanan, ambil `payment_method.id` dari [`GET /savings/usable-balance`](../savings/README.md#saldo-yang-bisa-dipakai-membayar) lalu kirim di checkout bersama `payment_pin` ([marketplace](../marketplace/README.md#bayar-dengan-saldo-simpanan)).

### Detail

`GET /api/v1/payment-methods/{id}`

| HTTP | `code` |
| --- | --- |
| 404 | `payment_method.not_found` |

---

## 2. Sesi gateway (polling)

`GET /api/v1/payments/gateway/sessions/{session}`

`session` = `session_id` dari objek `payment` / `payment_instruction` saat create transaksi automatic.

**200**

```json
{
  "data": {
    "payment": {
      "mode": "automatic",
      "provider": "btn",
      "channel": "virtual_account",
      "session_id": 12,
      "virtual_account_no": "96663000000000001",
      "amount": 20000,
      "expired_at": "2026-07-16T12:30:00+07:00",
      "status": "pending",
      "va_strategy": "primary",
      "is_primary_va": true
    }
  }
}
```

Jika masih `pending`, server ikut inquire ke bank lalu settle bila sudah bayar.  
Rekomendasi poll: 5–10 detik sampai status ≠ `pending`.

| `status` | UI |
| --- | --- |
| `pending` | Tampilkan VA + countdown |
| `paid` | Sukses — refresh transaksi |
| `expired` | Minta buat transaksi baru |
| `failed` | Error / hubungi admin |

| HTTP | `code` |
| --- | --- |
| 404 | `payment_gateway.session_not_found` |
| 404 | `member_not_found` |

---

## Ringkasan `code`

| `code` | HTTP | Kapan |
| --- | --- | --- |
| `payment_method.not_found` | 404 | Metode tidak ada / nonaktif |
| `payment_gateway.session_not_found` | 404 | Sesi bukan milik member |
| `member_not_found` | 404 | Polling tanpa member |
| `validation_failed` | 422 | — |
| `too_many_requests` | 429 | Throttle |

---

## Alur FE (ringkas)

1. `GET /payment-methods` → pilih metode; cek `payment_mode`.
2. Create transaksi di modul bisnis (savings / order / loan / program) + `Idempotency-Key` bila wajib.
3. Jika automatic: tampilkan `virtual_account_no`, `amount`, `expired_at` dari `payment` atau `payment_instruction` (loan).
4. Poll `GET /payments/gateway/sessions/{session_id}` sampai selesai.

Detail multi-VA, contoh response, checklist: **[gateway.md](./gateway.md)**.

## Catatan client

1. Path relatif terhadap `/api/v1` (kecuali SNAP callback).
2. Mode `manual` → upload bukti; jangan harapkan objek gateway.
3. Branch error lewat `code`, bukan teks `message`.
