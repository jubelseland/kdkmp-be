# Auth API

Autentikasi, registrasi, profil, verifikasi anggota, reset password (OTP), dan data lokasi/koperasi untuk form pendaftaran.

Fondasi kontrak: [overview](../_conventions/overview.md) · [error handling](../_conventions/error-handling.md) · [pagination](../_conventions/pagination.md) · [versioning](../_conventions/versioning.md)

## Base path

```text
/api/v1/auth
```

Alias legacy: `/api/auth` (deprecated).

## Alur pengguna (untuk frontend)

1. **Daftar, tiga layar:**
   1. Nomor HP → `register/send-otp`. Bila `auth.phone_registered`, arahkan ke login atau lupa password.
   2. Kode OTP dari WhatsApp → `register/verify-otp`. Simpan `registration_token`.
   3. Nama, password, koperasi → `register`. Di DIGIKOP tidak ada pilihan koperasi. Akun jadi dan langsung masuk.
2. **Belanja** bisa langsung, dengan harga umum.
3. **Ajukan keanggotaan** tanpa OTP lagi. Layar OTP (`phone/send-otp`, `phone/verify`) hanya untuk akun lama dengan `phone_verified = false`.
4. **Kirim form keanggotaan** (`verify-member`). Saran tampilan: 3 langkah (data diri, alamat, foto). Panggil `employment-options` dulu: bila `enabled`, tambahkan langkah data kepegawaian.
5. **Layar status** (`member-verification-status`):

| `membership_status` | Tampilan |
| --- | --- |
| `not_verified` | Ajakan "jadi anggota, dapat harga anggota" |
| `pending` | Menunggu persetujuan pengurus |
| `active` | Nomor anggota dan menu simpanan/pinjaman |
| `inactive` | Ditolak: tampilkan `rejection_reason` dan tombol ajukan ulang |
| `suspended` | Ditangguhkan: hanya lihat data dan bayar kewajiban |
| `resigned` | Sudah keluar: lihat riwayat, boleh ajukan ulang |

**Anggota lama** (diimpor pengurus dari Excel) jangan diarahkan ke daftar. Sediakan tombol "Aktifkan akun" yang membuka **lupa password** dengan nomor HP.

## Middleware

| Grup | Middleware |
| --- | --- |
| Login, register, forgot/verify/reset OTP | `throttle:auth` |
| OTP pendaftaran (`register/send-otp`, `register/verify-otp`) | `throttle:registration-otp` (15/menit dan 120/jam per IP) |
| Ubah profil, ajukan keanggotaan | `auth:sanctum` + `phone.verified` + `throttle:transactions` |
| Ganti email, nomor HP, password | `auth:sanctum` + `throttle:transactions` |
| Kirim dan verifikasi kode HP, logout, profil, status | `auth:sanctum` |
| Lokasi & koperasi | Publik (tanpa auth) |

## Daftar endpoint

| Method | Path | Auth | Keterangan |
| --- | --- | --- | --- |
| POST | `/auth/login` | ❌ | Login + Bearer token |
| POST | `/auth/register/send-otp` | ❌ | Daftar 1: kirim kode ke WhatsApp |
| POST | `/auth/register/verify-otp` | ❌ | Daftar 2: tukar kode dengan `registration_token` |
| POST | `/auth/register` | ❌ | Daftar 3: buat akun + Bearer token |
| POST | `/auth/logout` | ✅ | Cabut token saat ini |
| GET | `/auth/profile` | ✅ | Profil user |
| PUT | `/auth/profile` | ✅ | Ubah data anggota aktif (+ foto) |
| GET | `/auth/member-options` | ❌ | Pilihan pekerjaan dan pendidikan |
| GET | `/auth/employment-options` | ✅ | Pilihan status pegawai dan OPD (koperasi pegawai) |
| GET | `/auth/membership-terms` | ✅ | Syarat keanggotaan + nominal simpanan |
| PUT | `/auth/email` | ✅ | Ganti email |
| PUT | `/auth/phone` | ✅ | Ganti nomor HP: kirim kode ke nomor baru |
| POST | `/auth/phone/send-otp` | ✅ | Kirim kode verifikasi ke WhatsApp |
| POST | `/auth/phone/verify` | ✅ | Verifikasi nomor HP, atau simpan nomor baru |
| PUT | `/auth/password` | ✅ | Ganti password |
| POST | `/auth/forgot-password` | ❌ | Kirim OTP (email atau WhatsApp) |
| POST | `/auth/verify-otp` | ❌ | Cek OTP |
| POST | `/auth/reset-password` | ❌ | Set password baru dengan OTP |
| POST | `/auth/verify-member` | ✅ | Submit / ulang verifikasi anggota |
| GET | `/auth/member-verification-status` | ✅ | Status verifikasi |
| GET | `/auth/provinces` | ❌ | Provinsi |
| GET | `/auth/regencies` | ❌ | Kabupaten (`province_id`) |
| GET | `/auth/districts` | ❌ | Kecamatan (`regency_id`) |
| GET | `/auth/villages` | ❌ | Desa (`district_id`) |
| GET | `/auth/cooperatives` | ❌ | Daftar koperasi (paginated) |
| GET | `/auth/cooperative-location` | ❌ | Hierarki lokasi koperasi |

