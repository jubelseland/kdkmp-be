<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Schedule commands untuk Program Tabungan
Schedule::command('program:update-overdue-obligations')
    ->dailyAt('00:00')
    ->description('Update status obligations yang sudah lewat due date menjadi overdue')
    ->withoutOverlapping();

Schedule::command('program:send-obligation-reminders')
    ->dailyAt('08:00')
    ->description('Kirim reminder notifikasi untuk tagihan yang akan jatuh tempo')
    ->withoutOverlapping();

// Schedule command untuk auto-complete order yang sudah delivered lebih dari 3 hari
Schedule::command('order:auto-complete-delivered')
    ->dailyAt('01:00')
    ->description('Auto-complete order yang sudah delivered lebih dari 3 hari')
    ->withoutOverlapping();

// Schedule command untuk proses penyusutan aset tetap (harian)
// Jurnal penyusutan tercreate otomatis pada tanggal yang sama dengan tanggal perolehan setiap bulan
Schedule::command('depreciation:process --mode=today')
    ->dailyAt('02:00')
    ->description('Proses penyusutan aset tetap berdasarkan tanggal hari ini (otomatis pada tanggal perolehan)')
    ->withoutOverlapping();
