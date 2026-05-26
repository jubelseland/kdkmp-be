<?php

namespace App\Services\Simkopdes;

use RuntimeException;

final class SimkopdesResponseDecoder
{
    /**
     * Decode `data` field from SIMKOPDES API response (encrypted base64 or plain array).
     *
     * @param  array<string, mixed>  $response
     * @return array<string, mixed>|null
     */
    public function decodeDataField(array $response, SimkopdesCrypto $crypto): ?array
    {
        if (! array_key_exists('data', $response)) {
            return null;
        }

        $data = $response['data'];

        if (is_array($data)) {
            return $data;
        }

        if (! is_string($data) || $data === '') {
            return null;
        }

        $plaintext = $crypto->decryptString($data);
        $decoded = json_decode($plaintext, true);

        if (! is_array($decoded)) {
            throw new RuntimeException('Simkopdes response data is not valid JSON after decryption.');
        }

        return $decoded;
    }
}
