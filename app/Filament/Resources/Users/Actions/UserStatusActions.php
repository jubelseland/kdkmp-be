<?php

namespace App\Filament\Resources\Users\Actions;

use App\Models\User;
use App\Services\UserStatusBatchResult;
use App\Services\UserStatusChange;
use App\Services\UserStatusService;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Notifications\Notification;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use RuntimeException;

/**
 * Tombol Setujui / Tolak pada baris dan aksi massal tabel pengguna.
 * Tombol hanyalah tampilan; otorisasi sebenarnya dipaksakan UserStatusService saat aksi dijalankan.
 */
final class UserStatusActions
{
    public static function approve(): Action
    {
        return Action::make('approve')
            ->label('Setujui')
            ->icon('heroicon-o-check-badge')
            ->color('success')
            ->visible(fn (User $record): bool => self::actor() !== null && self::service()->canApprove(self::actor(), $record))
            ->requiresConfirmation()
            ->modalHeading(fn (User $record): string => "Setujui akun {$record->name}?")
            ->modalDescription('Akun akan berstatus Disetujui dan dapat masuk ke sistem. Notifikasi dikirim ke email bila tersedia.')
            ->modalSubmitActionLabel('Setujui')
            ->action(fn (User $record) => self::runSingle($record, 'approve'));
    }

    public static function reject(): Action
    {
        return Action::make('reject')
            ->label('Tolak')
            ->icon('heroicon-o-x-circle')
            ->color('danger')
            ->visible(fn (User $record): bool => self::actor() !== null && self::service()->canReject(self::actor(), $record))
            ->requiresConfirmation()
            ->modalHeading(fn (User $record): string => "Tolak akun {$record->name}?")
            ->modalDescription('Akun akan berstatus Ditolak dan tidak dapat masuk ke sistem. Notifikasi dikirim ke email bila tersedia.')
            ->modalSubmitActionLabel('Tolak')
            ->action(fn (User $record) => self::runSingle($record, 'reject'));
    }

    public static function approveBulk(): BulkAction
    {
        return BulkAction::make('approve')
            ->label('Setujui Terpilih')
            ->icon('heroicon-o-check-badge')
            ->color('success')
            ->visible(fn (): bool => self::actor() !== null && self::service()->canUseActions(self::actor(), approve: true))
            ->requiresConfirmation()
            ->modalDescription('Hanya akun berstatus Menunggu atau Ditolak, dan yang berada dalam kewenangan Anda, yang akan disetujui. Sisanya dilewati.')
            ->action(fn (Collection $records) => self::runBulk($records, 'approve'))
            ->deselectRecordsAfterCompletion();
    }

    public static function rejectBulk(): BulkAction
    {
        return BulkAction::make('reject')
            ->label('Tolak Terpilih')
            ->icon('heroicon-o-x-circle')
            ->color('danger')
            ->visible(fn (): bool => self::actor() !== null && self::service()->canUseActions(self::actor(), approve: false))
            ->requiresConfirmation()
            ->modalDescription('Hanya akun berstatus Menunggu, dan yang berada dalam kewenangan Anda, yang akan ditolak. Sisanya dilewati.')
            ->action(fn (Collection $records) => self::runBulk($records, 'reject'))
            ->deselectRecordsAfterCompletion();
    }

    private static function runSingle(User $record, string $verb): void
    {
        $actor = self::actor();
        $approved = $verb === 'approve';

        try {
            $change = $approved
                ? self::service()->approve($actor, $record)
                : self::service()->reject($actor, $record);
        } catch (AuthorizationException|RuntimeException $e) {
            Notification::make()
                ->title($approved ? 'Gagal menyetujui akun' : 'Gagal menolak akun')
                ->body($e->getMessage())
                ->danger()
                ->send();

            return;
        }

        Notification::make()
            ->title($approved ? 'Akun disetujui' : 'Akun ditolak')
            ->body("Akun {$record->name} ".($approved ? 'disetujui' : 'ditolak').'. '.self::emailNote($change))
            ->color($change->emailFailed ? 'warning' : 'success')
            ->icon($change->emailFailed ? 'heroicon-o-exclamation-triangle' : 'heroicon-o-check-circle')
            ->send();
    }

    /**
     * @param  Collection<int, User>  $records
     */
    private static function runBulk(Collection $records, string $verb): void
    {
        $approved = $verb === 'approve';
        $result = $approved
            ? self::service()->approveMany(self::actor(), $records)
            : self::service()->rejectMany(self::actor(), $records);

        $title = $approved ? 'disetujui' : 'ditolak';
        $notification = Notification::make()
            ->title($result->changed > 0 ? "{$result->changed} akun {$title}" : "Tidak ada akun yang {$title}")
            ->body(self::batchBody($result));

        match (true) {
            $result->changed === 0 => $notification->danger(),
            $result->skipped() > 0 || $result->emailFailed > 0 => $notification->warning(),
            default => $notification->success(),
        };

        $notification->send();
    }

    private static function batchBody(UserStatusBatchResult $result): string
    {
        $lines = [];

        if ($result->changed > 0) {
            $lines[] = "{$result->emailSent} email notifikasi terkirim".($result->emailFailed > 0 ? ", {$result->emailFailed} gagal terkirim." : '.');
        }

        if ($result->forbidden > 0) {
            $lines[] = "{$result->forbidden} akun dilewati karena di luar kewenangan Anda.";
        }

        if ($result->invalid > 0) {
            $lines[] = "{$result->invalid} akun dilewati karena statusnya tidak dapat diubah dengan aksi ini.";
        }

        return implode(' ', $lines);
    }

    private static function emailNote(UserStatusChange $change): string
    {
        return match (true) {
            $change->emailSent => 'Email notifikasi terkirim.',
            $change->emailFailed => 'Status tersimpan, tetapi email notifikasi gagal terkirim.',
            default => 'Tidak ada alamat email, notifikasi tidak dikirim.',
        };
    }

    private static function actor(): ?User
    {
        $user = Auth::user();

        return $user instanceof User ? $user : null;
    }

    private static function service(): UserStatusService
    {
        return app(UserStatusService::class);
    }
}
