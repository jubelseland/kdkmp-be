# Report API

Feed transaksi anggota (gabungan simpanan/pinjaman/belanja/penarikan).

Fondasi: [overview](../_conventions/overview.md) · [error handling](../_conventions/error-handling.md) · [pagination](../_conventions/pagination.md)

## Base path

```text
/api/v1/reports
```

## Auth & middleware

Semua endpoint: Sanctum + `member.exists` + `throttle:api`.  
Tidak ada mutasi / idempotency di modul ini.

## Daftar endpoint

| Method | Path | Keterangan |
| --- | --- | --- |
| GET | `/reports/transactions` | Feed transaksi anggota (paginated) |

---

## 1. Feed transaksi anggota

`GET /api/v1/reports/transactions`

Lingkup: **hanya transaksi member yang login** (gabungan sumber).

| Query | Nilai |
| --- | --- |
| `type` | Filter sumber: `savings` \| `loans` \| `orders` \| `withdrawals` \| `programs` \| `shu` |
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
| `loans` | `loan_disbursement` | Pencairan Pinjaman |
| `orders` | `order` | Belanja |
| `withdrawals` | `withdrawal` | Penarikan Simpanan |
| `programs` | `program` | Setoran Program \| Penarikan Program \| Booking Program \| Pengembalian Program (menurut jenis transaksi) |
| `shu` | `shu` | SHU |

- `loans` memuat dua jenis: angsuran (`loan_payment`) dan pencairan (`loan_disbursement`, hanya pinjaman berstatus `active`/`completed`/`defaulted` yang sudah punya tanggal pencairan; tanggalnya `disbursement_date`, nominalnya pokok pinjaman).
- `shu` hanya SHU berstatus `paid`; tanggalnya tanggal dibayar, `description` = `Pembagian SHU Tahun {tahun}`.
- `programs` hanya transaksi rekening program milik member; `reference_number` dari transaksi program.
- `reference_number` SHU bernilai `null`.
- Belanja kasir toko tidak masuk feed ini; lihat `GET /pos-purchases` di [Marketplace](../marketplace/README.md).

### `status_label` (ringkas)

| Sumber | Contoh status → label |
| --- | --- |
| Order | `pending`→Menunggu Konfirmasi, `completed`→Selesai, `cancelled`→Dibatalkan, … |
| Withdrawal | `requested`→Diajukan, `approved`→Disetujui, `disbursed`→Dicairkan, … |
| Savings / loan payment / program | `pending`→Menunggu Konfirmasi, `confirmed`→Dikonfirmasi, `rejected`→Ditolak, `cancelled`→Dibatalkan |
| Pencairan pinjaman | `active`→Dicairkan, `completed`→Lunas, `defaulted`→Macet |
| SHU | selalu `paid`→Dibayarkan |

`transaction_date` = `Y-m-d`; `created_at` = ISO `Z`.

| HTTP | `code` |
| --- | --- |
| 422 | `validation_failed` |

---

## Ringkasan `code`

| `code` | HTTP | Kapan |
| --- | --- | --- |
| `member_not_found` | 404 | Belum punya member |
| `validation_failed` | 422 | Filter transactions invalid |

---

## Catatan client

1. Path relatif terhadap `/api/v1`.
2. `transactions` = aktivitas pribadi member.
3. Branch error lewat `code`, bukan teks `message`.
