# Saving Withdrawals API Documentation

## Overview

API untuk mengelola permintaan penarikan tabungan anggota koperasi.

## Base URL

```
{{base_url}}/api/savings/withdrawals
```

## Authentication

Semua endpoint memerlukan authentication token:

```
Authorization: Bearer {user_token}
```

---

## Endpoints

### 1. Get Withdrawal Requests List

**GET** `/api/savings/withdrawals`

Mengambil daftar permintaan penarikan tabungan anggota.

#### Headers

```
Authorization: Bearer {user_token}
Content-Type: application/json
```

#### Query Parameters

-   `per_page` (integer, optional): Jumlah data per halaman (default: 15)
-   `status` (string, optional): Filter berdasarkan status (`requested`, `approved`, `rejected`, `disbursed`, `cancelled`)

#### Response Success (200)

```json
{
    "success": true,
    "message": "Daftar permintaan penarikan berhasil diambil",
    "data": {
        "withdrawals": [
            {
                "id": 1,
                "bank_reference_number": "BCA10102025DFAC",
                "amount": 500000,
                "reason": "Keperluan mendesak keluarga",
                "status": "requested",
                "request_date": "2025-01-10",
                "approval_date": null,
                "disbursement_date": null,
                "approval_notes": null,
                "disbursement_method": null,
                "saving_account": {
                    "id": 1,
                    "account_number": "SAV-001",
                    "saving_type": {
                        "id": 1,
                        "name": "Simpanan Sukarela",
                        "code": "SK"
                    },
                    "balance": 1500000
                },
                "member_bank_account": {
                    "id": 1,
                    "bank_name": "Bank Central Asia",
                    "account_number": "1234567890",
                    "account_holder_name": "John Doe"
                },
                "created_at": "2025-01-10 10:30:00",
                "updated_at": "2025-01-10 10:30:00"
            }
        ],
        "pagination": {
            "current_page": 1,
            "last_page": 1,
            "per_page": 15,
            "total": 1,
            "from": 1,
            "to": 1
        }
    }
}
```

#### Response Error (500)

```json
{
    "success": false,
    "message": "Gagal mengambil daftar permintaan penarikan",
    "error": "Database connection error"
}
```

---

### 2. Get Withdrawal Request Detail

**GET** `/api/savings/withdrawals/{id}`

Mengambil detail permintaan penarikan berdasarkan ID.

#### Headers

```
Authorization: Bearer {user_token}
Content-Type: application/json
```

#### Path Parameters

-   `id` (integer, required): ID permintaan penarikan

#### Response Success (200)

```json
{
    "success": true,
    "message": "Detail permintaan penarikan berhasil diambil",
    "data": {
        "id": 1,
        "bank_reference_number": "BCA10102025DFAC",
        "amount": 500000,
        "reason": "Keperluan mendesak keluarga",
        "status": "approved",
        "request_date": "2025-01-10",
        "approval_date": "2025-01-11",
        "disbursement_date": null,
        "approval_notes": "Permintaan disetujui",
        "disbursement_method": null,
        "saving_account": {
            "id": 1,
            "account_number": "SAV-001",
            "saving_type": {
                "id": 1,
                "name": "Simpanan Sukarela",
                "code": "SK"
            },
            "balance": 1500000
        },
        "member_bank_account": {
            "id": 1,
            "bank_name": "Bank Central Asia",
            "account_number": "1234567890",
            "account_holder_name": "John Doe"
        },
        "approved_by": {
            "id": 2,
            "name": "Admin Koperasi"
        },
        "disbursed_by": null,
        "created_at": "2025-01-10 10:30:00",
        "updated_at": "2025-01-11 14:20:00"
    }
}
```

#### Response Error (404)

```json
{
    "success": false,
    "message": "Permintaan penarikan tidak ditemukan"
}
```

#### Response Error (500)

```json
{
    "success": false,
    "message": "Gagal mengambil detail permintaan penarikan",
    "error": "Database connection error"
}
```

---

### 3. Create Withdrawal Request

**POST** `/api/savings/withdrawals`

Membuat permintaan penarikan tabungan baru.

#### Headers

```
Authorization: Bearer {user_token}
Content-Type: application/json
```

#### Request Body

```json
{
    "saving_account_id": 1,
    "amount": 500000,
    "reason": "Keperluan mendesak keluarga",
    "member_bank_account_id": 1
}
```

#### Request Parameters

