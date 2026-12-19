<?php

namespace App\Filament\Resources\LoanPayments\Actions;

use App\Services\NotificationService;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

class RejectPaymentAction
{
    public static function make(): Action
    {
        return Action::make('reject_payment')
            ->label('Tolak Pembayaran')
            ->icon('heroicon-o-x-circle')
            ->color('danger')
            ->form([
                Textarea::make('rejection_notes')
                    ->label('Alasan Penolakan')
                    ->placeholder('Berikan alasan mengapa pembayaran ditolak...')
                    ->required()
                    ->maxLength(500)
                    ->rows(3),
            ])
            ->action(function (Model $record, array $data): void {
                $record->update([
                    'status' => 'rejected',
                    'processed_by' => Auth::id(),
                    'processed_at' => now(),
                    'notes' => $data['rejection_notes'],
                ]);

                // Send notification to member
                NotificationService::notifyMemberLoanPaymentRejected($record->loan, $record, $data['rejection_notes']);

                Notification::make()
                    ->title('Pembayaran Ditolak')
                    ->body("Pembayaran dengan nomor referensi {$record->reference_number} telah ditolak.")
                    ->warning()
                    ->send();
            })
            ->requiresConfirmation()
            ->modalHeading('Tolak Pembayaran')
            ->modalDescription(fn (Model $record): string => 'Tolak pembayaran Rp '.number_format((float) $record->amount, 0, ',', '.').' dari '.($record->loan?->member?->full_name ?? '-').'? Alasan akan dikirim ke anggota.')
            ->modalSubmitActionLabel('Tolak')
            ->visible(fn (Model $record): bool => $record->status === 'pending');
    }
}
