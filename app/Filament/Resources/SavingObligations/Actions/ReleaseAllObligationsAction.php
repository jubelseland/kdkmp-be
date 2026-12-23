<?php

namespace App\Filament\Resources\SavingObligations\Actions;

use App\Exceptions\SavingOperationException;
use App\Services\SavingObligationBulkService;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\Auth;

class ReleaseAllObligationsAction
{
    public static function make(): Action
    {
        return Action::make('release_all')
            ->label('Tampilkan ke Anggota')
            ->icon('heroicon-o-eye')
            ->color('gray')
            ->modalHeading('Tampilkan Tagihan per Periode')
            ->modalDescription('Semua tagihan pada periode ini akan terlihat oleh anggota dan mereka diberi tahu.')
            ->form([
                Select::make('period_year')
                    ->label('Tahun')
                    ->options(function () {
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
                    $result = app(SavingObligationBulkService::class)->releaseAll(
                        (int) $cooperativeId,
                        (int) $data['period_year'],
                        (int) $data['period_month'],
                    );

                    Notification::make()
                        ->title('Tagihan Ditampilkan')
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
                    Notification::make()
                        ->title($e->errorCode === 'saving.no_obligations_to_release' ? 'Tidak Ada Tagihan' : 'Error')
                        ->body($e->getMessage())
                        ->{$e->errorCode === 'saving.no_obligations_to_release' ? 'warning' : 'danger'}()
                        ->send();
                } catch (\Throwable $e) {
                    Notification::make()
                        ->title('Error')
                        ->body('Gagal menampilkan tagihan: '.$e->getMessage())
                        ->danger()
                        ->send();
                }
            })
            ->requiresConfirmation()
            ->modalSubmitActionLabel('Tampilkan');
    }
}
