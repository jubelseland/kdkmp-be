# Member API

Alamat pengiriman, rekening bank, pengajuan resign, SHU (Sisa Hasil Usaha), dan notifikasi.

Fondasi: [overview](../_conventions/overview.md) · [error handling](../_conventions/error-handling.md) · [pagination](../_conventions/pagination.md)

## Base path

```text
/api/v1
```

## Auth & middleware

| Area | Middleware |
| --- | --- |
| Alamat | Sanctum + `shopper` (tanpa keanggotaan dan tanpa verifikasi HP) |
| Bank | Sanctum + `phone.verified` + `member.exists` |
| Resign, SHU, PIN pembayaran | Sanctum + `phone.verified` + `member.exists` + `member.access` |
| Notifikasi | Sanctum saja (**tanpa** `member.exists`) |
| Mutasi alamat/bank/resign/PIN + mark-read notifikasi | + `throttle:transactions` |
| Idempotency | Tidak dipakai di modul ini |

## Daftar endpoint

| Method | Path | Keterangan |
| --- | --- | --- |
| GET | `/member-addresses` | Daftar alamat (paginated) |
| GET | `/member-addresses/{id}` | Detail |
| POST | `/member-addresses` | Tambah |
| PUT | `/member-addresses/{id}` | Ubah |
| DELETE | `/member-addresses/{id}` | Hapus |
| POST | `/member-addresses/{id}/set-primary` | Jadikan utama |
| GET | `/member-bank-accounts` | Daftar rekening (paginated) |
| GET | `/member-bank-accounts/{id}` | Detail |
| POST | `/member-bank-accounts` | Tambah |
| PUT/PATCH | `/member-bank-accounts/{id}` | Ubah |
| DELETE | `/member-bank-accounts/{id}` | Hapus |
| GET | `/resignations` | Daftar resign (paginated) |
| GET | `/resignations/{id}` | Detail |
| POST | `/resignations` | Ajukan |
| PUT | `/resignations/{id}/cancel` | Batalkan (`pending`) |
| GET | `/member/shu` | Distribusi SHU (paginated) |
| GET | `/member/shu/summary` | Ringkasan |
| GET | `/member/shu/{id}` | Detail distribusi |
| GET | `/member/rat/meetings` | Rapat anggota yang mengundang saya (paginated) |
| GET | `/member/rat/meetings/{id}` | Detail rapat: agenda, bahan, status kehadiran saya |
| GET | `/member/rat/meetings/{id}/materials/{materialId}` | Isi bahan rapat yang dibekukan |
| GET | `/member/rat/meetings/{id}/documents/{type}` | Unduh PDF laporan (`board_report`, `supervisor_report`, `work_plan`) |
| POST | `/member/rat/meetings/{id}/rsvp` | Konfirmasi rencana hadir |
| POST | `/member/rat/meetings/{id}/check-in` | Check-in mandiri (rapat daring/hibrida) |
| POST | `/member/rat/meetings/{id}/agenda/{agendaId}/vote` | Beri suara rahasia pada mata acara yang voting-nya dibuka |
| GET | `/member/payment-pin` | Status PIN pembayaran |
| POST | `/member/payment-pin` | Atur PIN pertama kali |
| PUT | `/member/payment-pin` | Ubah PIN |
| POST | `/member/payment-pin/reset/send-otp` | Kirim kode reset PIN ke WhatsApp |
| POST | `/member/payment-pin/reset` | Reset PIN dengan kode WhatsApp |
| GET | `/notifications` | Notifikasi (paginated) |
| GET | `/notifications/unread-count` | Jumlah belum dibaca |
| PUT | `/notifications/{id}/read` | Tandai dibaca |
| PUT | `/notifications/mark-all-read` | Tandai semua dibaca |

---

## 1. Alamat (`/member-addresses`)

### List

| Query | Nilai |
| --- | --- |
| `status` | `active` \| `inactive` \| `all` |
| `page`, `per_page` | max 100 |

**200** — `data.addresses[]` + pagination.

Field: `id`, `label`, `recipient_name`, `recipient_phone`, `address`, `province`/`regency`/`district`/`village` (`id`, `name`), `postal_code`, `latitude`, `longitude`, `notes`, `is_primary`, `is_active`, `full_address`, timestamps (`Z`).

### Tambah / ubah

```json
{
  "label": "Rumah",
  "recipient_name": "Budi",
  "recipient_phone": "081234567890",
  "address": "Jl. Merdeka No. 1",
  "village_id": 10,
  "postal_code": "12345",
  "latitude": -6.2,
  "longitude": 106.8,
  "notes": null,
  "is_active": true,
  "is_primary": false
}
```

