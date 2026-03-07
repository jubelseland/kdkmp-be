# API Endpoint: Saving Types

## Overview
API endpoint untuk mendapatkan informasi tentang jenis-jenis simpanan (Saving Types) yang tersedia di koperasi. 

**Use Case Utama:** Endpoint ini digunakan di halaman **verify-member** (`/auth/verify-member`) untuk menampilkan **syarat dan ketentuan** dengan nominal simpanan pokok/wajib yang **dinamis** sesuai dengan setting masing-masing koperasi.

Endpoint ini dapat diakses oleh:
- ✅ User yang sudah login tapi **belum verifikasi member** (untuk melihat syarat & ketentuan)
- ✅ User yang sudah verifikasi sebagai member

## Base URL
```
http://127.0.0.1:8000/api/savings/types
```

## Authentication
Endpoint ini memerlukan autentikasi menggunakan **Sanctum Bearer Token**.

**TIDAK** memerlukan verifikasi member (dapat diakses saat proses verify-member).

Header yang diperlukan:
```
Authorization: Bearer {token}
Accept: application/json
```

---

## Endpoint

### Get All Saving Types
Mendapatkan daftar semua jenis simpanan yang aktif untuk koperasi member yang sedang login.

**Endpoint:**
```
GET /api/savings/types
```

**Query Parameters (Optional):**
- `is_mandatory` (boolean): Filter berdasarkan apakah simpanan wajib atau tidak
  - `true`: Hanya simpanan wajib (Simpanan Pokok & Wajib)
  - `false`: Hanya simpanan sukarela
- `is_withdrawable` (boolean): Filter berdasarkan apakah simpanan bisa ditarik atau tidak
- `per_page` (integer): Jumlah data per halaman (default: 15)

**Response Success (200):**
```json
{
  "success": true,
  "message": "Daftar jenis simpanan berhasil diambil",
  "data": {
    "saving_types": [
      {
        "id": 1,
        "name": "Simpanan Pokok",
        "code": "PK",
        "minimum_amount": 20000,
        "is_mandatory": true,
        "is_withdrawable": false,
        "is_auto_generate_monthly": false,
        "monthly_due_date": null,
        "description": "Simpanan pokok yang dibayarkan sekali saat pendaftaran",
        "is_active": true,
        "created_at": "2024-01-01 00:00:00",
        "updated_at": "2024-01-01 00:00:00"
      },
      {
        "id": 2,
        "name": "Simpanan Wajib",
        "code": "WJ",
        "minimum_amount": 20000,
        "is_mandatory": true,
        "is_withdrawable": false,
        "is_auto_generate_monthly": true,
        "monthly_due_date": 25,
        "description": "Simpanan wajib yang dibayarkan setiap bulan",
        "is_active": true,
        "created_at": "2024-01-01 00:00:00",
        "updated_at": "2024-01-01 00:00:00"
      },
      {
        "id": 3,
        "name": "Simpanan Sukarela",
        "code": "SK",
        "minimum_amount": 10000,
        "is_mandatory": false,
        "is_withdrawable": true,
        "is_auto_generate_monthly": false,
        "monthly_due_date": null,
        "description": "Simpanan sukarela yang dapat ditarik sewaktu-waktu",
        "is_active": true,
        "created_at": "2024-01-01 00:00:00",
        "updated_at": "2024-01-01 00:00:00"
      }
    ],
    "pagination": {
      "current_page": 1,
      "last_page": 1,
      "per_page": 15,
      "total": 3,
      "from": 1,
      "to": 3
    }
  }
}
```

**Response Error (500):**
```json
{
  "success": false,
  "message": "Gagal mengambil daftar jenis simpanan",
  "error": "Error message details"
}
```

---

## Field Descriptions

| Field | Type | Description |
|-------|------|-------------|
| `id` | integer | ID unik dari jenis simpanan |
| `name` | string | Nama jenis simpanan (e.g., "Simpanan Pokok", "Simpanan Wajib") |
| `code` | string | Kode singkat jenis simpanan |
| `minimum_amount` | float | **Nominal minimum** yang harus dibayarkan (dalam Rupiah) |
| `is_mandatory` | boolean | Apakah simpanan ini wajib atau tidak |
| `is_withdrawable` | boolean | Apakah simpanan ini bisa ditarik atau tidak |
| `is_auto_generate_monthly` | boolean | Apakah tagihan otomatis dibuat setiap bulan |
| `monthly_due_date` | integer/null | Tanggal jatuh tempo setiap bulan (1-31), null jika tidak ada |
| `description` | string | Deskripsi lengkap tentang jenis simpanan |
| `is_active` | boolean | Status aktif/non-aktif |
| `created_at` | string | Tanggal dibuat (format: Y-m-d H:i:s) |
| `updated_at` | string | Tanggal diupdate (format: Y-m-d H:i:s) |

---

## Use Cases

### 1. Menampilkan Semua Jenis Simpanan
```javascript
const response = await fetch('/api/savings/types');
const result = await response.json();

if (result.success) {
  const savingTypes = result.data.saving_types;
  // Display all saving types
}
```