---

## Nomor HP, email, dan login

- **Login** `POST /auth/login`: `{ "login": "...", "password": "..." }`. `login` berisi email, nomor HP (`08…`, `62…`, `+62…`), atau nomor anggota (hanya anggota yang sudah disetujui). Kolom `email` lama masih diterima.
- **Daftar** `POST /auth/register`: `phone` wajib, unik, dan sudah diverifikasi lewat OTP; `email` opsional. Nomor disimpan dalam bentuk `62…`.
- **Profil** memuat `phone`; `email` bisa `null`.
- **Satu anggota, satu nomor:** bila akun punya nomor HP, data anggota selalu memakai nomor itu. `phone` di ubah profil dan pengajuan anggota hanya boleh sama dengan nomor akun; tampilkan sebagai baca saja, dengan tombol ke menu ganti nomor.
- **Ganti nomor**, dua langkah:
  1. `PUT /auth/phone` `{ "phone": "...", "current_password": "..." }` → kode dikirim ke nomor **baru**. `data.phone` masih nomor lama, `data.pending_phone` nomor baru.
  2. `POST /auth/phone/verify` `{ "token": "123456" }` → nomor baru tersimpan dan terverifikasi.

  Selama kode belum benar, nomor lama tetap berlaku untuk login. Kirim ulang atau salah ketik nomor: ulangi langkah 1 (jeda 60 detik). `422 auth.phone_registered` bila nomor baru keburu dipakai akun lain.
- **Lupa password** `forgot-password`, `verify-otp`, `reset-password`: kirim `login` (email atau nomor HP). Nomor HP menerima OTP lewat WhatsApp. Balasan `forgot-password` sama untuk akun yang tidak terdaftar, berisi `data.email` atau `data.phone`. OTP hangus setelah 5 kali salah; paling banyak 3 kiriman per 15 menit.
- Endpoint publik auth dibatasi 5 percobaan per menit, per IP **dan** per identitas (`429`).

## Verifikasi nomor HP (wajib untuk keanggotaan dan keuangan)

- Pendaftar baru sudah terverifikasi sejak akunnya dibuat. Bagian ini untuk akun lama.
- Profil dan hasil login memuat `phone_verified`.
- Minta kode ke nomor akun saat ini dengan `POST /auth/phone/send-otp`.
- `POST /auth/phone/verify`: `{ "token": "123456" }`. Kode berlaku 10 menit, hangus setelah 5 kali salah.
- Kirim ulang: jeda 60 detik, paling banyak 5 kali per jam (`429 too_many_requests`).
- Tanpa verifikasi tetap bisa: belanja (toko, produk, keranjang, alamat, pesanan), notifikasi, dan melihat profil.
- Wajib terverifikasi (`403 auth.phone_unverified`): ajukan keanggotaan, ubah profil anggota, simpanan, pinjaman, penarikan, rekening bank, SHU, program, laporan, pengunduran diri, dan kurir. Minta OTP saat pengguna masuk ke fitur itu.
- Akun tanpa nomor (`phone: null`) memakai alur ganti nomor (`PUT /auth/phone`) (`422 auth.phone_missing` bila langsung minta kode).

## Masa berlaku token

Token berlaku **30 hari** sejak login atau daftar. Setelah itu response `401`; aplikasi harus mengarahkan ke halaman login.

## Akses menurut status keanggotaan

