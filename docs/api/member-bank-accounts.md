# Member Bank Accounts API Documentation

## Overview

API untuk mengelola rekening bank anggota koperasi (CRUD operations).

## Base URL

```
{{base_url}}/api/member-bank-accounts
```

## Authentication

Semua endpoint memerlukan authentication token:

```
Authorization: Bearer {user_token}
```

---

## Endpoints

### 1. Get Bank Accounts List

**GET** `/api/member-bank-accounts`

Mengambil daftar rekening bank anggota.

#### Headers

```
Authorization: Bearer {user_token}
Content-Type: application/json
```

#### Query Parameters

-   `per_page` (integer, optional): Jumlah data per halaman (default: 15)
-   `status` (string, optional): Filter berdasarkan status (`active`, `inactive`, `all`)

#### Response Success (200)

```json
{
    "success": true,
    "message": "Daftar rekening bank berhasil diambil",
    "data": {
        "bank_accounts": [
            {
                "id": 1,
                "bank_name": "Bank Central Asia",
                "account_number": "1234567890",
                "account_holder_name": "John Doe",
                "is_active": true,
                "is_primary": true,
                "description": "Rekening utama",
                "created_at": "2025-01-10 10:30:00",
                "updated_at": "2025-01-10 10:30:00"
            },
            {
                "id": 2,
                "bank_name": "Bank Mandiri",
                "account_number": "0987654321",
                "account_holder_name": "John Doe",
                "is_active": true,
                "is_primary": false,
                "description": "Rekening cadangan",
                "created_at": "2025-01-11 14:20:00",
                "updated_at": "2025-01-11 14:20:00"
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

#### Response Error (500)

```json
{
    "success": false,
    "message": "Gagal mengambil daftar rekening bank",
    "error": "Database connection error"
}
```

---

### 2. Get Bank Account Detail

**GET** `/api/member-bank-accounts/{id}`

Mengambil detail rekening bank berdasarkan ID.

#### Headers

```
Authorization: Bearer {user_token}
Content-Type: application/json
```

#### Path Parameters

-   `id` (integer, required): ID rekening bank

#### Response Success (200)

```json
{
    "success": true,
    "message": "Detail rekening bank berhasil diambil",
    "data": {
        "id": 1,
        "bank_name": "Bank Central Asia",
        "account_number": "1234567890",
        "account_holder_name": "John Doe",
        "is_active": true,
        "is_primary": true,
        "description": "Rekening utama",
        "created_at": "2025-01-10 10:30:00",
        "updated_at": "2025-01-10 10:30:00"
    }
}
```

#### Response Error (404)

```json
{
    "success": false,
    "message": "Rekening bank tidak ditemukan"
}
```

#### Response Error (500)

```json
{
    "success": false,
    "message": "Gagal mengambil detail rekening bank",
    "error": "Database connection error"
}
```

---

### 3. Create Bank Account

**POST** `/api/member-bank-accounts`

Membuat rekening bank baru.

#### Headers

```
Authorization: Bearer {user_token}
Content-Type: application/json
```

#### Request Body

```json
{
    "bank_name": "Bank Central Asia",
    "account_number": "1234567890",
    "account_holder_name": "John Doe",
    "is_active": true,
    "is_primary": false,
    "description": "Rekening utama"
}
```

#### Request Parameters

| Field                 | Type    | Required | Description                                    |
| --------------------- | ------- | -------- | ---------------------------------------------- |
| `bank_name`           | string  | Yes      | Nama bank (maksimal 100 karakter)              |
| `account_number`      | string  | Yes      | Nomor rekening (maksimal 50 karakter)          |
| `account_holder_name` | string  | Yes      | Nama pemegang rekening (maksimal 100 karakter) |
| `is_active`           | boolean | No       | Status aktif (default: true)                   |
| `is_primary`          | boolean | No       | Rekening utama (default: false)                |
| `description`         | string  | No       | Deskripsi rekening (maksimal 255 karakter)     |

#### Response Success (201)

```json
{
    "success": true,
    "message": "Rekening bank berhasil ditambahkan",
    "data": {
        "id": 1,
        "bank_name": "Bank Central Asia",
        "account_number": "1234567890",
        "account_holder_name": "John Doe",
        "is_active": true,
        "is_primary": false
    }
}
```

#### Response Error (422)

```json
{
    "success": false,
    "message": "Validasi gagal",
    "errors": {
        "bank_name": ["Nama bank wajib diisi"],
        "account_number": ["Nomor rekening wajib diisi"]
    }
}
```

#### Response Error (422) - Duplicate Account

```json
{
    "success": false,
    "message": "Rekening bank dengan nomor tersebut sudah terdaftar"
}
```

#### Response Error (500)

```json
{
    "success": false,
    "message": "Gagal menambahkan rekening bank",
    "error": "Database connection error"
}
```

---

### 4. Update Bank Account

**PUT** `/api/member-bank-accounts/{id}`

Memperbarui rekening bank yang sudah ada.

#### Headers

```
Authorization: Bearer {user_token}
Content-Type: application/json
```

#### Path Parameters

-   `id` (integer, required): ID rekening bank

#### Request Body

```json
{
    "bank_name": "Bank Central Asia",
    "account_number": "1234567890",
    "account_holder_name": "John Doe Updated",
    "is_active": true,
    "is_primary": true,
    "description": "Rekening utama yang diperbarui"
}
```

#### Request Parameters

| Field                 | Type    | Required | Description                                    |
| --------------------- | ------- | -------- | ---------------------------------------------- |
| `bank_name`           | string  | No       | Nama bank (maksimal 100 karakter)              |
| `account_number`      | string  | No       | Nomor rekening (maksimal 50 karakter)          |
| `account_holder_name` | string  | No       | Nama pemegang rekening (maksimal 100 karakter) |
| `is_active`           | boolean | No       | Status aktif                                   |
| `is_primary`          | boolean | No       | Rekening utama                                 |
| `description`         | string  | No       | Deskripsi rekening (maksimal 255 karakter)     |

#### Response Success (200)

```json
{
    "success": true,
    "message": "Rekening bank berhasil diperbarui",
    "data": {
        "id": 1,
        "bank_name": "Bank Central Asia",
        "account_number": "1234567890",
        "account_holder_name": "John Doe Updated",
        "is_active": true,
        "is_primary": true
    }
}
```

#### Response Error (404)

```json
{
    "success": false,
    "message": "Rekening bank tidak ditemukan"
}
```

#### Response Error (422)

```json
{
    "success": false,
    "message": "Validasi gagal",
    "errors": {
        "account_holder_name": ["Nama pemegang rekening wajib diisi"]
    }
}
```

#### Response Error (500)

```json
{
    "success": false,
    "message": "Gagal memperbarui rekening bank",
    "error": "Database connection error"
}
```

---

### 5. Delete Bank Account

**DELETE** `/api/member-bank-accounts/{id}`

Menghapus rekening bank.

#### Headers

```
Authorization: Bearer {user_token}
Content-Type: application/json
```

#### Path Parameters

-   `id` (integer, required): ID rekening bank

#### Response Success (200)

```json
{
    "success": true,
    "message": "Rekening bank berhasil dihapus",
    "data": {
        "id": 1
    }
}
```

#### Response Error (404)

```json
{
    "success": false,
    "message": "Rekening bank tidak ditemukan"
}
```

#### Response Error (422) - Last Active Account

```json
{
    "success": false,
    "message": "Tidak dapat menghapus rekening bank terakhir yang aktif"
}
```

#### Response Error (422) - Account In Use

```json
{
    "success": false,
    "message": "Tidak dapat menghapus rekening bank yang sedang digunakan dalam permintaan penarikan"
}
```

#### Response Error (500)

```json
{
    "success": false,
    "message": "Gagal menghapus rekening bank",
    "error": "Database connection error"
}
```

---

## Data Structure

### Bank Account Object

| Field                 | Type    | Description                              |
| --------------------- | ------- | ---------------------------------------- |
| `id`                  | integer | ID unik rekening bank                    |
| `bank_name`           | string  | Nama bank                                |
| `account_number`      | string  | Nomor rekening bank                      |
| `account_holder_name` | string  | Nama pemegang rekening                   |
| `is_active`           | boolean | Status aktif rekening                    |
| `is_primary`          | boolean | Apakah rekening utama                    |
| `description`         | string  | Deskripsi rekening                       |
| `created_at`          | string  | Tanggal dibuat (YYYY-MM-DD HH:mm:ss)     |
| `updated_at`          | string  | Tanggal diperbarui (YYYY-MM-DD HH:mm:ss) |

---

## Business Rules

### Account Management

1. **Unique Account**: Nomor rekening + nama bank harus unik per anggota
2. **Primary Account**: Hanya satu rekening yang bisa menjadi primary
3. **Active Account**: Minimal satu rekening harus aktif
4. **Account Usage**: Rekening yang digunakan dalam withdrawal tidak bisa dihapus

### Primary Account Logic

-   Jika rekening baru diset sebagai primary, rekening primary sebelumnya akan di-unset
-   Jika rekening existing di-update menjadi primary, rekening primary lainnya akan di-unset
-   Hanya satu rekening yang bisa menjadi primary per anggota

### Deletion Rules

1. **Last Active**: Tidak bisa menghapus rekening aktif terakhir
2. **In Use**: Tidak bisa menghapus rekening yang sedang digunakan dalam withdrawal (status: requested, approved)
3. **Ownership**: Hanya bisa menghapus rekening milik sendiri

---

## Use Cases

### 1. Get All Bank Accounts

```javascript
// Get all bank accounts
const response = await fetch("/api/member-bank-accounts", {
    headers: {
        Authorization: `Bearer ${userToken}`,
        "Content-Type": "application/json",
    },
});

