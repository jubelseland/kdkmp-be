# 💰 SHU (Sisa Hasil Usaha) API

Dokumentasi lengkap untuk endpoint SHU anggota. API ini memungkinkan anggota melihat pendapatan SHU mereka, termasuk distribusi per periode, ringkasan total, dan detail distribusi.

## 📋 Daftar Endpoint

-   [List Distribusi SHU](#1-list-distribusi-shu)
-   [Detail Distribusi SHU](#2-detail-distribusi-shu)
-   [Ringkasan SHU](#3-ringkasan-shu)

---

## 1. List Distribusi SHU

**GET** `/api/member/shu`

Mengambil daftar distribusi SHU untuk anggota yang sedang login. Response termasuk ringkasan total SHU.

### Headers

```
Authorization: Bearer {access_token}
```

### Query Parameters

| Parameter | Type   | Required | Description                                    |
| --------- | ------ | -------- | ---------------------------------------------- |
| `per_page` | integer | No       | Jumlah data per halaman (default: 15)          |
| `status`  | string | No       | Filter berdasarkan status: `pending`, `approved`, `paid`, `cancelled` |
| `year`    | integer | No       | Filter berdasarkan tahun periode SHU          |

### Response (Berhasil - 200)

```json
{
    "success": true,
    "message": "Daftar distribusi SHU berhasil diambil",
    "data": {
        "distributions": [
            {
                "id": 1,
                "jasa_modal_amount": 500000.00,
                "jasa_usaha_amount": 750000.00,
                "total_amount": 1250000.00,
                "status": "paid",
                "status_label": "Sudah Dibayar",
                "notes": null,
                "approved_at": "2025-01-15 10:30:00",
                "paid_at": "2025-01-20 14:00:00",
                "created_at": "2025-01-10 09:00:00",
                "shu_period": {
                    "id": 1,
                    "period_year": 2024,
                    "period_start_date": "2024-01-01",
                    "period_end_date": "2024-12-31",
                    "period_label": "SHU Tahun 2024",
                    "shu_amount": 50000000.00,
                    "status": "closed"
                }
            }
        ],
        "summary": {
            "total_jasa_modal": 500000.00,
            "total_jasa_usaha": 750000.00,
            "total_amount": 1250000.00,
            "total_distributions": 1,
            "by_status": {
                "pending": 0.00,
                "approved": 0.00,
                "paid": 1250000.00
            },
            "by_year": {
                "2024": {
                    "count": 1,
                    "total_amount": 1250000.00,
                    "jasa_modal": 500000.00,
                    "jasa_usaha": 750000.00
                }
            }
        },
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

### Response (Error - 404)

```json
{
    "success": false,
    "message": "Data anggota tidak ditemukan"
}
```

---

## 2. Detail Distribusi SHU

**GET** `/api/member/shu/{id}`

Mengambil detail lengkap distribusi SHU berdasarkan ID.

### Headers

```
Authorization: Bearer {access_token}
```

### Path Parameters

| Parameter | Type   | Required | Description           |
| --------- | ------ | -------- | --------------------- |
| `id`      | integer | Yes      | ID distribusi SHU     |

### Response (Berhasil - 200)

```json
{
    "success": true,
    "message": "Detail distribusi SHU berhasil diambil",
    "data": {
        "id": 1,
        "jasa_modal_amount": 500000.00,
        "jasa_usaha_amount": 750000.00,
        "total_amount": 1250000.00,
        "status": "paid",
        "status_label": "Sudah Dibayar",
        "notes": "Pencairan SHU tahun 2024",
        "approved_at": "2025-01-15 10:30:00",
        "paid_at": "2025-01-20 14:00:00",
        "created_at": "2025-01-10 09:00:00",
        "shu_period": {
            "id": 1,
            "period_year": 2024,
            "period_start_date": "2024-01-01",
            "period_end_date": "2024-12-31",
            "period_label": "SHU Tahun 2024",
            "shu_amount": 50000000.00,
            "status": "closed",
            "notes": "SHU tahun 2024"
        }
    }
}
```

### Response (Error - 404)

```json
{
    "success": false,
    "message": "Distribusi SHU tidak ditemukan"
}
```

---

## 3. Ringkasan SHU

**GET** `/api/member/shu/summary`

Mengambil ringkasan total SHU anggota, termasuk total jasa modal, jasa usaha, dan breakdown per status dan tahun.

### Headers

```
Authorization: Bearer {access_token}
```

### Response (Berhasil - 200)

```json
{
    "success": true,
    "message": "Ringkasan SHU berhasil diambil",
    "data": {
        "total_jasa_modal": 1500000.00,
        "total_jasa_usaha": 2250000.00,
        "total_amount": 3750000.00,
        "total_distributions": 3,
        "by_status": {
            "pending": 500000.00,
            "approved": 1000000.00,
            "paid": 2250000.00
        },
        "by_year": {
            "2023": {
                "count": 1,
                "total_amount": 1000000.00,
                "jasa_modal": 400000.00,
                "jasa_usaha": 600000.00
            },
            "2024": {
                "count": 2,
                "total_amount": 2750000.00,
                "jasa_modal": 1100000.00,
                "jasa_usaha": 1650000.00
            }
        }
    }
}
```

### Response (Error - 404)

```json
{
    "success": false,
    "message": "Data anggota tidak ditemukan"
}
```

---

## 📝 Catatan Penting

### Status Distribusi SHU

-   **`pending`**: Distribusi SHU menunggu persetujuan admin
-   **`approved`**: Distribusi SHU sudah disetujui, menunggu pencairan
-   **`paid`**: Distribusi SHU sudah dibayar/dicairkan ke simpanan sukarela
-   **`cancelled`**: Distribusi SHU dibatalkan

### Komponen SHU

1. **Jasa Modal**: Bagian SHU yang dibagikan berdasarkan simpanan anggota (proporsional dengan saldo simpanan)
2. **Jasa Usaha**: Bagian SHU yang dibagikan berdasarkan transaksi anggota (proporsional dengan volume transaksi)
3. **Total Amount**: Total SHU yang diterima anggota (Jasa Modal + Jasa Usaha)

### Periode SHU

-   SHU dihitung per tahun (periode tahun)
-   Setiap periode memiliki tanggal mulai dan tanggal akhir
-   Status periode: `draft`, `calculated`, `distributed`, `closed`

---

## 🔍 Contoh Penggunaan

### Mengambil semua distribusi SHU

```bash
GET /api/member/shu
Authorization: Bearer {access_token}
```

### Mengambil distribusi SHU yang sudah dibayar

```bash
GET /api/member/shu?status=paid
Authorization: Bearer {access_token}
```

### Mengambil distribusi SHU tahun 2024

```bash
GET /api/member/shu?year=2024
Authorization: Bearer {access_token}
```

### Mengambil ringkasan SHU

```bash
GET /api/member/shu/summary
Authorization: Bearer {access_token}
```

---

## ⚠️ Error Handling

Semua endpoint mengembalikan error dengan format standar:

```json
{
    "success": false,
    "message": "Pesan error",
    "error": "Detail error (opsional)"
}
```

### Status Code

-   `200`: Berhasil
-   `400`: Bad Request (data tidak valid)
-   `401`: Unauthorized (token tidak valid)
-   `404`: Not Found (data tidak ditemukan)
-   `500`: Internal Server Error

