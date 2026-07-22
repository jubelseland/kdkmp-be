# Loan API

Jenis pinjaman, pengajuan, estimasi, jadwal angsuran, dan pembayaran cicilan.

Fondasi: [overview](../_conventions/overview.md) · [error handling](../_conventions/error-handling.md) · [pagination](../_conventions/pagination.md) · [idempotency](../_conventions/idempotency.md)

## Base path

```text
/api/v1
```

Prefix: `loan-types`, `loans`.

## Auth & middleware

Semua endpoint: Sanctum + `member.exists`.

| Mutasi | Extra |
| --- | --- |
| `POST/PUT /loans`, `PUT .../cancel` | `throttle:transactions` |
| `POST /loans/{id}/payments` | `throttle:transactions` + idempotency (`Idempotency-Key` wajib di `/api/v1`) |

## Daftar endpoint

| Method | Path | Keterangan |
| --- | --- | --- |
| GET | `/loan-types` | Jenis pinjaman (paginated) |
| GET | `/loan-types/{id}` | Detail jenis |
| GET | `/loans` | Daftar pengajuan (paginated) |
| GET | `/loans/estimate` | Estimasi cicilan |
| GET | `/loans/{id}` | Detail pengajuan |
| POST | `/loans` | Ajukan pinjaman |
| PUT | `/loans/{id}` | Ubah pengajuan (`pending`) |
| PUT | `/loans/{id}/cancel` | Batalkan (`pending`) |
| GET | `/loans/{loan_id}/schedules` | Jadwal angsuran (paginated) |
| GET | `/loans/{loan_id}/schedules/{schedule_id}` | Detail jadwal |
| GET | `/loans/{loan_id}/payments` | Riwayat bayar (paginated) |
| GET | `/loans/{loan_id}/payments/{payment_id}` | Detail pembayaran |
| POST | `/loans/{loan_id}/payments` | Bayar angsuran |

### Catatan `interest_rate`

| Konteks | Bentuk |
| --- | --- |
| `loan-types` | `interest_rate` desimal (`0.02`) + `interest_rate_percentage` (`2`) |
| List `/loans` | `interest_rate` dalam persen (`2`) |
| Detail `/loans/{id}` | `interest_rate` desimal (`0.02`) |

---

## 1. Jenis pinjaman

### List

`GET /api/v1/loan-types`

| Query | Keterangan |
| --- | --- |
| `status` | `active` \| `inactive` \| `all` |
| `page`, `per_page` | max 100 |

**200** — `data.loan_types[]` + pagination.  
Field: `id`, `name`, `code`, `min_amount`, `max_amount`, `interest_rate`, `interest_rate_percentage`, `admin_fee`, `penalty_rate`, `penalty_rate_percentage`, `required_documents`, `description`, `is_active`, timestamps (`Z`).

### Detail

`GET /api/v1/loan-types/{id}`

| HTTP | `code` |
| --- | --- |
| 404 | `loan.type_not_found` |

---

## 2. Pengajuan pinjaman

### List

`GET /api/v1/loans`

| Query | Nilai |
| --- | --- |
| `status` | `pending` \| `approved` \| `rejected` \| `active` \| `completed` \| `defaulted` \| `cancelled` |
| `loan_type_id` | int |
| `from_date`, `to_date` | `Y-m-d` |
| `page`, `per_page` | |

**200** — `data.loans[]` + pagination.  
Field: `id`, `loan_number`, `amount`, `interest_rate`, `status`, `application_date` (`Y-m-d`), `loan_type` (`id`, `name`, `code`), `created_at` (`Z`).

### Estimasi

`GET /api/v1/loans/estimate?loan_type_id=1&amount=1200000&term_months=12`

**200**