| `membership_status` | Simpanan, pinjaman, tabungan program, SHU, pengunduran diri | Belanja |
| --- | --- | --- |
| `active` | Semua | Bisa |
| `suspended` | `GET`, dan bayar kewajiban (tagihan wajib, angsuran, setoran program) | Bisa |
| `resigned` | Hanya `GET` | Bisa |
| `pending`, `inactive` | Tidak bisa | Bisa |

Ditolak dengan `403`: `member.not_active` atau `member.suspended`.

Belanja juga terbuka bagi akun yang belum mengajukan keanggotaan. Harga anggota hanya untuk `active`; selainnya pesanan dicatat sebagai pelanggan umum.

---

## Resource: User

```json
{
  "id": 1,
  "name": "Budi Santoso",
  "email": null,
  "phone": "6281234567890",
  "phone_verified": false,
  "email_verified_at": null,
  "cooperative": { "id": 1, "name": "Koperasi Sejahtera", "code": null },
  "roles": [],
  "member": {},
  "created_at": "2026-07-01T10:00:00.000000Z",
  "updated_at": "2026-07-01T10:00:00.000000Z"
}
```

`member` hanya muncul jika relasi di-load (login/profile/update). Tanggal anggota memakai `Y-m-d`; timestamp ISO UTC `Z`.

---

## 1. Login

`POST /api/v1/auth/login`

```json
{ "login": "081234567890", "password": "PasswordRahasia123!" }
```

**200**

```json
{
  "success": true,
  "message": "Login berhasil",
  "data": {
    "user": { "id": 1, "name": "John Doe", "email": "john@example.com", "cooperative": {}, "roles": [] },
    "access_token": "1|...",
    "token_type": "Bearer"
  }
}
```

| HTTP | `code` |
| --- | --- |
| 401 | `auth.invalid_credentials` |
| 403 | `auth.account_rejected` |
| 422 | `validation_failed` |

---

## 2. Register

### 2a. Kirim kode

`POST /api/v1/auth/register/send-otp`

```json
{ "phone": "081234567890" }
```

**200** — `data.phone` = nomor dalam bentuk `62…`. Kirim ulang: jeda 60 detik, paling banyak 5 kali per jam.

| HTTP | `code` |
| --- | --- |
| 422 | `auth.phone_registered` |
| 422 | `validation_failed` |
| 429 | `too_many_requests` |
| 500 | `server_error` (WhatsApp gagal, boleh langsung coba lagi) |

### 2b. Verifikasi kode

`POST /api/v1/auth/register/verify-otp`

```json
{ "phone": "081234567890", "token": "123456" }
```

**200** — `data.registration_token`, berlaku **30 menit** untuk nomor itu. Kode berlaku 10 menit, hangus setelah 5 kali salah.

| HTTP | `code` |
| --- | --- |
| 422 | `auth.otp_invalid` |
| 422 | `auth.reset_token_expired` |
| 422 | `validation_failed` |

### 2c. Buat akun

`POST /api/v1/auth/register`

```json
{
  "name": "Anggota Baru",
  "phone": "081234567890",
  "email": "baru@example.com",
  "password": "PasswordBaru123!",
  "password_confirmation": "PasswordBaru123!",
  "cooperative_id": 1,
  "registration_token": "..."
}
```

**DIGIKOP:** `cooperative_id` tidak perlu dikirim. Server mengisinya dari `REGISTRATION_COOPERATIVE_ID` dan mengabaikan nilai dari aplikasi, jadi jangan tampilkan layar pilih koperasi.

`email` boleh dikosongkan. `phone` dan `email` harus belum terdaftar. `phone` harus sama dengan nomor yang diverifikasi; selain itu atau bila sudah lewat 30 menit: `422 auth.registration_token_invalid`, ulangi dari 2a. Isian lain yang salah tidak menghanguskan `registration_token`.

Di server dengan `AUTH_PHONE_VERIFICATION=false`, `registration_token` boleh tidak dikirim.

**201**, pesan `Pendaftaran berhasil`. `data` = User resource ditambah token, jadi pengguna langsung masuk:

```json
{ "data": { "id": 1, "name": "Anggota Baru", "phone": "6281234567890", "phone_verified": true, "access_token": "1|...", "token_type": "Bearer" } }
```

---

## 3. Logout

`POST /api/v1/auth/logout`  
Header: `Authorization: Bearer {token}`

**200** — tanpa `data`. Pesan: `Logout berhasil`.

---

## 4. Profil

`GET /api/v1/auth/profile`

**200** — `data` = User resource (+ `member` jika ada).

