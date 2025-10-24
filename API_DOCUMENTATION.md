# Dokumentasi API Pendaftaran Pengguna

## URL Dasar

```
http://your-domain.com/api
```

## Endpoint Autentikasi

### 1. Login Pengguna

**POST** `/api/auth/login`

Login pengguna dengan email dan password.

#### Request Body

```json
{
    "email": "john@example.com",
    "password": "password123"
}
```

#### Response (Berhasil - 200)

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

#### Response (Error - 401)

```json
{
    "success": false,
    "message": "Email atau password salah"
}
```

#### Response (Error - 422)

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

### 2. Logout Pengguna

**POST** `/api/auth/logout`

Logout pengguna dan revoke access token.

#### Headers

```
Authorization: Bearer {access_token}
```

#### Response (Berhasil - 200)

```json
{
    "success": true,
    "message": "Logout berhasil"
}
```

#### Response (Error - 404)

```json
{
    "success": false,
    "message": "User tidak ditemukan"
}
```

### 3. Profil Pengguna

**GET** `/api/auth/profile`

Mendapatkan informasi profil pengguna yang sedang login.

#### Headers

```
Authorization: Bearer {access_token}
```

#### Response (Berhasil - 200)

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
                "name": "Koperasi Sejahtera",
                "legal_number": "123456789",
                "address": "Jl. Merdeka No. 1",
                "phone": "08123456789",
                "email": "info@koperasi.com"
            },
            "created_at": "2024-01-01T00:00:00.000000Z"
        }
    }
}
```

#### Response (Error - 401)

```json
{
    "success": false,
    "message": "User tidak terautentikasi"
}
```

### 4. Pendaftaran Pengguna

**POST** `/api/auth/register`

Mendaftarkan pengguna baru dengan pemilihan lokasi dan koperasi.

#### Request Body

```json
{
    "name": "John Doe",
    "email": "john@example.com",
    "password": "password123",
    "password_confirmation": "password123",
    "cooperative_id": 1
}
```

#### Response (Berhasil - 201)

```json
{
    "success": true,
    "message": "Pendaftaran berhasil",
    "data": {
        "user": {
            "id": 1,
            "name": "John Doe",
            "email": "john@example.com",
            "cooperative_id": 1,
            "created_at": "2024-01-01T00:00:00.000000Z"
        }
    }
}
```

#### Response (Error - 422)

```json
{
    "success": false,
    "message": "Validasi gagal",
    "errors": {
        "email": ["Email sudah digunakan."],
        "password": ["Konfirmasi password tidak cocok."]
    }
}
```

### 2. Ambil Semua Provinsi

**GET** `/api/auth/provinces`

Mendapatkan daftar semua provinsi untuk form pendaftaran.

#### Response

```json
{
    "success": true,
    "data": [
        {
            "id": 1,
            "code": "11",
            "name": "Aceh"
        },
        {
            "id": 2,
            "code": "12",
            "name": "Sumatera Utara"
        }
    ]
}
```

### 3. Ambil Kabupaten/Kota berdasarkan Provinsi

**GET** `/api/auth/regencies?province_id=1`

Mendapatkan daftar kabupaten/kota untuk provinsi tertentu.

#### Query Parameters

-   `province_id` (wajib): ID dari provinsi

#### Response

```json
{
    "success": true,
    "data": [
        {
            "id": 1,
            "code": "1101",
            "name": "Aceh Selatan",
            "province_id": 1
        }
    ]
}
```

### 4. Ambil Kecamatan berdasarkan Kabupaten/Kota

**GET** `/api/auth/districts?regency_id=1`

Mendapatkan daftar kecamatan untuk kabupaten/kota tertentu.

#### Query Parameters

-   `regency_id` (wajib): ID dari kabupaten/kota

#### Response

```json
{
    "success": true,
    "data": [
        {
            "id": 1,
            "code": "110101",
            "name": "Bakongan",
            "regency_id": 1
        }
    ]
}
```

### 5. Ambil Desa/Kelurahan berdasarkan Kecamatan

**GET** `/api/auth/villages?district_id=1`

Mendapatkan daftar desa/kelurahan untuk kecamatan tertentu.

#### Query Parameters

-   `district_id` (wajib): ID dari kecamatan

#### Response

```json
{
    "success": true,
    "data": [
        {
            "id": 1,
            "code": "1101012001",
            "name": "Desa Bakongan",
            "district_id": 1
        }
    ]
}
```

### 6. Ambil Koperasi berdasarkan Desa/Kelurahan

**GET** `/api/auth/cooperatives?village_id=1`

Mendapatkan daftar koperasi aktif untuk desa/kelurahan tertentu.

#### Query Parameters

-   `village_id` (wajib): ID dari desa/kelurahan

#### Response

```json
{
    "success": true,
    "data": [
        {
            "id": 1,
            "name": "Koperasi Sejahtera",
            "legal_number": "123456789",
            "address": "Jl. Merdeka No. 1",
            "phone": "08123456789",
            "email": "info@koperasi.com",
            "village_id": 1
        }
    ]
}
```

### 7. Ambil Detail Lokasi Koperasi

**GET** `/api/auth/cooperative-location?cooperative_id=1`

Mendapatkan hierarki lokasi lengkap untuk koperasi tertentu.

#### Query Parameters

-   `cooperative_id` (wajib): ID dari koperasi

#### Response

```json
{
    "success": true,
    "data": {
        "cooperative": {
            "id": 1,
            "name": "Koperasi Sejahtera",
            "legal_number": "123456789",
            "address": "Jl. Merdeka No. 1",
            "phone": "08123456789",
            "email": "info@koperasi.com"
        },
        "location": {
            "province": {
                "id": 1,
                "name": "Aceh"
            },
            "regency": {
                "id": 1,
                "name": "Aceh Selatan"
            },
            "district": {
                "id": 1,
                "name": "Bakongan"
            },
            "village": {
                "id": 1,
                "name": "Desa Bakongan"
            }
        }
    }
}
```

## Contoh Integrasi Flutter

### Alur Login

1. User input email dan password
2. Kirim request ke `POST /api/auth/login`
3. Simpan `access_token` dari response
4. Gunakan token untuk request selanjutnya di header: `Authorization: Bearer {token}`

### Alur Logout

1. Kirim request ke `POST /api/auth/logout` dengan header Authorization
2. Hapus token dari local storage
3. Redirect ke halaman login

### Alur Form Pendaftaran

1. Muat provinsi: `GET /api/auth/provinces`
2. Pengguna pilih provinsi → Muat kabupaten/kota: `GET /api/auth/regencies?province_id={id}`
3. Pengguna pilih kabupaten/kota → Muat kecamatan: `GET /api/auth/districts?regency_id={id}`
4. Pengguna pilih kecamatan → Muat desa/kelurahan: `GET /api/auth/villages?district_id={id}`
5. Pengguna pilih desa/kelurahan → Muat koperasi: `GET /api/auth/cooperatives?village_id={id}`
6. Pengguna pilih koperasi dan isi form → Submit: `POST /api/auth/register`

### Penanganan Error

Semua endpoint mengembalikan response error yang konsisten dengan:

-   `success`: boolean yang menunjukkan berhasil/gagal
-   `message`: pesan yang dapat dibaca manusia
-   `errors`: error validasi (jika ada)

### Aturan Validasi

-   **name**: wajib, string, maksimal 255 karakter
-   **email**: wajib, email valid, unik, maksimal 255 karakter
-   **password**: wajib, dikonfirmasi, mengikuti aturan password default Laravel
-   **cooperative_id**: wajib, integer, harus ada di tabel cooperatives

## Pesan Error dalam Bahasa Indonesia

### Validasi Email

-   "Email sudah digunakan." - ketika email sudah terdaftar
-   "Format email tidak valid." - ketika format email salah

### Validasi Password

-   "Konfirmasi password tidak cocok." - ketika password dan konfirmasi tidak sama
-   "Password minimal 8 karakter." - ketika password terlalu pendek

### Validasi Koperasi

-   "Koperasi tidak ditemukan." - ketika cooperative_id tidak ada
-   "Koperasi tidak aktif." - ketika koperasi tidak dalam status aktif

### Pesan Sukses

-   "Login berhasil" - ketika user berhasil login
-   "Logout berhasil" - ketika user berhasil logout
-   "Pendaftaran berhasil" - ketika user berhasil didaftarkan
-   "Data berhasil dimuat" - ketika data lokasi berhasil dimuat

## Keamanan dan Token

### Laravel Sanctum

API menggunakan Laravel Sanctum untuk autentikasi token-based. Setiap user yang login akan mendapatkan access token yang harus digunakan untuk mengakses endpoint yang memerlukan autentikasi.

### Cara Menggunakan Token

1. Setelah login berhasil, simpan `access_token` dari response
2. Untuk setiap request yang memerlukan autentikasi, tambahkan header:
    ```
    Authorization: Bearer {access_token}
    ```
3. Token akan otomatis di-revoke saat logout

## 🔧 **Setup Postman**

### **Environment Variables**

Buat environment di Postman dengan variabel berikut:

-   `base_url`: `http://127.0.0.1:8000/api`
-   `token`: (akan diisi otomatis setelah login)
-   `user_id`: (akan diisi otomatis setelah login)
-   `user_name`: (akan diisi otomatis setelah login)
-   `user_email`: (akan diisi otomatis setelah login)
-   `cooperative_id`: (akan diisi otomatis setelah login)

