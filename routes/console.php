<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use Spatie\Health\Models\HealthCheckResultHistoryItem;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Schedule commands untuk Program Tabungan
Schedule::command('program:update-overdue-obligations')
    ->dailyAt('00:00')
    ->description('Update status obligations yang sudah lewat due date menjadi overdue')
    ->withoutOverlapping()
    ->onOneServer();

Schedule::command('program:send-obligation-reminders')
    ->dailyAt('08:00')
    ->description('Kirim reminder notifikasi untuk tagihan yang akan jatuh tempo')
    ->withoutOverlapping()
    ->onOneServer();

// Pinjaman: tandai angsuran terlambat, hitung denda, dan nyatakan pinjaman macet (default 90 hari)
Schedule::command('loan:update-overdue-schedules')
    ->dailyAt('00:15')
    ->description('Update angsuran pinjaman terlambat, denda keterlambatan, dan status pinjaman macet')
    ->withoutOverlapping()
    ->onOneServer();

// Pinjaman: jurnal penyesuaian PPAP (draft) setiap akhir bulan, setelah status terlambat diperbarui
Schedule::command('loan:post-provision-journals')
    ->lastDayOfMonth('23:00')
    ->description('Buat jurnal penyesuaian penyisihan pinjaman tak tertagih (PPAP) bulanan')
    ->withoutOverlapping()
    ->onOneServer();

// Pinjaman: pengingat angsuran H-3 dan H+1 (setelah status terlambat dan denda diperbarui pukul 00:15)
Schedule::command('loan:send-installment-reminders')
    ->dailyAt('08:30')
    ->description('Kirim pengingat angsuran pinjaman jatuh tempo dan terlambat')
    ->withoutOverlapping()
    ->onOneServer();

// Schedule command untuk auto-complete order yang sudah delivered lebih dari 1 hari (24 jam)
Schedule::command('order:auto-complete-delivered --days=1')
    ->dailyAt('01:00')
    ->description('Auto-complete order yang sudah delivered lebih dari 1 hari (24 jam)')
    ->withoutOverlapping()
    ->onOneServer();

// Schedule command untuk proses penyusutan aset tetap (harian)
// Jurnal penyusutan tercreate otomatis pada tanggal yang sama dengan tanggal perolehan setiap bulan
Schedule::command('depreciation:process --mode=today')
    ->dailyAt('02:00')
    ->description('Proses penyusutan aset tetap berdasarkan tanggal hari ini (otomatis pada tanggal perolehan)')
    ->withoutOverlapping()
    ->onOneServer();

// Schedule command untuk generate jurnal penutup otomatis pada 31 Desember setiap tahun
// Jurnal penutup akan dibuat untuk tahun yang sedang berjalan (misal: pada 31 Des 2025, akan membuat jurnal penutup untuk tahun 2025)
Schedule::command('journal:generate-closing-entries')
    ->yearlyOn(12, 31, '23:59')
    ->description('Generate jurnal penutup otomatis untuk tutup buku akhir tahun (31 Desember)')
    ->withoutOverlapping()
    ->onOneServer();

// Awal bulan: buat dan rilis tagihan simpanan untuk jenis dengan tagihan otomatis
Schedule::command('saving:generate-obligations')
    ->monthlyOn(1, '00:30')
    ->description('Tagihan simpanan bulanan otomatis')
    ->withoutOverlapping()
    ->onOneServer();

// Awal bulan: ingatkan pengurus bila jasa simpanan bulan lalu belum diproses
Schedule::command('saving:remind-interest')
    ->monthlyOn(1, '08:00')
    ->description('Pengingat proses jasa simpanan bulan lalu')
    ->withoutOverlapping()
    ->onOneServer();

Schedule::command('payments:inquire-pending-gateway-sessions --limit=50')
    ->everyFiveMinutes()
    ->description('Fallback callback BTN: inquiry VA pending dan settle jika sudah dibayar')
    ->when(fn (): bool => config('services.btn.va_enabled'))
    ->withoutOverlapping()
    ->onOneServer();

Schedule::command('payments:reconcile-btn-va')
    ->dailyAt('02:00')
    ->description('Rekonsiliasi pembayaran VA BTN kemarin dengan laporan bank')
    ->when(fn (): bool => config('services.btn.va_enabled'))
    ->withoutOverlapping()
    ->onOneServer();

Schedule::command('payments:prune-cancelled-transactions --days=90')
    ->dailyAt('03:00')
    ->description('Soft delete transaksi yang dibatalkan otomatis karena VA (retensi 90 hari)')
    ->withoutOverlapping()
    ->onOneServer();

Schedule::command('payments:expire-gateway-sessions --limit=100')
    ->everyFiveMinutes()
    ->description('Expire payment gateway sessions yang sudah lewat expired_at')
    ->withoutOverlapping()
    ->onOneServer();

