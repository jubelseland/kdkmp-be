# Payment Gateway (Virtual Account BTN) — Panduan FE

## Overview

Metode pembayaran dengan `payment_mode: "automatic"` dan channel Virtual Account BTN akan mengembalikan **instruksi pembayaran otomatis** setelah transaksi dibuat. Tim FE wajib menampilkan nomor VA, nominal, dan batas waktu ke pengguna.

Pembayaran diselesaikan otomatis saat bank mengirim callback (atau saat FE melakukan polling status). Tidak perlu upload bukti transfer untuk mode automatic.

## Alur singkat (FE)

```
1. GET /api/v1/payment-methods
   → pilih metode dengan payment_mode = "automatic"

2. Buat transaksi (deposit / obligation / loan payment / checkout / program)
   → response berisi objek payment (atau payment_instruction)

3. Tampilkan ke user:
   - virtual_account_no
   - amount
   - expired_at
   - label bank (dari payment method name)

4. Polling (opsional, recommended):
   GET /api/v1/payments/gateway/sessions/{session_id}
   → sampai status = paid | expired | failed

5. Setelah paid → refresh detail transaksi / order / cicilan
```

---

## Objek `payment` (payload gateway)

Objek ini muncul di response create transaksi bila metode pembayaran **automatic**.

```json
{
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
```

### Field reference

| Field                 | Type         | Description                                                                 |
| --------------------- | ------------ | --------------------------------------------------------------------------- |
| `mode`                | string       | Selalu `"automatic"` untuk gateway                                          |
| `provider`            | string       | Provider gateway, contoh `"btn"`                                            |
| `channel`             | string       | Channel pembayaran, saat ini `"virtual_account"`                            |
| `session_id`          | integer      | ID sesi gateway — dipakai untuk polling status                              |
| `virtual_account_no`  | string\|null | **Nomor VA yang wajib ditampilkan ke user** (17 digit)                      |
| `amount`              | float        | Nominal yang harus dibayar (harus exact)                                    |
| `expired_at`          | string\|null | Batas waktu bayar (ISO 8601). Setelah lewat, session bisa jadi `expired`    |
| `status`              | string       | `pending` \| `paid` \| `expired` \| `failed`                                |
| `va_strategy`         | string\|null | `"primary"` atau `"dynamic"`                                                |
| `is_primary_va`       | boolean      | `true` jika memakai VA utama anggota; `false` jika VA dinamis               |

### Multi-VA (penting untuk UX)

- Anggota bisa punya **lebih dari satu pembayaran pending** sekaligus.
- Transaksi pertama memakai VA **primary** (`is_primary_va: true`).
- Transaksi berikutnya (saat primary masih pending) memakai VA **dynamic** (`is_primary_va: false`) dengan nomor berbeda.
- FE harus selalu menampilkan `virtual_account_no` dari response transaksi yang bersangkutan — **jangan** asumsikan satu VA untuk semua pending.

### Catatan key response per endpoint

| Endpoint                                         | Key objek gateway          | Alasan                                      |
| ------------------------------------------------ | -------------------------- | ------------------------------------------- |
| `POST /api/v1/savings/deposit`                      | `data.payment`             | —                                           |
| `POST /api/v1/savings/obligations/pay`              | `data.payment`             | —                                           |
| `POST /api/v1/orders/checkout`                      | `data.payment`             | —                                           |
| `POST /api/v1/program-accounts/{id}/transactions/deposit` | `data.payment`             | —                                           |
| `POST /api/v1/loans/{loan_id}/payments`             | `data.payment_instruction` | Key `payment` sudah dipakai objek cicilan   |

Jika metode **manual**, key gateway **tidak** dikirim — alur lama (upload bukti + menunggu admin) tetap berlaku.

---

## Endpoint: Polling status sesi

**GET** `/api/v1/payments/gateway/sessions/{session}`

### Headers

```
Authorization: Bearer {access_token}
```

### Path parameters

| Parameter | Type    | Description                                      |
| --------- | ------- | ------------------------------------------------ |
| `session` | integer | Nilai `session_id` dari objek payment di response |

### Response success (200)

```json
{
    "success": true,
    "message": "Status pembayaran berhasil diambil",
    "data": {
        "payment": {
            "mode": "automatic",
            "provider": "btn",
            "channel": "virtual_account",
            "session_id": 12,
            "virtual_account_no": "96663000000000001",
            "amount": 20000,
            "expired_at": "2026-07-16T12:30:00+07:00",
            "status": "paid",
            "va_strategy": "primary",
            "is_primary_va": true
        }
    }
}
```