Di koperasi pegawai, `member.employment` berisi `status`, `status_label`, `agency` (`id`, `name`), `nip`, `grade`, dan `service_end_date`; `null` bila belum diisi. Di koperasi lain kolom ini tidak ada. Respons login tidak memuatnya; ambil dari profil. Hanya bisa dibaca: perubahan dilakukan pengurus.

---

## 5. Update profil

`PUT /api/v1/auth/profile`  
`Content-Type: multipart/form-data` (disarankan jika upload foto)

`phone` mengikuti akun: nilai lain ditolak dengan `422 auth.phone_locked`.

Field opsional: `full_name`, `birth_place`, `birth_date`, `gender` (`male`\|`female`), `address`, `phone`, `occupation`, `education`, `monthly_income`, `emergency_contact_name`, `emergency_contact_phone`, `profile_photo` (jpeg/png/jpg, max 5MB).

`occupation` dan `education` harus salah satu pilihan dari `GET /auth/member-options` (kirim `value`; `label` juga diterima). Yang disimpan dan dikembalikan selalu `value`; nilai lain ditolak `422 validation_failed`.

| HTTP | `code` |
| --- | --- |
| 403 | `auth.phone_unverified` |
| 404 | `auth.member_not_found` |
| 403 | `auth.member_not_active` |
| 422 | `auth.identity_locked` |
| 422 | `validation_failed` |

Hanya untuk anggota `active`. `full_name`, `gender`, dan `birth_date` yang sudah terisi **tidak bisa diubah** (tampilkan sebagai baca saja); mengirim nilai yang sama tidak masalah. Yang masih kosong boleh diisi. `birth_date` harus sebelum hari ini.

---

## 6. Update email

`PUT /api/v1/auth/email`

```json
{ "email": "baru@example.com", "current_password": "PasswordLama123!" }
```

`current_password` wajib.

| HTTP | `code` |
| --- | --- |
| 422 | `auth.current_password_invalid` |
| 422 | `auth.email_unchanged` |
| 422 | `validation_failed` (unique, format, …) |

Email baru mereset `email_verified_at`.

---

## 7. Update password

`PUT /api/v1/auth/password`

```json
{
  "current_password": "PasswordLama123!",
  "password": "PasswordBaru123!",
  "password_confirmation": "PasswordBaru123!"
}
```

| HTTP | `code` |
| --- | --- |
| 422 | `auth.current_password_invalid` |
| 422 | `auth.password_unchanged` |
| 422 | `validation_failed` |

Setelah berhasil, token di perangkat lain dicabut; token yang dipakai untuk request ini tetap berlaku.

---

## 8. Lupa password (OTP)

Alur: `forgot-password` → terima OTP di email atau WhatsApp → `verify-otp` → `reset-password`.

### 8a. Request OTP

`POST /api/v1/auth/forgot-password`

```json
{ "login": "081234567890" }
```

`login` = email atau nomor HP.

**200**

```json
{
  "success": true,
  "message": "Kode OTP telah dikirim ke WhatsApp Anda. Kode berlaku selama 60 menit.",
  "data": { "phone": "081234567890" }
}
```

Balasannya sama untuk akun yang tidak terdaftar.

### 8b. Verifikasi OTP

`POST /api/v1/auth/verify-otp`

```json
{ "login": "081234567890", "token": "123456" }
```

**200** — pesan `Kode OTP valid` (tanpa `data` wajib).

| HTTP | `code` |
| --- | --- |
| 422 | `auth.reset_token_invalid` |
| 422 | `auth.reset_token_expired` |
| 422 | `auth.otp_invalid` |
| 422 | `validation_failed` |

### 8c. Reset password

`POST /api/v1/auth/reset-password`

```json
{
  "login": "081234567890",
  "token": "123456",
  "password": "PasswordBaru123!",
  "password_confirmation": "PasswordBaru123!"
}
```

Password minimal 8 karakter.

**200** — OTP sekali pakai (token dihapus setelah sukses). Reset lewat WhatsApp sekaligus menandai nomor terverifikasi.  
Code error sama seperti verify-otp bila token bermasalah.

---

## 9. Verifikasi anggota

`POST /api/v1/auth/verify-member`  
`multipart/form-data`