Store: `label`, `recipient_name`, `recipient_phone`, `address`, `village_id` wajib. Default `is_active=true`, `is_primary=false`.

### Set primary / hapus

`POST .../set-primary` — alamat harus aktif; primary lain di-unset.  
`DELETE` — gagal jika dipakai order aktif.

| HTTP | `code` |
| --- | --- |
| 404 | `member_address.not_found` |
| 422 | `member_address.primary_must_be_active` |
| 422 | `member_address.inactive` |
| 422 | `member_address.in_use` |
| 422 | `validation_failed` |

---

## 2. Rekening bank (`/member-bank-accounts`)

### List

| Query | Nilai |
| --- | --- |
| `status` | `active` \| `inactive` \| `all` |
| `page`, `per_page` | |

**200** — `data.bank_accounts[]` + pagination.

Field: `id`, `bank_name`, `account_number`, `account_holder_name`, `is_active`, `is_primary`, `description`, timestamps (`Z`).

### Tambah / ubah

```json
{
  "bank_name": "BRI",
  "account_number": "1234567890",
  "account_holder_name": "Budi Santoso",
  "is_active": true,
  "is_primary": false,
  "description": null
}
```

Duplikat dicegah per member (`bank_name` + `account_number`).

### Hapus

Tidak bisa hapus rekening aktif terakhir, atau yang dipakai penarikan aktif.

| HTTP | `code` |
| --- | --- |
| 404 | `member_bank_account.not_found` |
| 422 | `member_bank_account.duplicate` |
| 422 | `member_bank_account.primary_must_be_active` |
| 422 | `member_bank_account.last_active` |
| 422 | `member_bank_account.in_use` |
| 422 | `validation_failed` |

---

## 3. Resign (`/resignations`)

### List

| Query | Nilai |
| --- | --- |
| `status` | `pending` \| `approved` \| `rejected` |
| `page`, `per_page` | |

**200** — `data.resignations[]` + pagination.

Field: `id`, `resignation_number`, `reason`, `status`, `request_date` / `approval_date` / `resign_date` (`Y-m-d`), `approval_notes`, `approved_by` (`id`, `name` \| null), timestamps (`Z`).

### Detail

Termasuk `member` (`id`, `member_number`, `full_name`).

### Ajukan

`POST /api/v1/resignations`

```json
{ "reason": "Pindah domisili keluar wilayah" }
```

`reason` min 10, max 1000 karakter.  
Satu pengajuan `pending` per member; ditolak jika sudah `membership_status = resigned`.

**201** — minimal `id`, `resignation_number`, `reason`, `status: pending`, `request_date`, `created_at`.

### Batalkan

`PUT /api/v1/resignations/{id}/cancel`  
Hanya status `pending` (soft-delete). Response sukses tanpa `data`.

| HTTP | `code` |
| --- | --- |
| 404 | `resignation.not_found` |
| 400 | `resignation.already_resigned` |
| 400 | `resignation.pending_exists` |
| 422 | `resignation.number_conflict` |
| 422 | `resignation.create_failed` |
| 422 | `validation_failed` |

---

## 4. SHU (`/member/shu`)

Read-only.

### List

| Query | Nilai |
| --- | --- |
| `status` | `pending` \| `approved` \| `paid` \| `cancelled` |
| `year` | 2000–2100 |
| `page`, `per_page` | |

**200** — `data.distributions[]` + `data.summary` + pagination.

Item: `id`, `jasa_modal_amount`, `jasa_usaha_amount`, `total_amount` (int), `status`, `status_label`, `notes`, `approved_at` / `paid_at` (`Z`), `created_at`, `shu_period` (`id`, `period_year`, `period_start_date`/`period_end_date` = `Y-m-d`, `period_label`, `shu_amount`, `status`).  
List **tanpa** `shu_period.notes` (ada di detail).

`status_label`: pending→Menunggu Persetujuan, approved→Disetujui, paid→Sudah Dibayar, cancelled→Dibatalkan.

### Summary

`GET /api/v1/member/shu/summary` — objek summary saja (tidak paginated):  
`total_jasa_modal`, `total_jasa_usaha`, `total_amount`, `total_distributions`, `by_status`, `by_year`.

### Detail

`GET /api/v1/member/shu/{id}` — termasuk `shu_period.notes`.

| HTTP | `code` |
| --- | --- |
| 404 | `shu.not_found` |

