# Dokumentasi API Notifikasi Kurir (Postman Guide)

Berikut adalah daftar endpoint untuk fitur Notifikasi di aplikasi Kurir.

**Base URL:** `http://localhost:8000` (atau sesuai server local/staging Anda)
**Authentication:** Wajib menggunakan `Bearer Token` (Token login kurir).

---

## 1. Get List Notifications
Mengambil daftar notifikasi milik kurir (pagination).

*   **Method:** `GET`
*   **Endpoint:** `/api/courier/notifications`
*   **Params (Optional):**
    *   `page`: Nomor halaman (default: 1)
    *   `per_page`: Jumlah data per halaman (default: 15)

**Contoh Response (200 OK):**
```json
{
    "success": true,
    "message": "Notifikasi berhasil diambil",
    "data": [
        {
            "id": "9ca9...",
            "type": "Filament\\Notifications\\DatabaseNotification",
            "notifiable_type": "App\\Models\\User",
            "notifiable_id": 12,
            "data": {
                "title": "Tugas Pengiriman Baru",
                "body": "Anda ditugaskan untuk mengantar pesanan #ORD-20250101-001",
                "icon": "heroicon-o-truck",
                "iconColor": "primary",
                "actions": [],
                "duration": "persistent",
                "format": "filament"
            },
            "read_at": null,
            "created_at": "2025-01-13T13:30:00.000000Z",
            "updated_at": "2025-01-13T13:30:00.000000Z"
        }
    ],
    "meta": {
        "current_page": 1,
        "last_page": 1,
        "total": 5
    }
}
```

---

## 2. Get Unread Count
Mengambil jumlah notifikasi yang belum dibaca (untuk badge icon lonceng).

*   **Method:** `GET`
*   **Endpoint:** `/api/courier/notifications/unread-count`

**Contoh Response (200 OK):**
```json
{
    "success": true,
    "message": "Jumlah notifikasi belum dibaca berhasil diambil",
    "data": {
        "count": 3
    }
}
```

---

## 3. Mark Notification as Read
Menandai satu notifikasi spesifik sudah dibaca (misal saat diklik).

*   **Method:** `PUT`
*   **Endpoint:** `/api/courier/notifications/{id}/read`
    *   Ganti `{id}` dengan ID notifikasi (UUID panjang dari response list di atas).

**Contoh Response (200 OK):**
```json
{
    "success": true,
    "message": "Notifikasi ditandai sudah dibaca",
    "data": null
}
```

---

## 4. Mark All as Read
Menandai SEMUA notifikasi menjadi sudah dibaca (tombol "Tandai semua dibaca").

*   **Method:** `PUT`
*   **Endpoint:** `/api/courier/notifications/mark-all-read`

**Contoh Response (200 OK):**
```json
{
    "success": true,
    "message": "Semua notifikasi ditandai sudah dibaca",
    "data": null
}
```

---

## 5. Update FCM Token (Login Action)
Kurir wajib hit endpoint ini setiap kali login agar notifikasi realtime (pop-up) masuk ke HP yang benar.

*   **Method:** `POST`
*   **Endpoint:** `/api/courier/update-fcm-token`
*   **Body (JSON):**
    ```json
    {
        "fcm_token": "token_firebase_yang_sangat_panjang_sekali...",
        "device_type": "android"
    }
    ```

**Contoh Response (200 OK):**
```json
{
    "message": "FCM token updated for courier"
}
```
