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
