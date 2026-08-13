<?php

namespace App\Services;

use App\Models\Courier;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class FontteWhatsAppService
{
    /**
     * Base URL Fonnte API
     */
    protected string $baseUrl;

    /**
     * API Token untuk Fonnte
     */
    protected string $apiToken;

    public function __construct()
    {
        $this->baseUrl = config('services.fonnte.base_url', env('FONTTE_BASE_URL', 'https://api.fonnte.com'));
        $this->apiToken = config('services.fonnte.api_token', env('FONTTE_API_TOKEN', ''));
    }

    /**
     * Kirim pesan WhatsApp via Fonnte
     *
     * @param  string  $phone  Nomor telepon (format: 6281234567890 tanpa +)
     * @param  string  $message  Pesan yang akan dikirim
     * @return array ['success' => bool, 'message' => string, 'data' => array|null]
     */
    public function sendMessage(string $phone, string $message): array
    {
        try {
            // Validasi API Token
            if (empty($this->apiToken)) {
                return [
                    'success' => false,
                    'message' => 'API Token Fonnte belum dikonfigurasi. Silakan set FONTTE_API_TOKEN di file .env',
                    'data' => null,
                ];
            }

            // Format nomor telepon (pastikan tanpa + dan dimulai dengan 62)
            $phone = $this->formatPhoneNumber($phone);

            if (! $phone) {
                return [
                    'success' => false,
                    'message' => 'Nomor telepon tidak valid',
                    'data' => null,
                ];
            }

            // Prepare request sesuai format API Fonnte
            $payload = [
                'target' => $phone,
                'message' => $message,
            ];

            // Send request ke Fonnte API
            // Format: POST https://api.fonnte.com/send
            // Header: Authorization: {token}
            $response = Http::withHeaders([
                'Authorization' => $this->apiToken,
                'Content-Type' => 'application/json',
            ])->post($this->baseUrl.'/send', $payload);

            $responseData = $response->json();

            if ($response->successful() && isset($responseData['status']) && $responseData['status'] === true) {
                Log::info("Fonnte WA message sent successfully to {$phone}", ['response' => $responseData]);

                return [
                    'success' => true,
                    'message' => 'Pesan berhasil dikirim',
                    'data' => $responseData,
                ];
            }

            // Log error response
            Log::error('Fonnte WA API error', [
                'status_code' => $response->status(),
                'response' => $responseData,
            ]);

            $errorMessage = $responseData['message'] ?? $responseData['detail'] ?? 'Gagal mengirim pesan WhatsApp';

            return [
                'success' => false,
                'message' => $errorMessage,
                'data' => $responseData,
            ];
        } catch (\Exception $e) {
            Log::error('Fonnte WA service error: '.$e->getMessage(), [
                'trace' => $e->getTraceAsString(),
            ]);

            return [
                'success' => false,
                'message' => 'Terjadi kesalahan saat mengirim pesan: '.$e->getMessage(),
                'data' => null,
            ];
        }
    }

    /**
     * Format nomor telepon untuk Fonnte
     * Format yang diharapkan: 6281234567890 (tanpa +, dimulai dengan 62)
     *
     * @param  string  $phone  Nomor telepon
     * @return string|null Nomor telepon yang sudah diformat atau null jika tidak valid
     */
    protected function formatPhoneNumber(string $phone): ?string
    {
        // Hapus semua karakter selain angka
        $phone = preg_replace('/[^0-9]/', '', $phone);

        // Jika kosong, return null
        if (empty($phone)) {
            return null;
        }

        // Jika dimulai dengan 0, ganti dengan 62
        if (substr($phone, 0, 1) === '0') {
            $phone = '62'.substr($phone, 1);
        }

        // Jika dimulai dengan +62, hapus +
        if (substr($phone, 0, 3) === '620') {
            // Sudah benar
        } elseif (substr($phone, 0, 2) !== '62') {
            // Jika tidak dimulai dengan 62, tambahkan 62
            $phone = '62'.$phone;
        }

        // Validasi minimal panjang (10 digit setelah 62)
        if (strlen($phone) < 12) {
            return null;
        }

        return $phone;
    }

    /**
     * Kirim kredensial login ke kurir via WhatsApp
     *
     * @param  string  $email  Email kurir
     * @param  string  $password  Password plain text (hanya untuk dikirim, tidak disimpan)
     * @return array ['success' => bool, 'message' => string]
     */
    public function sendCourierCredentials(Courier $courier, string $email, string $password): array
    {
        $cooperativeName = $courier->cooperative->name ?? 'Koperasi';
        $courierName = $courier->name;
        $courierCode = $courier->code;

        $message = "Halo {$courierName}!\n\n";
        $message .= "Selamat! Akun Anda telah terdaftar sebagai Mitra Kurir di {$cooperativeName}.\n\n";
        $message .= "📋 *Informasi Akun:*\n";
        $message .= "ID Kurir: {$courierCode}\n";
        $message .= "Email: {$email}\n";
        $message .= "Password: {$password}\n\n";
        $message .= "🔐 *Keamanan:*\n";
        $message .= "Mohon segera ubah password setelah login pertama kali untuk keamanan akun Anda.\n\n";
        $message .= "📱 *Akses Aplikasi:*\n";
        $message .= "Gunakan kredensial di atas untuk login ke aplikasi mobile kurir.\n";
        $message .= 'Download aplikasi di: '.config('app.mobile_apps.courier')."\n\n";
        $message .= 'Terima kasih!';

        return $this->sendMessage($courier->phone, $message);
    }
}
