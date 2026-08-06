<?php

namespace App\Filament\Resources\Couriers\Pages;

use App\Filament\Resources\Couriers\CourierResource;
use App\Helpers\CourierCodeGenerator;
use App\Models\User;
use App\Services\FontteWhatsAppService;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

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
        return DB::transaction(function () use ($data) {
            // Auto-generate code before creation
            $cooperativeId = Filament::getTenant()?->id;
            if ($cooperativeId && empty($data['code'])) {
                $data['code'] = CourierCodeGenerator::generate($cooperativeId);
            }

            // Create courier first
            // Wallet akan otomatis dibuat oleh CourierObserver saat courier created
            $courier = parent::handleRecordCreation($data);

            // Handle user creation if data provided
            if (! empty($data['user']['email']) && ! empty($data['user']['name']) && ! empty($data['user']['password'])) {
                $plainPassword = $data['user']['password'];
                $email = $data['user']['email'];

                $activeUser = User::query()->where('email', $email)->first();
                if ($activeUser) {
                    throw ValidationException::withMessages([
                        'user.email' => 'Email sudah digunakan.',
                    ]);
                }

                $trashedUser = User::onlyTrashed()->where('email', $email)->first();
                if ($trashedUser) {
                    $trashedUser->restore();
                    $trashedUser->update([
                        'name' => $data['user']['name'],
                        'password' => Hash::make($plainPassword),
                        'cooperative_id' => $courier->cooperative_id,
                    ]);
                    $user = $trashedUser;
                } else {
                    $user = User::create([
                        'name' => $data['user']['name'],
                        'email' => $email,
                        'password' => Hash::make($plainPassword),
                        'cooperative_id' => $courier->cooperative_id,
                    ]);
                }

                $courier->update(['user_id' => $user->id]);

                // Reload courier dengan relationship
                $courier->load('cooperative');

                // Kirim kredensial via WhatsApp
                try {
                    $waService = new FontteWhatsAppService;
                    $result = $waService->sendCourierCredentials($courier, $email, $plainPassword);

                    if ($result['success']) {
                        Notification::make()
                            ->title('Kurir berhasil didaftarkan')
                            ->success()
                            ->body('Kredensial login telah dikirim ke WhatsApp kurir.')
                            ->send();
                    } else {
                        // Jika gagal kirim WA, tetap tampilkan notifikasi dengan info kredensial
                        Log::warning("Failed to send WA credentials to courier {$courier->id}: ".$result['message']);

                        Notification::make()
                            ->title('Kurir berhasil didaftarkan')
                            ->warning()
                            ->body('Kurir berhasil didaftarkan, namun gagal mengirim kredensial via WhatsApp. Silakan berikan kredensial secara manual.')
                            ->persistent()
                            ->send();
                    }
                } catch (\Exception $e) {
                    Log::error("Error sending WA credentials to courier {$courier->id}: ".$e->getMessage());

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
