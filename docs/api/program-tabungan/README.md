# Program Tabungan API

Program tabungan berjangka (mis. umroh): jenis program, paket/varian, rekening anggota, jadwal tagihan, dan pembayaran cicilan.

Fondasi: [overview](../_conventions/overview.md) · [error handling](../_conventions/error-handling.md) · [pagination](../_conventions/pagination.md) · [idempotency](../_conventions/idempotency.md)

## Base path

```text
/api/v1
```

Prefix resource: `program-types`, `program-packages`, `program-accounts`.

## Auth & middleware

| Endpoint | Auth | Catatan |
| --- | --- | --- |
| `GET /program-types`, `GET /program-types/{id}` | Sanctum | **Tanpa** `member.exists` |
| Paket, rekening, kewajiban, transaksi | Sanctum + `member.exists` | |
| `POST /program-accounts` | + `throttle:transactions` | |
| `POST .../transactions/deposit` | + `throttle:transactions` + idempotency | Wajib `Idempotency-Key` di `/api/v1` |

## Daftar endpoint

| Method | Path | Keterangan |
| --- | --- | --- |
| GET | `/program-types` | Jenis program (paginated) |
| GET | `/program-types/{id}` | Detail jenis |
| GET | `/program-packages` | Daftar paket (paginated) |
| GET | `/program-packages/{id}` | Detail paket (+ variants) |
| POST | `/program-packages/{id}/calculate-tenor` | Preview cicilan |
| GET | `/program-accounts` | Rekening anggota (paginated) |
| POST | `/program-accounts` | Daftar program baru |
| GET | `/program-accounts/{id}` | Detail rekening |
| GET | `/program-accounts/{id}/dashboard` | Ringkasan dashboard |
| GET | `/program-accounts/{id}/summary` | Ringkasan singkat |
| GET | `/program-accounts/{account_id}/obligations` | Jadwal tagihan (paginated) |
| GET | `/program-accounts/{account_id}/obligations/current` | Tagihan bulan ini |
| GET | `/program-accounts/{account_id}/obligations/{id}` | Detail tagihan |
| GET | `/program-accounts/{account_id}/transactions` | Riwayat transaksi (paginated) |
| GET | `/program-accounts/{account_id}/transactions/{id}` | Detail transaksi |
| POST | `/program-accounts/{account_id}/transactions/deposit` | Bayar tagihan |

---

## 1. Jenis program

### List

`GET /api/v1/program-types`

| Query | Keterangan |
| --- | --- |
| `page`, `per_page` | default 15, max 100 |

**200** — `data.program_types[]` + `meta.pagination` + `links`.

Field item: `id`, `code`, `name`, `description`, `icon`, `is_active`, `created_at`, `updated_at` (ISO `Z`).

### Detail

`GET /api/v1/program-types/{id}`

| HTTP | `code` |
| --- | --- |
| 400 | `program.cooperative_not_found` (list tanpa cooperative user) |
| 404 | `program.type_not_found` |

---

## 2. Paket

### List

`GET /api/v1/program-packages`

| Query | Keterangan |
| --- | --- |
| `program_type_id` | filter jenis |
| `search` | max 255 |
| `page`, `per_page` | max 100 |

**200** — `data.packages[]` + pagination.  
List **tanpa** `variants` (hanya di detail).

Field singkat: `id`, `name`, `description`, `price`, `images`, `is_active`, `program_type` (`id`, `code`, `name`, `icon`), timestamps.

### Detail

`GET /api/v1/program-packages/{id}`

Termasuk `partner` (jika ada), `variants[]`, `variants_count`, `has_variants`.

### Hitung tenor

`POST /api/v1/program-packages/{id}/calculate-tenor`

```json
{
  "program_package_variant_id": null,
  "tenor_months": 12,
  "start_date": "2026-08-01"
}
```

`tenor_months`: 6–60. `start_date` ≥ hari ini.  
Jika `program_package_variant_id` diisi, target amount = harga varian.

**200**

```json
{
  "data": {
    "target_amount": 30000000,
    "tenor_months": 12,
    "monthly_deposit": 2500000,
    "last_installment": 2500000,
    "start_date": "2026-08-01",
    "end_date": "2027-08-01",
    "total_obligations": 12,
    "first_due_date": "2026-09-01",
    "last_due_date": "2027-08-01"
  }
}
```

| HTTP | `code` |
| --- | --- |
| 400 | `program.cooperative_not_found` |
| 404 | `program.package_not_found` |
| 404 | `program.variant_not_found` |
| 422 | `validation_failed` |

