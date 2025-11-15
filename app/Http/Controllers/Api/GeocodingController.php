<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\GeocodingService;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;

class GeocodingController extends Controller
{
    protected $geocodingService;

    public function __construct(GeocodingService $geocodingService)
    {
        $this->geocodingService = $geocodingService;
    }

    /**
     * Convert alamat menjadi koordinat (Geocoding)
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function geocode(Request $request): JsonResponse
    {
        $request->validate([
            'address' => 'required|string|min:5',
            'country_code' => 'nullable|string|size:2',
        ]);

        $address = $request->input('address');
        $countryCode = $request->input('country_code', 'id');

        $result = $this->geocodingService->geocode($address, $countryCode);

        if (!$result) {
            return response()->json([
                'success' => false,
                'message' => 'Alamat tidak ditemukan. Silakan coba dengan alamat yang lebih spesifik.',
            ], 404);
        }

        return response()->json([
            'success' => true,
            'message' => 'Geocoding berhasil',
            'data' => [
                'latitude' => $result['latitude'],
                'longitude' => $result['longitude'],
                'display_name' => $result['display_name'],
                'address_details' => $result['address_details'],
                'formatted_coordinates' => $this->geocodingService->formatCoordinates(
                    $result['latitude'],
                    $result['longitude']
                ),
            ],
        ]);
    }

    /**
     * Convert koordinat menjadi alamat (Reverse Geocoding)
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function reverseGeocode(Request $request): JsonResponse
    {
        $request->validate([
            'latitude' => 'required|numeric|between:-90,90',
            'longitude' => 'required|numeric|between:-180,180',
        ]);

        $latitude = (float) $request->input('latitude');
        $longitude = (float) $request->input('longitude');

        $result = $this->geocodingService->reverseGeocode($latitude, $longitude);

        if (!$result) {
            return response()->json([
                'success' => false,
                'message' => 'Koordinat tidak valid atau tidak ditemukan alamat.',
            ], 404);
        }

        return response()->json([
            'success' => true,
            'message' => 'Reverse geocoding berhasil',
            'data' => [
                'address' => $result['address'],
                'address_details' => $result['address_details'],
                'coordinates' => [
                    'latitude' => $latitude,
                    'longitude' => $longitude,
                    'formatted' => $this->geocodingService->formatCoordinates($latitude, $longitude),
                ],
            ],
        ]);
    }

    /**
     * Validasi koordinat
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function validateCoordinates(Request $request): JsonResponse
    {
        $request->validate([
            'latitude' => 'required|numeric',
            'longitude' => 'required|numeric',
        ]);

        $latitude = (float) $request->input('latitude');
        $longitude = (float) $request->input('longitude');

        $isValid = $this->geocodingService->validateCoordinates($latitude, $longitude);

        return response()->json([
            'success' => true,
            'message' => $isValid ? 'Koordinat valid' : 'Koordinat tidak valid',
            'data' => [
                'is_valid' => $isValid,
                'latitude' => $latitude,
                'longitude' => $longitude,
            ],
        ]);
    }
}