### **Authorization Setup**

Untuk request yang memerlukan authentication, gunakan:

-   **Type**: Bearer Token
-   **Token**: `{{token}}`

### **Postman Scripts**

#### **Login Response Script (Tests tab):**

```javascript
// Test untuk menyimpan token otomatis
pm.test("Status code is 200 OK", function () {
    pm.response.to.have.status(200);
});

// Auto-save token dan data user ke environment
if (pm.response.code === 200) {
    const response = pm.response.json();

    // Token ada di response.data.access_token
    if (response.data && response.data.access_token) {
        pm.environment.set("token", response.data.access_token);
        console.log("Token saved:", response.data.access_token);
    }

    // User data ada di response.data.user
    if (response.data && response.data.user) {
        const user = response.data.user;
        pm.environment.set("user_id", user.id);
        pm.environment.set("user_name", user.name);
        pm.environment.set("user_email", user.email);
        pm.environment.set("cooperative_id", user.cooperative_id);
        console.log("User data saved:", user.name);
    }
}
```

#### **Logout Response Script (Tests tab):**

```javascript
// Clear the token environment variable after successful logout
pm.test("Status code is 200 OK", function () {
    pm.response.to.have.status(200);
});

// Check if logout was successful and clear all user data
if (pm.response.code === 200) {
    pm.environment.set("token", "");
    pm.environment.set("user_id", "");
    pm.environment.set("user_name", "");
    pm.environment.set("user_email", "");
    pm.environment.set("cooperative_id", "");
    console.log("All user data cleared from environment.");
}
```

