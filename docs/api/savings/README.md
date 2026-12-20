# Savings API

Simpanan anggota: jenis simpanan, rekening, saldo, transaksi, tagihan wajib, setoran, pembayaran tagihan, dan penarikan.

Fondasi: [overview](../_conventions/overview.md) · [error handling](../_conventions/error-handling.md) · [pagination](../_conventions/pagination.md) · [idempotency](../_conventions/idempotency.md)

## Base path

```text
/api/v1/savings
```

## Auth & middleware

| Endpoint | Auth | Catatan |
| --- | --- | --- |
| `GET /savings/types` | Sanctum | **Tanpa** `member.exists` (bisa dipakai saat verify-member) |
| Sisanya | Sanctum + `member.exists` | Wajib punya data anggota |
| Deposit, bayar tagihan, buat/batal penarikan | + `throttle:transactions` | |
| Deposit, bayar tagihan, buat penarikan | + idempotency | Wajib `Idempotency-Key` di `/api/v1` |

## Daftar endpoint

| Method | Path | Keterangan |
| --- | --- | --- |
| GET | `/savings/types` | Jenis simpanan (paginated) |
| GET | `/savings/accounts` | Daftar rekening |
| GET | `/savings/accounts/{id}` | Detail rekening |
| GET | `/savings/total-balance` | Ringkasan saldo |
| GET | `/savings/usable-balance` | Saldo yang boleh dipakai untuk membayar |
| GET | `/savings/transactions` | Riwayat transaksi (paginated) |
| GET | `/savings/transactions/{id}` | Detail transaksi |
| GET | `/savings/obligations` | Tagihan wajib (paginated) |
| GET | `/savings/obligations/{id}` | Detail tagihan |
| POST | `/savings/deposit` | Setoran |
| POST | `/savings/obligations/pay` | Bayar tagihan (satu/bulk) |
| GET | `/savings/withdrawals` | Daftar penarikan (paginated) |
| GET | `/savings/withdrawals/{id}` | Detail penarikan |
| POST | `/savings/withdrawals` | Ajukan penarikan |
| PUT | `/savings/withdrawals/{id}/cancel` | Batalkan (status `requested`) |

---

## 1. Jenis simpanan

`GET /api/v1/savings/types`

| Query | Keterangan |
| --- | --- |
| `is_mandatory` | boolean |
| `is_withdrawable` | boolean |
| `page`, `per_page` | default 15, max 100 |

**200** — `data.saving_types[]` + `meta.pagination` + `links`.

Field item: `id`, `name`, `code`, `minimum_amount`, `is_mandatory`, `is_withdrawable`, `is_auto_generate_monthly`, `monthly_due_date`, `description`, `is_active`, `created_at`, `updated_at` (ISO `Z`).

| HTTP | `code` |
| --- | --- |
| 404 | `saving.cooperative_not_found` |
| 422 | `validation_failed` |

---

## 2. Rekening

### Daftar

`GET /api/v1/savings/accounts`

```json
{
  "success": true,
  "data": {
    "accounts": [
      {
        "id": 1,
        "account_number": "TAB-001",
        "balance": 1500000,
        "available_balance": 1200000,
        "total_deposits": 2000000,
        "total_withdrawals": 500000,
        "saving_type": { "id": 1, "name": "Sukarela", "code": "SUKA", "description": "..." },
        "cooperative": { "id": 1, "name": "...", "code": null },
        "created_at": "...Z",
        "updated_at": "...Z"
      }
    ],
    "total_accounts": 1,
    "total_balance": 1500000,
    "total_available_balance": 1200000
  }
}
```

`available_balance` = `balance` dikurangi penarikan yang belum dicairkan (`requested` dan `approved`), dan `0` bila jenis simpanan `is_withdrawable = false`. `balance` tidak berubah sampai penarikan dicairkan. Field ini juga ada di detail rekening, `total_available_balance` di `total-balance`, dan `available_balance` di tiap item `balance_by_type`.

List **tidak** menyertakan `member` atau `saving_type.minimum_amount`.

### Detail

`GET /api/v1/savings/accounts/{id}`

