<?php

namespace App\Helpers;

/**
 * Helper untuk menghitung jarak antara dua koordinat GPS
 * menggunakan Haversine Formula
 */
class DistanceCalculator
{
    /**
     * Radius bumi dalam kilometer
     */
    const EARTH_RADIUS_KM = 6371;

    /**
     * Hitung jarak antara dua koordinat GPS menggunakan Haversine formula
     *
     * @param float $lat1 Latitude titik pertama (dalam derajat)
     * @param float $lon1 Longitude titik pertama (dalam derajat)
     * @param float $lat2 Latitude titik kedua (dalam derajat)
     * @param float $lon2 Longitude titik kedua (dalam derajat)
     * @return float Jarak dalam kilometer (2 desimal)
     */
    public static function calculateDistance(
        float $lat1,
        float $lon1,
        float $lat2,
        float $lon2
    ): float {
        // Validasi input
        if ($lat1 < -90 || $lat1 > 90 || $lat2 < -90 || $lat2 > 90) {
            throw new \InvalidArgumentException('Latitude harus antara -90 dan 90 derajat');
        }

        if ($lon1 < -180 || $lon1 > 180 || $lon2 < -180 || $lon2 > 180) {
            throw new \InvalidArgumentException('Longitude harus antara -180 dan 180 derajat');
        }

        // Konversi derajat ke radian
        $lat1Rad = deg2rad($lat1);
        $lon1Rad = deg2rad($lon1);
        $lat2Rad = deg2rad($lat2);
        $lon2Rad = deg2rad($lon2);

        // Hitung perbedaan
        $deltaLat = $lat2Rad - $lat1Rad;
        $deltaLon = $lon2Rad - $lon1Rad;

        // Haversine formula
        // a = sin²(Δlat/2) + cos(lat1) × cos(lat2) × sin²(Δlon/2)
        $a = sin($deltaLat / 2) * sin($deltaLat / 2) +
            cos($lat1Rad) * cos($lat2Rad) *
            sin($deltaLon / 2) * sin($deltaLon / 2);

        // c = 2 × atan2(√a, √(1−a))
        $c = 2 * atan2(sqrt($a), sqrt(1 - $a));

        // distance = R × c
        $distance = self::EARTH_RADIUS_KM * $c;

        // Return dengan 2 desimal
        return round($distance, 2);
    }

    /**
     * Hitung jarak dalam meter
     *
     * @param float $lat1
     * @param float $lon1
     * @param float $lat2
     * @param float $lon2
     * @return float Jarak dalam meter
     */
    public static function calculateDistanceInMeters(
        float $lat1,
        float $lon1,
        float $lat2,
        float $lon2
    ): float {
        $distanceKm = self::calculateDistance($lat1, $lon1, $lat2, $lon2);
        return round($distanceKm * 1000, 2);
    }

    /**
     * Format jarak untuk display
     *
     * @param float $distanceKm Jarak dalam kilometer
     * @return string Formatted distance (e.g., "5.2 km" atau "850 m")
     */
    public static function formatDistance(float $distanceKm): string
    {
        if ($distanceKm < 1) {
            $meters = round($distanceKm * 1000);
            return $meters . ' m';
        }

        return number_format($distanceKm, 2, ',', '.') . ' km';
    }
}

