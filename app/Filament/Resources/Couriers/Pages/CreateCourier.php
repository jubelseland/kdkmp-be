<?php

namespace App\Filament\Resources\Couriers\Pages;

use App\Filament\Resources\Couriers\CourierResource;
use App\Helpers\CourierCodeGenerator;
use App\Services\FontteWhatsAppService;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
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

    protected function handleRecordCreation(array $data): \Illuminate\Database\Eloquent\Model
    {
        return DB::transaction(function () use ($data) {
            // Auto-generate code before creation
            $cooperativeId = \Filament\Facades\Filament::getTenant()?->id;
            if ($cooperativeId && empty($data['code'])) {
                $data['code'] = CourierCodeGenerator::generate($cooperativeId);
            }

            // Create courier first
            // Wallet akan otomatis dibuat oleh CourierObserver saat courier created
            $courier = parent::handleRecordCreation($data);

            // Handle user creation if data provided
            if (!empty($data['user']['email']) && !empty($data['user']['name']) && !empty($data['user']['password'])) {
                // Simpan password plain text sementara (hanya di memory, tidak di database)
                $plainPassword = $data['user']['password'];
                $email = $data['user']['email'];

                // Create user dengan password yang sudah di-hash
                $user = \App\Models\User::create([
                    'name' => $data['user']['name'],
                    'email' => $email,
                    'password' => Hash::make($plainPassword),
                    'cooperative_id' => $courier->cooperative_id,
                ]);

                // Update courier with user_id
                $courier->update(['user_id' => $user->id]);

                // Reload courier dengan relationship
                $courier->load('cooperative');

                // Kirim kredensial via WhatsApp
                try {
                    $waService = new FontteWhatsAppService();
                    $result = $waService->sendCourierCredentials($courier, $email, $plainPassword);

                    if ($result['success']) {
                        Notification::make()
                            ->title('Kurir berhasil didaftarkan')
                            ->success()
                            ->body('Kredensial login telah dikirim ke WhatsApp kurir.')
                            ->send();
                    } else {
                        // Jika gagal kirim WA, tetap tampilkan notifikasi dengan info kredensial
                        Log::warning("Failed to send WA credentials to courier {$courier->id}: " . $result['message']);

                        Notification::make()
                            ->title('Kurir berhasil didaftarkan')
                            ->warning()
                            ->body('Kurir berhasil didaftarkan, namun gagal mengirim kredensial via WhatsApp. Silakan berikan kredensial secara manual.')
                            ->persistent()
                            ->send();
                    }
                } catch (\Exception $e) {
                    Log::error("Error sending WA credentials to courier {$courier->id}: " . $e->getMessage());

                    Notification::make()
                        ->title('Kurir berhasil didaftarkan')
                        ->warning()
                        ->body('Kurir berhasil didaftarkan, namun terjadi kesalahan saat mengirim kredensial via WhatsApp. Silakan berikan kredensial secara manual.')
                        ->persistent()
                        ->send();
                }

                // Password plain text sekarang sudah tidak ada di memory (tidak pernah disimpan di database)
                // Hanya ada di variable $plainPassword yang akan dihapus setelah function selesai
            }

            return $courier;
        });
    }
}
