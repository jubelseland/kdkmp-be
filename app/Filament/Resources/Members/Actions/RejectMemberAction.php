<?php

namespace App\Filament\Resources\Members\Actions;

use App\Models\Member;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use RuntimeException;

class RejectMemberAction
{
    public static function make(): Action
    {
        return Action::make('reject')
            ->label('Tolak')
            ->icon('heroicon-o-x-circle')
            ->color('danger')
            ->authorize(fn (Model $record): bool => Auth::user()?->can('update', $record) ?? false)
            ->visible(fn (Model $record): bool => $record->membership_status === 'pending')
            ->form([
                Textarea::make('rejection_reason')
                    ->label('Alasan Penolakan')
                    ->required()
                    ->placeholder('Masukkan alasan penolakan...')
                    ->rows(3),
            ])
            ->action(function (Member $record, array $data): void {
                try {
                    $record->reject($data['rejection_reason'], Auth::id());
                } catch (RuntimeException $e) {
                    Notification::make()
                        ->title('Gagal menolak anggota')
                        ->body($e->getMessage())
                        ->danger()
                        ->send();

                    return;
                }

                Notification::make()
                    ->title('Anggota Ditolak')
                    ->body("Anggota '{$record->full_name}' telah ditolak")
                    ->warning()
                    ->send();
            })
            ->requiresConfirmation()
            ->modalHeading('Tolak Pendaftaran Anggota')
            ->modalDescription('Apakah Anda yakin ingin menolak pendaftaran anggota ini?')
            ->modalSubmitActionLabel('Tolak');
    }
}
