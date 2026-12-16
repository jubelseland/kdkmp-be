# Courier API

API aplikasi kurir: profil, ketersediaan, pesanan pengiriman, wallet & penarikan, rekening bank, FCM, konten edukasi.

Fondasi: [overview](../_conventions/overview.md) · [error handling](../_conventions/error-handling.md) · [pagination](../_conventions/pagination.md) · [idempotency](../_conventions/idempotency.md)

## Base path

```text
/api/v1/courier
```

## Auth & middleware

| Middleware | Catatan |
| --- | --- |
| Sanctum + `throttle:api` | Wajib |
| **Tanpa** `member.exists` | User harus punya profil kurir (`courier.not_found` jika tidak) |
| Mutasi | + `throttle:transactions` |
| `POST /wallet/withdraw` | + idempotency (`Idempotency-Key` wajib di `/api/v1`) |

## Daftar endpoint

| Method | Path | Keterangan |
| --- | --- | --- |
| GET | `/courier/profile` | Profil + wallet ringkas |
| GET | `/courier/statistics` | Statistik dashboard |
| PUT | `/courier/toggle-availability` | Toggle online/offline |
| GET | `/courier/orders` | Daftar pesanan (paginated) |
| GET | `/courier/orders/{id}` | Detail pesanan |
| POST | `/courier/orders/{id}/update-status` | Update status pengiriman |
| POST | `/courier/orders/{orderId}/assign-courier/{courierUserId}` | Kirim FCM order baru |
| GET | `/courier/wallet` | Saldo wallet |
| GET | `/courier/wallet/transactions` | Riwayat wallet (paginated) |
| GET | `/courier/wallet/withdrawals` | Riwayat penarikan (paginated) |
| POST | `/courier/wallet/withdraw` | Ajukan penarikan |
| GET | `/courier/bank-accounts` | Daftar rekening |
| POST | `/courier/bank-accounts` | Tambah rekening |
| PUT | `/courier/bank-accounts/{id}` | Ubah rekening |
| PUT | `/courier/bank-accounts/{id}/set-primary` | Set utama |
| DELETE | `/courier/bank-accounts/{id}` | Hapus rekening |
| POST | `/courier/update-fcm-token` | Simpan FCM token |
| GET | `/courier/education-contents` | Konten edukasi (paginated) |
| GET | `/courier/education-contents/{id}` | Detail edukasi |

---

## 1. Profil & statistik

### Profile

`GET /api/v1/courier/profile`

**200**

```json
{
  "data": {
    "id": 1,
    "code": "CR-TEST-001",
    "name": "Kurir Test",
    "phone": "081234567890",
    "vehicle_type": "motorcycle",
    "vehicle_number": "B1234XYZ",
    "photo": null,
    "is_available": true,
    "total_deliveries": 3,
    "wallet": {
      "balance": 150000,
      "total_earned": 200000,
      "total_withdrawn": 50000
    }
  }
}
```

### Statistics

`GET /api/v1/courier/statistics` — agregat dashboard (order, pendapatan, dll.).

### Toggle availability

`PUT /api/v1/courier/toggle-availability` — tanpa body; membalik `is_available`.

```json
{
  "data": {
    "is_available": true,
    "status": "online"
  }
}
```

`status`: `online` \| `offline`.

| HTTP | `code` |
| --- | --- |
| 404 | `courier.not_found` |

---

## 2. Pesanan

### List

`GET /api/v1/courier/orders`

| Query | Keterangan |
| --- | --- |
| `status` | filter status pengiriman |
| `payment_method_type` | string |
| `from_date`, `to_date` | `Y-m-d` |
| `page`, `per_page` | max 100 |

**200** — `data.orders[]` + `meta.pagination` + `links`.

Field item: `id`, `order_number`, `tracking_number`, `status`, `delivery_fee`, `total_amount`, `order_date` (ISO `Z`), `member`, `payment_method`, `is_cod`.

### Detail

`GET /api/v1/courier/orders/{id}`

| HTTP | `code` |
| --- | --- |
| 404 | `courier.order_not_found` |

### Update status pengiriman

`POST /api/v1/courier/orders/{id}/update-status` (JSON atau multipart)

```json
{
  "status": "picked_up",
  "latitude": -6.2,
  "longitude": 106.8,
  "notes": "Paket diambil"
}
```

| Field | Aturan |
| --- | --- |
| `status` | `picked_up` \| `on_the_way` \| `arrived` \| `delivered` \| `on_hold` |
| `photo` | **Wajib** untuk `picked_up` dan `delivered` (jpeg/png/jpg, max 2MB) |
| `latitude` / `longitude` | opsional |
| `notes` | max 500 |

**Alur status:** `assigned` → `picked_up` → `on_the_way` → `arrived` → `delivered`.  
`on_hold` dari `picked_up` / `on_the_way` / `arrived`; resume ke status aktif sebelumnya atau langkah berikutnya yang valid. Status pertama wajib `picked_up`. Saat `delivered`, order di-set `delivered` (jika belum completed). Status hanya bisa diubah selama pesanan `processed` atau `on_delivery`; selainnya `422 courier.order_not_deliverable`.