---

## 3. Rekening program

### List

`GET /api/v1/program-accounts`

| Query | Nilai |
| --- | --- |
| `status` | `saving` \| `target_reached` \| `booking_requested` \| `booking_processed` \| `booking_completed` \| `cancelled` |
| `program_package_id` | int |
| `page`, `per_page` | |

**200** — `data.accounts[]` + pagination.  
`start_date` / `end_date` = `Y-m-d`. `created_at` = ISO `Z`.

### Daftar (buat rekening)

`POST /api/v1/program-accounts`  
Throttle: `transactions` (tanpa idempotency wajib).

```json
{
  "program_package_id": 1,
  "program_package_variant_id": null,
  "tenor_months": 12,
  "start_date": "2026-08-01"
}
```

**201** — body = detail rekening (`ProgramAccountDetailResource`), pesan pendaftaran berhasil.

| HTTP | `code` |
| --- | --- |
| 404 | `program.package_not_found` |
| 404 | `program.variant_not_found` |
| 422 | `program.invalid_package_type` |
| 422 | `validation_failed` |

### Detail

`GET /api/v1/program-accounts/{id}`

```json
{
  "data": {
    "id": 1,
    "account_number": "PROG-...",
    "status": "saving",
    "target_amount": 30000000,
    "balance": 2500000,
    "remaining_amount": 27500000,
    "progress_percentage": 8.33,
    "tenor_months": 12,
    "monthly_deposit": 2500000,
    "start_date": "2026-01-01",
    "end_date": "2026-12-01",
    "statistics": {
      "paid_obligations": 1,
      "total_obligations": 12,
      "next_installment_number": 2
    },
    "program_package": { "id": 1, "name": "...", "description": "...", "program_type": {}, "partner": {} },
    "variant": null,
    "current_obligation": {},
    "recent_transactions": [],
    "created_at": "...Z"
  }
}
```

### Dashboard

`GET /api/v1/program-accounts/{id}/dashboard`

`data`: `account`, `statistics` (`paid_obligations`, `total_obligations`, `overdue_obligations`, `remaining_amount`), `current_obligation`, `upcoming_obligations` (max 2), `recent_transactions`.

Tanggal kewajiban/transaksi = `Y-m-d`.

### Summary

`GET /api/v1/program-accounts/{id}/summary`

`data`: `account_number`, `program_package`, `program_type`, `status`, `target_amount`, `balance`, `remaining_amount`, `progress_percentage`, `monthly_deposit`, `next_obligation`.

| HTTP | `code` |
| --- | --- |
| 400 | `program.member_not_found` / `program.cooperative_not_found` |
| 404 | `program.account_not_found` |

---

## 4. Jadwal tagihan (obligations)

Base: `/api/v1/program-accounts/{account_id}/obligations`

### List

| Query | Nilai |
| --- | --- |
| `status` | `pending` \| `paid` \| `overdue` |
| `period_year` | 2000–2100 |
| `period_month` | 1–12 |
| `page`, `per_page` | |

**200** — `data.obligations[]` + `data.summary` + pagination.

Field item: `id`, `installment_number`, `period_label`, `period_year`, `period_month`, `obligated_amount`, `paid_amount`, `remaining_amount`, `due_date` (`Y-m-d`), `status`, `is_overdue`, `paid_off_date`, timestamps.

List **tanpa** nested `transactions`.

`summary`: `total`, `paid`, `pending`, `overdue`, `total_obligated`, `total_paid`, `total_remaining`.

### Tagihan bulan ini

`GET .../obligations/current`

- Ada tagihan → Resource detail.  
- Tidak ada → `data: null`, pesan “Tidak ada tagihan untuk bulan ini”.

### Detail

`GET .../obligations/{id}` — termasuk `transactions[]`.

| HTTP | `code` |
| --- | --- |
| 404 | `program.account_not_found` |
| 404 | `program.obligation_not_found` |

---

## 5. Transaksi & deposit

Base: `/api/v1/program-accounts/{account_id}/transactions`

### List

| Query | Nilai |
| --- | --- |
| `transaction_type` | `deposit` \| `withdrawal` \| `booking` \| `refund` |
| `confirmation_status` | `pending` \| `confirmed` \| `rejected` |
| `start_date`, `end_date` | `Y-m-d` |
| `search` | max 255 |
| `page`, `per_page` | |

**200** — `data.transactions[]` + `data.summary` + pagination.

