# 🎯 Error Handling

> **Dipindah:** panduan kontrak terbaru ada di [`_conventions/error-handling.md`](./_conventions/error-handling.md)  
> (wajib field `code`, `validation_failed`, idempotency codes). File ini dipertahankan sementara sebagai referensi lama.

Dokumentasi lengkap untuk error handling dan response format API.

## 📋 HTTP Status Codes

| Status Code | Description           | Usage                            |
| ----------- | --------------------- | -------------------------------- |
| `200`       | OK                    | Request berhasil                 |
| `201`       | Created               | Resource berhasil dibuat         |
| `400`       | Bad Request           | Request tidak valid              |
| `401`       | Unauthorized          | Token tidak valid atau tidak ada |
| `403`       | Forbidden             | Tidak memiliki akses             |
| `404`       | Not Found             | Resource tidak ditemukan         |
| `422`       | Unprocessable Entity  | Validasi gagal                   |
| `500`       | Internal Server Error | Kesalahan server                 |

---

## 🔧 Response Format

### Success Response

```json
{
    "success": true,
    "message": "Pesan sukses",
    "data": {
        // Response data
    }
}
```

### Error Response

```json
{
    "success": false,
    "message": "Pesan error",
    "errors": {
        // Validation errors (optional)
    }
}
```

---

## 🚨 Common Error Responses

### 401 Unauthorized

**Token tidak ada atau tidak valid:**

```json
{
    "success": false,
    "message": "User tidak terautentikasi"
}
```

**Token expired:**

```json
{
    "success": false,
    "message": "Token telah kadaluarsa"
}
```

### 404 Not Found

**User tidak ditemukan:**

```json
{
    "success": false,
    "message": "User tidak ditemukan"
}
```

**Data anggota tidak ditemukan:**

```json
{
    "success": false,
    "message": "Data anggota tidak ditemukan"
}
```

**Rekening tabungan tidak ditemukan:**

```json
{
    "success": false,
    "message": "Rekening tabungan tidak ditemukan"
}
```

### 422 Validation Error

**Login validation:**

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

**Register validation:**

```json
{
    "success": false,
    "message": "Validasi gagal",
    "errors": {
        "name": ["Nama wajib diisi."],
        "email": ["Email sudah digunakan."],
        "password": ["Password minimal 8 karakter."],
        "password_confirmation": ["Konfirmasi password tidak cocok."]
    }
}
```

**Member verification validation:**

```json
{
    "success": false,
    "message": "Validasi gagal",
    "errors": {
        "nik": ["NIK wajib diisi.", "NIK sudah digunakan."],
        "full_name": ["Nama lengkap wajib diisi."],
        "ktp_photo": ["Foto KTP wajib diupload."],
        "selfie_photo": ["Foto selfie wajib diupload."]
    }
}
```

### 500 Server Error

**General server error:**

```json
{
    "success": false,
    "message": "Terjadi kesalahan server: [error details]"
}
```

**Database error:**

```json
{
    "success": false,
    "message": "Terjadi kesalahan database"
}
```

**File upload error:**

```json
{
    "success": false,
    "message": "Gagal mengupload file"
}
```

---

## 🔍 Error Categories

### Authentication Errors

| Error                 | Status | Description            |
| --------------------- | ------ | ---------------------- |
| `UNAUTHORIZED`        | 401    | Token tidak valid      |
| `TOKEN_EXPIRED`       | 401    | Token telah kadaluarsa |
| `INVALID_CREDENTIALS` | 401    | Email/password salah   |
| `USER_NOT_FOUND`      | 404    | User tidak ditemukan   |

### Validation Errors

| Error               | Status | Description       |
| ------------------- | ------ | ----------------- |
| `VALIDATION_FAILED` | 422    | Data tidak valid  |
| `REQUIRED_FIELD`    | 422    | Field wajib diisi |
| `INVALID_FORMAT`    | 422    | Format data salah |
| `UNIQUE_CONSTRAINT` | 422    | Data sudah ada    |

