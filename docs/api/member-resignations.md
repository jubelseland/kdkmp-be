# Member Resignations API Documentation

## Overview

API untuk mengelola pengajuan pengunduran diri anggota koperasi.

## Base URL

```
{{base_url}}/api/resignations
```

## Authentication

Semua endpoint memerlukan authentication token:

```
Authorization: Bearer {user_token}
```

---

## Endpoints

### 1. Get Resignation Requests List

**GET** `/api/resignations`

Mengambil daftar pengajuan pengunduran diri anggota.

#### Headers

```
Authorization: Bearer {user_token}
Content-Type: application/json
```

#### Query Parameters

-   `per_page` (integer, optional): Jumlah data per halaman (default: 15)
-   `status` (string, optional): Filter berdasarkan status (`pending`, `approved`, `rejected`)

#### Response Success (200)

```json
{
    "success": true,
    "message": "Daftar pengajuan pengunduran diri berhasil diambil",
    "data": {
        "resignations": [
            {
                "id": 1,
                "resignation_number": "RES-20251130-0001",
                "reason": "Pindah tempat tinggal ke luar kota",
                "status": "pending",
                "request_date": "2025-11-30",
                "approval_date": null,
                "approval_notes": null,
                "resign_date": null,
                "approved_by": null,
                "created_at": "2025-11-30 10:30:00",
                "updated_at": "2025-11-30 10:30:00"
            },
            {
                "id": 2,
                "resignation_number": "RES-20251129-0001",
                "reason": "Tidak lagi aktif sebagai anggota",
                "status": "approved",
                "request_date": "2025-11-29",
                "approval_date": "2025-11-30",
                "approval_notes": "Pengunduran diri disetujui, transaksi penarikan telah dibuat",
                "resign_date": "2025-11-30",
                "approved_by": {
                    "id": 1,
                    "name": "Admin Koperasi"
                },
                "created_at": "2025-11-29 14:20:00",
                "updated_at": "2025-11-30 09:15:00"
            }
        ],
        "pagination": {
            "current_page": 1,
            "last_page": 1,
            "per_page": 15,
            "total": 2,
            "from": 1,
            "to": 2
        }
    }
}
```

#### Response Error (404)

```json
{
    "success": false,
    "message": "Data anggota tidak ditemukan"
}
```

#### Response Error (500)

```json
{
    "success": false,
    "message": "Gagal mengambil daftar pengajuan pengunduran diri",
    "error": "Database connection error"
}
```

---

### 2. Get Resignation Request Detail

**GET** `/api/resignations/{id}`

Mengambil detail pengajuan pengunduran diri berdasarkan ID.

#### Headers

```
Authorization: Bearer {user_token}
Content-Type: application/json
```

#### Path Parameters

-   `id` (integer, required): ID pengajuan pengunduran diri

#### Response Success (200)

```json
{
    "success": true,
    "message": "Detail pengajuan pengunduran diri berhasil diambil",
    "data": {
        "id": 1,
        "resignation_number": "RES-20251130-0001",
        "reason": "Pindah tempat tinggal ke luar kota",
        "status": "pending",
        "request_date": "2025-11-30",
        "approval_date": null,
        "approval_notes": null,
        "resign_date": null,
        "approved_by": null,
        "member": {
            "id": 1,
            "member_number": "2025001001",
            "full_name": "Budi Santoso"
        },
        "created_at": "2025-11-30 10:30:00",
        "updated_at": "2025-11-30 10:30:00"
    }
}
```

#### Response Error (404)

```json
{
    "success": false,
    "message": "Pengajuan pengunduran diri tidak ditemukan"
}
```

#### Response Error (500)

```json
{
    "success": false,
    "message": "Gagal mengambil detail pengajuan pengunduran diri",
    "error": "Database connection error"
}
```

---

### 3. Create Resignation Request

**POST** `/api/resignations`

Membuat pengajuan pengunduran diri baru.

#### Headers

```
Authorization: Bearer {user_token}
Content-Type: application/json
```

#### Request Body

```json
{
    "reason": "Pindah tempat tinggal ke luar kota dan tidak lagi aktif sebagai anggota koperasi"
}
```

#### Field Descriptions

| Field    | Type   | Required | Description                                    |
| -------- | ------ | -------- | ---------------------------------------------- |
| `reason` | string | Yes      | Alasan pengunduran diri (min 10, max 1000 karakter) |

#### Response Success (201)

