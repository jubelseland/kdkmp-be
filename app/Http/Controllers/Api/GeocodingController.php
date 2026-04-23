<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\GeocodingService;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class GeocodingController extends Controller
{
    use ApiResponse;

    protected $geocodingService;

    public function __construct(GeocodingService $geocodingService)
    {
        $this->geocodingService = $geocodingService;
    }

    /**
     * Convert alamat menjadi koordinat (Geocoding)
     */
    public function geocode(Request $request): JsonResponse
    {
        try {
            $request->validate([
                'address' => 'required|string|min:5',
                'country_code' => 'nullable|string|size:2',
            ]);

            $address = $request->input('address');
            $countryCode = $request->input('country_code', 'id');

            $result = $this->geocodingService->geocode($address, $countryCode);

            if (! $result) {
                return $this->notFoundResponse('Alamat tidak ditemukan. Silakan coba dengan alamat yang lebih spesifik.');
            }

            return $this->successResponse([
                'latitude' => $result['latitude'],
                'longitude' => $result['longitude'],
                'display_name' => $result['display_name'],
                'address_details' => $result['address_details'],
                'formatted_coordinates' => $this->geocodingService->formatCoordinates(
                    $result['latitude'],
                    $result['longitude']
                ),
            ], 'Geocoding berhasil');
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal melakukan geocoding', $e);
        }
    }

    /**
     * Convert koordinat menjadi alamat (Reverse Geocoding)
     */
    public function reverseGeocode(Request $request): JsonResponse
    {
        try {
            $request->validate([
                'latitude' => 'required|numeric|between:-90,90',
                'longitude' => 'required|numeric|between:-180,180',
            ]);

            $latitude = (float) $request->input('latitude');
            $longitude = (float) $request->input('longitude');

            $result = $this->geocodingService->reverseGeocode($latitude, $longitude);

            if (! $result) {
                return $this->notFoundResponse('Koordinat tidak valid atau tidak ditemukan alamat.');
            }

            return $this->successResponse([
                'address' => $result['address'],
                'address_details' => $result['address_details'],
                'coordinates' => [
                    'latitude' => $latitude,
                    'longitude' => $longitude,
                    'formatted' => $this->geocodingService->formatCoordinates($latitude, $longitude),
                ],
            ], 'Reverse geocoding berhasil');
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal melakukan reverse geocoding', $e);
        }
    }

    /**
     * Validasi koordinat
     */
    public function validateCoordinates(Request $request): JsonResponse
    {
        try {
            $request->validate([
                'latitude' => 'required|numeric',
                'longitude' => 'required|numeric',
            ]);

            $latitude = (float) $request->input('latitude');
            $longitude = (float) $request->input('longitude');

            $isValid = $this->geocodingService->validateCoordinates($latitude, $longitude);

            return $this->successResponse([
                'is_valid' => $isValid,
                'latitude' => $latitude,
                'longitude' => $longitude,
            ], $isValid ? 'Koordinat valid' : 'Koordinat tidak valid');
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal memvalidasi koordinat', $e);
        }
    }
}