| Field | Wajib | Keterangan |
| --- | --- | --- |
| `nik` | ✅ | 16 digit angka, unik per koperasi |
| `full_name` | ✅ | |
| `gender` | ✅ | `male` \| `female` |
| `address` | ✅ | |
| `phone` | ❌ | Sebaiknya tidak dikirim: memakai nomor akun. Bila akun sudah punya nomor, nilai lain ditolak `422 validation_failed`. Hanya akun tanpa nomor yang mengisinya (nomor HP Indonesia) |
| `birth_place` | ✅ | |
| `birth_date` | ✅ | sebelum hari ini |
| `ktp_photo` | ✅ | jpeg/png/jpg max 5MB |
| `selfie_photo` | ✅ | jpeg/png/jpg max 5MB |
| `profile_photo` | ❌ | |
| `terms_version` | ❌ (akan diwajibkan) | `version` dari `GET /auth/membership-terms` yang disetujui pengguna; versi lama ditolak `422` |
| `occupation`, `education` | ❌ | Pilihan dari `GET /auth/member-options` |
| `monthly_income`, `emergency_contact_*` | ❌ | |
| `employment_status` | Koperasi pegawai | `pns`, `pppk`, `non_asn`, atau `retired` |
| `agency_id` | Koperasi pegawai | OPD dari `GET /auth/employment-options`; opsional untuk `retired` |
| `nip` | `pns` dan `pppk` | 18 angka, boleh dengan spasi; unik per koperasi |
| `grade` | ❌ | Golongan sesuai statusnya |
| `service_end_date` | ❌ | Tanggal pensiun atau akhir kontrak, `YYYY-MM-DD` |

### Data kepegawaian (koperasi pegawai)

`GET /api/v1/auth/employment-options`, panggil sebelum menampilkan form:

```json
{
  "success": true,
  "data": {
    "enabled": true,
    "statuses": [
      {
        "value": "pns",
        "label": "PNS",
        "requires_nip": true,
        "requires_agency": true,
        "grades": ["I/a", "I/b"],
        "service_end_date_label": "Tanggal Pensiun"
      }
    ],
    "agencies": [{ "id": 1, "name": "Dinas Pendidikan", "code": "DINDIK" }]
  }
}
```

- `enabled: false`: sembunyikan bagian kepegawaian. Kolomnya diabaikan bila tetap dikirim.
- `enabled: true`: `employment_status` wajib. Ikuti `requires_nip`, `requires_agency`, dan `grades` dari status yang dipilih. Bila `grades` kosong, sembunyikan golongan.

**200** — `data` = Member resource. Status menunggu approval admin.  
`GET /api/v1/auth/membership-terms` mengembalikan `version`, `is_draft`, `title`, `sections[]` (`title`, `points[]`), dan `savings` (`pokok`, `wajib`; `null` = koperasi belum mengatur nominalnya).

Bila ditolak, `GET /auth/member-verification-status` memuat `member.rejection_reason` dan `member.rejected_at`.

Wajib nomor HP terverifikasi (`403 auth.phone_unverified`).

Anggota `inactive` (ditolak) dan `resigned` boleh submit ulang dengan data yang sama. Anggota `suspended` tidak bisa. `birth_date` harus sebelum hari ini.

| HTTP | `code` |
| --- | --- |
| 400 | `auth.member_verification_pending` |
| 400 | `auth.member_already_active` |
| 403 | `auth.member_suspended` |
| 422 | `auth.nik_unavailable` |
| 422 | `auth.upload_failed` |
| 404 | `auth.cooperative_not_found` |
| 409 | `auth.member_number_conflict` |
| 422 | `validation_failed` |

### Membuka foto KTP dan selfie

`ktp_photo`, `selfie_photo`, dan `documents[].file_path` dibuka lewat `GET /media/{file_path}` **dengan header** `Authorization: Bearer {token}`. Hanya pemilik dan pengurus koperasinya yang bisa; selainnya `404`.

### Status verifikasi

`GET /api/v1/auth/member-verification-status`

Belum verify:

```json
{
  "success": true,
  "data": {
    "membership_status": "not_verified",
    "message": "Belum melakukan verifikasi anggota"
  }
}
```

Sudah ada member: `membership_status` + ringkasan `member` (termasuk `documents`).

---

## 10. Lokasi & koperasi

### Cascading lokasi

| Endpoint | Query wajib |
| --- | --- |
| `GET /auth/provinces` | — |
| `GET /auth/regencies` | `province_id` |
| `GET /auth/districts` | `regency_id` |
| `GET /auth/villages` | `district_id` |

Respons: `{ "success": true, "data": [ ... ] }` (koleksi lokasi).

