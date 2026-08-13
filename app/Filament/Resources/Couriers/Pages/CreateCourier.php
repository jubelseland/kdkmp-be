<?php

namespace App\Filament\Resources\Couriers\Pages;

use App\Data\CourierStoreResult;
use App\Filament\Resources\Couriers\CourierResource;
use App\Services\CourierAdminCreateService;
use App\Services\FontteWhatsAppService;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

class CreateCourier extends CreateRecord
{
    protected static string $resource = CourierResource::class;

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }

    public function getTitle(): string
    {
        return 'Pendaftaran Kurir Baru';
    }

    protected function handleRecordCreation(array $data): Model
    {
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
        }

        return $result->courier;
    }

    private function notifyCourierCredentials(CourierStoreResult $result, string $email): void
    {
        $courier = $result->courier->loadMissing('cooperative');

        try {
            $waResult = (new FontteWhatsAppService)
                ->sendCourierCredentials($courier, $email, (string) $result->plainPassword);

            if ($waResult['success']) {
                Notification::make()
                    ->title($result->restored ? 'Kurir dipulihkan' : 'Kurir berhasil didaftarkan')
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
            ->title($result->restored ? 'Kurir dipulihkan' : 'Kurir berhasil didaftarkan')
            ->warning()
            ->body('Kurir tersimpan, namun gagal mengirim kredensial via WhatsApp. Silakan berikan kredensial secara manual.')
            ->persistent()
            ->send();
    }
}