---

## 5. PIN pembayaran (`/member/payment-pin`)

PIN 6 angka untuk membayar dengan saldo simpanan. Pembayarannya belum tersedia; endpoint ini baru menyiapkan PIN. Hash PIN tersimpan di server dan tidak pernah dikirim ke client.

### Status

`GET /api/v1/member/payment-pin`

```json
{
  "data": {
    "has_pin": true,
    "is_locked": false,
    "locked_until": null,
    "remaining_attempts": 5,
    "set_at": "2026-12-20T14:00:00.000000Z"
  }
}
```

`remaining_attempts` bernilai `null` bila belum punya PIN atau sedang terkunci.

### Atur PIN

`POST /api/v1/member/payment-pin` — **201**

| Body | Keterangan |
| --- | --- |
| `pin` | 6 angka |
| `pin_confirmation` | harus sama dengan `pin` |
| `password` | password akun (konfirmasi identitas) |

PIN ditolak bila angka berulang (`111111`), berurutan (`123456`, `654321`), atau umum (`121212`).

### Ubah PIN

`PUT /api/v1/member/payment-pin`

| Body | Keterangan |
| --- | --- |
| `current_pin` | PIN saat ini |
| `pin`, `pin_confirmation` | PIN baru, 6 angka, harus berbeda dari yang lama |

### Penguncian

5 kali salah memasukkan PIN (termasuk PIN lama saat ubah PIN) mengunci PIN 30 menit. Selama terkunci, PIN yang benar pun ditolak. Percobaan benar mereset hitungan. Lupa PIN: reset lewat kode WhatsApp (di bawah) atau minta admin koperasi.

### Lupa PIN (reset lewat WhatsApp)

1. `POST /api/v1/member/payment-pin/reset/send-otp` (tanpa body) mengirim kode 6 angka ke nomor akun yang sudah terverifikasi. Jeda 60 detik antar kiriman, maksimal 5 kali per jam (`429 too_many_requests`). Nomor belum terverifikasi: `422 auth.phone_missing`.
2. `POST /api/v1/member/payment-pin/reset` dengan `code`, `pin`, `pin_confirmation`. Kode berlaku 10 menit, sekali pakai, 5 kali salah membatalkannya (`422 auth.otp_invalid`, `422 auth.reset_token_expired`).

Reset tetap bisa dilakukan saat PIN terkunci dan langsung membuka kuncinya. PIN lemah ditolak (`payment_pin.weak`) tanpa menghabiskan kode.

Admin koperasi punya aksi **Buka Kunci PIN** (PIN tetap) dan **Reset PIN Pembayaran** (PIN dihapus; anggota mengatur ulang dengan password akunnya) di halaman anggota.

| HTTP | `code` | Keterangan |
| --- | --- | --- |
| 422 | `payment_pin.invalid_password` | Password akun salah (atur PIN) |
| 422 | `payment_pin.weak` | PIN terlalu mudah |
| 422 | `payment_pin.already_set` | Sudah punya PIN; gunakan ubah |
| 422 | `payment_pin.not_set` | Belum punya PIN |
| 422 | `payment_pin.invalid` | PIN salah; `errors.remaining_attempts` |
| 422 | `payment_pin.same_as_current` | PIN baru sama dengan lama |
| 423 | `payment_pin.locked` | Terkunci; `errors.locked_until` (ISO `Z`) |
| 422 | `validation_failed` | Format atau konfirmasi tidak valid |

---

## 6. Notifikasi (`/notifications`)

Berbasis **user** (boleh tanpa data member).

### List

| Query | Nilai |
| --- | --- |
| `unread_only` | boolean |
| `page`, `per_page` | |

**200** — `data.notifications[]` + `data.unread_count` + pagination.

Field: `id`, `type`, `title`, `message`, `is_read`, `read_at` (`Z` \| null), `created_at` (`Z`), `data` (payload).

### Unread count

`GET /api/v1/notifications/unread-count` → `{ "unread_count": 3 }`

### Tandai dibaca

`PUT /api/v1/notifications/{id}/read`  
`PUT /api/v1/notifications/mark-all-read`  

Sukses tanpa `data`.

| HTTP | `code` |
| --- | --- |
| 404 | `notification.not_found` |

---

## Ringkasan `code`