```json
{
    "success": true,
    "message": "Pengajuan pengunduran diri berhasil dibuat",
    "data": {
        "id": 1,
        "resignation_number": "RES-20251130-0001",
        "reason": "Pindah tempat tinggal ke luar kota dan tidak lagi aktif sebagai anggota koperasi",
        "status": "pending",
        "request_date": "2025-11-30",
        "created_at": "2025-11-30 10:30:00"
    }
}
```

#### Response Error (400)

```json
{
    "success": false,
    "message": "Anda masih memiliki pengajuan pengunduran diri yang sedang diproses"
}
```

```json
{
    "success": false,
    "message": "Anda sudah mengundurkan diri"
}
```

#### Response Error (422)

```json
{
    "success": false,
    "message": "Data tidak valid",
    "errors": {
        "reason": [
            "The reason field is required.",
            "The reason must be at least 10 characters."
        ]
    }
}
```

#### Response Error (500)

```json
{
    "success": false,
    "message": "Gagal membuat pengajuan pengunduran diri",
    "error": "Database connection error"
}
```

---

### 4. Cancel Resignation Request

**PUT** `/api/resignations/{id}/cancel`

Membatalkan pengajuan pengunduran diri (hanya untuk status pending).

#### Headers

```
Authorization: Bearer {user_token}
Content-Type: application/json
```

#### Path Parameters

-   `id` (integer, required): ID pengajuan pengunduran diri

#### Response Success (200)

```json
{
    "success": true,
    "message": "Pengajuan pengunduran diri berhasil dibatalkan"
}
```

#### Response Error (404)

```json
{
    "success": false,
    "message": "Pengajuan pengunduran diri tidak ditemukan atau tidak dapat dibatalkan"
}
```

#### Response Error (500)

```json
{
    "success": false,
    "message": "Gagal membatalkan pengajuan pengunduran diri",
    "error": "Database connection error"
}
```

---

## Data Structure

### Resignation Object

| Field                | Type    | Description                                    |
| -------------------- | ------- | ---------------------------------------------- |
| `id`                 | integer | ID unik pengajuan pengunduran diri             |
| `resignation_number` | string  | Nomor pengajuan (format: RES-YYYYMMDD-XXXX)    |
| `reason`             | string  | Alasan pengunduran diri                        |
| `status`             | string  | Status pengajuan (`pending`, `approved`, `rejected`) |
| `request_date`       | string  | Tanggal pengajuan (YYYY-MM-DD)                 |
| `approval_date`      | string  | Tanggal persetujuan (YYYY-MM-DD)               |
| `approval_notes`     | string  | Catatan persetujuan/penolakan                  |
| `resign_date`        | string  | Tanggal efektif pengunduran diri (YYYY-MM-DD)  |
| `approved_by`        | object  | Informasi admin yang menyetujui                |
| `member`             | object  | Informasi anggota                              |
| `created_at`         | string  | Tanggal dibuat (YYYY-MM-DD HH:mm:ss)           |
| `updated_at`         | string  | Tanggal diperbarui (YYYY-MM-DD HH:mm:ss)       |

---

## Business Rules

### Resignation Request Management

1. **Member Only**: Hanya anggota yang dapat membuat pengajuan pengunduran diri
2. **One Active Request**: Anggota hanya boleh memiliki satu pengajuan aktif (pending)
3. **Active Status Only**: Hanya anggota dengan status `active` yang dapat mengajukan pengunduran diri
4. **Status Flow**: `pending` → `approved` / `rejected`
5. **Auto Withdrawal**: Saat disetujui, sistem otomatis membuat transaksi penarikan untuk simpanan Pokok dan Wajib

### Status Flow

```
pending → approved → (transaksi penarikan dibuat, member status = resigned)
   ↓
rejected
```

### Resignation Number Generation

-   **Format**: `RES-{YYYYMMDD}-{XXXX}`
-   **Example**: `RES-20251130-0001`
-   **Uniqueness**: Auto-increment sequence per hari

### Approval Process

Ketika admin menyetujui pengajuan:
1. Status resignation menjadi `approved`
2. Status member menjadi `resigned`
3. Sistem otomatis membuat transaksi penarikan untuk:
   - Simpanan Pokok (jika ada saldo)
   - Simpanan Wajib (jika ada saldo)
4. Saldo rekening simpanan Pokok dan Wajib menjadi 0
5. Transaksi penarikan langsung `confirmed` (tidak perlu approval lagi)

---

## Use Cases

### 1. Create New Resignation Request

```javascript
// Create resignation request
const response = await fetch("/api/resignations", {
    method: "POST",
    headers: {
        Authorization: `Bearer ${userToken}`,
        "Content-Type": "application/json",
    },
    body: JSON.stringify({
        reason: "Pindah tempat tinggal ke luar kota dan tidak lagi aktif sebagai anggota koperasi",
    }),
});

const { data } = await response.json();
console.log(`Resignation request created: ${data.resignation_number}`);
```