Schedule::command('simkopdes:process-outbox --limit=100')
    ->everyFiveMinutes()
    ->description('Dispatch pending SIMKOPDES outbox items')
    ->withoutOverlapping()
    ->onOneServer();

// Cut-off 03:00: kirim laporan transaksi produk SIMKOPDES (§10) untuk periode hari sebelumnya
Schedule::command('simkopdes:sync-product-transactions')
    ->dailyAt('03:00')
    ->description('Enqueue laporan transaksi produk harian SIMKOPDES untuk hari sebelumnya')
    ->withoutOverlapping()
    ->onOneServer();

// Awal tiap kuartal (1 Jan/Apr/Jul/Okt 04:00): kirim laporan keuangan SIMKOPDES untuk kuartal sebelumnya
Schedule::command('simkopdes:sync-financial-report')
    ->cron('0 4 1 1,4,7,10 *')
    ->description('Enqueue laporan keuangan kuartalan SIMKOPDES untuk kuartal sebelumnya')
    ->withoutOverlapping()
    ->onOneServer();

// Bersihkan activity log Filament Logger (Resource/Access/dll.) sesuai retensi config
Schedule::command('filament-logger:prune')
    ->dailyAt('02:30')
    ->description('Hapus activity log lama sesuai retensi filament-logger')
    ->withoutOverlapping()
    ->onOneServer();

// Audit trail penting: retensi lebih panjang (1 tahun)
Schedule::command('filament-logger:prune --days=365 --log-name=journal_audit --log-name=impersonation')
    ->weeklyOn(1, '02:40')
    ->description('Hapus journal_audit & impersonation lebih dari 1 tahun')
    ->withoutOverlapping()
    ->onOneServer();

// Riwayat health check bertambah tiap 5 menit; pangkas sesuai keep_history_for_days (Spatie Health)
Schedule::command('model:prune', ['--model' => [HealthCheckResultHistoryItem::class]])
    ->daily()
    ->description('Hapus riwayat health check lama (Spatie Health)')
    ->withoutOverlapping()
    ->onOneServer();

// Pangkas tabel standar Laravel/Sanctum yang tumbuh sendiri
Schedule::command('queue:prune-failed --hours=720')
    ->daily()
    ->description('Hapus failed_jobs lebih dari 30 hari')
    ->withoutOverlapping()
    ->onOneServer();

Schedule::command('queue:prune-batches --hours=48 --unfinished=72 --cancelled=72')
    ->daily()
    ->description('Hapus job_batches lama')
    ->withoutOverlapping()
    ->onOneServer();

Schedule::command('sanctum:prune-expired --hours=24')
    ->daily()
    ->description('Hapus token Sanctum yang sudah kedaluwarsa')
    ->withoutOverlapping()
    ->onOneServer();

Schedule::command('health:schedule-check-heartbeat')
    ->everyMinute()
    ->description('Heartbeat ScheduleCheck (Spatie Health)')
    ->withoutOverlapping()
    ->onOneServer();

if (config('queue.default') !== 'sync') {
    Schedule::command('health:queue-check-heartbeat')
        ->everyMinute()
        ->description('Heartbeat QueueCheck (Spatie Health)')
        ->withoutOverlapping()
        ->onOneServer();
}

Schedule::command('health:check')
    ->everyFiveMinutes()
    ->description('Jalankan Spatie health checks')
    ->withoutOverlapping()
    ->onOneServer();

Schedule::command('backup:run --only-db')
    ->dailyAt('03:00')
    ->description('Cadangan database (Spatie Backup → S3/MinIO)')
    ->withoutOverlapping()
    ->onOneServer();

Schedule::command('backup:clean')
    ->dailyAt('03:30')
    ->description('Bersihkan cadangan lama (Spatie Backup)')
    ->withoutOverlapping()
    ->onOneServer();

// Portal pimpinan: periode triwulan dibuat otomatis, lalu dikunci setelah masa tenggang
Schedule::command('pimpinan:generate-reporting-periods')
    ->dailyAt('00:10')
    ->description('Buat periode pelaporan triwulan otomatis')
    ->withoutOverlapping()
    ->onOneServer();

Schedule::command('pimpinan:lock-due-periods')
    ->dailyAt('01:00')
    ->description('Snapshot dan kunci periode pelaporan yang masa tenggangnya lewat')
    ->withoutOverlapping()
    ->onOneServer();

Schedule::command('pimpinan:send-follow-up-reminders')
    ->dailyAt('07:00')
    ->description('Pengingat batas tindak lanjut rekomendasi monitoring ke koperasi')
    ->withoutOverlapping()
    ->onOneServer();

// Jurnal otomatis yang gagal dibuat dicoba ulang berkala agar penjualan tidak hilang dari laporan.
Schedule::command('journal:retry-failed')
    ->everyFifteenMinutes()
    ->withoutOverlapping()
    ->onOneServer();