| `code` | HTTP | Area |
| --- | --- | --- |
| `member_address.not_found` | 404 | Alamat |
| `member_address.primary_must_be_active` | 422 | Alamat |
| `member_address.inactive` | 422 | Set primary |
| `member_address.in_use` | 422 | Hapus alamat |
| `member_bank_account.not_found` | 404 | Bank |
| `member_bank_account.duplicate` | 422 | Bank |
| `member_bank_account.primary_must_be_active` | 422 | Bank |
| `member_bank_account.last_active` | 422 | Hapus bank |
| `member_bank_account.in_use` | 422 | Ubah data transfer atau hapus bank saat penarikan/pencairan masih ditunggu |
| `resignation.not_found` | 404 | Resign |
| `resignation.already_resigned` | 400 | Resign |
| `resignation.pending_exists` | 400 | Resign |
| `resignation.number_conflict` | 422 | Resign |
| `resignation.create_failed` | 422 | Resign |
| `shu.not_found` | 404 | SHU |
| `notification.not_found` | 404 | Notifikasi |
| `payment_pin.*` | 422/423 | PIN pembayaran (lihat bagian PIN pembayaran) |
| `member_not_found` | 404 | Middleware `member.exists` |
| `validation_failed` | 422 | Form Request |
| `too_many_requests` | 429 | Throttle |

---

## Catatan client

1. Path relatif terhadap `/api/v1`.
2. Tanggal bisnis resign/SHU periode = `Y-m-d`; timestamp & `approved_at`/`paid_at`/`read_at` = ISO `Z`.
3. Profil anggota (update nama/foto/dll.) ada di [Auth](../auth/README.md), bukan di sini.
4. Branch error lewat `code`, bukan teks `message`.

---

## e-RAT (`/member/rat`)

Middleware: Sanctum + `phone.verified` + `member.exists` + `member.access`; mutasi + `throttle:transactions`. Hanya rapat yang sudah diumumkan dan mengundang anggota tersebut yang terlihat; selain itu **404** (`rat.not_found`).

### List / detail

`GET /member/rat/meetings` → `data.meetings[]` (paginated, `per_page` max 100): `id`, `title`, `meeting_type(_label)`, `fiscal_year`, `mode(_label)`, `scheduled_at`, `location`, `status(_label)`, `my_attendance`.

`GET /member/rat/meetings/{id}` menambah `online_url`, `quorum_percentage`, `documents` (flag tersedia), `materials[]` (tanpa isi), dan `agenda[]`. Hasil keputusan (`result`, `votes_*`) baru terisi setelah rapat berstatus `ratified`.

`my_attendance`: `rsvp` (`attending` \| `not_attending` \| `null`), `rsvp_at`, `status` (`invited` \| `present`), `attendance_mode`, `checked_in_at`.

### Bahan rapat

`GET /member/rat/meetings/{id}/materials/{materialId}` → `id`, `material_type`, `title`, `captured_at`, `payload` (laporan keuangan atau perhitungan SHU yang dibekukan saat rapat diumumkan).

### Dokumen laporan

`GET /member/rat/meetings/{id}/documents/{type}` dengan `type` = `board_report` (laporan pertanggungjawaban pengurus), `supervisor_report` (laporan pengawas), atau `work_plan` (rencana kerja dan RAPB). **200** mengembalikan berkas `application/pdf` (bukan JSON). Flag tersedia ada di `data.documents` pada detail rapat; bila berkas belum diunggah atau hilang **404** (`rat.document_not_found`).

### Konfirmasi hadir

`POST /member/rat/meetings/{id}/rsvp` body `{"attending": true}`. Hanya saat status `announced`.

### Check-in mandiri

`POST /member/rat/meetings/{id}/check-in` tanpa body. Hanya saat status `in_progress` dan mode `daring` atau `hibrida`; dicatat sebagai kehadiran daring. Rapat tatap muka dicek-in pengurus. Memanggil ulang tidak berefek.

### Voting

`POST /member/rat/meetings/{id}/agenda/{agendaId}/vote` body `{"choice": "for"}` (`for` \| `against` \| `abstain`). Syarat: rapat `in_progress`, saya sudah hadir (check-in), dan pengurus sudah membuka voting mata acara itu. Satu suara per mata acara; suara bersifat rahasia (server hanya mencatat bahwa saya sudah memilih, bukan pilihan saya) dan tidak dapat diubah. **200** → `data.has_voted: true`.

Status voting ada di `data.agenda[]` pada detail rapat: `voting_open` dan `has_voted` (milik saya sendiri). Hasil keputusan setelah rapat disahkan ada di `result`, `result_label`, `votes_for`, `votes_against`, `votes_abstain`.

Penolakan aturan → **422** dengan `code: rat.not_allowed`.
