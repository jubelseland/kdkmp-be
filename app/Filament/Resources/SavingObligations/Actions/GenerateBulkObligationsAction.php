<?php

declare(strict_types=1);

namespace App\Filament\Resources\SavingObligations\Actions;

use App\Exceptions\SavingOperationException;
use App\Services\SavingObligationBulkService;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\Auth;

class GenerateBulkObligationsAction
{
    public static function make(): Action
    {
        return Action::make('generate_bulk')
            ->label('Generate Simpanan Wajib Bulanan')
            ->icon('heroicon-o-document-duplicate')
            ->color('info')
            ->modalHeading('Generate Tagihan Simpanan Wajib Bulanan')
            ->modalDescription('Generate tagihan untuk semua anggota aktif dengan jenis simpanan yang diaktifkan auto-generate bulanan.')
            ->form([
                Select::make('period_year')
                    ->label('Tahun')
                    ->options(function (): array {
                        $currentYear = now()->year;
                        $years = [];
                        for ($i = $currentYear - 2; $i <= $currentYear + 2; $i++) {
                            $years[$i] = $i;
                        }

                        return $years;
                    })
                    ->default(now()->year)
                    ->required()
                    ->searchable()
                    ->preload(),

                Select::make('period_month')
                    ->label('Bulan')
                    ->options([
                        1 => 'Januari',
                        2 => 'Februari',
                        3 => 'Maret',
                        4 => 'April',
                        5 => 'Mei',
                        6 => 'Juni',
                        7 => 'Juli',
                        8 => 'Agustus',
                        9 => 'September',
                        10 => 'Oktober',
                        11 => 'November',
                        12 => 'Desember',
                    ])
                    ->default(now()->month)
                    ->required()
                    ->searchable()
                    ->preload(),
            ])
            ->action(function (array $data): void {
                $cooperativeId = Filament::getTenant()?->id ?? Auth::user()?->cooperative_id;

                if (! $cooperativeId) {
                    Notification::make()
                        ->title('Error')
                        ->body('Tidak dapat menentukan koperasi. Pastikan Anda sudah login dengan akun yang valid.')
                        ->danger()
                        ->send();

                    return;
                }

                try {
                    $result = app(SavingObligationBulkService::class)->generateMonthly(
                        (int) $cooperativeId,
                        (int) $data['period_year'],
                        (int) $data['period_month'],
                    );

                    Notification::make()
                        ->title('Generate Tagihan Berhasil')
                        ->body($result->summaryMessage())
                        ->success()
                        ->send();

                    if ($result->errors !== []) {
                        Notification::make()
                            ->title('Beberapa Error Terjadi')
                            ->body(implode("\n", array_slice($result->errors, 0, 5)))
                            ->warning()
                            ->send();
                    }
                } catch (SavingOperationException $e) {
                    $isWarning = in_array($e->errorCode, [
                        'saving.no_auto_generate_types',
                        'saving.no_active_members',
                    ], true);

                    Notification::make()
                        ->title($isWarning ? 'Perhatian' : 'Error')
                        ->body($e->getMessage())
                        ->{$isWarning ? 'warning' : 'danger'}()
                        ->send();
                }
            });
    }
}