```json
{
  "data": {
    "loan_type": { "id": 1, "name": "...", "code": "PMU", "interest_rate": 2, "admin_fee": 50000 },
    "loan_details": {
      "amount": 1200000,
      "term_months": 12,
      "monthly_payment": 124000,
      "total_payment": 1488000,
      "amount_received": 1150000
    },
    "schedules": [
      {
        "installment_number": 1,
        "due_date": "2026-08-20",
        "principal_amount": 100000,
        "interest_amount": 24000,
        "total_amount": 124000
      }
    ]
  }
}
```

| HTTP | `code` |
| --- | --- |
| 404 | `loan.type_not_found` |
| 422 | `loan.amount_out_of_range` |
| 422 | `validation_failed` |

### Detail

`GET /api/v1/loans/{id}`

Termasuk `loan_type`, `member_bank_account`, `loan_schedules`, `interest_rate` desimal, `application_date` (`Y-m-d`).

| HTTP | `code` |
| --- | --- |
| 404 | `loan.not_found` |

### Ajukan

`POST /api/v1/loans` (JSON atau multipart)

```json
{
  "loan_type_id": 1,
  "amount": 1200000,
  "term_months": 12,
  "purpose": "Modal usaha",
  "member_bank_account_id": 3
}
```

Opsional: `collateral_file` (pdf/jpg/png, max 5MB).

**201** — Resource list pinjaman baru.

| HTTP | `code` |
| --- | --- |
| 404 | `loan.type_not_found` |
| 404 | `loan.bank_account_not_found` |
| 422 | `loan.pending_exists` |
| 422 | `loan.amount_out_of_range` |
| 422 | `validation_failed` |

### Ubah (hanya `pending`)

`PUT /api/v1/loans/{id}`

Field opsional: `amount`, `term_months`, `purpose`, `member_bank_account_id`, `collateral_file`.

**200**

```json
{
  "data": {
    "id": 1,
    "loan_number": "LOAN-...",
    "amount": 1500000,
    "term_months": 12,
    "total_loan_amount": 1860000,
    "status": "pending",
    "updated_at": "...Z"
  }
}
```

Non-pending / bukan milik → `loan.not_found`.

### Batalkan (hanya `pending`)

`PUT /api/v1/loans/{id}/cancel`

**200**

```json
{
  "data": {
    "id": 1,
    "loan_number": "LOAN-...",
    "status": "cancelled",
    "cancelled_at": "...Z"
  }
}
```

Non-pending / bukan milik → `loan.not_found`.

---

## 3. Jadwal angsuran

Base: `/api/v1/loans/{loan_id}/schedules`

### List

`GET .../schedules?per_page=15`

**200** — `data.loan` + `data.schedules[]` + pagination.

`loan`: `id`, `loan_number`, `amount`, `term_months`, `status`, `member` (`id`, `name`, `member_number`), `loan_type`.

Item jadwal: `id`, `installment_number`, `due_date` (`Y-m-d`), `principal_amount`, `interest_amount`, `total_amount`, `status`, `paid_at`, `created_at` (`Z`).

### Detail

`GET .../schedules/{schedule_id}`

```json
{
  "data": {
    "loan": { "id": 1, "loan_number": "...", "amount": 1200000, "term_months": 12, "status": "active" },
    "schedule": { "id": 1, "installment_number": 1, "due_date": "2026-07-03", "principal_amount": 100000, "status": "pending", "paid_at": null },
    "payments": []
  }
}
```

Detail **tanpa** `loan.member`.

| HTTP | `code` |
| --- | --- |
| 404 | `loan.not_found` |
| 404 | `loan.schedule_not_found` |

---

## 4. Pembayaran angsuran

Base: `/api/v1/loans/{loan_id}/payments`

### List

**200** — `data.loan` (summary + member + loan_type) + `data.payments[]` + pagination.

Item: `id`, `reference_number`, `amount`, `payment_method`, `status`, `payment_date` (`Y-m-d`), `schedule` (`id`, `installment_number`, `due_date`, `total_amount`), `created_at` (`Z`).

### Detail

**200** — `data.loan` (tanpa member/type di summary detail) + `data.payment` (detail lengkap).

