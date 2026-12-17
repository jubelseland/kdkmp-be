<?php

namespace App\Filament\Resources\Members\Actions;

use App\Models\Member;
use App\Services\MemberActivationService;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

class ApproveMemberAction
{
    public static function make(): Action
    {
        return Action::make('approve')
            ->label('Setujui')
            ->icon('heroicon-o-check-badge')
            ->color('success')
            ->authorize(fn (Model $record): bool => Auth::user()?->can('update', $record) ?? false)
            ->visible(fn (Model $record): bool => $record->membership_status === 'pending')
            ->action(function (Member $record, array $data): void {
                // Syarat yang sama dipakai saat anggota langsung diaktifkan dari formulir tambah anggota.
                $reason = app(MemberActivationService::class)->blockingReason((int) $record->cooperative_id);

                if ($reason !== null) {
                    Notification::make()
                        ->title('Tidak dapat menyetujui anggota')
                        ->body($reason)
                        ->danger()
                        ->persistent()
                        ->send();

                    return;
                }

                try {
                    $record->approve(Auth::id());

                    Notification::make()
                        ->title('Anggota Disetujui')
                        ->body("Anggota '{$record->full_name}' telah disetujui dan rekening simpanan telah dibuat")
                        ->success()
                        ->send();
                } catch (\Exception $e) {
                    Notification::make()
                        ->title('Gagal menyetujui anggota')
                        ->body($e->getMessage())
                        ->danger()
                        ->persistent()
                        ->send();
                }
            })
            ->requiresConfirmation()
            ->modalHeading('Setujui Pendaftaran Anggota')
            ->modalDescription('Apakah Anda yakin ingin menyetujui pendaftaran anggota ini? Rekening simpanan akan dibuat otomatis')
            ->modalSubmitActionLabel('Setujui');
    }
}