| Field                    | Type    | Required | Description                              |
| ------------------------ | ------- | -------- | ---------------------------------------- |
| `saving_account_id`      | integer | Yes      | ID rekening simpanan yang akan ditarik   |
| `amount`                 | number  | Yes      | Jumlah penarikan (minimal 1)             |
| `reason`                 | string  | Yes      | Alasan penarikan (maksimal 500 karakter) |
| `member_bank_account_id` | integer | Yes      | ID rekening bank tujuan penarikan        |

#### Response Success (201)

```json
{
    "success": true,
    "message": "Permintaan penarikan berhasil dibuat",
    "data": {
        "id": 1,
        "bank_reference_number": "BCA10102025DFAC",
        "amount": 500000,
        "status": "requested",
        "request_date": "2025-01-10"
    }
}
```

#### Response Error (422)

```json
{
    "success": false,
    "message": "Validasi gagal",
    "errors": {
        "amount": ["Jumlah penarikan melebihi saldo yang tersedia"],
        "reason": ["Alasan penarikan wajib diisi"]
    }
}
```

#### Response Error (404)

```json
{
    "success": false,
    "message": "Rekening simpanan tidak ditemukan atau bukan milik Anda"
}
```

#### Response Error (500)

```json
{
    "success": false,
    "message": "Gagal membuat permintaan penarikan",
    "error": "Database connection error"
}
```

---

---

### 4. Cancel Withdrawal Request

**PUT** `/api/savings/withdrawals/{id}/cancel`

Membatalkan permintaan penarikan yang masih dalam status `requested`.

#### Headers

```
Authorization: Bearer {user_token}
Content-Type: application/json
```

#### Path Parameters

-   `id` (integer, required): ID permintaan penarikan

#### Response Success (200)

```json
{
    "success": true,
    "message": "Permintaan penarikan berhasil dibatalkan",
    "data": {
        "id": 1,
        "status": "cancelled"
    }
}
```

#### Response Error (404)

```json
{
    "success": false,
    "message": "Permintaan penarikan tidak ditemukan"
}
```

#### Response Error (422)

```json
{
    "success": false,
    "message": "Permintaan penarikan tidak dapat dibatalkan karena sudah diproses"
}
```

#### Response Error (500)

```json
{
    "success": false,
    "message": "Gagal membatalkan permintaan penarikan",
    "error": "Database connection error"
}
```

---

## Data Structure

### Withdrawal Request Object

| Field                   | Type        | Description                                                                       |
| ----------------------- | ----------- | --------------------------------------------------------------------------------- |
| `id`                    | integer     | ID unik permintaan penarikan                                                      |
| `bank_reference_number` | string      | Nomor referensi bank (auto-generated)                                             |
| `amount`                | number      | Jumlah penarikan                                                                  |
| `reason`                | string      | Alasan penarikan                                                                  |
| `status`                | string      | Status permintaan (`requested`, `approved`, `rejected`, `disbursed`, `cancelled`) |
| `request_date`          | string      | Tanggal permintaan (YYYY-MM-DD)                                                   |
| `approval_date`         | string/null | Tanggal persetujuan (YYYY-MM-DD)                                                  |
| `disbursement_date`     | string/null | Tanggal pencairan (YYYY-MM-DD)                                                    |
| `approval_notes`        | string/null | Catatan persetujuan                                                               |
| `disbursement_method`   | string/null | Metode pencairan (`transfer`, `cash`)                                             |
| `saving_account`        | object      | Informasi rekening simpanan                                                       |
| `member_bank_account`   | object      | Informasi rekening bank tujuan                                                    |
| `approved_by`           | object/null | Informasi admin yang menyetujui                                                   |
| `disbursed_by`          | object/null | Informasi admin yang mencairkan                                                   |
| `created_at`            | string      | Tanggal dibuat (YYYY-MM-DD HH:mm:ss)                                              |
| `updated_at`            | string      | Tanggal diperbarui (YYYY-MM-DD HH:mm:ss)                                          |

### Saving Account Object

| Field            | Type    | Description             |
| ---------------- | ------- | ----------------------- |
| `id`             | integer | ID rekening simpanan    |
| `account_number` | string  | Nomor rekening simpanan |
| `saving_type`    | object  | Jenis simpanan          |
| `balance`        | number  | Saldo rekening simpanan |

### Member Bank Account Object

| Field                 | Type    | Description            |
| --------------------- | ------- | ---------------------- |
| `id`                  | integer | ID rekening bank       |
| `bank_name`           | string  | Nama bank              |
| `account_number`      | string  | Nomor rekening bank    |
| `account_holder_name` | string  | Nama pemegang rekening |

---

## Withdrawal Status Flow

