# 📝 Changelog

Semua perubahan penting pada dokumentasi API akan didokumentasikan di file ini.

Format berdasarkan [Keep a Changelog](https://keepachangelog.com/en/1.0.0/),
dan project ini mengikuti [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

-   **Konsinyasi langsung aktif** — semua koperasi, termasuk yang baru, bisa memakai konsinyasi tanpa dinyalakan super admin. Tombol *Nyalakan/Matikan Konsinyasi* di *Data Koperasi* dihapus. Tidak ada perubahan endpoint. Butuh `php artisan migrate`.
-   **Uang Virtual Account setelah setoran ditolak** — pembayaran yang masuk setelah setorannya ditolak atau dibatalkan kini tampil di *Pembayaran Perlu Ditinjau* milik koperasinya. Sebelumnya hanya terlihat di panel Ops, yang tidak bisa menindaklanjutinya. Pembayaran lama yang tersembunyi ikut muncul. Tidak ada perubahan endpoint. Butuh `php artisan migrate`.
-   **Memindahkan pengguna ke koperasi lain** — perannya kini ikut pindah saat koperasi atau jenis akunnya diubah di menu *Pengguna*. Sebelumnya ia ditolak masuk ke panel barunya sampai akunnya disimpan sekali lagi. Tidak ada perubahan endpoint maupun migrasi.
-   **Pendaftaran di server satu koperasi** — bila `REGISTRATION_COOPERATIVE_ID` diisi (DIGIKOP), `POST /auth/register` tidak memerlukan `cooperative_id` dan mengabaikan nilai yang dikirim. Kosong: perilaku lama, pendaftar memilih koperasi.
-   **Koperasi pegawai: OPD dan data kepegawaian** — koperasi umum bisa memakai *Fitur Pegawai* (mati secara bawaan, dinyalakan tim ops per koperasi): menu *Data OPD*, serta status pegawai, NIP, OPD, golongan, dan tanggal pensiun di data anggota. Endpoint baru `GET /auth/employment-options`; `POST /auth/verify-member` menerima `employment_status`, `agency_id`, `nip`, `grade`, dan `service_end_date`; profil anggota memuat `employment`. Koperasi lain tidak berubah. Butuh `php artisan migrate` dan `php artisan db:seed --class=AgencyPermissionSeeder`. Lihat [`api/auth/README.md`](./api/auth/README.md).
-   **Penitipan barang** — daftar barang menampilkan 3 barang dahulu, dimulai dari yang terakhir dititipkan. Barang lainnya dibuka dengan tombol *Tampilkan … barang lainnya*. Tidak ada perubahan endpoint maupun migrasi.
-   **Pembayaran penitip** — setelah penitip dibayar, barang returnya otomatis tercatat sudah diambil. Tulisan *Sudah dibayar* hilang begitu pesannya ditutup. Tidak ada perubahan endpoint maupun migrasi.
-   **Halaman penitip** — *Penitipan barang* menjadi langkah pertama, pesan berhasil bisa ditutup, dan supplier perorangan bisa diberi email (boleh kosong). Tidak ada perubahan endpoint maupun migrasi.
-   **Satuan barang titipan** — pilihannya menjadi Pcs, Pack, Pasang, Set, Lembar, Kg, Gram, Liter, Meter, dan Roll. Memilih Kg otomatis menjadikannya barang timbangan. Barang yang sudah terdaftar tidak berubah. Tidak ada perubahan endpoint maupun migrasi.
-   **Kasir: bayar dengan keyboard** — di jendela Pembayaran (online dan offline), panah bawah memilih nominal uang, Enter mengisinya, dan Enter sekali lagi membayar. Tidak ada perubahan endpoint maupun migrasi.
-   **Konsinyasi: satu halaman per penitip** — menu Konsinyasi diringkas menjadi *Penitip*, *Riwayat*, dan *Laporan*. Titip barang, hitung sisa, dan bayar dikerjakan berurutan di halaman penitip; tugas hari ini tampil di atas daftar penitip. Barang yang dititipkan pada hari terakhir periode kini dihitung di periode berikutnya. Bagian koperasi terisi otomatis 20% dari bagian penitip dan boleh diubah. Kerajinan tidak lagi ditanya tanggal kedaluwarsa. Jurnal dan izin tidak berubah. Tidak ada perubahan endpoint maupun migrasi.
-   **Ekspor dan templat produk** — ekspor Excel memuat stok tiap satuan lain (misalnya dus), dan templat impor berisi beberapa contoh barang.
-   **Revisi konsinyasi** — penitip kini *Supplier* (perorangan atau badan usaha, anggota atau bukan) dengan tanda *Anggota*/*Bukan anggota*; barang titipan didaftarkan di menu *Produk* bagian *Barang Titipan*; bagi hasil cukup mengisi dua dari harga jual, bagian penitip, dan bagian koperasi *Bagian penitip*; menu *Titipan Anggota* berganti nama menjadi *Konsinyasi*. Izin peran bawaan dipasang oleh migrasi. Butuh `php artisan migrate`. Tidak ada perubahan endpoint.
-   **Asal jurnal** — daftar dan rincian jurnal menampilkan nomor dokumen asal beserta tautannya.
-   **Templat impor produk** — ditambah lembar *Satuan Lain* dan *Harga Grosir* serta kolom berat, kedaluwarsa, deskripsi, resep, unggulan, status, dan kode produk nasional. Berkas dari templat lama tetap bisa diimpor.
-   **Titipan anggota (konsinyasi) di kasir toko** — menu baru *Titipan Anggota* di panel: daftar barang dan bagi hasil, titip masuk dengan nota dan label barcode, hitung sisa, Retur Konsinyasi, pembayaran penitip, dan laporan. Kasir (online dan offline) menjual barang titipan dan barang timbangan. Retur sebagian barang dari satu struk kini bisa untuk struk yang memuat titipan. Tidak ada perubahan endpoint; barang titipan tidak tampil di `/products`. Mati secara bawaan, dinyalakan per koperasi. Butuh `php artisan migrate` dan `php artisan db:seed --class=ConsignmentPermissionSeeder`. Lihat [`product/titipan-anggota.md`](./product/titipan-anggota.md).
-   **Pemulihan transaksi kasir dan jurnal diskon penuh** — transaksi yang dipulihkan massal saat stoknya sudah tidak cukup kini tetap terhapus; sebelumnya transaksinya aktif lagi tanpa mengurangi stok dan tanpa jurnal. Penjualan dengan diskon 100% kini tetap membukukan HPP; sebelumnya jurnalnya gagal. Tidak ada perubahan endpoint.
-   **Kasir offline: transaksi tidak lagi macet saat database sibuk** — `POST /pos/offline-transactions` yang bertabrakan dengan perubahan lain kini diulang otomatis, dan bila tetap gagal dibalas `500` supaya perangkat mengirim lagi. Sebelumnya dibalas `422`, sehingga perangkat berhenti mengirimnya.
-   **Retur dan pembatalan tidak lagi tersimpan sebagian** — bila pembuatan jurnal otomatis bertabrakan dengan perubahan lain di tengah transaksi database, seluruh prosesnya kini diulang atau dibatalkan. Sebelumnya galat itu ditelan, sehingga sebagian perubahan bisa hilang dan sebagian lagi tersimpan.
-   **Produk favorit marketplace** — endpoint baru `GET /favorites`, `POST /favorites` (`product_id`), dan `DELETE /favorites/{productId}` untuk menyimpan produk favorit per akun (anggota maupun pelanggan umum). Respons produk (`/products`, `/products/{id|slug}`, `/stores/{id}/products`) kini memuat `is_favorited` (boolean). Butuh `php artisan migrate`. Lihat [`api/marketplace/README.md`](./api/marketplace/README.md).
-   **Penanda teknis jurnal tidak lagi bocor ke client** — `description` transaksi simpanan di `/savings/transactions` (list, detail, terbaru, tagihan) dan `/reports/transactions` tidak lagi memuat `[MEMBER_CREDIT_OFFSET]`, `[SHU_PAYOUT]`, atau `[SAVING_BALANCE_PAYMENT]`. Data di database tidak berubah.
-   **Pemulihan belanja berbayar saldo simpanan** — pesanan marketplace yang dihapus lalu dipulihkan, serta transaksi POS yang diretur/dibatalkan lalu diaktifkan lagi atau dihapus lalu dipulihkan, kini memotong ulang rekening asal. Bila saldo anggota yang bisa dipakai tidak cukup, perubahan ditolak (`saving_balance.insufficient`, "Tidak bisa diaktifkan kembali") dan datanya tidak berubah.
-   **Bayar di kasir POS dengan saldo simpanan** — kasir online menampilkan metode saldo simpanan bila anggota dipilih dan punya rekening yang bisa dipakai. Anggota mengetik PIN-nya sendiri di modal pembayaran (PIN tidak disimpan di komponen), satu rekening dipotong dalam transaksi yang sama dengan penjualan, dan saldo kembali otomatis saat transaksi diretur, dibatalkan, atau dihapus. Jurnal POS mendebit akun simpanan, bukan kas, dan penjualannya tidak dihitung sebagai uang di laci. Tidak tersedia di kasir offline. Metode dapat dibatasi lewat `allowed_transaction_types` (`pos` / `marketplace`).
-   **Bayar pesanan marketplace dengan saldo simpanan** — `POST /orders/checkout` menerima `payment_pin` dan `saving_account_id` bila `payment_method_id` adalah metode saldo simpanan. Satu rekening dipotong untuk seluruh pesanan checkout, pesanan langsung `confirmed`, dan saldo kembali otomatis bila pesanan batal atau ditolak. Jurnal penjualan mendebit akun simpanan, bukan kas. `payment_pin` tidak ikut sidik jari `Idempotency-Key`. Lihat [`api/marketplace/README.md`](./api/marketplace/README.md).
-   **Fondasi pembayaran dengan saldo simpanan** — tabel `saving_balance_payments` dan `SavingBalancePaymentService` (potong saldo, kembalikan saldo idempotent) untuk dipakai checkout marketplace dan POS di tahap berikutnya. Belum ada endpoint yang memakainya. Transaksi simpanannya bertanda `[SAVING_BALANCE_PAYMENT]` sehingga tidak dijurnal sebagai penarikan/setoran kas. Perbaikan: potong simpanan kredit anggota tidak lagi memicu notifikasi "Jurnal gagal dibuat" yang keliru. Butuh `php artisan migrate`.
-   **Reset PIN pembayaran** — `POST /member/payment-pin/reset/send-otp` dan `POST /member/payment-pin/reset` untuk mengatur PIN baru dengan kode WhatsApp saat lupa PIN atau PIN terkunci. Panel admin anggota mendapat aksi *Buka Kunci PIN* dan *Reset PIN Pembayaran*. Lihat [`api/member/README.md`](./api/member/README.md).
-   **PIN pembayaran anggota** — endpoint baru `GET`/`POST`/`PUT /member/payment-pin` untuk melihat status, mengatur (perlu password akun), dan mengubah PIN 6 angka. 5 kali salah mengunci 30 menit (`423 payment_pin.locked`). PIN dipakai untuk pembayaran dengan saldo simpanan di tahap berikutnya. Butuh `php artisan migrate`. Lihat [`api/member/README.md`](./api/member/README.md).
-   **Saldo simpanan yang bisa dipakai membayar** — endpoint baru `GET /savings/usable-balance` menampilkan rekening yang boleh dipakai menurut metode pembayaran "Saldo simpanan" koperasi, lengkap dengan saldo yang tertahan penarikan dan saldo yang bisa dipakai. Hanya membaca: pembayaran dengan saldo belum tersedia di checkout atau kasir. Metode "Saldo simpanan anggota" kini bisa dibuat di panel admin (butuh `php artisan migrate`). Lihat [`api/savings/README.md`](./api/savings/README.md).
-   **Riwayat belanja kasir toko** — endpoint baru `GET /pos-purchases` dan `GET /pos-purchases/{id}` untuk belanja anggota di kasir (offline), lengkap dengan item, status piutang, dan filter `status`/tanggal. Hanya belanja atas nama anggota; transaksi `cancelled` tidak tampil. Lihat [`api/marketplace/README.md`](./api/marketplace/README.md).
-   **Riwayat transaksi lebih lengkap** (periksa client) — `GET /reports/transactions` kini memuat `loan_disbursement` (pencairan pinjaman, lewat `type=loans`), `program` (`type=programs`), dan `shu` (`type=shu`, hanya yang sudah dibayar). Klien yang memetakan nilai `type` secara ketat perlu menambahkan ketiganya; `reference_number` SHU bisa `null`. Lihat [`api/report/README.md`](./api/report/README.md).
-   **Pinjaman: jumlah disetujui bisa dikoreksi** (periksa client) — `requested_amount` ditambahkan di daftar dan detail `/loans` (jumlah ajuan asli); `amount` menjadi jumlah yang berlaku setelah persetujuan, dan `admin_fee`, `provision_fee`, `other_fee`, `total_loan_amount` ikut dihitung ulang. Butuh `php artisan migrate`.
-   **Pinjaman: biaya administrasi bisa persen** (periksa client) — `loan-types` dan estimasi memuat `admin_fee_type` (`nominal` \| `percentage`). Untuk `percentage`, `admin_fee` pada jenis pinjaman adalah persen, bukan Rupiah; nominal sebenarnya ada di `loan_details.admin_fee` pada estimasi. Butuh `php artisan migrate`.
-   **Pinjaman: tenor dan plafon per jenis, tagihan berjalan, aturan pembayaran** (periksa client) — `loan-types` memuat `min_term_months`, `max_term_months`, `max_savings_multiplier`; jadwal memuat `amount_due` (angsuran + sisa denda), `paid_amount`, `remaining_amount`; pembayaran harus sama dengan `amount_due` dan berurutan. Kode baru: `400 loan.term_out_of_range`, `400 loan.exceeds_savings_limit`, `422 loan.previous_installment_unpaid`, `422 loan.payment_pending_exists`, `422 loan.schedule_already_paid`, `422 loan.payment_amount_mismatch`. `loan.amount_out_of_range` ternyata `400` (dokumentasi lama menulis 422). Status pinjaman `defaulted` (macet) kini dipakai. Lihat [`api/loan/README.md`](./api/loan/README.md).

-   **Penarikan tunai tanpa rekening bank** (periksa client) — `POST /savings/withdrawals` menerima `disbursement_method`; dengan `cash`, `member_bank_account_id` tidak wajib. `member_bank_account` pada respons bisa `null`. Butuh `php artisan migrate`.
-   **Simpanan** (periksa client) — `transaction_type` baru `jasa` (uang masuk); penarikan memperhitungkan penarikan yang belum selesai dan menolak jenis yang tidak bisa ditarik (`422 saving.not_withdrawable`); penarikan `approved` masih bisa menjadi `rejected`; total ringkasan tagihan kini mencakup semua halaman; tagihan otomatis terbit tiap tanggal 1. Butuh `php artisan migrate` dan penjadwal aktif. Lihat [`api/savings/README.md`](./api/savings/README.md).
-   **Satu anggota, satu nomor HP** (perubahan API yang memutus kompatibilitas) — data anggota yang punya akun mengikuti nomor login. `phone` lain di ubah profil (`422 auth.phone_locked`) dan pengajuan anggota ditolak; pengurus yang mengubah nomor di panel mengubah nomor login. Nomor anggota yang punya akun kini berbentuk `62…`. Samakan data lama: `php artisan members:sync-phones` (lihat jumlahnya), lalu `--apply`.
-   **Ganti nomor HP diverifikasi sebelum disimpan** (perubahan API yang memutus kompatibilitas) — `PUT /auth/phone` mengirim kode ke nomor baru dan membalas `pending_phone`; nomor baru tersimpan setelah `POST /auth/phone/verify`. Dengan `AUTH_PHONE_VERIFICATION=false`, nomor langsung tersimpan seperti sebelumnya.
-   **Nomor HP diverifikasi sebelum akun dibuat** (perubahan API yang memutus kompatibilitas) — `POST /auth/register/send-otp` → `POST /auth/register/verify-otp` → `POST /auth/register` dengan `registration_token`. Nomor yang sudah terdaftar mendapat `422 auth.phone_registered`. `AUTH_PHONE_VERIFICATION=false` tetap membolehkan daftar tanpa kode sampai aplikasi mobile siap.
-   **Pengajuan anggota lebih lengkap** — `birth_place` dan `birth_date` kini wajib di `POST /auth/verify-member`; `phone` boleh dikosongkan (memakai nomor akun) dan divalidasi sebagai nomor HP.
-   **Foto KTP dan selfie tidak lagi terbuka untuk umum** — `/media/members/documents/*` dan `/media/couriers/ktp/*` hanya untuk pemilik atau pengurus koperasinya (sesi panel atau Bearer token), tanpa cache publik. Aplikasi mobile harus mengirim header `Authorization` saat memuat gambar ini.
-   **Daftar langsung masuk** — `POST /auth/register` kini menyertakan `access_token` dan `token_type`.
-   **Verifikasi nomor HP hanya untuk keanggotaan, keuangan, dan kurir** — belanja dan profil terbuka tanpa OTP.
-   **Impor anggota diamankan** — tidak ada lagi sandi bawaan (acak bila kolom sandi kosong); impor ulang tidak mengubah status, akun, atau menghapus data lama; akun hanya ditautkan bila satu koperasi dan belum dipakai. Akun hasil impor lama yang masih memakai sandi bawaan perlu direset.
-   **Identitas anggota aktif terkunci** — nama, jenis kelamin, dan tanggal lahir tidak bisa diubah lewat profil (`422 auth.identity_locked`).
-   **Akun yang ditolak diblokir** — tidak bisa login dan tokennya dicabut; bisa dipulihkan lewat aksi Setujui di daftar pengguna.
-   **Rekening dikunci selama ditunggu transfer** — rekening anggota yang menjadi tujuan penarikan belum ditransfer atau pinjaman belum dicairkan tidak bisa diubah nama bank, nomor, atau pemiliknya, dan tidak bisa dihapus (`422 member_bank_account.in_use`). Rekening kurir yang pernah dipakai penarikan kini mengunci ketiga data itu (`400 courier.bank_account_locked`).
-   **Persetujuan dan penolakan anggota** — persetujuan kini utuh dalam satu transaksi; pengajuan yang sudah diproses tidak bisa diproses lagi; alasan penolakan disimpan dan dikirim di `member-verification-status` (`rejection_reason`, `rejected_at`) serta data anggota. Butuh `php artisan migrate`.
-   **Pengajuan keanggotaan diperketat** — anggota ditangguhkan tidak bisa mengajukan ulang (`403 auth.member_suspended`); anggota yang keluar mendaftar lagi memakai data lamanya; NIK wajib 16 digit dan tanggal lahir sebelum hari ini; data anggota terhapus milik akun lain tidak bisa diambil lewat NIK (`422 auth.nik_unavailable`); unggah foto yang gagal tidak meninggalkan pengajuan setengah jadi (`422 auth.upload_failed`).
-   **Panel /admin dan /koperasi wajib punya peran** — akun pengelola tanpa peran (termasuk akun anggota yang dibuat admin) tidak bisa masuk. Beri peran ke pengurus yang sudah ada.
-   **Kurir hanya mengubah status pesanan yang berjalan** — pesanan selain `processed` atau `on_delivery` ditolak `422 courier.order_not_deliverable`.
-   **Notifikasi pesanan baru ke kurir dibatasi** — `assign-courier` hanya untuk kurir yang ditugaskan atau pengurus koperasinya, dan hanya untuk pesanan yang ditugaskan ke kurir itu; selainnya `404 courier.order_not_found`.
-   **Belanja tanpa harus menjadi anggota** — semua akun yang terdaftar di koperasi bisa memakai toko, produk, keranjang, alamat, dan pesanan. Selain anggota aktif dicatat sebagai pelanggan umum (`member_id` kosong) dengan harga umum. Detail pesanan memuat `customer` (`name`, `phone`, `is_member`); `member` bisa `null`. Akun tanpa koperasi: `403 shopper.no_cooperative`. Butuh `php artisan migrate`.
-   **Harga anggota hanya untuk anggota aktif** — sebelumnya anggota pending, ditangguhkan, atau keluar ikut mendapatkannya.
-   **Endpoint `GET /user` dihapus** (perubahan API yang memutus kompatibilitas) — pakai `GET /auth/profile`.
-   **Wajib verifikasi nomor HP lewat WhatsApp** (perubahan API yang memutus kompatibilitas) — semua akun aplikasi, termasuk akun lama dan kurir, mendapat `403 auth.phone_unverified` sampai terverifikasi. Butuh `php artisan migrate` dan `FONTTE_API_TOKEN`. Rilis setelah aplikasi mobile punya layar verifikasi; sementara itu setel `AUTH_PHONE_VERIFICATION=false`. Panel web tidak terpengaruh.
-   **Login dengan email, nomor HP, atau nomor anggota** — kolom `login`; `email` lama tetap diterima. Butuh `php artisan migrate` (kolom `users.phone`, diisi dari data anggota; nomor ganda dicatat di log dan dibiarkan kosong).
-   **Daftar wajib nomor HP, email opsional** (perubahan API yang memutus kompatibilitas).
-   **Reset password lewat WhatsApp** untuk nomor HP, butuh `FONTTE_API_TOKEN`. `forgot-password` tidak lagi mengungkap akun terdaftar; OTP hangus setelah 5 kali salah.
-   **Akun yang sama bisa ditautkan ke data kurir** dari panel.
-   **Akses menurut status anggota** — simpanan, pinjaman, tabungan program, SHU, dan pengunduran diri dibatasi; belanja tetap terbuka. Kode baru `member.not_active`, `member.suspended`. Lihat [`api/auth/README.md`](./api/auth/README.md).
-   **Pengunduran diri ditolak bila masih ada pinjaman** — `resignation.has_loan`; persetujuan ganda ditolak (`resignation.already_processed`).
-   **Ganti email wajib `current_password`** (perubahan API yang memutus kompatibilitas).
-   **Token login berlaku 30 hari** dan perangkat lain keluar saat password diganti. Saat dirilis, token berumur lebih dari 30 hari langsung tidak berlaku.
-   **Pesanan lunas tidak bisa dibatalkan anggota** — `PUT /orders/{id}/cancel` hanya untuk `pending`; pesanan `confirmed` dibatalkan admin lewat **Tolak Pesanan**. Admin juga tidak bisa mengonfirmasi atau menolak pesanan selama VA-nya belum dibayar.
-   **Checkout marketplace per toko** — satu checkout menjadi satu pesanan per toko (`checkout_group`) dengan ongkir masing-masing dan satu VA; response checkout menambah `orders[]` dan `total_payable`. Jalankan migrasi `add_checkout_group_to_orders_table`. Lihat [`api/marketplace/README.md`](./api/marketplace/README.md).
-   **Biaya checkout dihitung server** — `delivery_fee`, `admin_fee`, dan `discount` dari client diabaikan; alamat tanpa koordinat dan toko yang belum bisa mengantar ditolak (`order.address_coordinates_missing`, `order.delivery_unavailable`).
-   **Harga beli tidak dikirim ke anggota** — `purchase_price` dihapus dari detail produk.
-   **Pembayaran gabungan** — selama belum diverifikasi, pesanan satu checkout dibatalkan, dikonfirmasi, atau ditolak bersama (pembayaran non-tunai).
-   **Tolak Pesanan di panel admin** — pesanan `pending` dapat ditolak dengan alasan dan stok dikembalikan (tidak untuk pembayaran otomatis).
-   **Perbaikan auto-selesai pesanan** — `order:auto-complete-delivered` kini berjalan (24 jam sejak sampai). Saat pertama dirilis, pesanan `delivered` yang menumpuk selesai sekaligus; cek dulu dengan `--dry-run`.
-   **Login abaikan intended URL aset** — `SafeIntendedUrl` mencegah redirect ke `/admin/sw.js` (service worker) setelah login.
-   **Laporan ringkas portal pimpinan** — menu `/pimpinan/laporan` (filter periode + kecamatan); `LaporanRingkasService` menggabungkan profil, monitoring, 4 warna, pembinaan/TL, indikator kinerja, tren, antrian prioritas + **unduh Excel**.
-   **Matching pengurus SIMKOPDES ↔ anggota (slice E)** — `OfficialLinkStatus` + `OfficialMatchingService` (join NIK); badge & filter di tab Pengurus; tanpa FK persist.
-   **Upload bukti tindak lanjut (dinas/pembina)** — kolom `evidence_*` di `cooperative_monitoring_findings`; PDF wajib saat status Selesai di form monitoring; kolom/filter/kartu bukti di `/pimpinan/pembinaan`.
-   **Snapshot klasifikasi 4 warna + ekspor Excel kecamatan** — `condition_classification` / `condition_dimensions` di `cooperative_period_snapshots`; capture via `pimpinan:capture-period-snapshots`; dashboard Ringkasan baca snapshot saat periode locked; tombol **Ekspor Excel kecamatan**.
-   **Pemetaan 4 warna KDKMP (fase 5)** — `ConditionClassification` + `ConditionClassificationService` (worst-wins: pemakaian sistem, kinerja 6 indikator, tindak lanjut, dokumen wajib); kartu & alert di dashboard pimpinan; filter drill-down daftar KDKMP.
-   **Drill-down daftar rekomendasi Pembinaan** — kartu ringkasan memfilter tabel temuan/rekomendasi (open/done/overdue/due soon + aspek); link ke profil KDKMP di `/pimpinan/pembinaan`.
-   **6 indikator kinerja KDKMP** — skoring ROA/ROE/kemandirian/BOPO/kas-bank/current ratio (ambang KKHP); input dinas di tab **Kinerja**; agregat di `/pimpinan/kkpkk` (bukan KKPKK 55 komponen penuh).
-   **Status tindak lanjut rekomendasi** — tabel `cooperative_monitoring_findings` + `FollowUpStatus` (open/done); overdue dihitung dari open + lewat `follow_up_due_at`; menu Pembinaan menampilkan open/done/overdue.
-   **Skeleton menu Pembinaan & KKPKK** — `/pimpinan/pembinaan` (agregat temuan/overdue dari BA LHP) dan `/pimpinan/kkpkk` (referensi bobot & predikat tanpa skor palsu).
-   **Form BA LHP monitoring** — field berita acara (No. SP, hadir, tim monev), identitas kunjungan, SHU, temuan/rekomendasi per 4 aspek KKPKK, batas tindak lanjut LHP+90 hari (`MonitoringAspect`, perluasan `CooperativeMonitoring` + halaman create/edit nested). Prefill omset/aset/modal/SHU/anggota dari sistem saat periode dipilih.
-   **Snapshot triwulan + tren Monitoring** — `CooperativePeriodSnapshot` / `PeriodSnapshotService`; dashboard periode locked baca snapshot; menu Monitoring menampilkan tren anggota/volume/aset/modal vs triwulan sebelumnya; command `pimpinan:capture-period-snapshots`.
-   **Menu Monitoring portal pimpinan** — halaman coverage kunjungan/monev per triwulan (`MonitoringOverview` + `MonitoringOverviewService`).
-   **Role pembina + user demo portal** — `PembinaRoleSeeder` (input monitoring/dokumen di `/dinas`); seeder `pimpinan@kdkmp.co.id` & `pembina@kdkmp.co.id`; `CooperativePolicy` mengizinkan dinas melihat lintas KDKMP.
-   **Drill-down dashboard pimpinan** — kartu KPI, pemakaian sistem, alert, dan sebaran kecamatan mengarah ke daftar KDKMP terfilter (`CooperativeDrilldownUrl` + filter status/kecamatan/pemakaian/monitoring).
-   **Filter triwulan dashboard pimpinan** — `reporting_period_id` di `/pimpinan`; volume usaha scoped ke rentang periode; kartu + alert coverage monitoring belum lapor (lihat [`product/portal-pimpinan.md`](./product/portal-pimpinan.md)).
-   **Portal pimpinan KDKMP** — backlog & kontrak kerja di [`product/portal-pimpinan.md`](./product/portal-pimpinan.md); roadmap terpusat di [`product/roadmap.md`](./product/roadmap.md) (dashboard eksekutif, monitoring triwulan, KKPKK, pembinaan, pemetaan 4 warna).
-   **Refresh code structure** — [`guides/code-structure.md`](./guides/code-structure.md) diselaraskan ke codebase (domain baru, services, middleware, `routes/api_v1.php`); stack PHP 8.2+ / Laravel 12 di [`CONTRIBUTING.md`](./CONTRIBUTING.md).
-   **Struktur docs luar API** — folder `guides/`, `integrations/simkopdes/`, `uat/`, `security/`; hub di [`docs/README.md`](./README.md). Hapus `API_CHANGELOG_MULTI_SATUAN.md` & `DELIVERY_FEE_CALCULATION.md` (ringkas di marketplace).

### Removed

-   **`docs/api/postman-setup.md`** — panduan Postman dihapus; tautan di hub/`CONTRIBUTING` dibersihkan. Uji API mengandalkan Pest (+ client manual opsional).
-   **Satu sumber error handling** — hanya [`docs/api/_conventions/error-handling.md`](./api/_conventions/error-handling.md); file flat `docs/api/error-handling.md` dihapus.
-   **API Geocoding & Payment modul** — [`docs/api/geocoding/README.md`](./api/geocoding/README.md); [`docs/api/payment/README.md`](./api/payment/README.md) + [`gateway.md`](./api/payment/gateway.md). File lama `GEOCODING_API.md`, `payment-methods.md`, `payment-gateway.md`, `SHIPPING_CALCULATION_API.md` dihapus (shipping ada di marketplace).
-   **API Article modul** — Dokumentasi tunggal di [`docs/api/article/README.md`](./api/article/README.md) (list & detail publik).
-   **API Courier modul** — Dokumentasi tunggal di [`docs/api/courier/README.md`](./api/courier/README.md) (profil, orders, wallet, bank, FCM, edukasi). File lama `API_COURIER_ENDPOINTS.md` dan `API_NOTIFIKASI_KURIR_POSTMAN.md` dihapus agar tidak double/outdated.
-   **API Report modul** — Dokumentasi tunggal di [`docs/api/report/README.md`](./api/report/README.md) (summary, transactions, download AD/ART).
-   **API Member modul** — Dokumentasi tunggal di [`docs/api/member/README.md`](./api/member/README.md) (alamat, bank, resign, SHU, notifikasi). File lama `member-bank-accounts.md`, `member-resignations.md`, `shu.md`, `notifications.md` dihapus agar tidak double.
-   **API Loan modul** — Dokumentasi tunggal di [`docs/api/loan/README.md`](./api/loan/README.md) (types, applications, schedules, payments). File lama `loan-types.md`, `loan-applications.md`, `loan-schedules.md`, `loan-payments.md` dihapus agar tidak double.
-   **API Marketplace modul** — Dokumentasi tunggal di [`docs/api/marketplace/README.md`](./api/marketplace/README.md) (stores, products, categories, cart, orders). File lama `marketplace.md` dihapus agar tidak double.
-   **API Program Tabungan modul** — Dokumentasi tunggal di [`docs/api/program-tabungan/README.md`](./api/program-tabungan/README.md) (types, packages, accounts, obligations, deposit).
-   **API Savings modul** — Dokumentasi tunggal di [`docs/api/savings/README.md`](./api/savings/README.md) (types, rekening, transaksi, obligations, deposit, withdrawals). File lama `savings.md`, `saving-withdrawals.md`, dan `API_SAVING_TYPES.md` dihapus agar tidak double.
-   **API Auth modul** — Dokumentasi tunggal di [`docs/api/auth/README.md`](./api/auth/README.md) (login, OTP, verifikasi, lokasi). File lama `authentication.md` dan `API_FORGOT_PASSWORD.md` dihapus agar tidak double.
-   **API conventions v1** — Fondasi dokumentasi kontrak seragam di [`docs/api/_conventions/`](./api/_conventions/):
    -   Overview (`/api/v1`, envelope, auth)
    -   Error handling berbasis `code`
    -   Pagination `meta.pagination` + `links`
    -   Versioning `/api/v1` vs legacy `/api`
    -   Idempotency-Key untuk mutasi finansial
-   **Payment Gateway VA BTN (multi-VA dinamis)** — Integrasi Virtual Account SNAP BTN untuk pembayaran otomatis:
    -   Metode pembayaran `payment_mode: automatic` + `type: virtual_account`
    -   Create VA per sesi transaksi (simpanan, tagihan wajib, cicilan, order, program)
    -   Multi-VA: VA primary dari member + VA dynamic jika masih ada pending
    -   Callback bank `POST /api/snap/v1/transfer-va/payment` (trxId-first + idempotency)
    -   Polling FE `GET /api/payments/gateway/sessions/{session}`
    -   Scheduled expire session pending (`payments:expire-gateway-sessions`)
    -   Dokumentasi FE: [`docs/api/payment/gateway.md`](./api/payment/gateway.md)
-   Field `payment_mode` pada response `GET /api/payment-methods`
-   Objek instruksi bayar di response create transaksi:
    -   `data.payment` (savings, obligations, orders, program)
    -   `data.payment_instruction` (loan payments — karena `payment` sudah dipakai objek cicilan)

### Changed

-   Base URL dokumentasi kanonik digeser ke `/api/v1` ([`docs/api/README.md`](./api/README.md), [`docs/README.md`](./README.md))
-   Field `payment_mode` pada metode pembayaran — lihat [`payment/README.md`](./api/payment/README.md)

### Planned

-   Dokumentasi modul bertahap — **selesai** (Auth → … → Payment)
-   **QRIS BTN** — Channel pembayaran otomatis tambahan

---

## [2.0.0] - 2025-11-05

### Changed

-   **BREAKING:** Reorganized folder structure from flat to domain-based organization
-   Controllers moved to domain folders: `app/Http/Controllers/Api/{Domain}/`
-   Resources moved to domain folders: `app/Http/Resources/{Domain}/`
-   Updated all namespaces and import statements
-   Updated routes file with organized imports by domain

### Added

-   New documentation: `CODE_STRUCTURE.md` - Complete guide to folder organization
-   Domain-based folder structure for better code organization
-   6 business domains: Auth, Loan, Order, Saving, Store, Member
-   Updated `CONTRIBUTING.md` with new code structure information

### Migration Guide

**Before:**
```php
use App\Http\Controllers\Api\LoanController;
use App\Http\Resources\LoanResource;
```

**After:**
```php
use App\Http\Controllers\Api\Loan\LoanController;
use App\Http\Resources\Loan\LoanResource;
```

**Steps:**
1. Update all imports in your code
2. Run `php artisan optimize:clear` to clear cache
3. Test all endpoints

---

## [1.0.0] - 2024-10-24

### Added

-   **Authentication API** - Endpoint login, logout, register, profile
-   **Member Verification API** - Verifikasi anggota dengan upload dokumen
-   **Location Data API** - Data provinsi, kabupaten, kecamatan, kelurahan, koperasi
-   **Savings API (Fase 1)** - Informasi tabungan, daftar rekening, detail rekening, total saldo
-   **Postman Setup Guide** - Panduan lengkap setup Postman collection
-   **Error Handling Guide** - Dokumentasi error handling dan response format
-   **API Documentation Structure** - Struktur dokumentasi yang terorganisir

### Changed

-   **File Structure** - Memecah dokumentasi menjadi file-file terpisah untuk kemudahan maintenance
-   **Response Format** - Standardisasi response format dengan success, message, data
-   **Error Messages** - Semua pesan error dalam bahasa Indonesia
-   **File Upload Limit** - Meningkatkan batas upload file dari 2MB menjadi 5MB

### Fixed

-   **Token Management** - Perbaikan handling token di Postman scripts
-   **Data Formatting** - Perbaikan format angka dengan dual format (formatted & raw)
-   **Validation Rules** - Perbaikan validasi untuk semua endpoint

### Security

-   **Authentication** - Implementasi Laravel Sanctum untuk token-based authentication
-   **Data Isolation** - Isolasi data per koperasi
-   **File Upload** - Validasi file upload dengan batas ukuran dan tipe file

---

## 📋 Version History

| Version    | Date       | Description                                                          |
| ---------- | ---------- | -------------------------------------------------------------------- |
| Unreleased | 2026-07-16 | Payment Gateway VA BTN multi-dinamis + dokumentasi FE                |
| 2.0.0      | 2025-11-05 | Major refactoring: Domain-based folder structure & code organization |
| 1.0.0      | 2024-10-24 | Initial release dengan Authentication dan Savings API Fase 1         |

---

## 🎯 Roadmap

### Q3 2026

-   [x] Payment Gateway VA BTN (multi-VA dinamis)
-   [ ] QRIS BTN
-   [ ] Daftarkan callback URL publik ke BTN (production)

### Ongoing

-   [x] Dokumentasi API modul (Auth → Payment)
-   [x] Reports API (docs)
-   [x] Notifications API (docs, di Member)

---

## 📞 Support

Untuk pertanyaan tentang changelog atau dokumentasi:

-   Email: dev@koperasi.com
-   Documentation: [docs/README.md](./README.md)
-   Issues: GitHub Issues

---

**Last Updated:** 16 Juli 2026