### 2. Filter Hanya Simpanan Wajib (untuk Syarat & Ketentuan)
```javascript
const response = await fetch('/api/savings/types?is_mandatory=true');
const result = await response.json();

if (result.success) {
  const mandatorySavings = result.data.saving_types;
  
  // Display in terms and conditions
  mandatorySavings.forEach(type => {
    console.log(`${type.name}: Rp ${type.minimum_amount.toLocaleString('id-ID')}`);
  });
  
  // Calculate total mandatory amount
  const totalMandatory = mandatorySavings.reduce(
    (sum, type) => sum + type.minimum_amount, 
    0
  );
}
```

### 3. Filter Hanya Simpanan Sukarela
```javascript
const response = await fetch('/api/savings/types?is_mandatory=false');
const result = await response.json();

if (result.success) {
  const voluntarySavings = result.data.saving_types;
  // Display voluntary savings options
}
```

---

## Example Usage in Frontend

### React/Next.js Example
```javascript
import { useState, useEffect } from 'react';

function SavingTypesComponent() {
  const [savingTypes, setSavingTypes] = useState([]);
  const [loading, setLoading] = useState(true);

  useEffect(() => {
    fetchSavingTypes();
  }, []);

  const fetchSavingTypes = async () => {
    try {
      const response = await fetch('http://127.0.0.1:8000/api/savings/types?is_mandatory=true', {
        headers: {
          'Authorization': `Bearer ${token}`,
          'Accept': 'application/json'
        }
      });
      
      const result = await response.json();
      
      if (result.success) {
        setSavingTypes(result.data.saving_types);
      }
    } catch (error) {
      console.error('Error fetching saving types:', error);
    } finally {
      setLoading(false);
    }
  };

  return (
    <div>
      <h2>Syarat dan Ketentuan Simpanan Wajib</h2>
      {savingTypes.map(type => (
        <div key={type.id}>
          <h3>{type.name}</h3>
          <p>Nominal Minimum: Rp {type.minimum_amount.toLocaleString('id-ID')}</p>
          <p>{type.description}</p>
        </div>
      ))}
    </div>
  );
}
```

### Vue.js Example
```javascript
export default {
  data() {
    return {
      savingTypes: [],
      loading: true
    }
  },
  
  async mounted() {
    await this.loadSavingTypes();
  },
  
  methods: {
    async loadSavingTypes() {
      try {
        const response = await this.$axios.get('/api/savings/types', {
          params: {
            is_mandatory: true
          }
        });
        
        if (response.data.success) {
          this.savingTypes = response.data.data.saving_types;
          
          // Calculate total mandatory amount
          this.totalMandatory = this.savingTypes.reduce(
            (sum, type) => sum + type.minimum_amount, 
            0
          );
        }
      } catch (error) {
        console.error('Error:', error);
      } finally {
        this.loading = false;
      }
    }
  }
}
```

---

## Notes

1. **Dynamic Configuration**: Setiap koperasi memiliki konfigurasi nominal simpanan yang berbeda-beda. Endpoint ini memastikan frontend selalu mendapatkan data yang sesuai dengan koperasi member yang login.

2. **Security**: Endpoint ini sudah dilindungi dengan middleware `auth:sanctum` dan `member.exists`, sehingga hanya member yang terverifikasi yang bisa mengakses.

3. **Filtering**: Data otomatis difilter berdasarkan `cooperative_id` dari member yang login, sehingga member hanya melihat jenis simpanan dari koperasinya sendiri.

4. **Active Only**: Endpoint hanya mengembalikan jenis simpanan yang aktif (`is_active = true`).

5. **Flexible Filtering**: Gunakan query parameter `is_mandatory=true` untuk mendapatkan hanya simpanan wajib, atau `is_mandatory=false` untuk simpanan sukarela.

---

## Testing with cURL

### Get All Saving Types
```bash
curl -X GET "http://127.0.0.1:8000/api/savings/types" \
  -H "Authorization: Bearer YOUR_TOKEN_HERE" \
  -H "Accept: application/json"
```

### Get Only Mandatory Saving Types
```bash
curl -X GET "http://127.0.0.1:8000/api/savings/types?is_mandatory=true" \
  -H "Authorization: Bearer YOUR_TOKEN_HERE" \
  -H "Accept: application/json"
```

### Get Only Voluntary Saving Types
```bash
curl -X GET "http://127.0.0.1:8000/api/savings/types?is_mandatory=false" \
  -H "Authorization: Bearer YOUR_TOKEN_HERE" \
  -H "Accept: application/json"
```

### Get Withdrawable Saving Types
```bash
curl -X GET "http://127.0.0.1:8000/api/savings/types?is_withdrawable=true" \
  -H "Authorization: Bearer YOUR_TOKEN_HERE" \
  -H "Accept: application/json"
```

### With Pagination
```bash
curl -X GET "http://127.0.0.1:8000/api/savings/types?per_page=10" \
  -H "Authorization: Bearer YOUR_TOKEN_HERE" \
  -H "Accept: application/json"
```
