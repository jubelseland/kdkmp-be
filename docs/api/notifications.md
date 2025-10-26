# API Notifikasi

API untuk mengelola notifikasi user (mobile app).

## 📋 Daftar Endpoint

| Method | Endpoint                       | Description                            | Auth Required |
| ------ | ------------------------------ | -------------------------------------- | ------------- |
| GET    | `/notifications`               | Daftar notifikasi                      | ✅ (User)     |
| GET    | `/notifications/unread-count`  | Jumlah notifikasi belum dibaca         | ✅ (User)     |
| PUT    | `/notifications/{id}/read`     | Tandai notifikasi sebagai dibaca       | ✅ (User)     |
| PUT    | `/notifications/mark-all-read` | Tandai semua notifikasi sebagai dibaca | ✅ (User)     |

---

## 1. Daftar Notifikasi

**GET** `/api/notifications`

Mengambil daftar notifikasi untuk user (mobile app).

### Headers

```
Authorization: Bearer {access_token}
```

### Query Parameters

| Parameter     | Type    | Required | Description                             |
| ------------- | ------- | -------- | --------------------------------------- |
| `per_page`    | integer | ❌       | Jumlah item per halaman (default: 15)   |
| `unread_only` | boolean | ❌       | Hanya tampilkan notifikasi belum dibaca |

### Response (Berhasil - 200)

```json
{
    "success": true,
    "message": "Daftar notifikasi berhasil diambil",
    "data": {
        "notifications": [
            {
                "id": "550e8400-e29b-41d4-a716-446655440000",
                "type": "member_approval",
                "title": "Pendaftaran Disetujui",
                "message": "Selamat! Pendaftaran Anda sebagai member telah disetujui. Rekening simpanan telah dibuat.",
                "is_read": false,
                "read_at": null,
                "created_at": "2024-10-25T10:30:00.000000Z",
                "data": {
                    "type": "member_approval",
                    "title": "Pendaftaran Disetujui",
                    "message": "Selamat! Pendaftaran Anda sebagai member telah disetujui. Rekening simpanan telah dibuat. Anda memiliki kewajiban Simpanan Pokok sebesar Rp 20.000.",
                    "created_at": "2024-10-25T10:30:00.000000Z"
                }
            },
            {
                "id": "550e8400-e29b-41d4-a716-446655440001",
                "type": "member_rejection",
                "title": "Pendaftaran Ditolak",
                "message": "Maaf, pendaftaran Anda ditolak. Alasan: Data tidak lengkap.",
                "is_read": true,
                "read_at": "2024-10-25T11:00:00.000000Z",
                "created_at": "2024-10-25T10:45:00.000000Z",
                "data": {
                    "type": "member_rejection",
                    "title": "Pendaftaran Ditolak",
                    "message": "Maaf, pendaftaran Anda ditolak. Alasan: Data tidak lengkap.",
                    "created_at": "2024-10-25T10:45:00.000000Z"
                }
            }
        ],
        "pagination": {
            "current_page": 1,
            "last_page": 3,
            "per_page": 15,
            "total": 45
        },
        "unread_count": 12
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
    "message": "Akses ditolak"
}
```

---

## 2. Jumlah Notifikasi Belum Dibaca

**GET** `/api/notifications/unread-count`

Mengambil jumlah notifikasi yang belum dibaca.

### Headers

```
Authorization: Bearer {access_token}
```

### Response (Berhasil - 200)

```json
{
    "success": true,
    "message": "Jumlah notifikasi belum dibaca berhasil diambil",
    "data": {
        "unread_count": 12
    }
}
```

---

## 3. Tandai Notifikasi sebagai Dibaca

**PUT** `/api/notifications/{id}/read`

Menandai notifikasi tertentu sebagai sudah dibaca.

### Headers

```
Authorization: Bearer {access_token}
```

### Path Parameters

| Parameter | Type   | Required | Description          |
| --------- | ------ | -------- | -------------------- |
| `id`      | string | ✅       | ID notifikasi (UUID) |

### Response (Berhasil - 200)

```json
{
    "success": true,
    "message": "Notifikasi berhasil ditandai sebagai dibaca"
}
```

### Response (Error - 404)

```json
{
    "success": false,
    "message": "Notifikasi tidak ditemukan"
}
```

---

## 4. Tandai Semua Notifikasi sebagai Dibaca

**PUT** `/api/notifications/mark-all-read`

Menandai semua notifikasi sebagai sudah dibaca.

### Headers

```
Authorization: Bearer {access_token}
```

### Response (Berhasil - 200)

```json
{
    "success": true,
    "message": "Semua notifikasi berhasil ditandai sebagai dibaca"
}
```

---

## 📊 Jenis Notifikasi

### 1. Member Approval (`member_approval`)

Dikirim ketika pendaftaran anggota disetujui oleh admin.

**Data Structure:**

```json
{
    "type": "member_approval",
    "title": "Pendaftaran Disetujui",
    "message": "Selamat! Pendaftaran Anda sebagai member telah disetujui. Rekening simpanan telah dibuat. Anda memiliki kewajiban Simpanan Pokok sebesar Rp 20.000.",
    "created_at": "2024-10-25T10:30:00.000000Z"
}
```

### 2. Member Rejection (`member_rejection`)

Dikirim ketika pendaftaran anggota ditolak oleh admin.

