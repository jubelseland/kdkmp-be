# Cooperative API

Data menu **Informasi Koperasi** dalam satu request: profil, dokumen (AD/ART dan lainnya), pengurus/pengawas, simpanan, dan anggota.

Fondasi: [overview](../_conventions/overview.md) · [error handling](../_conventions/error-handling.md)

## Base path

```text
/api/v1/cooperative
```

## Auth & middleware

Sanctum + `phone.verified` + `member.exists` + `throttle:api`.  
Hanya membaca; tidak ada mutasi / idempotency. Lingkup data: koperasi milik user yang login.

## Daftar endpoint

| Method | Path | Keterangan |
| --- | --- | --- |
| GET | `/cooperative/information` | Profil, dokumen, pengurus, simpanan, anggota |

---

## 1. Informasi koperasi

`GET /api/v1/cooperative/information`

Tanpa parameter. FE memetakan lima bagian `data` ke tab yang dibutuhkan.

**200**

```json
{
  "success": true,
  "message": "Informasi koperasi berhasil diambil",
  "data": {
    "profile": {
      "id": 12,
      "name": "Koperasi Desa Merah Putih Sukamaju",
      "legal_number": "AHU-0012345.AH.01.29",
      "nik": "3201012345678901",
      "type": "kdkmp",
      "established_date": "2024-03-15",
      "address": "Jl. Raya Sukamaju No. 10",
      "rt": "001",
      "rw": "002",
      "postal_code": "16810",
      "village": "Sukamaju",
      "district": "Cibinong",
      "regency": "Bogor",
      "province": "Jawa Barat",
      "latitude": -6.4821,
      "longitude": 106.8542,
      "phone": "081234567890",
      "email": "info@kopdes-sukamaju.id",
      "logo": "https://api.example.com/media/logos/kopdes.png",
      "business_activities": [
        { "kbli_code": "47111", "title": "Perdagangan eceran", "business_type": "Gerai Sembako" }
      ]
    },
    "documents": [
      {
        "code": "ad",
        "name": "Anggaran Dasar (AD)",
        "is_required": true,
        "is_uploaded": true,
        "file_name": "ad-sukamaju.pdf",
        "file_url": "https://api.example.com/media/documents/ad-sukamaju.pdf",
        "uploaded_at": "2026-11-02T08:15:00.000000Z"
      },
      {
        "code": "art",
        "name": "Anggaran Rumah Tangga (ART)",
        "is_required": true,
        "is_uploaded": false,
        "file_name": null,
        "file_url": null,
        "uploaded_at": null
      }
    ],
    "officials": {
      "pengurus": [
        { "id": 1, "name": "Budi Santoso", "position": "Ketua", "gender": "male" }
      ],
      "pengawas": [
        { "id": 4, "name": "Sari Wulandari", "position": "Anggota Pengawas", "gender": "female" }
      ]
    },
    "savings": {
      "total_balance": 152500000,
      "by_type": [
        {
          "id": 1,
          "code": "POKOK",
          "name": "Simpanan Pokok",
          "description": "Dibayar sekali saat mendaftar",
          "minimum_amount": 100000,
          "is_mandatory": true,
          "is_withdrawable": false,
          "accounts_count": 120,
          "total_balance": 12000000
        }
      ]
    },
    "members": {
      "total_active": 120,
      "male": 70,
      "female": 50,
      "joined_this_year": 18,
      "total_inactive": 6
    }
  }
}
```

### Catatan per bagian

| Bagian | Catatan |
| --- | --- |
| `profile` | Field yang belum diisi bernilai `null` (alamat wilayah, koordinat, dll). `type`: `kdkmp` / `umum`. |
| `documents` | Satu baris per jenis dokumen master, selalu muncul. Pakai `is_uploaded`; `file_url` `null` bila belum diunggah. AD/ART bisa berasal dari berkas lama bila tab Dokumen kosong. |
| `officials` | Hanya `name`, `position`, `gender` (`male`/`female`/`null`). NIK, NPWP, dan telepon tidak dikirim. |
| `savings` | Hanya jenis simpanan aktif. Saldo dan jumlah rekening mencakup seluruh anggota koperasi. |
| `members` | `male`/`female` dihitung dari anggota aktif. |

### Error

| HTTP | `code` | Kapan |
| --- | --- | --- |
| 401 | — | Token tidak ada / tidak valid |
| 404 | `cooperative.not_found` | User tidak terhubung ke koperasi |

---

## Catatan client

1. Path relatif terhadap `/api/v1`.
2. Branch error lewat `code`, bukan teks `message`.
3. Unduh dokumen lewat `documents[].file_url`; endpoint unduh AD/ART lama sudah dihapus.
