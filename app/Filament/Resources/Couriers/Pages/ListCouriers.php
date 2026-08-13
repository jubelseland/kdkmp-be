<?php

namespace App\Filament\Resources\Couriers\Pages;

use App\Data\CourierStoreResult;
use App\Filament\Resources\Couriers\CourierResource;
use App\Models\Courier;
use App\Services\CourierAdminCreateService;
use App\Services\FontteWhatsAppService;
use Filament\Actions\CreateAction;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

class ListCouriers extends ListRecords
{
    protected static string $resource = CourierResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label('Tambah Kurir Baru')
                ->icon('heroicon-o-plus-circle')
                ->using(function (array $data): Courier {
                    $cooperativeId = (int) (Filament::getTenant()?->id
                        ?? Auth::user()?->cooperative_id);

                    $result = app(CourierAdminCreateService::class)
                        ->createOrRestore($data, $cooperativeId);

                    if ($result->plainPassword && ! empty($data['user']['email'])) {
                        $this->notifyCourierCredentials($result, (string) $data['user']['email']);
                    } elseif ($result->restored) {
                        Notification::make()
                            ->title('Kurir dipulihkan')
                            ->body("NIK \"{$result->courier->nik}\" pernah dipakai sebelumnya. Data lama telah dipulihkan.")
                            ->success()
                            ->send();
                    } else {
                        Notification::make()
                            ->title('Kurir ditambahkan')
                            ->success()
                            ->send();
                    }

                    return $result->courier;
                })
                ->successNotification(null),
        ];
    }

    private function notifyCourierCredentials(CourierStoreResult $result, string $email): void
    {
        $courier = $result->courier->loadMissing('cooperative');

        try {
            $waResult = (new FontteWhatsAppService)
                ->sendCourierCredentials($courier, $email, (string) $result->plainPassword);

            if ($waResult['success']) {
                Notification::make()
                    ->title($result->restored ? 'Kurir dipulihkan' : 'Kurir ditambahkan')
                    ->success()
                    ->body('Kredensial login telah dikirim ke WhatsApp kurir.')
                    ->send();

                return;
            }

            Log::warning("Failed to send WA credentials to courier {$courier->id}: ".$waResult['message']);
        } catch (\Exception $e) {
            Log::error("Error sending WA credentials to courier {$courier->id}: ".$e->getMessage());
        }

        Notification::make()
            ->title($result->restored ? 'Kurir dipulihkan' : 'Kurir ditambahkan')
            ->warning()
            ->body('Kurir tersimpan, namun gagal mengirim kredensial via WhatsApp. Silakan berikan kredensial secara manual.')
            ->persistent()
            ->send();
    }
}