**Data Structure:**

```json
{
    "type": "member_rejection",
    "title": "Pendaftaran Ditolak",
    "message": "Maaf, pendaftaran Anda ditolak. Alasan: Data tidak lengkap.",
    "created_at": "2024-10-25T10:45:00.000000Z"
}
```

### 3. Transaction Confirmed (`transaction_confirmed`)

Dikirim ketika transaksi anggota dikonfirmasi oleh admin.

**Data Structure:**

```json
{
    "type": "transaction_confirmed",
    "title": "Transaksi Dikonfirmasi",
    "message": "Transaksi Simpanan Sukarela sebesar Rp 50.000 dengan nomor referensi TRX25102024ABCD telah dikonfirmasi oleh admin.",
    "created_at": "2024-10-25T11:00:00.000000Z"
}
```

### 4. Transaction Rejected (`transaction_rejected`)

Dikirim ketika transaksi anggota ditolak oleh admin.

**Data Structure:**

```json
{
    "type": "transaction_rejected",
    "title": "Transaksi Ditolak",
    "message": "Transaksi Simpanan Sukarela sebesar Rp 50.000 dengan nomor referensi TRX25102024ABCD ditolak oleh admin. Alasan: Bukti transfer tidak jelas.",
    "created_at": "2024-10-25T11:15:00.000000Z"
}
```

### 5. Payment Success (`payment_success`)

Dikirim ketika pembayaran berhasil diproses.

**Data Structure:**

```json
{
    "type": "payment_success",
    "title": "Pembayaran Berhasil",
    "message": "Pembayaran Simpanan Wajib periode Oktober 2024 sebesar Rp 50.000 dengan nomor referensi TRX25102024EFGH berhasil diproses.",
    "created_at": "2024-10-25T11:30:00.000000Z"
}
```

### 6. Deposit Success (`deposit_success`)

Dikirim ketika setoran berhasil diproses.

**Data Structure:**

```json
{
    "type": "deposit_success",
    "title": "Setoran Berhasil",
    "message": "Setoran Simpanan Sukarela sebesar Rp 25.000 dengan nomor referensi TRX25102024IJKL berhasil diproses.",
    "created_at": "2024-10-25T11:45:00.000000Z"
}
```

---

## 🔧 Testing dengan Postman

### Environment Variables

```json
{
    "base_url": "http://localhost:8000",
    "user_token": "",
    "user_id": ""
}
```

### Pre-request Script (Login User)

```javascript
pm.test("User login successful", function () {
    pm.response.to.have.status(200);

    const response = pm.response.json();
    if (response.success && response.data.access_token) {
        pm.environment.set("user_token", response.data.access_token);
        pm.environment.set("user_id", response.data.user.id);
        console.log("User token saved:", response.data.access_token);
    }
});
```

### Test Script (Get Notifications)

```javascript
pm.test("Get notifications successful", function () {
    pm.response.to.have.status(200);

    const response = pm.response.json();
    if (response.success) {
        console.log("Total notifications:", response.data.pagination.total);
        console.log("Unread count:", response.data.unread_count);
    }
});
```

---

## 🎯 Use Cases

### 1. Mobile App Dashboard

```javascript
// Get unread count for badge
const unreadResponse = await fetch("/api/notifications/unread-count", {
    headers: {
        Authorization: `Bearer ${userToken}`,
    },
});
const unreadData = await unreadResponse.json();
console.log("Unread notifications:", unreadData.data.unread_count);

// Get recent notifications
const notificationsResponse = await fetch("/api/notifications?per_page=5", {
    headers: {
        Authorization: `Bearer ${userToken}`,
    },
});
const notificationsData = await notificationsResponse.json();
console.log("Recent notifications:", notificationsData.data.notifications);
```

### 2. Real-time Updates

```javascript
// Poll for new notifications every 30 seconds
setInterval(async () => {
    const response = await fetch("/api/notifications/unread-count", {
        headers: {
            Authorization: `Bearer ${userToken}`,
        },
    });
    const data = await response.json();

    if (data.data.unread_count > 0) {
        // Show notification badge
        updateNotificationBadge(data.data.unread_count);
    }
}, 30000);
```

### 3. Mark as Read

```javascript
// Mark specific notification as read
const markAsRead = async (notificationId) => {
    const response = await fetch(`/api/notifications/${notificationId}/read`, {
        method: "PUT",
        headers: {
            Authorization: `Bearer ${userToken}`,
        },
    });

    if (response.ok) {
        console.log("Notification marked as read");
    }
};

// Mark all as read
const markAllAsRead = async () => {
    const response = await fetch("/api/notifications/mark-all-read", {
        method: "PUT",
        headers: {
            Authorization: `Bearer ${userToken}`,
        },
    });

    if (response.ok) {
        console.log("All notifications marked as read");
    }
};
```

---

## 🚀 Integration Notes

1. **Universal Access**: API ini untuk semua user (member & admin)
2. **Mobile App**: Dapat digunakan untuk mobile app
3. **Real-time**: Gunakan polling atau WebSocket untuk update real-time
4. **Authentication**: Hanya user yang login yang dapat mengakses notifikasi
5. **Data Rich**: Setiap notifikasi mengandung data lengkap untuk action
6. **Pagination**: Support pagination untuk performa yang baik