### Assign courier (FCM)

`POST /api/v1/courier/orders/{orderId}/assign-courier/{courierUserId}`

**Tidak** mengubah assignment di DB — hanya mengirim notifikasi FCM `NEW_ORDER`. Butuh FCM token kurir target. Hanya untuk kurir yang ditugaskan pada pesanan itu atau pengurus koperasinya; selainnya `404 courier.order_not_found`.

| HTTP | `code` |
| --- | --- |
| 404 | `courier.fcm_token_not_found` |
| 404 | `courier.not_found` / `courier.order_not_found` |
| 422 | `validation_failed` |

---

## 3. Wallet

### Saldo

`GET /api/v1/courier/wallet`

### Transaksi

`GET /api/v1/courier/wallet/transactions`

| Query | Nilai |
| --- | --- |
| `type` | `credit` \| `debit` |
| `reference_type` | string |
| `start_date`, `end_date` | `Y-m-d` |
| `page`, `per_page` | |

**200** — paginated. `created_at` = ISO `Z`.

### Penarikan (list)

`GET /api/v1/courier/wallet/withdrawals?status=requested`

**200** — paginated. `request_date` / `approval_date` / `disbursement_date` = `Y-m-d`.

### Ajukan penarikan

`POST /api/v1/courier/wallet/withdraw`  
Header: `Idempotency-Key` (wajib di v1)

```json
{
  "amount": 50000,
  "courier_bank_id": 1,
  "notes": "Penarikan mingguan"
}
```

- Minimum **10.000**
- Saldo tersedia = balance − pending withdrawals (`lockForUpdate`)
- Status awal: `requested`

| HTTP | `code` |
| --- | --- |
| 400 | `courier.insufficient_balance` (+ `errors` saldo) |
| 404 | `courier.bank_account_not_found` |
| 422 | `validation_failed` |
| 422 | `idempotency_key_required` |

---

## 4. Rekening bank

### List

`GET /api/v1/courier/bank-accounts` — `data.bank_accounts[]` (tanpa pagination wajib).

### Tambah

```json
{
  "bank_name": "BRI",
  "account_number": "1234567890",
  "account_holder_name": "Kurir Satu",
  "is_primary": true
}
```

### Ubah / set primary / hapus

`PUT .../bank-accounts/{id}` — field `sometimes`.  
`PUT .../set-primary`  
`DELETE .../bank-accounts/{id}`

| Aturan | `code` |
| --- | --- |
| Duplikat bank + nomor | `courier.bank_account_duplicate` (422) |
| Ubah bank, nomor, atau pemilik rekening yang sudah dipakai withdrawal | `courier.bank_account_locked` (400) |
| Hapus rekening yang sudah dipakai withdrawal | `courier.bank_account_in_use` (400) |
| Tidak ditemukan | `courier.bank_account_not_found` (404) |

Rekening pertama / `is_primary=true` menjadi primary. Hapus primary → rekening tersisa pertama dijadikan primary.

---

## 5. FCM token

`POST /api/v1/courier/update-fcm-token`

```json
{
  "fcm_token": "...",
  "device_type": "android"
}
```

| HTTP | `code` |
| --- | --- |
| 422 | `validation_failed` |

---

## 6. Konten edukasi

### List

`GET /api/v1/courier/education-contents?search=&per_page=15` — paginated.

### Detail

`GET /api/v1/courier/education-contents/{id}`

`published_at` / timestamps = ISO `Z`.

| HTTP | `code` |
| --- | --- |
| 404 | `courier.education_not_found` |

---

## Ringkasan `code`

| `code` | HTTP | Kapan |
| --- | --- | --- |
| `courier.not_found` | 404 | User bukan kurir |
| `courier.order_not_found` | 404 | Pesanan tidak ada / bukan milik |
| `courier.bank_account_not_found` | 404 | Rekening tidak ada |
| `courier.education_not_found` | 404 | Konten tidak ada |
| `courier.fcm_token_not_found` | 404 | Token FCM kurir kosong |
| `courier.insufficient_balance` | 400 | Saldo penarikan kurang |
| `courier.bank_account_duplicate` | 422 | Duplikat rekening |
| `courier.bank_account_locked` | 400 | Data rekening terkunci |
| `courier.bank_account_in_use` | 400 | Tidak bisa dihapus |
| `courier.operation_failed` | 422 | Gagal bisnis lain |
| `validation_failed` | 422 | Form Request |
| `idempotency_key_required` | 422 | Withdraw v1 tanpa key |
| `idempotency_key_conflict` | 409 | Key sama, payload beda |
| `too_many_requests` | 429 | Throttle |

---

## Catatan client

1. Path relatif terhadap `/api/v1`.
2. Bukan API anggota — login user dengan peran kurir.
3. Penarikan di v1 **wajib** `Idempotency-Key`.
4. Branch error lewat `code`, bukan teks `message`.
5. Notifikasi in-app anggota tetap di [Member → notifications](../member/README.md); FCM kurir via endpoint di atas.
