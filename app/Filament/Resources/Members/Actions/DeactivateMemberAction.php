<?php

namespace App\Filament\Resources\Members\Actions;

use App\Models\Member;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use RuntimeException;

class DeactivateMemberAction
{
    public static function make(): Action
    {
        return Action::make('deactivate')
            ->label('Nonaktifkan')
            ->icon('heroicon-o-pause-circle')
            ->color('gray')
            ->authorize(fn (Model $record): bool => Auth::user()?->can('update', $record) ?? false)
            ->visible(fn (Model $record): bool => $record->membership_status === 'active')
            ->action(function (Member $record): void {
                try {
                    $record->deactivate();
                } catch (RuntimeException $e) {
                    Notification::make()
                        ->title('Gagal menonaktifkan anggota')
                        ->body($e->getMessage())
                        ->danger()
                        ->send();

                    return;
                }

                Notification::make()
                    ->title('Anggota Dinonaktifkan')
                    ->body("Anggota '{$record->full_name}' telah dinonaktifkan")
                    ->success()
                    ->send();
            })
            ->requiresConfirmation()
            ->modalHeading('Nonaktifkan Anggota')
            ->modalDescription('Anggota tidak bisa memakai layanan koperasi selama nonaktif. Data dan simpanan tetap tersimpan, dan dapat diaktifkan kembali kapan saja.')
            ->modalSubmitActionLabel('Nonaktifkan');
    }
}
