<?php

namespace App\Filament\Resources\Members\Actions;

use App\Models\Cooperative;
use App\Services\Simkopdes\SimkopdesOutboxService;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;

final class SyncSimkopdesMembersAction
{
    public static function make(): Action
    {
        return Action::make('syncSimkopdesMembers')
            ->label('Sync Data SIMKOPDES')
            ->icon(Heroicon::OutlinedCloudArrowUp)
            ->color('primary')
            ->visible(fn (): bool => self::canShow())
            ->requiresConfirmation()
            ->modalHeading('Kirim ke SIMKOPDES?')
            ->modalDescription(fn (): string => self::modalDescription())
            ->modalSubmitActionLabel('Kirim')
            ->action(function (SimkopdesOutboxService $outboxService): void {
                $cooperative = self::resolveCooperative();
                if (! $cooperative) {
                    Notification::make()
                        ->title('Koperasi tidak ditemukan')
                        ->warning()
                        ->send();

                    return;
                }

                $eligibleCount = $outboxService->countEligibleInitialActivationMembers($cooperative);
                if ($eligibleCount === 0) {
                    Notification::make()
                        ->title('Tidak ada anggota siap dikirim')
                        ->body('Perlu anggota Aktif dengan NIK terisi.')
                        ->warning()
                        ->send();

                    return;
                }

                $outboxes = $outboxService->enqueueInitialActivationMembers($cooperative);
                if ($outboxes->isEmpty()) {
                    Notification::make()
                        ->title('Pengiriman gagal')
                        ->body('Hubungi admin platform jika masalah berlanjut.')
                        ->warning()
                        ->send();

                    return;
                }

                $memberCount = $outboxes->sum(
                    fn ($outbox) => count(is_array($outbox->payload_json['anggota'] ?? null) ? $outbox->payload_json['anggota'] : []),
                );

                Notification::make()
                    ->title('Sedang dikirim')
                    ->body("{$memberCount} anggota dikirim ke pusat. Tunggu beberapa saat.")
                    ->success()
                    ->send();
            });
    }

    public static function canShow(): bool
    {
        if (! (bool) config('simkopdes.enabled')) {
            return false;
        }

        $cooperative = self::resolveCooperative();
        if (! $cooperative) {
            return false;
        }

        if (! filled($cooperative->nik)) {
            return false;
        }

        return $cooperative->simkopdes_partnership_verified_at !== null;
    }

    private static function modalDescription(): string
    {
        $cooperative = self::resolveCooperative();
        if (! $cooperative) {
            return 'Koperasi tidak ditemukan.';
        }

        $eligibleCount = app(SimkopdesOutboxService::class)
            ->countEligibleInitialActivationMembers($cooperative);

        if ($eligibleCount === 0) {
            return 'Belum ada anggota Aktif dengan NIK.';
        }

        $memberLabel = $eligibleCount === 1 ? '1 anggota aktif' : "{$eligibleCount} anggota aktif";

        return "Kirim {$memberLabel} ke pusat SIMKOPDES. Data yang sama akan diperbarui, bukan diduplikasi.";
    }

    private static function resolveCooperative(): ?Cooperative
    {
        $tenant = Filament::getTenant();

        return $tenant instanceof Cooperative ? $tenant : null;
    }
}
