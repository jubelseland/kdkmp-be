<?php

namespace App\Services\Simkopdes;

use RuntimeException;

final class SimkopdesCrypto
{
    public function __construct(
        private readonly string $secretKey,
        private readonly string $secretIv,
    ) {
        if ($this->secretKey === '' || $this->secretIv === '') {
            throw new RuntimeException('Simkopdes secret key / IV is not configured.');
        }
    }

    public static function fromConfig(): self
    {
        return new self(
            (string) config('simkopdes.secret_key', ''),
            (string) config('simkopdes.secret_key_iv', ''),
        );
    }

    public function encryptString(string $plaintext): string
    {
        $ciphertext = openssl_encrypt(
            $plaintext,
            'AES-256-CBC',
            $this->secretKey,
            0,
            $this->normalizeIv($this->secretIv),
        );

        if ($ciphertext === false) {
            throw new RuntimeException('Failed encrypting payload for Simkopdes.');
        }

        // OpenSSL default output (options=0) is base64-encoded string.
        return $ciphertext;
    }

    public function decryptString(string $ciphertextBase64): string
    {
        $plaintext = openssl_decrypt(
            $ciphertextBase64,
            'AES-256-CBC',
            $this->secretKey,
            0,
            $this->normalizeIv($this->secretIv),
        );

        if ($plaintext === false) {
            throw new RuntimeException('Failed decrypting payload for Simkopdes.');
        }

        return $plaintext;
    }

    /**
     * @param  array<mixed>  $payload
     */
    public function encryptJson(array $payload): string
    {
        $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($json === false) {
            throw new RuntimeException('Failed encoding JSON payload for Simkopdes.');
        }

        return $this->encryptString($json);
    }

    /**
     * @return array<string, mixed>
     */
    public function decryptJson(string $ciphertextBase64): array
    {
        $json = $this->decryptString($ciphertextBase64);
        $decoded = json_decode($json, true);

        if (! is_array($decoded)) {
            throw new RuntimeException('Decrypted Simkopdes payload is not a JSON object.');
        }

        return $decoded;
    }

    private function normalizeIv(string $iv): string
    {
        /**
         * AES-256-CBC IV must be 16 bytes.
         * If the provided IV is longer, we truncate; if shorter, we pad with null bytes.
         * This keeps runtime strictness while preventing openssl warnings.
         */
        $ivBytes = $iv;
        if (strlen($ivBytes) > 16) {
            return substr($ivBytes, 0, 16);
        }

        return str_pad($ivBytes, 16, "\0");
    }
}