### 2. Get Resignation Request Status

```javascript
// Get resignation request detail
const response = await fetch("/api/resignations/1", {
    headers: {
        Authorization: `Bearer ${userToken}`,
        "Content-Type": "application/json",
    },
});

const { data } = await response.json();
const resignation = data.data;

console.log(`Status: ${resignation.status}`);
console.log(`Request Date: ${resignation.request_date}`);
if (resignation.status === "approved") {
    console.log(`Approved Date: ${resignation.approval_date}`);
    console.log(`Resign Date: ${resignation.resign_date}`);
}
```

### 3. Cancel Resignation Request

```javascript
// Cancel resignation request
const response = await fetch("/api/resignations/1/cancel", {
    method: "PUT",
    headers: {
        Authorization: `Bearer ${userToken}`,
        "Content-Type": "application/json",
    },
});

const { data } = await response.json();
console.log(data.message);
```

### 4. List All Resignation Requests

```javascript
// Get all resignation requests
const response = await fetch("/api/resignations?per_page=10&status=pending", {
    headers: {
        Authorization: `Bearer ${userToken}`,
        "Content-Type": "application/json",
    },
});

const { data } = await response.json();
const resignations = data.data.resignations;

resignations.forEach((resignation) => {
    console.log(`${resignation.resignation_number}: ${resignation.status}`);
});
```

---

## Error Handling

### Common Error Responses

#### 401 Unauthorized

```json
{
    "message": "Unauthenticated."
}
```

#### 404 Not Found

```json
{
    "success": false,
    "message": "Data anggota tidak ditemukan"
}
```

#### 422 Validation Error

```json
{
    "success": false,
    "message": "Data tidak valid",
    "errors": {
        "reason": [
            "The reason field is required.",
            "The reason must be at least 10 characters.",
            "The reason must not be greater than 1000 characters."
        ]
    }
}
```

#### 500 Internal Server Error

```json
{
    "success": false,
    "message": "Gagal membuat pengajuan pengunduran diri",
    "error": "Database connection error"
}
```

---

## Notes

1. **Authentication Required**: Semua endpoint memerlukan valid token
2. **Member Only**: Hanya anggota yang dapat mengakses endpoint ini
3. **Status Restrictions**: Cancel hanya untuk status pending
4. **Auto Withdrawal**: Transaksi penarikan dibuat otomatis saat approval
5. **One Active Request**: Anggota hanya boleh memiliki satu pengajuan aktif
6. **Notifications**: Sistem notifikasi otomatis untuk admin dan member (TODO)

---

## Integration with Other APIs

### Savings API

Setelah pengajuan disetujui, sistem akan otomatis membuat transaksi penarikan yang dapat dilihat di:

```javascript
// Get saving transactions (withdrawal type)
const response = await fetch("/api/savings/transactions?transaction_type=penarikan", {
    headers: {
        Authorization: `Bearer ${userToken}`,
        "Content-Type": "application/json",
    },
});
```

### Member API

Status member akan berubah menjadi `resigned` setelah pengajuan disetujui:

```javascript
// Get member detail
const response = await fetch("/api/members/{member_id}", {
    headers: {
        Authorization: `Bearer ${userToken}`,
        "Content-Type": "application/json",
    },
});

// Check membership_status
const member = await response.json();
console.log(`Membership Status: ${member.data.membership_status}`); // "resigned"
```

---

## Postman Collection

### Environment Variables

Set variabel berikut di Postman:

-   `base_url`: Base URL API (contoh: `http://localhost:8000` atau `https://api.example.com`)
-   `access_token`: Token authentication (dapatkan dari login endpoint)

### Example Requests

#### 1. Create Resignation Request

```
POST {{base_url}}/api/resignations
Authorization: Bearer {{access_token}}
Content-Type: application/json

{
    "reason": "Pindah tempat tinggal ke luar kota dan tidak lagi aktif sebagai anggota koperasi"
}
```

#### 2. Get Resignation Requests List

```
GET {{base_url}}/api/resignations?per_page=15&status=pending
Authorization: Bearer {{access_token}}
```

#### 3. Get Resignation Request Detail

```
GET {{base_url}}/api/resignations/1
Authorization: Bearer {{access_token}}
```

#### 4. Cancel Resignation Request

```
PUT {{base_url}}/api/resignations/1/cancel
Authorization: Bearer {{access_token}}
```

