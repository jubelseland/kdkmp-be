# 🔐 Authentication API

Dokumentasi lengkap untuk endpoint autentikasi dan registrasi pengguna.

## 📋 Daftar Endpoint

-   [Login](#1-login-pengguna)
-   [Logout](#2-logout-pengguna)
-   [Profil Pengguna](#3-profil-pengguna)
-   [Update Profil](#3b-update-profil)
-   [Update Email](#3c-update-email)
-   [Update Password](#3d-update-password)
-   [Registrasi](#4-registrasi-pengguna)
-   [Verifikasi Anggota](#5-verifikasi-anggota)
-   [Status Verifikasi](#6-status-verifikasi-anggota)
-   [Data Lokasi](#7-data-lokasi)

---

## 1. Login Pengguna

**POST** `/api/auth/login`

Login pengguna dengan email dan password.

### Request Body

```json
{
    "email": "john@example.com",
    "password": "password123"
}
```

### Response (Berhasil - 200)

```json
{
    "success": true,
    "message": "Login berhasil",
    "data": {
        "user": {
            "id": 1,
            "name": "John Doe",
            "email": "john@example.com",
            "cooperative_id": 1
        },
        "access_token": "1|abcdef123456...",
        "token_type": "Bearer"
    }
}
```

### Response (Error - 401)

```json
{
    "success": false,
    "message": "Email atau password salah"
}
```

### Response (Error - 422)

```json
{
    "success": false,
    "message": "Validasi gagal",
    "errors": {
        "email": ["Email wajib diisi."],
        "password": ["Password wajib diisi."]
    }
}
```

---

## 2. Logout Pengguna

**POST** `/api/auth/logout`

Logout pengguna dan revoke access token.

### Headers

```
Authorization: Bearer {access_token}
```

### Response (Berhasil - 200)

```json
{
    "success": true,
    "message": "Logout berhasil"
}
```

### Response (Error - 404)

```json
{
    "success": false,
    "message": "User tidak ditemukan"
}
```

---

## 3. Profil Pengguna

**GET** `/api/auth/profile`

Mendapatkan informasi profil pengguna yang sedang login.

### Headers

```
Authorization: Bearer {access_token}
```

### Response (Berhasil - 200)

```json
{
    "success": true,
    "data": {
        "user": {
            "id": 1,
            "name": "John Doe",
            "email": "john@example.com",
            "cooperative_id": 1,
            "cooperative": {
                "id": 1,
                "name": "Koperasi Karyawan PT ABC",
                "legal_number": "123456789",
                "address": "Jl. Contoh No. 123",
                "phone": "021-12345678",
                "email": "info@koperasi.com"
            },
            "created_at": "2024-01-01T00:00:00.000000Z"
        }
    }
}
```

---

## 3b. Update Profil

**PUT** `/api/auth/profile`

Mengupdate data profil anggota. Hanya anggota dengan status `active` yang dapat mengupdate profil mereka.

### Catatan Penting

-   **Hanya Anggota Aktif**: Hanya anggota dengan status `active` yang dapat mengupdate profil.
-   **Field yang Dapat Diupdate**: `full_name`, `birth_place`, `birth_date`, `gender`, `address`, `phone`, `occupation`, `education`, `monthly_income`, `emergency_contact_name`, `emergency_contact_phone`, `profile_photo`.
-   **Field yang Tidak Dapat Diupdate**: `nik` (perlu verifikasi ulang), `member_number` (auto-generated), `membership_status` (hanya admin), `cooperative_id` (tidak bisa pindah).
-   **Semua Field Opsional**: Semua field bersifat opsional, hanya field yang dikirim yang akan diupdate.

### Headers

```
Authorization: Bearer {access_token}
Content-Type: multipart/form-data
```

### Request Body (Form Data)

| Parameter                 | Type    | Required | Description                 |
| ------------------------- | ------- | -------- | --------------------------- |
| `full_name`               | string  | ❌       | Nama lengkap                |
| `birth_place`             | string  | ❌       | Tempat lahir                |
| `birth_date`              | date    | ❌       | Tanggal lahir               |
| `gender`                  | enum    | ❌       | Jenis kelamin (male/female) |
| `address`                 | string  | ❌       | Alamat lengkap              |
| `phone`                   | string  | ❌       | Nomor telepon               |
| `occupation`              | string  | ❌       | Pekerjaan                   |
| `education`               | string  | ❌       | Pendidikan terakhir         |
| `monthly_income`          | numeric | ❌       | Penghasilan bulanan         |
| `emergency_contact_name`  | string  | ❌       | Nama kontak darurat         |
| `emergency_contact_phone` | string  | ❌       | Telepon kontak darurat      |
| `profile_photo`           | file    | ❌       | Foto profil (max 5MB)       |

### Response (Berhasil - 200)

```json
{
    "success": true,
    "message": "Profil berhasil diperbarui",
    "data": {
        "user": {
            "id": 1,
            "name": "John Doe",
            "email": "john@example.com",
            "cooperative_id": 1,
            "member": {
                "id": 1,
                "member_number": "20241234567",
                "full_name": "John Doe Updated",
                "phone": "081234567890",
                "address": "Jl. Contoh No. 123",
                "membership_status": "active"
            }
        }
    }
}
```

### Response (Error - 401)

```json
{
    "success": false,
    "message": "User tidak terautentikasi"
}
```

### Response (Error - 403)

```json
{
    "success": false,
    "message": "Anda tidak dapat mengupdate profil. Status keanggotaan Anda: pending"
}
```

### Response (Error - 404)

```json
{
    "success": false,
    "message": "Data anggota tidak ditemukan. Silakan lakukan verifikasi anggota terlebih dahulu."
}
```

### Response (Error - 422)

```json
{
    "success": false,
    "message": "Validasi gagal",
    "errors": {
        "full_name": ["Nama lengkap maksimal 255 karakter"],
        "gender": ["Jenis kelamin harus male atau female"],
        "profile_photo": ["Foto profil maksimal 5MB"]
    }
}
```

### Response (Error - 500)

```json
{
    "success": false,
    "message": "Gagal memperbarui profil",
    "error": "Error message details"
}
```

---

## 3c. Update Email

**PUT** `/api/auth/email`

Mengupdate email pengguna. Setelah email diupdate, email verification akan direset dan pengguna perlu memverifikasi email baru.

### Headers

```
Authorization: Bearer {access_token}
Content-Type: application/json
```

### Request Body

```json
{
    "email": "newemail@example.com"
}
```

### Response (Berhasil - 200)

```json
{
    "success": true,
    "message": "Email berhasil diperbarui. Silakan verifikasi email baru Anda.",
    "data": {
        "user": {
            "id": 1,
            "name": "John Doe",
            "email": "newemail@example.com",
            "email_verified_at": null,
            "cooperative_id": 1
        }
    }
}
```

### Response (Error - 422)

```json
{
    "success": false,
    "message": "Validasi gagal",
    "errors": {
        "email": ["Email sudah digunakan oleh pengguna lain"]
    }
}
```

### Response (Error - 422 - Email Sama)

```json
{
    "success": false,
    "message": "Email baru harus berbeda dengan email saat ini"
}
```

---

## 3d. Update Password

**PUT** `/api/auth/password`

Mengupdate password pengguna. Memerlukan konfirmasi password lama untuk keamanan.

### Headers

```
Authorization: Bearer {access_token}
Content-Type: application/json
```

### Request Body

```json
{
    "current_password": "password_lama",
    "password": "password_baru",
    "password_confirmation": "password_baru"
}
```

### Response (Berhasil - 200)

```json
{
    "success": true,
    "message": "Password berhasil diperbarui"
}
```

### Response (Error - 422 - Password Lama Salah)

```json
{
    "success": false,
    "message": "Password lama tidak sesuai"
}
```

### Response (Error - 422 - Password Sama)

```json
{
    "success": false,
    "message": "Password baru harus berbeda dengan password saat ini"
}
```

### Response (Error - 422 - Validasi)

```json
{
    "success": false,
    "message": "Validasi gagal",
    "errors": {
        "password": ["Konfirmasi password tidak cocok"]
    }
}
```

---

## 4. Registrasi Pengguna

**POST** `/api/auth/register`

Registrasi pengguna baru dengan data lokasi cascading.

### Request Body

```json
{
    "name": "John Doe",
    "email": "john@example.com",
    "password": "password123",
    "password_confirmation": "password123",
    "province_id": 1,
    "regency_id": 1,
    "district_id": 1,
    "village_id": 1,
    "cooperative_id": 1
}
```

### Response (Berhasil - 201)

```json
{
    "success": true,
    "message": "Registrasi berhasil",
    "data": {
        "user": {
            "id": 1,
            "name": "John Doe",
            "email": "john@example.com",
            "cooperative_id": 1,
            "cooperative": {
                "id": 1,
                "name": "Koperasi Karyawan PT ABC",
                "legal_number": "123456789"
            }
        },
        "access_token": "1|abcdef123456...",
        "token_type": "Bearer"
    }
}
```

---

## 5. Verifikasi Anggota

**POST** `/api/auth/verify-member`

Verifikasi data anggota dengan upload dokumen KTP dan selfie. Endpoint ini mendukung verifikasi pertama kali dan verifikasi ulang untuk anggota yang ditolak (status `inactive`).

### Catatan Penting

-   **Verifikasi Pertama Kali**: Untuk user yang belum pernah verifikasi, akan membuat data anggota baru dengan status `pending`.
-   **Verifikasi Ulang**: Untuk anggota dengan status `inactive` (ditolak admin), dapat melakukan verifikasi ulang. Data anggota akan diupdate dan status direset ke `pending`.
-   **Tidak Bisa Verifikasi Ulang**: Anggota dengan status `pending` atau `active` tidak dapat melakukan verifikasi ulang.
-   **Member Number**: `member_number` akan `null` saat verifikasi dan akan di-generate otomatis saat admin approve.

### Headers

```
Authorization: Bearer {access_token}
Content-Type: multipart/form-data
```

### Request Body (Form Data)

| Parameter                 | Type    | Required | Description                 |
| ------------------------- | ------- | -------- | --------------------------- |
| `nik`                     | string  | ✅       | NIK anggota                 |
| `full_name`               | string  | ✅       | Nama lengkap                |
| `birth_place`             | string  | ❌       | Tempat lahir                |
| `birth_date`              | date    | ❌       | Tanggal lahir               |
| `gender`                  | enum    | ✅       | Jenis kelamin (male/female) |
| `address`                 | string  | ✅       | Alamat lengkap              |
| `phone`                   | string  | ✅       | Nomor telepon               |
| `occupation`              | string  | ❌       | Pekerjaan                   |
| `education`               | string  | ❌       | Pendidikan terakhir         |
| `monthly_income`          | numeric | ❌       | Penghasilan bulanan         |
| `emergency_contact_name`  | string  | ❌       | Nama kontak darurat         |
| `emergency_contact_phone` | string  | ❌       | Telepon kontak darurat      |
| `profile_photo`           | file    | ❌       | Foto profil (max 5MB)       |
| `ktp_photo`               | file    | ✅       | Foto KTP (max 5MB)          |
| `selfie_photo`            | file    | ✅       | Foto selfie (max 5MB)       |

### Response (Berhasil - Verifikasi Pertama Kali - 201)

```json
{
    "success": true,
    "message": "Verifikasi anggota berhasil. Data sedang menunggu persetujuan admin.",
    "data": {
        "member": {
            "id": 1,
            "member_number": null,
            "nik": "1234567890123456",
            "full_name": "John Doe",
            "membership_status": "pending",
            "join_date": "2024-01-01T00:00:00.000000Z"
        },
        "documents": [
            {
                "id": 1,
                "document_type": "ktp",
                "file_path": "members/documents/ktp_1234567890.jpg"
            },
            {
                "id": 2,
                "document_type": "selfie_photo",
                "file_path": "members/documents/selfie_1234567890.jpg"
            }
        ]
    }
}
```

### Response (Berhasil - Verifikasi Ulang - 201)

```json
{
    "success": true,
    "message": "Verifikasi ulang anggota berhasil. Data sedang menunggu persetujuan admin.",
    "data": {
        "member": {
            "id": 1,
            "member_number": null,
            "nik": "1234567890123456",
            "full_name": "John Doe",
            "membership_status": "pending",
            "join_date": "2024-01-01T00:00:00.000000Z",
            "resign_date": null
        },
        "documents": [
            {
                "id": 3,
                "document_type": "ktp",
                "file_path": "members/documents/ktp_1234567890.jpg"
            },
            {
                "id": 4,
                "document_type": "selfie_photo",
                "file_path": "members/documents/selfie_1234567890.jpg"
            }
        ]
    }
}
```

### Response (Error - Sudah Pending/Active - 400)

```json
{
    "success": false,
    "message": "Verifikasi anggota Anda sedang dalam proses review oleh admin."
}
```

atau

```json
{
    "success": false,
    "message": "Anda sudah menjadi anggota aktif."
}
```

### Response (Error - Validasi NIK - 422)

```json
{
    "success": false,
    "message": "Validasi gagal",
    "errors": {
        "nik": ["NIK sudah terdaftar."]
    }
}
```

**Catatan**: NIK validation akan mengabaikan NIK anggota yang sama saat re-verification, sehingga anggota yang ditolak dapat menggunakan NIK yang sama saat verifikasi ulang.

---

## 6. Status Verifikasi Anggota

**GET** `/api/auth/member-verification-status`

Mengecek status verifikasi anggota yang sedang login.

### Headers

```
Authorization: Bearer {access_token}
```

### Response (Belum Verifikasi - 200)

```json
{
    "success": true,
    "data": {
        "membership_status": "not_verified",
        "message": "Belum melakukan verifikasi anggota"
    }
}
```

### Response (Sudah Verifikasi - 200)

```json
{
    "success": true,
    "data": {
        "membership_status": "pending",
        "member": {
            "id": 1,
            "member_number": null,
            "full_name": "John Doe",
            "membership_status": "pending",
            "join_date": "2024-01-01T00:00:00.000000Z",
            "documents": [
                {
                    "id": 1,
                    "document_type": "ktp",
                    "file_path": "members/documents/ktp_1234567890.jpg"
                }
            ]
        }
    }
}
```

**Catatan**: `member_number` akan `null` jika status masih `pending` dan akan terisi otomatis setelah admin approve.

---

## 7. Data Lokasi

### Provinsi

**GET** `/api/auth/provinces`

Mendapatkan daftar provinsi.

### Response (200)

```json
{
    "success": true,
    "data": [
        {
            "id": 1,
            "name": "DKI Jakarta"
        },
        {
            "id": 2,
            "name": "Jawa Barat"
        }
    ]
}
```

### Kabupaten/Kota

**GET** `/api/auth/regencies?province_id=1`

Mendapatkan daftar kabupaten/kota berdasarkan provinsi.

### Kecamatan

**GET** `/api/auth/districts?regency_id=1`

Mendapatkan daftar kecamatan berdasarkan kabupaten/kota.

### Kelurahan/Desa

**GET** `/api/auth/villages?district_id=1`

Mendapatkan daftar kelurahan/desa berdasarkan kecamatan.

### Koperasi

**GET** `/api/auth/cooperatives`

Mendapatkan daftar koperasi aktif dengan pagination dan pencarian.

| Parameter    | Wajib | Keterangan |
| ------------ | ----- | ---------- |
| `type`       | Tidak | `kdkmp` (default) atau `umum` |
| `village_id` | Ya\*  | Wajib untuk `type=kdkmp`; opsional untuk `umum` |
| `search`     | Tidak | Cari berdasarkan nama atau nomor badan hukum |
| `page`       | Tidak | Halaman (default: 1) |
| `per_page`   | Tidak | Jumlah per halaman (default: 15, maks: 100) |

Contoh koperasi umum:

```
GET /api/auth/cooperatives?type=umum&search=sejahtera&page=1&per_page=20
```

Respons menyertakan `data` (array koperasi) dan `pagination` (`current_page`, `last_page`, `per_page`, `total`, `from`, `to`).

### Lokasi Koperasi

**GET** `/api/auth/cooperative-location?cooperative_id=1`

Mendapatkan detail lokasi koperasi.

---

## 🎯 Status Member yang Tersedia

1. **`not_verified`** - Belum melakukan verifikasi
2. **`pending`** - Menunggu approval admin (default setelah verifikasi atau verifikasi ulang)
3. **`active`** - Disetujui admin, anggota aktif (memiliki `member_number`)
4. **`inactive`** - Nonaktif atau ditolak admin (dapat melakukan verifikasi ulang)
5. **`suspended`** - Ditangguhkan
6. **`resigned`** - Keluar dari koperasi

### Catatan Status

-   **Verifikasi Ulang**: Anggota dengan status `inactive` dapat melakukan verifikasi ulang melalui endpoint `/api/auth/verify-member`. Data akan diupdate dan status direset ke `pending`.
-   **Member Number**: Hanya di-generate saat admin approve (status menjadi `active`). Saat verifikasi, `member_number` akan `null`.
-   **Tidak Bisa Verifikasi Ulang**: Anggota dengan status `pending` atau `active` tidak dapat melakukan verifikasi ulang.

---

## 🚀 Ready to Use!

API autentikasi sudah lengkap dan siap digunakan untuk mobile application! 🎉