```
requested → approved → disbursed
    ↓           ↓
cancelled   rejected
```

### Status Descriptions

| Status      | Description                                 |
| ----------- | ------------------------------------------- |
| `requested` | Permintaan baru, menunggu persetujuan admin |
| `approved`  | Permintaan disetujui, menunggu pencairan    |
| `rejected`  | Permintaan ditolak oleh admin               |
| `disbursed` | Penarikan telah dicairkan                   |
| `cancelled` | Permintaan dibatalkan oleh anggota          |

---

## Business Rules

### Withdrawal Validation

1. **Saldo Cukup**: Jumlah penarikan tidak boleh melebihi saldo rekening
2. **Minimum Amount**: Mengikuti aturan minimum penarikan per jenis simpanan
3. **Rekening Aktif**: Rekening bank tujuan harus aktif
4. **Ownership**: Rekening simpanan dan bank harus milik anggota yang sama

### Bank Reference Number Format

```
{BANK_CODE}{DDMMYYYY}{4_DIGIT_ALPHABET}
```

**Example**: `BCA10102025DFAC`

-   `BCA`: Bank code (3 karakter)
-   `10102025`: Date (DDMMYYYY)
-   `DFAC`: Random alphabet (4 karakter)

---

## Use Cases

### 1. Check Withdrawal History

```javascript
// Get withdrawal requests with status filter
const response = await fetch("/api/savings/withdrawals?status=approved", {
    headers: {
        Authorization: `Bearer ${userToken}`,
        "Content-Type": "application/json",
    },
});

const { data } = await response.json();
const withdrawals = data.withdrawals;

// Display withdrawal history
withdrawals.forEach((withdrawal) => {
    console.log(`${withdrawal.bank_reference_number}: Rp ${withdrawal.amount}`);
});
```

### 2. Create Withdrawal Request

```javascript
// Create new withdrawal request
const response = await fetch("/api/savings/withdrawals", {
    method: "POST",
    headers: {
        Authorization: `Bearer ${userToken}`,
        "Content-Type": "application/json",
    },
    body: JSON.stringify({
        saving_account_id: 1,
        amount: 500000,
        reason: "Keperluan mendesak keluarga",
        member_bank_account_id: 1,
    }),
});

const { data } = await response.json();
if (data.success) {
    console.log(
        `Withdrawal request created: ${data.data.bank_reference_number}`
    );
}
```

### 3. Cancel Pending Request

```javascript
// Cancel withdrawal request
const response = await fetch("/api/savings/withdrawals/1/cancel", {
    method: "PUT",
    headers: {
        Authorization: `Bearer ${userToken}`,
        "Content-Type": "application/json",
    },
});

const { data } = await response.json();
if (data.success) {
    console.log("Withdrawal request cancelled");
}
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
    "message": "Validasi gagal",
    "errors": {
        "amount": ["Jumlah penarikan melebihi saldo yang tersedia"],
        "reason": ["Alasan penarikan wajib diisi"]
    }
}
```

#### 500 Internal Server Error

```json
{
    "success": false,
    "message": "Gagal membuat permintaan penarikan",
    "error": "Database connection error"
}
```

---

## Notes

1. **Authentication Required**: Semua endpoint memerlukan valid token
2. **Member Only**: Hanya anggota yang dapat mengakses endpoint ini
3. **Ownership Validation**: Anggota hanya dapat mengakses data miliknya sendiri
4. **Status Management**: Status permintaan dikelola oleh admin melalui web panel
5. **Auto Reference**: Bank reference number di-generate otomatis
6. **Balance Check**: Sistem memvalidasi saldo sebelum membuat permintaan
7. **Transaction Safety**: Menggunakan database transaction untuk konsistensi data

---

## Integration with Other APIs

### Member Bank Accounts API

Sebelum membuat permintaan penarikan, gunakan API untuk mendapatkan daftar rekening bank:

```javascript
// Get member bank accounts
const response = await fetch("/api/member-bank-accounts", {
    headers: {
        Authorization: `Bearer ${userToken}`,
        "Content-Type": "application/json",
    },
});

const { data } = await response.json();
const bankAccounts = data.bank_accounts;
```

### Savings Accounts API

Gunakan API rekening simpanan untuk mendapatkan informasi saldo:

```javascript
// Get saving accounts
const response = await fetch("/api/savings/accounts", {
    headers: {
        Authorization: `Bearer ${userToken}`,
        "Content-Type": "application/json",
    },
});

const { data } = await response.json();
const savingAccounts = data.saving_accounts;
```