### Perilaku polling

- Endpoint hanya bisa diakses pemilik sesi (member + koperasi yang sama).
- Jika status masih `pending`, backend ikut meng-inquiry ke bank lalu settle jika sudah bayar.
- Rekomendasi FE: poll setiap **5–10 detik** sampai status bukan `pending`, atau stop saat `expired_at` terlewati + 1 poll terakhir.

### Status guide UI

| `status`  | Saran UI                                              |
| --------- | ----------------------------------------------------- |
| `pending` | Tampilkan VA + countdown `expired_at` + tombol salin  |
| `paid`    | Sukses — refresh detail transaksi / order             |
| `expired` | VA kedaluwarsa — minta user buat transaksi baru       |
| `failed`  | Gagal — tampilkan pesan error / hubungi admin         |

---

## Contoh response create transaksi (automatic)

### Setoran tabungan

`POST /api/v1/savings/deposit` → `data.payment` hadir:

```json
{
    "success": true,
    "message": "Setoran berhasil dilakukan. Menunggu konfirmasi admin.",
    "data": {
        "transaction": {
            "id": 42,
            "reference_number": "TRX16072026ABCD",
            "confirmation_status": "pending",
            "amount": 20000
        },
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

### Pembayaran cicilan pinjaman

`POST /api/v1/loans/{loan_id}/payments` → gunakan `payment_instruction`:

```json
{
    "success": true,
    "message": "Pembayaran angsuran berhasil dibuat. Menunggu konfirmasi admin.",
    "data": {
        "payment": {
            "id": 3,
            "reference_number": "PAY20260716IJKL",
            "amount": 85000,
            "status": "pending",
            "payment_date": "2026-07-16",
            "created_at": "2026-07-16T10:00:00.000000Z"
        },
        "schedule": {
            "id": 3,
            "installment_number": 3,
            "total_amount": 85000
        },
        "payment_instruction": {
            "mode": "automatic",
            "provider": "btn",
            "channel": "virtual_account",
            "session_id": 15,
            "virtual_account_no": "96663800000000002",
            "amount": 85000,
            "expired_at": "2026-07-16T12:30:00+07:00",
            "status": "pending",
            "va_strategy": "dynamic",
            "is_primary_va": false
        }
    }
}
```

### Checkout marketplace

`POST /api/v1/orders/checkout` → `data.payment` ditambahkan di root `data` bersama detail order.

Keranjang dari beberapa toko menghasilkan beberapa pesanan tetapi **satu VA**: `data.payment.amount` sama dengan `data.total_payable`. Rincian: [Marketplace — checkout](../marketplace/README.md).

---

## Checklist integrasi FE

1. Baca `payment_mode` dari `GET /api/v1/payment-methods`.
2. Jika `automatic` + user memilih metode itu:
   - Setelah create transaksi, cek keberadaan `payment` / `payment_instruction`.
   - Tampilkan **`virtual_account_no`**, **`amount`**, countdown **`expired_at`**.
   - Sediakan tombol salin nomor VA.
   - Jangan minta upload bukti transfer (kecuali fallback manual).
3. Poll `GET /api/v1/payments/gateway/sessions/{session_id}` sampai selesai.
4. Jangan hardcode nomor VA dari cache lokal antar transaksi — selalu pakai nomor dari response terbaru.
5. Nominal transfer harus **exact** sama dengan `amount` (tidak boleh kurang/lebih).

---

## Endpoint callback bank (bukan untuk FE)

Bank BTN memanggil endpoint SNAP berikut. FE **tidak** memanggil endpoint ini.

```
POST /api/snap/v1/transfer-va/payment
```

Settlement otomatis mengonfirmasi payable terkait (simpanan, cicilan, order, program).

---

## Error yang mungkin muncul saat initiate VA

| Situasi                         | Perilaku API                                      |
| ------------------------------- | ------------------------------------------------- |
| Metode tidak aktif / tidak ada  | 4xx / error bisnis standar                        |
| Gagal create VA di bank         | Transaksi bisa tetap terbuat; cek message error   |
| Session bukan milik user        | `404` — Sesi pembayaran tidak ditemukan           |

Detail error handling umum: [_conventions/error-handling.md](../_conventions/error-handling.md).

---

**Last Updated:** 22 Juli 2026  
**Related:** [README metode & polling](./README.md) · [savings](../savings/README.md) · [program-tabungan](../program-tabungan/README.md) · [marketplace](../marketplace/README.md) · [loan](../loan/README.md)
