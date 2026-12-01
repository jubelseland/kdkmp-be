# Report API

Ringkasan koperasi (anggota, simpanan, AD/ART), feed transaksi anggota (gabungan simpanan/pinjaman/belanja/penarikan), dan unduh dokumen AD/ART.

Fondasi: [overview](../_conventions/overview.md) · [error handling](../_conventions/error-handling.md) · [pagination](../_conventions/pagination.md)

## Base path

```text
/api/v1/reports
```

## Auth & middleware

Semua endpoint: Sanctum + `member.exists` + `throttle:api`.  
Tidak ada mutasi / idempotency di modul ini.

Sumber berkas AD/ART (ringkasan dan unduh): dokumen koperasi berjenis `ad` / `art` (tab **Dokumen** di panel). Bila belum ada, dipakai berkas lama pada data koperasi.

## Daftar endpoint

| Method | Path | Keterangan |
| --- | --- | --- |
| GET | `/reports/summary` | Ringkasan koperasi + ketersediaan AD/ART |
| GET | `/reports/transactions` | Feed transaksi anggota (paginated) |
| GET | `/reports/download-ad` | Unduh PDF AD (stream) |
| GET | `/reports/download-art` | Unduh PDF ART (stream) |
| GET | `/reports/download-ad-art` | **Deprecated** — alias `download-ad` |

---

## 1. Ringkasan

`GET /api/v1/reports/summary`

Lingkup: **koperasi** user (bukan hanya angka pribadi).

**200**

```json
{
  "success": true,
  "message": "Laporan berhasil diambil",
  "data": {
    "members": { "total": 100, "male": 55, "female": 45 },
    "savings": {
      "total": 125000000,
      "by_type": [
        { "id": 1, "code": "SUKARELA", "name": "Simpanan Sukarela", "total_balance": 80000000 }
      ]
    },
    "cooperative": {
      "id": 1,
      "name": "Koperasi Report",
      "legal_number": "AHU-...",
      "address": null,
      "phone": null,
      "email": null,
      "established_date": "2020-01-15",
      "logo": null
    },
    "ad": { "file_exists": false, "file_url": null, "file_name": null },
    "art": { "file_exists": false, "file_url": null, "file_name": null }
  }
}
```

`established_date` = `Y-m-d`.

| HTTP | `code` |
| --- | --- |
| 404 | `report.cooperative_not_assigned` |
| 404 | `report.cooperative_not_found` |

---

## 2. Feed transaksi anggota

`GET /api/v1/reports/transactions`

Lingkup: **hanya transaksi member yang login** (gabungan sumber).

| Query | Nilai |
| --- | --- |
| `type` | Filter sumber: `savings` \| `loans` \| `orders` \| `withdrawals` |
| `status` | string (status mentah sumber, max 50) |
| `date_from`, `date_to` | `Y-m-d` (`date_to` ≥ `date_from`) |
| `page`, `per_page` | default 15, max 100 |

**200** — `data.transactions[]` + `meta.pagination` + `links`.

```json
{
  "data": {
    "transactions": [
      {
        "id": 1,
        "type": "order",
        "type_label": "Belanja",
        "reference_number": "ORD-...",
        "amount": 65000,
        "description": "Pesanan Marketplace",
        "status": "pending",
        "status_label": "Menunggu Konfirmasi",
        "transaction_date": "2026-07-20",
        "created_at": "2026-07-20T09:00:00.000000Z"
      }
    ]
  },
  "meta": { "pagination": {} },
  "links": {}
}
```

### Mapping `type` filter → `type` response

| Query `type` | Nilai `data.transactions[].type` | `type_label` |
| --- | --- | --- |
| `savings` | `savings` | Simpanan |
| `loans` | `loan_payment` | Pembayaran Pinjaman |
| `orders` | `order` | Belanja |
| `withdrawals` | `withdrawal` | Penarikan Simpanan |

### `status_label` (ringkas)

| Sumber | Contoh status → label |
| --- | --- |
| Order | `pending`→Menunggu Konfirmasi, `completed`→Selesai, `cancelled`→Dibatalkan, … |
| Withdrawal | `requested`→Diajukan, `approved`→Disetujui, `disbursed`→Dicairkan, … |
| Savings / loan payment | `pending`→Menunggu Konfirmasi, `confirmed`→Dikonfirmasi, `rejected`→Ditolak |

`transaction_date` = `Y-m-d`; `created_at` = ISO `Z`.

| HTTP | `code` |
| --- | --- |
| 422 | `validation_failed` |

---

## 3. Unduh AD / ART

`GET /api/v1/reports/download-ad`  
`GET /api/v1/reports/download-art`

Sukses: **stream PDF** (`Content-Type: application/pdf`), nama file `AD_{NamaKoperasi}.pdf` / `ART_...`.

Gagal (JSON envelope):

| HTTP | `code` | Kapan |
| --- | --- | --- |
| 404 | `report.cooperative_not_assigned` | User tanpa `cooperative_id` |
| 404 | `report.cooperative_not_found` | Relasi koperasi hilang |
| 404 | `report.ad_unavailable` / `report.art_unavailable` | Field file kosong di koperasi |
| 404 | `report.ad_not_found` / `report.art_not_found` | Key ada tapi file tidak di storage |

### Deprecated

`GET /api/v1/reports/download-ad-art` — sama dengan `download-ad`. Client baru harus memakai `download-ad` / `download-art` terpisah. Cek ketersediaan dulu lewat `summary.data.ad|art.file_exists`.

---

## Ringkasan `code`

| `code` | HTTP | Kapan |
| --- | --- | --- |
| `report.cooperative_not_assigned` | 404 | User tanpa koperasi |
| `report.cooperative_not_found` | 404 | Koperasi tidak ada |
| `report.ad_unavailable` | 404 | AD belum diunggah admin |
| `report.art_unavailable` | 404 | ART belum diunggah admin |
| `report.ad_not_found` | 404 | File AD hilang di storage |
| `report.art_not_found` | 404 | File ART hilang di storage |
| `member_not_found` | 404 | Belum punya member |
| `validation_failed` | 422 | Filter transactions invalid |

---

## Catatan client

1. Path relatif terhadap `/api/v1`.
2. `summary` = agregat koperasi; `transactions` = aktivitas pribadi member.
3. Unduh AD/ART: tangani response non-JSON (binary) vs error JSON dengan `code`.
4. Branch error lewat `code`, bukan teks `message`.