const { data } = await response.json();
const bankAccounts = data.bank_accounts;

// Display bank accounts
bankAccounts.forEach((account) => {
    console.log(`${account.bank_name}: ${account.account_number}`);
});
```

### 2. Get Active Bank Accounts Only

```javascript
// Get only active bank accounts
const response = await fetch("/api/member-bank-accounts?status=active", {
    headers: {
        Authorization: `Bearer ${userToken}`,
        "Content-Type": "application/json",
    },
});

const { data } = await response.json();
const activeAccounts = data.bank_accounts;
```

### 3. Create New Bank Account

```javascript
// Create new bank account
const response = await fetch("/api/member-bank-accounts", {
    method: "POST",
    headers: {
        Authorization: `Bearer ${userToken}`,
        "Content-Type": "application/json",
    },
    body: JSON.stringify({
        bank_name: "Bank Central Asia",
        account_number: "1234567890",
        account_holder_name: "John Doe",
        is_active: true,
        is_primary: false,
        description: "Rekening utama",
    }),
});

const { data } = await response.json();
if (data.success) {
    console.log(`Bank account created: ${data.data.id}`);
}
```

### 4. Update Bank Account

```javascript
// Update bank account
const response = await fetch("/api/member-bank-accounts/1", {
    method: "PUT",
    headers: {
        Authorization: `Bearer ${userToken}`,
        "Content-Type": "application/json",
    },
    body: JSON.stringify({
        account_holder_name: "John Doe Updated",
        is_primary: true,
    }),
});