### Business Logic Errors

| Error                    | Status | Description                 |
| ------------------------ | ------ | --------------------------- |
| `INSUFFICIENT_BALANCE`   | 400    | Saldo tidak mencukupi       |
| `ACCOUNT_NOT_FOUND`      | 404    | Rekening tidak ditemukan    |
| `WITHDRAWAL_NOT_ALLOWED` | 400    | Penarikan tidak diizinkan   |
| `MEMBER_NOT_VERIFIED`    | 403    | Anggota belum terverifikasi |

### System Errors

| Error                | Status | Description             |
| -------------------- | ------ | ----------------------- |
| `SERVER_ERROR`       | 500    | Kesalahan server        |
| `DATABASE_ERROR`     | 500    | Kesalahan database      |
| `FILE_UPLOAD_ERROR`  | 500    | Gagal upload file       |
| `EXTERNAL_API_ERROR` | 500    | Kesalahan API eksternal |

---

## 📱 Mobile App Error Handling

### 1. Network Error Handling

```javascript
try {
    const response = await fetch(url, options);

    if (!response.ok) {
        throw new Error(`HTTP ${response.status}`);
    }

    const data = await response.json();
    return data;
} catch (error) {
    if (error.message.includes("401")) {
        // Token expired, redirect to login
        navigation.navigate("Login");
    } else if (error.message.includes("422")) {
        // Validation error
        setErrors(error.response.data.errors);
    } else {
        // Other errors
        showError("Terjadi kesalahan. Silakan coba lagi.");
    }
}
```

### 2. Token Refresh

```javascript
const makeAuthenticatedRequest = async (url, options) => {
    let token = await getStoredToken();

    const response = await fetch(url, {
        ...options,
        headers: {
            ...options.headers,
            Authorization: `Bearer ${token}`,
        },
    });

    if (response.status === 401) {
        // Try to refresh token
        const newToken = await refreshToken();
        if (newToken) {
            // Retry with new token
            return fetch(url, {
                ...options,
                headers: {
                    ...options.headers,
                    Authorization: `Bearer ${newToken}`,
                },
            });
        } else {
            // Redirect to login
            navigation.navigate("Login");
        }
    }

    return response;
};
```

### 3. Error Display

```javascript
const handleApiError = (error) => {
    if (error.response) {
        const { status, data } = error.response;

        switch (status) {
            case 401:
                showError("Sesi Anda telah berakhir. Silakan login kembali.");
                break;
            case 422:
                // Show validation errors
                Object.keys(data.errors).forEach((field) => {
                    showFieldError(field, data.errors[field][0]);
                });
                break;
            case 404:
                showError("Data tidak ditemukan.");
                break;
            case 500:
                showError("Terjadi kesalahan server. Silakan coba lagi.");
                break;
            default:
                showError(data.message || "Terjadi kesalahan.");
        }
    } else {
        showError("Tidak ada koneksi internet.");
    }
};
```

---

## 🛠️ Development Tips

### 1. Error Logging

```javascript
// Log errors for debugging
console.error("API Error:", {
    url: error.config?.url,
    method: error.config?.method,
    status: error.response?.status,
    message: error.response?.data?.message,
    errors: error.response?.data?.errors,
});
```

### 2. Retry Logic

```javascript
const retryRequest = async (requestFn, maxRetries = 3) => {
    for (let i = 0; i < maxRetries; i++) {
        try {
            return await requestFn();
        } catch (error) {
            if (i === maxRetries - 1) throw error;

            // Wait before retry
            await new Promise((resolve) => setTimeout(resolve, 1000 * (i + 1)));
        }
    }
};
```

### 3. Offline Handling

```javascript
const isOnline = navigator.onLine;

if (!isOnline) {
    showError("Tidak ada koneksi internet. Periksa koneksi Anda.");
    return;
}
```

---

## 🚀 Ready to Handle!

Error handling sudah lengkap! Mobile app bisa menangani semua skenario error dengan baik. 🎉