| HTTP | `code` |
| --- | --- |
| 404 | `loan.not_found` |
| 404 | `loan.payment_not_found` |

### Bayar

`POST /api/v1/loans/{loan_id}/payments`  
Header: `Idempotency-Key` (wajib di v1)  
Body JSON atau multipart.

```json
{
  "schedule_id": 1,
  "amount": 124000,
  "payment_method_id": 2,
  "payment_date": "2026-07-10"
}
```

Opsional: `transfer_proof` (jpg/png/pdf, **max 2MB**).  
`amount` harus cocok dengan sisa tagihan jadwal (server menolak mismatch).

**201**

```json
{
  "success": true,
  "message": "Pembayaran angsuran berhasil dibuat. Menunggu konfirmasi admin.",
  "data": {
    "payment": {
      "id": 10,
      "reference_number": "PAY-...",
      "amount": 124000,
      "status": "pending",
      "payment_date": "2026-07-10",
      "created_at": "...Z"
    },
    "schedule": {
      "id": 1,
      "installment_number": 1,
      "due_date": "2026-07-03",
      "total_amount": 124000,
      "remaining_amount": 124000,
      "status": "pending"
    }
  }
}
```

Untuk VA otomatis: pesan instruksi transfer + **`data.payment_instruction`** (bukan `payment` — key itu sudah dipakai objek cicilan). Lihat [payment/gateway.md](../payment/gateway.md).

| HTTP | `code` |
| --- | --- |
| 404 | `loan.not_found` |
| 404 | `loan.schedule_not_found` |
| 422 | `loan.cannot_pay` |
| 422 | `loan.schedule_already_paid` |
| 422 | `loan.payment_amount_mismatch` |
| 422 | `loan.operation_failed` |
| 422 | `validation_failed` |
| 422 | `idempotency_key_required` |

---

## Ringkasan `code`

| `code` | HTTP | Kapan |
| --- | --- | --- |
| `loan.type_not_found` | 404 | Jenis pinjaman tidak ada |
| `loan.not_found` | 404 | Pinjaman tidak ada / bukan milik / tidak bisa diubah-batal |
| `loan.schedule_not_found` | 404 | Jadwal tidak ada |
| `loan.payment_not_found` | 404 | Pembayaran tidak ada |
| `loan.bank_account_not_found` | 404 | Rekening bank tidak valid |
| `loan.pending_exists` | 422 | Sudah ada pengajuan `pending` |
| `loan.amount_out_of_range` | 422 | Di luar min/max jenis |
| `loan.cannot_pay` | 422 | Status pinjaman tidak bisa dibayar |
| `loan.schedule_already_paid` | 422 | Jadwal sudah lunas |
| `loan.payment_amount_mismatch` | 422 | Amount ≠ sisa jadwal |
| `loan.operation_failed` | 422 | Gagal bisnis / gateway |
| `member_not_found` | 404 | Belum punya member |
| `validation_failed` | 422 | Form Request |
| `idempotency_key_required` | 422 | Bayar v1 tanpa key |
| `idempotency_key_conflict` | 409 | Key sama, payload beda |
| `too_many_requests` | 429 | Throttle |

---

## Alur client (ringkas)

1. `GET /loan-types` → `GET /loans/estimate` → `POST /loans`.
2. Pantau status; ubah/batal hanya saat `pending`.
3. Setelah `active`: lihat `.../schedules`, bayar via `POST .../payments` + `Idempotency-Key`.
4. Jika VA: pakai `data.payment_instruction`, poll `GET /api/v1/payments/gateway/sessions/{id}`.

## Catatan client

1. Path relatif terhadap `/api/v1`.
2. Tanggal bisnis (`application_date`, `due_date`, `payment_date`) = `Y-m-d`; timestamp = ISO `Z`.
3. Pembayaran di v1 **wajib** `Idempotency-Key`.
4. Branch error lewat `code`, bukan teks `message`.