## 📋 **Verifikasi Anggota**

### **POST /api/auth/verify-member**

Verifikasi anggota dengan mengisi data pribadi dan upload dokumen KTP serta selfie.

**Note:**

-   `member_number` akan digenerate otomatis oleh sistem dengan format `KOPKSB-{nomor urut}` (contoh: KOPKSB-0001, KOPKSB-0002, dst)
-   Setelah verifikasi, status anggota akan menjadi `pending` dan menunggu persetujuan admin
-   Admin dapat approve/reject melalui web panel Filament

#### **Headers**

```
Authorization: Bearer {access_token}
Content-Type: multipart/form-data
```

#### **Body (Form Data)**

| Field                     | Type    | Required | Description                     |
| ------------------------- | ------- | -------- | ------------------------------- |
| `nik`                     | string  | ✅       | Nomor Induk Kependudukan (unik) |
| `full_name`               | string  | ✅       | Nama lengkap                    |
| `birth_place`             | string  | ❌       | Tempat lahir                    |
| `birth_date`              | date    | ❌       | Tanggal lahir (YYYY-MM-DD)      |
| `gender`                  | enum    | ✅       | Jenis kelamin (male/female)     |
| `address`                 | string  | ✅       | Alamat lengkap                  |
| `phone`                   | string  | ✅       | Nomor telepon                   |
| `occupation`              | string  | ❌       | Pekerjaan                       |
| `education`               | string  | ❌       | Pendidikan terakhir             |
| `monthly_income`          | numeric | ❌       | Penghasilan bulanan             |
| `emergency_contact_name`  | string  | ❌       | Nama kontak darurat             |
| `emergency_contact_phone` | string  | ❌       | Telepon kontak darurat          |
| `profile_photo`           | file    | ❌       | Foto profil (max 5MB)           |
| `ktp_photo`               | file    | ✅       | Foto KTP (max 5MB)              |
| `selfie_photo`            | file    | ✅       | Foto selfie (max 5MB)           |

