<?php

namespace App\Filament\Resources\Loans\Actions;

use App\Models\Loan;
use App\Models\PaymentMethod;
use App\Services\LoanAdminService;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Illuminate\Database\Eloquent\Model;

class CompleteLoanAction
{
    public static function make(): Action
    {
        return Action::make('complete')
            ->label('Pelunasan Dipercepat')
            ->icon('heroicon-o-check-badge')
            ->color('success')
            ->visible(fn (Model $record): bool => in_array($record->status, ['active', 'defaulted'], true))
            ->form([
                DatePicker::make('payment_date')
                    ->label('Tanggal Pelunasan')
                    ->default(now())
                    ->required(),
                Select::make('payment_method_id')
                    ->label('Metode Pembayaran')
                    ->options(fn () => PaymentMethod::query()->exceptInternalMethods()->exceptDisabledGateway()->orderBy('name')->pluck('name', 'id'))
                    ->required()
                    ->searchable()
                    ->preload(),
                Textarea::make('notes')
                    ->label('Catatan Penyelesaian')
                    ->placeholder('Tambahkan catatan untuk penyelesaian pinjaman...')
                    ->maxLength(500)
                    ->rows(3),
            ])
            ->action(function (Loan $record, array $data): void {
                try {
                    app(LoanAdminService::class)->complete($record, [
                        'payment_date' => $data['payment_date'],
                        'payment_method_id' => (int) $data['payment_method_id'],
                        'notes' => $data['notes'] ?? null,
                    ], $data['notes'] ?? null);

                    Notification::make()
                        ->title('Pinjaman Dilunasi')
                        ->body("Pinjaman {$record->loan_number} telah dilunasi.")
                        ->success()
                        ->send();
                } catch (\Throwable $e) {
                    Notification::make()
                        ->title('Gagal')
                        ->body($e->getMessage())
                        ->danger()
                        ->send();
                }
            })
            ->requiresConfirmation()
            ->modalHeading('Pelunasan Dipercepat')
            ->modalDescription('Apakah Anda yakin ingin menyelesaikan pinjaman ini? Seluruh sisa angsuran dan denda akan dicatat sebagai pembayaran terkonfirmasi beserta jurnalnya.')
            ->modalSubmitActionLabel('Lunasi');
    }
}