Termasuk `saving_type` lengkap (`minimum_amount`, `is_mandatory`, `is_withdrawable`), `cooperative` (tanpa `code`), dan `recent_transactions[]` (`transaction_date` = `Y-m-d`).

| HTTP | `code` |
| --- | --- |
| 404 | `saving.account_not_found` |

---

## 3. Total saldo

`GET /api/v1/savings/total-balance`

```json
{
  "data": {
    "total_balance": 1500000,
    "total_available_balance": 1200000,
    "total_deposits": 2000000,
    "total_withdrawals": 500000,
    "total_accounts": 2,
    "balance_by_type": [],
    "member": { "id": 1, "member_number": "M-001", "full_name": "..." },
    "cooperative": { "id": 1, "name": "..." }
  }
}
```

---

### Saldo yang bisa dipakai membayar

`GET /api/v1/savings/usable-balance`

Menampilkan rekening yang boleh dipakai membayar menurut metode pembayaran **Saldo simpanan** yang diaktifkan koperasi, beserta saldo yang bisa dipakai. Hanya membaca. Saldonya dipakai di checkout marketplace ([marketplace](../marketplace/README.md#checkout)) dan di kasir POS online, keduanya dengan PIN pembayaran ([member](../member/README.md)).

```json
{
  "data": {
    "enabled": true,
    "payment_method": { "id": 3, "name": "Saldo Simpanan", "scope": "voluntary", "scope_label": "Hanya Simpanan Sukarela" },
    "total_usable": 50000,
    "accounts": [
      {
        "id": 10,
        "account_number": "ACC-001",
        "saving_type": { "id": 2, "name": "Simpanan Sukarela", "code": "SUKARELA" },
        "balance": 100000,
        "reserved_amount": 50000,
        "usable_amount": 50000
      }
    ]
  }
}
```

| Field | Keterangan |
| --- | --- |
| `enabled` | `false` bila koperasi belum punya metode Saldo simpanan yang aktif dan punya cakupan; `accounts` kosong, `payment_method` `null` |
| `payment_method.scope` | `voluntary` (hanya simpanan sukarela) \| `withdrawable` (semua yang boleh ditarik) |
| `reserved_amount` | Penarikan berstatus `requested`/`approved` yang menahan saldo |
| `usable_amount` | `balance` − `reserved_amount`, tidak pernah negatif |
| `total_usable` | Jumlah `usable_amount` semua rekening di daftar |

Rekening yang masuk: bukan simpanan wajib (pokok/wajib), `is_withdrawable`, aktif, dan sesuai cakupan. Sukarela dikenali dari nama jenis simpanan.

---

## 4. Transaksi

### List

`GET /api/v1/savings/transactions`

| Query | Nilai |
| --- | --- |
| `saving_account_id` | int |
| `transaction_type` | `pokok` \| `wajib` \| `sukarela` \| `penarikan` \| `jasa` |
| `flow` | `deposit` \| `withdrawal` |
| `confirmation_status` | `pending` \| `confirmed` \| `rejected` |
| `date_from`, `date_to` | `Y-m-d` |
| `search` | max 255 |
| `page`, `per_page` | max 100 |

**200** — `data.transactions[]` + pagination.  
List **tanpa** `balance_before` / `transfer_proof`. `transaction_date` = `Y-m-d`.

**Jasa simpanan (`jasa`)** — bunga yang ditambahkan pengurus ke saldo, langsung `confirmed`, bertanggal akhir bulan yang dihitung. `amount` sudah bersih setelah pajak. Tampilkan sebagai "Jasa Simpanan" dan sebagai uang masuk (ikut di `flow=deposit`). Jasa yang dibayar tunai tidak muncul sebagai transaksi. Client harus tetap berjalan bila menerima `transaction_type` yang belum dikenal.

### Detail

`GET /api/v1/savings/transactions/{id}`

| HTTP | `code` |
| --- | --- |
| 404 | `saving.transaction_not_found` |

---

## 5. Tagihan wajib (obligations)

### List

`GET /api/v1/savings/obligations`

| Query | Nilai |
| --- | --- |
| `status` | `pending` \| `paid` \| `overdue` |
| `period_year` | 2000–2100 |
| `period_month` | 1–12 |
| `saving_type_id` | int |
| `page`, `per_page` | |

**200** — `data.obligations[]` + pagination.

`total_obligated_amount`, `total_paid_amount`, dan `total_remaining_amount` menjumlahkan **semua halaman** sesuai filter; jangan dijumlahkan lagi antar halaman.

Untuk jenis simpanan dengan tagihan otomatis, tagihan bulan berjalan dibuat dan dirilis tiap tanggal 1, disertai notifikasi ke anggota. `monthly_due_date` hanya keterangan dan belum memengaruhi status.

### Detail

`GET /api/v1/savings/obligations/{id}`

| HTTP | `code` |
| --- | --- |
| 404 | `saving.obligation_not_found` |

---

## 6. Setoran (deposit)

`POST /api/v1/savings/deposit`  
Header: `Idempotency-Key` (wajib di v1)  
Body JSON atau multipart (jika ada bukti transfer).

```json
{
  "saving_account_id": 1,
  "amount": 50000,
  "payment_method_id": 2,
  "description": "Setoran bulanan"
}
```

Opsional: `transfer_proof` (jpeg/png/jpg, max 5MB).

**201** — pesan menunggu konfirmasi admin (manual) atau instruksi bayar jika metode otomatis.

```json
{
  "success": true,
  "message": "Setoran berhasil dilakukan. Menunggu konfirmasi admin.",
  "data": {
    "transaction": {
      "id": 10,
      "reference_number": "TRX...",
      "transaction_type": "setoran",
      "amount": 50000,
      "balance_before": 1000,
      "balance_after": 1000,
      "confirmation_status": "pending",
      "description": "...",
      "transaction_date": "2026-07-22",
      "saving_account": { "id": 1, "account_number": "..." }
    },
    "payment": null
  }
}
```

Untuk VA otomatis, `data.payment` berisi instruksi gateway (lihat [payment/gateway.md](../payment/gateway.md)).

| HTTP | `code` |
| --- | --- |
| 404 | `saving.account_not_found` |
| 422 | `saving.minimum_amount_not_met` |
| 422 | `saving.operation_failed` |
| 422 | `validation_failed` |
| 422 | `idempotency_key_required` (v1 tanpa header) |

---

## 7. Bayar tagihan

`POST /api/v1/savings/obligations/pay`  
Header: `Idempotency-Key` (wajib di v1)

```json
{
  "obligation_ids": [1, 2],
  "payment_method_id": 2,
  "description": "Bayar tagihan Juni"
}
```

Opsional: `transfer_proof`.

- Boleh beberapa bulan dan jenis simpanan sekaligus; hasilnya satu transaksi per tagihan.
- Nominal selalu sisa tagihan penuh (tidak bisa dicicil). Dengan VA, satu pembayaran sebesar totalnya.
- Semua atau tidak sama sekali: satu ID yang tidak bisa dibayar menolak seluruh permintaan.

| HTTP | `code` |
| --- | --- |
| 404 | `saving.obligation_not_found` |
| 404 | `saving.account_not_found` |
| 422 | `saving.obligation_already_paid` |
| 422 | `saving.obligation_already_covered` |
| 422 | `saving.no_payable_transactions` |
| 422 | `saving.operation_failed` |
| 422 | `validation_failed` |

---

## 8. Penarikan (withdrawals)

### List

`GET /api/v1/savings/withdrawals`

| Query | Nilai |
| --- | --- |
| `status` | `requested` \| `approved` \| `rejected` \| `disbursed` \| `cancelled` |
| `page`, `per_page` | |

**200** — `data.withdrawals[]` + pagination. `request_date` = `Y-m-d`.

### Detail

`GET /api/v1/savings/withdrawals/{id}`

| HTTP | `code` |
| --- | --- |
| 404 | `saving.withdrawal_not_found` |

### Ajukan

`POST /api/v1/savings/withdrawals`  
Header: `Idempotency-Key` (wajib di v1)

```json
{
  "saving_account_id": 1,
  "amount": 25000,
  "reason": "Keperluan pribadi",
  "disbursement_method": "transfer",
  "member_bank_account_id": 3
}
```

`disbursement_method` opsional: `cash` atau `transfer`. `member_bank_account_id` wajib **kecuali** `disbursement_method = cash` (bila `cash`, rekening yang ikut dikirim diabaikan). Tanpa `disbursement_method`, rekening tetap wajib dan cara pencairan ditentukan pengurus. Pada daftar dan detail, `member_bank_account` bisa `null`, dan `disbursement_method` bisa sudah terisi sejak `requested`.

**201**

```json
{
  "data": {
    "id": 5,
    "bank_reference_number": "...",
    "amount": 25000,
    "status": "requested",
    "request_date": "2026-07-22"
  }
}
```

Saldo rekening **belum** berkurang saat status `requested` (dipotong saat proses admin/disbursement sesuai aturan bisnis server).

- Saldo yang bisa ditarik = `balance` dikurangi penarikan lain yang belum selesai (`requested` dan `approved`), jadi `saving.insufficient_balance` bisa muncul walau `balance` terlihat cukup. Tampilkan `available_balance` sebagai batas jumlah penarikan.
- Sembunyikan aksi tarik bila jenis simpanan `is_withdrawable = false` (`saving.not_withdrawable`).
- `approved` belum final: pengurus masih bisa membatalkannya menjadi `rejected` sebelum dicairkan.

| HTTP | `code` |
| --- | --- |
| 404 | `saving.account_not_found` |
| 404 | `saving.bank_account_not_found` |
| 422 | `saving.insufficient_balance` |
| 422 | `saving.minimum_withdrawal_not_met` |
| 422 | `saving.not_withdrawable` |
| 422 | `validation_failed` |

### Batalkan

`PUT /api/v1/savings/withdrawals/{id}/cancel`

Hanya jika status masih `requested`.

| HTTP | `code` |
| --- | --- |
| 404 | `saving.withdrawal_not_found` |
| 422 | `saving.withdrawal_not_cancellable` |

---

## Ringkasan `code`

| `code` | HTTP | Kapan |
| --- | --- | --- |
| `saving.cooperative_not_found` | 404 | User tanpa koperasi (types) |
| `saving.account_not_found` | 404 | Rekening tidak ada / bukan milik member |
| `saving.transaction_not_found` | 404 | Transaksi tidak ada |
| `saving.obligation_not_found` | 404 | Tagihan tidak ada |
| `saving.withdrawal_not_found` | 404 | Penarikan tidak ada |
| `saving.bank_account_not_found` | 404 | Rekening bank tidak valid |
| `saving.minimum_amount_not_met` | 422 | Setoran di bawah minimum jenis |
| `saving.insufficient_balance` | 422 | Saldo tidak cukup untuk penarikan |
| `saving.minimum_withdrawal_not_met` | 422 | Di bawah minimum penarikan |
| `saving.withdrawal_not_cancellable` | 422 | Bukan status `requested` |
| `saving.not_withdrawable` | 422 | Jenis simpanan tidak boleh ditarik |
| `saving.obligation_already_paid` | 422 | Tagihan sudah lunas |
| `saving.obligation_already_covered` | 422 | Sudah tertutup pembayaran lain |
| `saving.no_payable_transactions` | 422 | Tidak ada transaksi yang bisa dibayar |
| `saving.operation_failed` | 422 | Gagal bisnis / gateway |
| `member_not_found` | 404 | Belum punya member (`member.exists`) |
| `validation_failed` | 422 | Form Request |
| `idempotency_key_required` | 422 | Tanpa key di v1 |
| `idempotency_key_conflict` | 409 | Key sama, payload beda |
| `too_many_requests` | 429 | Throttle |

---

## Catatan client

1. Semua path di atas relatif terhadap `/api/v1`.
2. Tanggal bisnis (`transaction_date`, `request_date`, periode tagihan) = `Y-m-d`; timestamp = ISO `Z`.
3. Mutasi finansial di v1 **wajib** `Idempotency-Key` — lihat [idempotency](../_conventions/idempotency.md).
4. Polling VA: `GET /api/v1/payments/gateway/sessions/{id}` setelah deposit/pay otomatis.
5. Branch error lewat `code`, bukan teks `message`.
