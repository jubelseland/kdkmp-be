<?php

namespace App\Filament\Resources\JournalEntries\Actions;

use App\Models\JournalEntry;
use App\Services\JournalEntryService;
use Carbon\Carbon;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\Auth;

class GenerateClosingEntriesAction
{
    public static function make(): Action
    {
        return Action::make('generate_closing_entries')
            ->label('Generate Jurnal Penutup')
            ->icon('heroicon-o-document-plus')
            ->color('warning')
            ->form([
                DatePicker::make('start_date')
                    ->label('Tanggal Mulai')
                    ->required()
                    ->default(now()->startOfMonth())
                    ->helperText('Pilih tanggal awal periode penutupan'),

                DatePicker::make('end_date')
                    ->label('Tanggal Akhir')
                    ->required()
                    ->default(now()->endOfMonth())
                    ->after('start_date')
                    ->helperText('Pilih tanggal akhir periode penutupan'),
            ])
            ->action(function (array $data): void {
                try {
                    $cooperativeId = Auth::user()->cooperative_id;

                    if (! $cooperativeId) {
                        throw new \Exception('Cooperative ID tidak ditemukan. Pastikan Anda sudah login.');
                    }

                    $startDate = Carbon::parse($data['start_date'])->format('Y-m-d');
                    $endDate = Carbon::parse($data['end_date'])->format('Y-m-d');

                    // Cek apakah jurnal penutup sudah ada untuk periode ini
                    $existingEntries = JournalEntry::where('cooperative_id', $cooperativeId)
                        ->where('journal_type', 'closing')
                        ->whereBetween('journal_date', [$startDate, $endDate])
                        ->count();

                    if ($existingEntries > 0) {
                        Notification::make()
                            ->title('Jurnal Penutup Sudah Ada')
                            ->body("Jurnal penutup untuk periode {$startDate} s/d {$endDate} sudah ada ({$existingEntries} jurnal). Silakan hapus jurnal penutup yang lama terlebih dahulu jika ingin membuat ulang.")
                            ->warning()
                            ->duration(10000)
                            ->send();

                        return;
                    }

                    // Cek dulu apakah ada transaksi posted dalam periode ini
                    $postedJournalCount = JournalEntry::where('cooperative_id', $cooperativeId)
                        ->where('status', 'posted')
                        ->whereBetween('journal_date', [$startDate, $endDate])
                        ->count();

                    if ($postedJournalCount === 0) {
                        Notification::make()
                            ->title('Tidak Ada Transaksi')
                            ->body("Tidak ada jurnal yang sudah di-post untuk periode {$startDate} s/d {$endDate}. Pastikan ada transaksi jurnal dengan status 'posted' dalam periode ini.")
                            ->warning()
                            ->duration(10000)
                            ->send();

                        return;
                    }

                    $service = new JournalEntryService;
                    $result = $service->generateClosingEntries(
                        $cooperativeId,
                        $startDate,
                        $endDate
                    );

                    $journalCount = count($result['journals']);
                    $shuAmount = $result['shu_amount'];
                    $totalRevenue = $result['total_revenue'] ?? 0;
                    $totalCogs = $result['total_cogs'] ?? 0;
                    $totalExpense = $result['total_expense'] ?? 0;

                    if ($journalCount === 0) {
                        Notification::make()
                            ->title('Tidak Ada Jurnal Penutup')
                            ->body("Tidak ada jurnal penutup yang dibuat.\n\nTotal Pendapatan: Rp ".number_format($totalRevenue, 0, ',', '.')."\nTotal HPP: Rp ".number_format($totalCogs, 0, ',', '.')."\nTotal Beban: Rp ".number_format($totalExpense, 0, ',', '.')."\n\nKemungkinan: Tidak ada akun Pendapatan/HPP/Beban dengan saldo dalam periode ini.")
                            ->warning()
                            ->duration(15000)
                            ->send();

                        return;
                    }

                    $journalNumbers = collect($result['journals'])->pluck('journal_number')->implode(', ');

                    $shuLabel = $shuAmount > 0 ? 'Laba' : ($shuAmount < 0 ? 'Rugi' : 'Break Even');

                    Notification::make()
                        ->title('Jurnal Penutup Berhasil Dibuat')
                        ->body("Berhasil membuat {$journalCount} jurnal penutup: {$journalNumbers}\n\nSHU ({$shuLabel}): Rp ".number_format(abs($shuAmount), 0, ',', '.')."\nTotal Pendapatan: Rp ".number_format($totalRevenue, 0, ',', '.')."\nTotal HPP: Rp ".number_format($totalCogs, 0, ',', '.')."\nTotal Beban: Rp ".number_format($totalExpense, 0, ',', '.')."\n\nJurnal yang dibuat:\n1. Penutupan Pendapatan → Ikhtisar Hasil Usaha\n2. Penutupan HPP → Ikhtisar Hasil Usaha\n3. Penutupan Beban → Ikhtisar Hasil Usaha\n4. Penutupan Ikhtisar Hasil Usaha → SHU\n\nStatus: DRAFT (silakan review dan posting).")
                        ->success()
                        ->duration(20000)
                        ->send();
                } catch (\Exception $e) {
                    Notification::make()
                        ->title('Gagal Generate Jurnal Penutup')
                        ->body($e->getMessage())
                        ->danger()
                        ->duration(10000)
                        ->send();
                }
            })
            ->modalWidth('md')
            ->modalSubmitActionLabel('Generate')
            ->modalCancelActionLabel('Batal');
    }
}