const { data } = await response.json();
if (data.success) {
    console.log("Bank account updated");
}
```

### 5. Delete Bank Account

```javascript
// Delete bank account
const response = await fetch("/api/member-bank-accounts/1", {
    method: "DELETE",
    headers: {
        Authorization: `Bearer ${userToken}`,
        "Content-Type": "application/json",
    },
});

const { data } = await response.json();
if (data.success) {
    console.log("Bank account deleted");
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
        "bank_name": ["Nama bank wajib diisi"],
        "account_number": ["Nomor rekening wajib diisi"]
    }
}
```

#### 500 Internal Server Error

```json
{
    "success": false,
    "message": "Gagal menambahkan rekening bank",
    "error": "Database connection error"
}
```

---

## Notes

1. **Authentication Required**: Semua endpoint memerlukan valid token
2. **Member Only**: Hanya anggota yang dapat mengakses endpoint ini
3. **Ownership Validation**: Anggota hanya dapat mengakses data miliknya sendiri
4. **Primary Account**: Hanya satu rekening yang bisa menjadi primary
5. **Soft Delete**: Rekening dihapus menggunakan soft delete
6. **Transaction Safety**: Menggunakan database transaction untuk konsistensi data
7. **Business Rules**: Ada aturan khusus untuk deletion dan primary account

---

## Integration with Other APIs

### Saving Withdrawals API

Rekening bank digunakan dalam endpoint `POST /api/savings/withdrawals`:

```javascript
// Create withdrawal request
const response = await fetch("/api/savings/withdrawals", {
    method: "POST",
    headers: {
        Authorization: `Bearer ${userToken}`,
        "Content-Type": "application/json",
    },
    body: JSON.stringify({
        saving_account_id: 1,
        amount: 500000,
        reason: "Keperluan mendesak",
        member_bank_account_id: 1, // ID dari bank account
    }),
});
```

### Payment Methods API

Rekening bank dapat digunakan untuk mendapatkan informasi bank yang tersedia:

```javascript
// Get payment methods for reference
const response = await fetch("/api/payment-methods", {
    headers: {
        Authorization: `Bearer ${userToken}`,
        "Content-Type": "application/json",
    },
});

const { data } = await response.json();
const paymentMethods = data.payment_methods;
```
