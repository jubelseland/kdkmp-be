<?php

namespace App\Filament\Resources\Members\Actions;

use App\Services\Simkopdes\SimkopdesMemberPullService;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Auth;
use Throwable;

final class PullSimkopdesMembersAction
{
    public static function make(): Action
    {
        return Action::make('pullSimkopdesMembers')
            ->label('Tarik Anggota SIMKOPDES')
            ->icon(Heroicon::OutlinedCloudArrowDown)
            ->color('gray')
            ->visible(fn (): bool => SyncSimkopdesMembersAction::canShow())
            ->authorize(fn (): bool => Auth::user()?->can('Create:Member') ?? false)
            ->requiresConfirmation()
            ->modalHeading('Tarik anggota dari SIMKOPDES?')
            ->modalDescription(function (): string {
                try {
                    $preview = app(SimkopdesMemberPullService::class)->preview(Filament::getTenant());
                } catch (Throwable $exception) {
                    report($exception);

                    return 'Data SIMKOPDES tidak dapat diambil. Coba lagi beberapa saat.';
                }

                $new = count($preview['new']);

                return "{$new} anggota baru akan ditambahkan. {$preview['existing']} sudah terdaftar dan tidak diubah."
                    .($preview['invalid'] > 0 ? " {$preview['invalid']} dilewati karena NIK atau nama tidak lengkap." : '')
                    .($new > 0 ? ' Anggota baru langsung aktif, dibuatkan rekening simpanan dan tagihan simpanan pokok, dengan tanggal bergabung hari ini.' : '');
            })
            ->modalSubmitActionLabel('Tarik')
            ->action(function (SimkopdesMemberPullService $service): void {
                try {
                    $result = $service->import(Filament::getTenant());
                } catch (Throwable $exception) {
                    report($exception);
                    Notification::make()->title('Gagal menarik anggota')->body('Data SIMKOPDES tidak dapat diambil.')->danger()->send();

                    return;
                }

                Notification::make()
                    ->title("{$result['created']} anggota ditambahkan")
                    ->body("{$result['existing']} sudah terdaftar, {$result['invalid']} dilewati, {$result['failed']} gagal.")
                    ->status($result['failed'] > 0 ? 'warning' : 'success')
                    ->send();
            });
    }
}
