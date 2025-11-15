<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Cache;

/**
 * Service untuk geocoding menggunakan Nominatim (OpenStreetMap)
 * 100% GRATIS - Tidak perlu API key
 */
class GeocodingService
{
    /**
     * Base URL Nominatim API
     */
    const NOMINATIM_URL = 'https://nominatim.openstreetmap.org';

    /**
     * User agent untuk Nominatim (required by their policy)
     */
    const USER_AGENT = 'KDMP-Koperasi-App/1.0';

    /**
     * Cache duration dalam detik (24 jam)
     */
    const CACHE_DURATION = 86400;

    /**
     * Convert alamat menjadi koordinat (Geocoding)
     *
     * @param string $address Alamat lengkap
     * @param string|null $countryCode Kode negara (default: 'id' untuk Indonesia)
     * @return array|null ['latitude' => float, 'longitude' => float, 'display_name' => string]
     */
    public function geocode(string $address, ?string $countryCode = 'id'): ?array
    {
        if (empty($address)) {
            return null;
        }

        // Cache key
        $cacheKey = 'geocode_' . md5($address . $countryCode);

        // Check cache
        if (Cache::has($cacheKey)) {
            return Cache::get($cacheKey);
        }

        try {
            // Call Nominatim API
            $response = Http::withHeaders([
                'User-Agent' => self::USER_AGENT,
            ])->get(self::NOMINATIM_URL . '/search', [
                'q' => $address,
                'format' => 'json',
                'countrycodes' => $countryCode,
                'limit' => 1,
                'addressdetails' => 1,
            ]);

            if ($response->successful() && !empty($response->json())) {
                $data = $response->json()[0];

                $result = [
                    'latitude' => (float) $data['lat'],
                    'longitude' => (float) $data['lon'],
                    'display_name' => $data['display_name'] ?? $address,
                    'address_details' => $data['address'] ?? null,
                ];

                // Cache result
                Cache::put($cacheKey, $result, self::CACHE_DURATION);

                return $result;
            }

            return null;
        } catch (\Exception $e) {
            \Log::error('Geocoding failed: ' . $e->getMessage());
            return null;
        }
    }

    /**
     * Convert koordinat menjadi alamat (Reverse Geocoding)
     *
     * @param float $latitude
     * @param float $longitude
     * @return array|null ['address' => string, 'address_details' => array]
     */
    public function reverseGeocode(float $latitude, float $longitude): ?array
    {
        // Validasi koordinat
        if ($latitude < -90 || $latitude > 90 || $longitude < -180 || $longitude > 180) {
            return null;
        }

        // Cache key
        $cacheKey = 'reverse_geocode_' . md5($latitude . '_' . $longitude);

        // Check cache
        if (Cache::has($cacheKey)) {
            return Cache::get($cacheKey);
        }

        try {
            // Call Nominatim API
            $response = Http::withHeaders([
                'User-Agent' => self::USER_AGENT,
            ])->get(self::NOMINATIM_URL . '/reverse', [
                'lat' => $latitude,
                'lon' => $longitude,
                'format' => 'json',
                'addressdetails' => 1,
            ]);

            if ($response->successful()) {
                $data = $response->json();

                $result = [
                    'address' => $data['display_name'] ?? null,
                    'address_details' => $data['address'] ?? null,
                ];

                // Cache result
                Cache::put($cacheKey, $result, self::CACHE_DURATION);

                return $result;
            }

            return null;
        } catch (\Exception $e) {
            \Log::error('Reverse geocoding failed: ' . $e->getMessage());
            return null;
        }
    }

    /**
     * Validasi koordinat
     *
     * @param float $latitude
     * @param float $longitude
     * @return bool
     */
    public function validateCoordinates(float $latitude, float $longitude): bool
    {
        return $latitude >= -90 && $latitude <= 90 && $longitude >= -180 && $longitude <= 180;
    }

    /**
     * Format koordinat untuk display
     *
     * @param float $latitude
     * @param float $longitude
     * @return string
     */
    public function formatCoordinates(float $latitude, float $longitude): string
    {
        return number_format($latitude, 6) . ', ' . number_format($longitude, 6);
    }
}

