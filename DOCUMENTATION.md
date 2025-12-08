# 📚 Documentation

Selamat datang di dokumentasi sistem koperasi! Dokumentasi ini mencakup semua informasi yang diperlukan untuk memahami, mengembangkan, dan menggunakan API sistem koperasi.

## 🚀 Quick Start

### 📖 [Dokumentasi API](./docs/README.md)

Panduan lengkap untuk semua endpoint API yang tersedia.

### 🔐 [Authentication API](./docs/api/authentication.md)

Endpoint untuk autentikasi, registrasi, dan verifikasi anggota.

### 🏦 [Savings API](./docs/api/savings.md)

Endpoint untuk fitur simpanan anggota.

### 📱 [Postman Setup](./docs/api/postman-setup.md)

Panduan setup Postman untuk testing API.

### 🎯 [Error Handling](./docs/api/error-handling.md)

Panduan error handling dan response format.

## 📋 Development

### 🤝 [Contributing Guide](./docs/CONTRIBUTING.md)

Panduan untuk berkontribusi pada project ini.

### 📁 [Code Structure](./docs/CODE_STRUCTURE.md)

Dokumentasi lengkap tentang struktur folder dan organisasi kode (Updated November 2025).

### 📝 [Changelog](./docs/CHANGELOG.md)

Riwayat perubahan dan update dokumentasi.

## 🛠️ Technical Information

### Base URL

```
http://127.0.0.1:8000/api
```

### Authentication

Semua API (kecuali login dan register) memerlukan Bearer Token:

```
Authorization: Bearer {access_token}
```

### Response Format

```json
{
    "success": true|false,
    "message": "Pesan response",
    "data": {
        // Response data
    },
    "errors": {
        // Validation errors (optional)
    }
}
```

## 📞 Support

Untuk pertanyaan atau bantuan:

-   **Documentation**: Lihat file-file di folder `docs/`
-   **Issues**: Buat issue di repository
-   **Contact**: Hubungi tim development

## Staging
Untuk environment staging


---

**Last Updated:** October 2024  
**Version:** 1.0.0

