# Loan Schedules API

API untuk mengelola jadwal angsuran pinjaman.

## Endpoints

### 1. List Loan Schedules

**GET** `/api/loans/{loan_id}/schedules`

Mengambil daftar jadwal angsuran untuk pinjaman tertentu.

#### Parameters

-   `loan_id` (path, required): ID pinjaman
-   `per_page` (query, optional): Jumlah data per halaman (default: 15)

#### Response

```json
{
    "success": true,
    "message": "Daftar jadwal angsuran berhasil diambil",
    "data": {
        "loan": {
            "id": 1,
            "loan_number": "LOAN20251027ABCD",
            "amount": 1000000,
            "term_months": 12,
            "status": "approved",
            "member": {
                "id": 12,
                "name": "John Doe",
                "member_number": "2025001001"
            },
            "loan_type": {
                "id": 1,
                "name": "Pinjaman Modal Usaha",
                "code": "PMU"
            }
        },
        "schedules": [
            {
                "id": 1,
                "installment_number": 1,
                "due_date": "2025-11-27",
                "principal_amount": 83333.33,
                "interest_amount": 1666.67,
                "total_amount": 85000,
                "status": "pending",
                "paid_amount": 0,
                "remaining_amount": 85000,
                "paid_at": null,
                "created_at": "2025-10-27T10:00:00.000000Z",
                "updated_at": "2025-10-27T10:00:00.000000Z"
            },
            {
                "id": 2,
                "installment_number": 2,
                "due_date": "2025-12-27",
                "principal_amount": 83333.33,
                "interest_amount": 1666.67,
                "total_amount": 85000,
                "status": "pending",
                "paid_amount": 0,
                "remaining_amount": 85000,
                "paid_at": null,
                "created_at": "2025-10-27T10:00:00.000000Z",
                "updated_at": "2025-10-27T10:00:00.000000Z"
            }
        ],
        "pagination": {
            "current_page": 1,
            "last_page": 1,
            "per_page": 15,
            "total": 12,
            "from": 1,
            "to": 12
        }
    }
}
```

### 2. Detail Loan Schedule

**GET** `/api/loans/{loan_id}/schedules/{schedule_id}`

Mengambil detail jadwal angsuran tertentu beserta riwayat pembayarannya.

#### Parameters

-   `loan_id` (path, required): ID pinjaman
-   `schedule_id` (path, required): ID jadwal angsuran

#### Response

```json
{
    "success": true,
    "message": "Detail jadwal angsuran berhasil diambil",
    "data": {
        "loan": {
            "id": 1,
            "loan_number": "LOAN20251027ABCD",
            "amount": 1000000,
            "term_months": 12,
            "status": "approved"
        },
        "schedule": {
            "id": 1,
            "installment_number": 1,
            "due_date": "2025-11-27",
            "principal_amount": 83333.33,
            "interest_amount": 1666.67,
            "total_amount": 85000,
            "status": "paid",
            "paid_amount": 85000,
            "remaining_amount": 0,
            "paid_at": "2025-11-15T14:30:00.000000Z",
            "created_at": "2025-10-27T10:00:00.000000Z",
            "updated_at": "2025-11-15T14:30:00.000000Z"
        },
        "payments": [
            {
                "id": 1,
                "payment_number": "PAY20251115ABCD",
                "amount": 85000,
                "payment_method": {
                    "id": 1,
                    "name": "Transfer Bank"
                },
                "transfer_proof": "loan-payments/1/proof_1234567890.jpg",
                "confirmation_status": "confirmed",
                "description": "Pembayaran angsuran ke-1",
                "payment_date": "2025-11-15",
                "processed_by": {
                    "id": 1,
                    "name": "Admin Koperasi"
                },
                "processed_at": "2025-11-15T14:30:00.000000Z",
                "created_at": "2025-11-15T10:00:00.000000Z",
                "updated_at": "2025-11-15T14:30:00.000000Z"
            }
        ]
    }
}
```

## Data Structure

### Schedule Object

| Field                | Type         | Description                                    |
| -------------------- | ------------ | ---------------------------------------------- |
| `id`                 | integer      | ID jadwal angsuran                             |
| `installment_number` | integer      | Nomor angsuran (1, 2, 3, dst.)                 |
| `due_date`           | string       | Tanggal jatuh tempo (YYYY-MM-DD)               |
| `principal_amount`   | float        | Jumlah pokok angsuran                          |
| `interest_amount`    | float        | Jumlah bunga angsuran                          |
| `total_amount`       | float        | Total jumlah angsuran                          |
| `status`             | string       | Status angsuran (`pending`, `paid`, `overdue`) |
| `paid_amount`        | float        | Jumlah yang sudah dibayar                      |
| `remaining_amount`   | float        | Sisa yang belum dibayar                        |
| `paid_at`            | string\|null | Tanggal pelunasan (jika sudah lunas)           |
| `created_at`         | string       | Tanggal dibuat                                 |
| `updated_at`         | string       | Tanggal diupdate                               |

## Error Responses

### 404 - Loan Not Found

```json
{
    "success": false,
    "message": "Pinjaman tidak ditemukan"
}
```

### 404 - Schedule Not Found

```json
{
    "success": false,
    "message": "Jadwal angsuran tidak ditemukan"
}
```

## Notes

-   Hanya anggota pemilik pinjaman yang dapat mengakses jadwal angsuran
-   Jadwal angsuran diurutkan berdasarkan `installment_number` secara ascending
-   Status `overdue` akan otomatis diupdate oleh sistem untuk angsuran yang sudah lewat jatuh tempo
-   `remaining_amount` akan dihitung otomatis berdasarkan `total_amount - paid_amount`
