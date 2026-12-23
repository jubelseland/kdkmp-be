<?php

namespace App\Filament\Resources\LoanSchedules\Actions;

use App\Models\PaymentMethod;
use App\Services\Settlement\LoanPaymentSettlementService;
use Filament\Actions\BulkAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;

class BulkMarkAsPaidAction
{
    public static function make(): BulkAction
    {
        return BulkAction::make('bulk_mark_paid')
            ->label('Tandai Lunas')
            ->icon('heroicon-o-check-badge')
            ->color('success')
            ->form([
                DatePicker::make('payment_date')
                    ->label('Tanggal Pembayaran')
                    ->default(now())
                    ->required(),

                Select::make('payment_method_id')
                    ->label('Metode Pembayaran')
                    ->options(fn () => PaymentMethod::query()->exceptInternalMethods()->exceptDisabledGateway()->orderBy('name')->pluck('name', 'id'))
                    ->required()
                    ->searchable()
                    ->preload(),

                Textarea::make('notes')
                    ->label('Catatan Pembayaran')
                    ->placeholder('Tambahkan catatan untuk pembayaran...')
                    ->maxLength(500)
                    ->rows(3),
            ])
            ->action(function (Collection $records, array $data): void {
                $result = app(LoanPaymentSettlementService::class)->markSchedulesPaid(
                    $records,
                    $data,
                    Auth::id(),
                );

                $paidCount = $result['paid_count'];
                $alreadyPaidCount = $result['already_paid_count'];
                $totalAmount = $result['total_amount'];
                $formattedTotal = number_format($totalAmount, 0, ',', '.');

                if ($paidCount > 0 && $alreadyPaidCount > 0) {
                    Notification::make()
                        ->title('Jadwal Diperbarui')
                        ->body("{$paidCount} jadwal angsuran berhasil dilunasi. {$alreadyPaidCount} jadwal sudah lunas sebelumnya. Total: Rp {$formattedTotal}")
                        ->warning()
                        ->send();
                } elseif ($paidCount > 0) {
                    Notification::make()
                        ->title('Jadwal Diperbarui')
                        ->body("{$paidCount} jadwal angsuran berhasil dilunasi. Total: Rp {$formattedTotal}")
                        ->success()
                        ->send();
                } else {
                    Notification::make()
                        ->title('Tidak Ada Perubahan')
                        ->body('Angsuran yang dipilih sudah dilunasi sebelumnya!')
                        ->info()
                        ->send();
                }
            })
            ->requiresConfirmation()
            ->modalHeading('Tandai Angsuran Lunas')
            ->modalDescription('Apakah Anda yakin ingin menandai jadwal angsuran yang dipilih sebagai lunas?')
            ->modalSubmitActionLabel('Tandai Lunas');
    }
}