### Daftar koperasi (paginated)

`GET /api/v1/auth/cooperatives`

| Query | Keterangan |
| --- | --- |
| `type` | `kdkmp` (default) atau `umum` |
| `village_id` | Wajib jika `type=kdkmp` |
| `search` | Opsional, max 100 |
| `page`, `per_page` | Pagination (`per_page` max 100, default 15) |

Envelope memakai `meta.pagination` + `links` — lihat [pagination](../_conventions/pagination.md).  
`data.cooperatives` = koleksi list resource.

### Lokasi satu koperasi

`GET /api/v1/auth/cooperative-location?cooperative_id=1`

| HTTP | `code` |
| --- | --- |
| 404 | `cooperative.not_found` |

---

## Di panel admin

- **Nomor anggota**: kolom No. Telepon anggota yang punya akun adalah nomor login. Mengubahnya mengganti nomor login dan membuatnya perlu diverifikasi ulang.
- **Pengajuan anggota**: pengurus menyetujui atau menolak; penolakan wajib punya alasan yang terlihat oleh pemohon.
- **Impor Excel**: kolom password boleh kosong (sandi dibuat acak, anggota membuat sandinya lewat lupa password). Impor ulang hanya memperbarui data, tidak mengubah status. Baris dengan email milik akun lain ditolak.
- **Menolak akun** (daftar pengguna): akun tidak bisa login dan tokennya dicabut. Aksi Setujui memulihkannya.

---

## Ringkasan `code` Auth

| `code` | HTTP | Kapan |
| --- | --- | --- |
| `auth.invalid_credentials` | 401 | Login gagal |
| `auth.account_rejected` | 403 | Akun ditolak admin |
| `auth.identity_locked` | 422 | Ubah profil anggota aktif: nama, jenis kelamin, tanggal lahir terkunci |
| `auth.phone_unverified` | 403 | Fitur keanggotaan/keuangan butuh verifikasi nomor HP |
| `auth.phone_registered` | 422 | Daftar atau ganti ke nomor yang sudah punya akun |
| `auth.registration_token_invalid` | 422 | Bukti verifikasi daftar salah, beda nomor, atau lewat 30 menit |
| `auth.phone_locked` | 422 | Ubah profil dengan nomor selain nomor akun |
| `auth.phone_missing` | 422 | Akun belum punya nomor HP |
| `auth.phone_already_verified` | 422 | Minta kode padahal sudah terverifikasi |
| `auth.member_suspended` | 403 | Anggota ditangguhkan tidak bisa mengajukan ulang |
| `auth.nik_unavailable` | 422 | NIK sudah dipakai |
| `auth.upload_failed` | 422 | Unggah foto gagal |
| `auth.unauthenticated` | 401 | Sesi tidak valid (domain) |
| `auth.user_not_found` | 404 | User tidak ada |
| `auth.member_not_found` | 404 | Belum punya data anggota |
| `auth.member_not_active` | 403 | Update profil ditolak karena status |
| `auth.email_unchanged` | 422 | Email sama |
| `auth.current_password_invalid` | 422 | Password lama salah |
| `auth.password_unchanged` | 422 | Password baru sama |
| `auth.cooperative_not_found` | 404 | Koperasi tidak ada (verify) |
| `cooperative.not_found` | 404 | Lokasi koperasi |
| `auth.member_verification_pending` | 400 | Sudah pending review |
| `auth.member_already_active` | 400 | Sudah anggota aktif |
| `auth.member_number_conflict` | 409 | Race generate nomor anggota |
| `auth.reset_token_invalid` | 422 | Token/OTP tidak ada / tidak cocok |
| `auth.reset_token_expired` | 422 | OTP > 60 menit |
| `auth.otp_invalid` | 422 | OTP salah |
| `validation_failed` | 422 | Form Request |
| `too_many_requests` | 429 | Throttle auth/transactions |

---

## Catatan client

1. Simpan `access_token`; kirim di semua endpoint ✅.
2. Branch error lewat `code`, bukan teks `message`.
3. Multipart PUT profil: server sudah mengurai field teks dari body mentah.
4. OTP lupa password berlaku 60 menit dan **sekali pakai**; kode verifikasi nomor HP berlaku 10 menit (`auth.reset_token_expired` bila lewat, `auth.otp_invalid` bila salah).
5. Integrasi baru pakai `/api/v1`; legacy `/api` deprecated.