#### **Response (Berhasil - 200)**

```json
{
    "success": true,
    "message": "Verifikasi anggota berhasil. Data sedang menunggu persetujuan admin.",
    "data": {
        "member": {
            "id": 1,
            "member_number": "KOPKSB-0001",
            "full_name": "John Doe",
            "nik": "1234567890123456",
            "membership_status": "pending",
            "join_date": "2024-01-01T00:00:00.000000Z",
            "cooperative": {
                "id": 1,
                "name": "Koperasi Sejahtera"
            },
            "documents": [
                {
                    "id": 1,
                    "document_type": "ktp",
                    "file_path": "member-documents/1/ktp_1234567890.jpg",
                    "created_at": "2024-01-01T00:00:00.000000Z"
                },
                {
                    "id": 2,
                    "document_type": "selfie_photo",
                    "file_path": "member-documents/1/selfie_1234567890.jpg",
                    "created_at": "2024-01-01T00:00:00.000000Z"
                }
            ]
        }
    }
}
```

#### **Response (Error - 400)**

```json
{
    "success": false,
    "message": "Data anggota sudah ada"
}
```

#### **Response (Error - 422)**

```json
{
    "success": false,
    "message": "Validasi gagal",
    "errors": {
        "nik": ["The nik has already been taken."],
        "ktp_photo": ["The ktp photo field is required."]
    }
}
```

### **GET /api/auth/member-verification-status**

Cek status verifikasi anggota untuk user yang sedang login.

#### **Headers**

```
Authorization: Bearer {access_token}
```

#### **Response (Belum Verifikasi - 200)**

```json
{
    "success": true,
    "data": {
        "membership_status": "not_verified",
        "message": "Belum melakukan verifikasi anggota"
    }
}
```

#### **Response (Sudah Verifikasi - 200)**

```json
{
    "success": true,
    "data": {
        "membership_status": "pending",
        "member": {
            "id": 1,
            "member_number": "KOPKSB-0001",
            "full_name": "John Doe",
            "membership_status": "active",
            "join_date": "2024-01-01T00:00:00.000000Z",
            "cooperative": {
                "id": 1,
                "name": "Koperasi Sejahtera"
            },
            "documents": [
                {
                    "id": 1,
                    "document_type": "ktp",
                    "file_path": "member-documents/1/ktp_1234567890.jpg",
                    "created_at": "2024-01-01T00:00:00.000000Z"
                }
            ]
        }
    }
}
```

## 🧪 **Panduan Testing di Postman**

### **Setup Environment Variables**

Pastikan environment variables sudah terisi:

-   `base_url`: `http://127.0.0.1:8000/api`
-   `token`: (akan diisi otomatis setelah login)

### **1. Login User**

**Request:** `POST {{base_url}}/auth/login`

```json
{
    "email": "user@example.com",
    "password": "password123"
}
```

### **2. Cek Status Verifikasi (Optional)**

**Request:** `GET {{base_url}}/auth/member-verification-status`
**Headers:** `Authorization: Bearer {{token}}`

### **3. Verifikasi Anggota**

**Request:** `POST {{base_url}}/auth/verify-member`
**Headers:** `Authorization: Bearer {{token}}`
**Body:** `form-data`

