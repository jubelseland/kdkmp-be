<?php

namespace App\Services\Simkopdes;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Throwable;

final class SimkopdesHttpExceptionMapper
{
    public function userMessage(Throwable $exception, ?string $context = null): string
    {
        if ($exception instanceof RequestException && $exception->response instanceof Response) {
            return $this->fromHttpResponse(
                $exception->response->status(),
                (array) $exception->response->json(),
                (string) $exception->response->body(),
                $context,
            );
        }

        if ($exception instanceof ConnectionException) {
            return 'Tidak dapat terhubung ke server SIMKOPDES. Periksa koneksi jaringan atau konfigurasi URL API.';
        }

        $message = trim($exception->getMessage());
        if ($message !== '' && ! $this->looksLikeRawHttpClientMessage($message)) {
            return $message;
        }

        return $context
            ?? 'Terjadi kesalahan saat menghubungi SIMKOPDES. Coba lagi atau hubungi tim teknis.';
    }

    /**
     * @param  array<string, mixed>|null  $json
     */
    public function fromHttpResponse(int $status, ?array $json, string $body = '', ?string $context = null): string
    {
        $apiMessage = $this->extractApiMessage($json);
        $haystack = strtolower($apiMessage.' '.$body);

        if (str_contains($haystack, 'cooperative not found')) {
            return 'Koperasi dengan NIKOP ini tidak ditemukan di SIMKOPDES. Periksa NIKOP pada profil koperasi.';
        }

        if (
            str_contains($haystack, 'partnership')
            && (str_contains($haystack, 'not found') || str_contains($haystack, 'invalid') || str_contains($haystack, 'tidak'))
        ) {
            return 'Kode partnership tidak cocok atau belum terdaftar. Minta kode yang benar ke tim SIMKOPDES untuk NIKOP ini.';
        }

        if (str_contains($haystack, 'partnership code') || str_contains($haystack, 'partnership_code')) {
            return 'Kode partnership tidak valid. Periksa kembali kode dari tim SIMKOPDES.';
        }

        if ($apiMessage !== '') {
            return $this->wrapWithContext($apiMessage, $context, $status);
        }

        return match ($status) {
            401 => 'Autentikasi SIMKOPDES gagal. Periksa Customer Identification Number dan secret key di konfigurasi.',
            403 => 'Akses ke SIMKOPDES ditolak.',
            404 => $context
                ? "{$context}: data tidak ditemukan di SIMKOPDES."
                : 'Data tidak ditemukan di SIMKOPDES.',
            422 => $context
                ? "{$context}: periksa kode partnership, NIKOP, dan file PDF dokumen kerjasama."
                : 'Data tidak valid. Periksa kode partnership, NIKOP, dan file PDF dokumen kerjasama.',
            500, 502, 503, 504 => 'Server SIMKOPDES sedang bermasalah. Coba lagi beberapa saat.',
            default => $context
                ? "{$context} (HTTP {$status})."
                : "Permintaan ke SIMKOPDES gagal (HTTP {$status}).",
        };
    }

    /**
     * @param  array<string, mixed>|null  $json
     */
    private function extractApiMessage(?array $json): string
    {
        if ($json === null) {
            return '';
        }

        foreach (['message', 'error'] as $key) {
            $value = $json[$key] ?? null;
            if (is_string($value) && trim($value) !== '') {
                return trim($value);
            }
        }

        $errors = $json['errors'] ?? null;
        if (! is_array($errors)) {
            return '';
        }

        $messages = [];
        foreach ($errors as $fieldErrors) {
            if (is_string($fieldErrors) && trim($fieldErrors) !== '') {
                $messages[] = trim($fieldErrors);

                continue;
            }

            if (! is_array($fieldErrors)) {
                continue;
            }

            foreach ($fieldErrors as $message) {
                if (is_string($message) && trim($message) !== '') {
                    $messages[] = trim($message);
                }
            }
        }

        return implode(' ', array_values(array_unique($messages)));
    }

    private function wrapWithContext(string $apiMessage, ?string $context, int $status): string
    {
        if ($context === null) {
            return $apiMessage;
        }

        if ($status === 422) {
            return "{$context}: {$apiMessage}";
        }

        return $apiMessage;
    }

    private function looksLikeRawHttpClientMessage(string $message): bool
    {
        return str_contains($message, 'HTTP request returned status code');
    }
}