List **tanpa** `balance_before` / `transfer_proof` / `transfer_proof_url`. Ada `balance_after`. `transaction_date` = `Y-m-d`.

### Detail

`GET .../transactions/{id}`

Termasuk `balance_before`, `balance_after`, `transfer_proof_url` (bukan path mentah `transfer_proof`), `rejection_reason`, `payment_method`, `obligation`, `processed_by`.

### Bayar tagihan (deposit)

`POST .../transactions/deposit`  
Header: `Idempotency-Key` (wajib di v1)  
Body JSON atau multipart.

```json
{
  "program_obligation_id": 1,
  "amount": 500000,
  "payment_method_id": 2,
  "description": "Bayar sebagian"
}
```

Opsional: `transfer_proof` (jpeg/png/jpg/**pdf**, max 5MB).

**201**

```json
{
  "success": true,
  "message": "Pembayaran tagihan sedang menunggu konfirmasi admin",
  "data": {
    "transaction": {
      "id": 10,
      "reference_number": "PROGTRX...",
      "transaction_type": "deposit",
      "amount": 500000,
      "balance_before": 0,
      "balance_after": 0,
      "confirmation_status": "pending",
      "transaction_date": "2026-07-22"
    },
    "account": {
      "id": 1,
      "account_number": "PROG-...",
      "current_balance": 0,
      "expected_balance": 500000,
      "note": "Balance akan diupdate setelah admin mengkonfirmasi transaksi"
    },
    "payment": null
  }
}
```

Untuk VA otomatis: pesan instruksi transfer + `data.payment` (lihat [payment/gateway.md](../payment/gateway.md)). Saldo rekening baru naik setelah konfirmasi admin / callback gateway.

| HTTP | `code` |
| --- | --- |
| 404 | `program.account_not_found` |
| 404 | `program.obligation_not_found` |
| 404 | `program.payment_method_not_found` |
| 422 | `program.obligation_already_paid` |
| 422 | `program.obligation_already_covered` |
| 422 | `program.amount_exceeds_remaining` |
| 422 | `program.operation_failed` |
| 422 | `validation_failed` |
| 422 | `idempotency_key_required` (v1 tanpa header) |

---

## Ringkasan `code`

| `code` | HTTP | Kapan |
| --- | --- | --- |
| `program.cooperative_not_found` | 400 | User tanpa koperasi |
| `program.member_not_found` | 400 | Member hilang di konteks request |
| `program.type_not_found` | 404 | Jenis program tidak ada |
| `program.package_not_found` | 404 | Paket tidak ada / bukan milik koperasi |
| `program.variant_not_found` | 404 | Varian tidak valid untuk paket |
| `program.account_not_found` | 404 | Rekening tidak ada / bukan milik member |
| `program.obligation_not_found` | 404 | Tagihan tidak ada |
| `program.transaction_not_found` | 404 | Transaksi tidak ada |
| `program.payment_method_not_found` | 404 | Metode bayar tidak valid |
| `program.invalid_package_type` | 422 | Paket tidak cocok untuk pendaftaran |
| `program.obligation_already_paid` | 422 | Tagihan sudah lunas |
| `program.obligation_already_covered` | 422 | Sudah tertutup pembayaran lain |
| `program.amount_exceeds_remaining` | 422 | Amount > sisa tagihan |
| `program.operation_failed` | 422 | Gagal bisnis / gateway |
| `member_not_found` | 404 | Belum punya member (`member.exists`) |
| `validation_failed` | 422 | Form Request |
| `idempotency_key_required` | 422 | Deposit v1 tanpa key |
| `idempotency_key_conflict` | 409 | Key sama, payload beda |
| `too_many_requests` | 429 | Throttle |

---

## Alur client (ringkas)

1. `GET /program-types` → `GET /program-packages` → (opsional) `POST .../calculate-tenor`.
2. `POST /program-accounts` dengan tenor + `start_date`.
3. Pantau `.../dashboard` atau `.../obligations/current`.
4. Bayar via `POST .../transactions/deposit` + `Idempotency-Key`; jika VA, poll `GET /api/v1/payments/gateway/sessions/{id}`.

## Catatan client

1. Path relatif terhadap `/api/v1`.
2. Tanggal bisnis (`start_date`, `end_date`, `due_date`, `transaction_date`, `paid_off_date`) = `Y-m-d`; timestamp = ISO `Z`.
3. Deposit di v1 **wajib** `Idempotency-Key` — lihat [idempotency](../_conventions/idempotency.md).
4. Branch error lewat `code`, bukan teks `message`.
