<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Exceptions\GeocodingOperationException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Geocoding\GeocodeRequest;
use App\Http\Requests\Geocoding\ReverseGeocodeRequest;
use App\Http\Requests\Geocoding\ValidateCoordinatesRequest;
use App\Services\GeocodingService;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;

class GeocodingController extends Controller
{
    use ApiResponse;

    public function __construct(
        private readonly GeocodingService $geocodingService,
    ) {}

    public function geocode(GeocodeRequest $request): JsonResponse
    {
        try {
            $validated = $request->validated();
            $result = $this->geocodingService->geocode(
                $validated['address'],
                $validated['country_code'] ?? 'id',
            );

            if (! $result) {
                throw GeocodingOperationException::addressNotFound();
            }

            return $this->successResponse([
                'latitude' => $result['latitude'],
                'longitude' => $result['longitude'],
                'display_name' => $result['display_name'],
                'address_details' => $result['address_details'],
                'formatted_coordinates' => $this->geocodingService->formatCoordinates(
                    $result['latitude'],
                    $result['longitude'],
                ),
            ], 'Geocoding berhasil');
        } catch (GeocodingOperationException $e) {
            return $this->errorResponse($e->getMessage(), $e->statusCode, $e->errors, $e->errorCode);
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal melakukan geocoding', $e);
        }
    }

    public function reverseGeocode(ReverseGeocodeRequest $request): JsonResponse
    {
        try {
            $validated = $request->validated();
            $latitude = (float) $validated['latitude'];
            $longitude = (float) $validated['longitude'];

            $result = $this->geocodingService->reverseGeocode($latitude, $longitude);

            if (! $result) {
                throw GeocodingOperationException::coordinatesNotFound();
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
        } catch (GeocodingOperationException $e) {
            return $this->errorResponse($e->getMessage(), $e->statusCode, $e->errors, $e->errorCode);
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal melakukan reverse geocoding', $e);
        }
    }

    public function validateCoordinates(ValidateCoordinatesRequest $request): JsonResponse
    {
        try {
            $validated = $request->validated();
            $latitude = (float) $validated['latitude'];
            $longitude = (float) $validated['longitude'];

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
