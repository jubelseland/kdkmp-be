<?php

namespace App\Filament\Resources\Members\Actions;

use App\Models\Member;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use RuntimeException;

class ReactivateMemberAction
{
    public static function make(): Action
    {
        return Action::make('reactivate')
            ->label('Aktifkan Kembali')
            ->icon('heroicon-o-play-circle')
            ->color('success')
            ->authorize(fn (Model $record): bool => Auth::user()?->can('update', $record) ?? false)
            ->visible(fn (Model $record): bool => $record->canBeReactivated())
            ->action(function (Member $record): void {
                try {
                    $record->reactivate();
                } catch (RuntimeException $e) {
                    Notification::make()
                        ->title('Gagal mengaktifkan anggota')
                        ->body($e->getMessage())
                        ->danger()
                        ->send();

                    return;
                }

                Notification::make()
                    ->title('Anggota Diaktifkan')
                    ->body("Anggota '{$record->full_name}' telah diaktifkan kembali")
                    ->success()
                    ->send();
            })
            ->requiresConfirmation()
            ->modalHeading('Aktifkan Kembali Anggota')
            ->modalDescription('Anggota akan dapat memakai layanan koperasi kembali.')
            ->modalSubmitActionLabel('Aktifkan Kembali');
    }
}