| Key                       | Type | Value                        |
| ------------------------- | ---- | ---------------------------- |
| `nik`                     | Text | `1234567890123456`           |
| `full_name`               | Text | `John Doe`                   |
| `birth_place`             | Text | `Jakarta`                    |
| `birth_date`              | Text | `1990-01-01`                 |
| `gender`                  | Text | `male`                       |
| `address`                 | Text | `Jl. Merdeka No. 1, Jakarta` |
| `phone`                   | Text | `08123456789`                |
| `occupation`              | Text | `Software Developer`         |
| `education`               | Text | `S1 Teknik Informatika`      |
| `monthly_income`          | Text | `5000000`                    |
| `emergency_contact_name`  | Text | `Jane Doe`                   |
| `emergency_contact_phone` | Text | `08123456788`                |
| `profile_photo`           | File | `pilih file foto profil`     |
| `ktp_photo`               | File | `pilih file foto KTP`        |
| `selfie_photo`            | File | `pilih file foto selfie`     |

### **4. Cek Status Verifikasi Setelah Upload**

**Request:** `GET {{base_url}}/auth/member-verification-status`
**Headers:** `Authorization: Bearer {{token}}`

### **Script Postman untuk Verifikasi Anggota**

#### **Tests Script untuk verify-member:**

```javascript
pm.test("Status code is 200 OK", function () {
    pm.response.to.have.status(200);
});

if (pm.response.code === 200) {
    const response = pm.response.json();

    if (response.success && response.data.member) {
        const member = response.data.member;
        pm.environment.set("member_id", member.id);
        pm.environment.set("member_number", member.member_number);
        pm.environment.set("member_name", member.full_name);
        console.log("Member verification successful:", member.full_name);
    }
}
```

#### **Tests Script untuk member-verification-status:**

```javascript
pm.test("Status code is 200 OK", function () {
    pm.response.to.have.status(200);
});

if (pm.response.code === 200) {
    const response = pm.response.json();

    if (response.data.membership_status === "not_verified") {
        console.log("Member not verified yet");
    } else {
        console.log("Member status:", response.data.membership_status);
    }
}
```

### **Tips Testing:**

1. **File Upload:** Pastikan file gambar yang diupload:

    - Format: JPG, JPEG, PNG
    - Ukuran maksimal: 5MB
    - KTP: Foto KTP yang jelas dan terbaca
    - Selfie: Foto selfie dengan wajah yang jelas

2. **Data Unik:**

    - `member_number` digenerate otomatis oleh sistem (format: KOPKSB-0001, KOPKSB-0002, dst)
    - `nik` harus unik
    - Jika error "already taken", gunakan nilai yang berbeda

3. **Authorization:**

    - Pastikan token masih valid
    - Jika token expired, login ulang

4. **File Storage:**
    - File akan disimpan di `storage/app/public/member-documents/{member_id}/`
    - Pastikan storage link sudah dibuat: `php artisan storage:link`

### Endpoint yang Memerlukan Autentikasi

-   `POST /api/auth/logout` - Logout user
-   `GET /api/auth/profile` - Ambil profil user
-   `POST /api/auth/verify-member` - Verifikasi anggota (upload dokumen)
-   `GET /api/auth/member-verification-status` - Cek status verifikasi anggota
-   Semua endpoint lain yang menggunakan middleware `auth:sanctum`

### Endpoint Publik (Tidak Memerlukan Autentikasi)

-   `POST /api/auth/login` - Login user
-   `POST /api/auth/register` - Daftar user baru
-   `GET /api/auth/provinces` - Ambil daftar provinsi
-   `GET /api/auth/regencies` - Ambil daftar kabupaten/kota
-   `GET /api/auth/districts` - Ambil daftar kecamatan
-   `GET /api/auth/villages` - Ambil daftar desa/kelurahan
-   `GET /api/auth/cooperatives` - Ambil daftar koperasi
-   `GET /api/auth/cooperative-location` - Ambil detail lokasi koperasi

## 🎯 **Status Member yang Tersedia**

1. **`pending`** - Menunggu approval admin (default setelah verifikasi)
2. **`active`** - Disetujui admin, anggota aktif
3. **`inactive`** - Nonaktif
4. **`suspended`** - Ditangguhkan
5. **`resigned`** - Keluar dari koperasi

## 🚀 **Ready to Use!**

Flow verifikasi anggota sudah disederhanakan dan fokus pada mobile app saja. Admin approval akan dilakukan melalui web panel Filament yang sudah ada. API mobile app sudah lengkap dan siap digunakan! 🎉
