<?php

namespace App\Services;

use App\Exceptions\OrderOperationException;
use App\Helpers\DistanceCalculator;
use App\Models\DeliverySetting;
use App\Models\Store;

/**
 * Service untuk menghitung ongkir berdasarkan jarak GPS dan berat produk
 */
class DeliveryFeeCalculator
{
    /**
     * Hitung ongkir berdasarkan jarak dan berat
     *
     * @param  int  $storeId  ID toko
     * @param  float  $destinationLat  Latitude alamat tujuan
     * @param  float  $destinationLon  Longitude alamat tujuan
     * @param  float  $totalWeight  Total berat produk dalam kg (default: 0)
     * @return array [
     *               'distance' => float,
     *               'base_fee' => float,
     *               'weight_fee' => float,
     *               'total_fee' => float,
     *               'breakdown' => array
     *               ]
     *
     * @throws \Exception
     */
    public function calculate(
        int $storeId,
        float $destinationLat,
        float $destinationLon,
        float $totalWeight = 0
    ): array {
        // 1. Ambil data toko
        $store = Store::find($storeId);

        if (! $store) {
            throw new \Exception("Toko dengan ID {$storeId} tidak ditemukan");
        }

        // 2. Validasi koordinat toko
        if (empty($store->latitude) || empty($store->longitude)) {
            return $this->returnZeroFee('Koordinat toko belum diatur');
        }

        // 3. Validasi koordinat tujuan
        if (empty($destinationLat) || empty($destinationLon)) {
            return $this->returnZeroFee('Koordinat alamat pengiriman belum diatur');
        }

        // 4. Ambil delivery settings untuk koperasi
        $deliverySetting = DeliverySetting::where('cooperative_id', $store->cooperative_id)
            ->where('is_active', true)
            ->first();

        if (! $deliverySetting) {
            return $this->returnZeroFee('Pengaturan ongkir belum diatur untuk koperasi ini');
        }

        // 5. Hitung jarak menggunakan Haversine
        $distance = DistanceCalculator::calculateDistance(
            (float) $store->latitude,
            (float) $store->longitude,
            $destinationLat,
            $destinationLon
        );

        // 6. Hitung base fee berdasarkan jarak
        $baseFee = 0;
        $minimumApplied = false;

        if ($distance < $deliverySetting->minimum_distance_km) {
            // Jika jarak < minimum_distance_km → pakai minimum_fee
            $baseFee = (float) $deliverySetting->minimum_fee;
            $minimumApplied = true;
        } else {
            // Jika jarak >= minimum_distance_km → jarak × price_per_km
            $baseFee = $distance * (float) $deliverySetting->price_per_km;
        }

        // 7. Hitung weight fee
        $weightFee = 0;
        $weightThresholdExceeded = false;

        if ($totalWeight > $deliverySetting->weight_threshold_kg) {
            $weightFee = (float) $deliverySetting->additional_fee;
            $weightThresholdExceeded = true;
        }

        // 8. Total ongkir
        $totalFee = $baseFee + $weightFee;

        // 9. Return hasil perhitungan
        return [
            'distance' => $distance,
            'base_fee' => round($baseFee, 2),
            'weight_fee' => round($weightFee, 2),
            'total_fee' => round($totalFee, 2),
            'breakdown' => [
                'distance_km' => $distance,
                'price_per_km' => (float) $deliverySetting->price_per_km,
                'minimum_distance_km' => (float) $deliverySetting->minimum_distance_km,
                'minimum_fee' => (float) $deliverySetting->minimum_fee,
                'minimum_applied' => $minimumApplied,
                'weight_kg' => $totalWeight,
                'weight_threshold_kg' => (float) $deliverySetting->weight_threshold_kg,
                'weight_threshold_exceeded' => $weightThresholdExceeded,
                'additional_fee' => (float) $deliverySetting->additional_fee,
            ],
        ];
    }

    /**
     * Sama dengan calculate(), tetapi menolak bila ongkir tidak bisa dihitung
     * (koordinat atau pengaturan ongkir belum ada), supaya tidak menjadi gratis.
     *
     * @return array{distance: float, base_fee: float, weight_fee: float, total_fee: float, breakdown: array<string, mixed>}
     *
     * @throws OrderOperationException
     */
    public function calculateOrFail(int $storeId, float $destinationLat, float $destinationLon, float $totalWeight = 0): array
    {
        $result = $this->calculate($storeId, $destinationLat, $destinationLon, $totalWeight);

        if (isset($result['breakdown']['reason'])) {
            throw OrderOperationException::unprocessable(
                'Pengantaran belum tersedia: '.$result['breakdown']['reason'].'. Silakan pilih ambil di toko.',
                'order.delivery_unavailable',
            );
        }

        return $result;
    }

    /**
     * Return zero fee dengan alasan
     */
    private function returnZeroFee(string $reason): array
    {
        return [
            'distance' => 0,
            'base_fee' => 0,
            'weight_fee' => 0,
            'total_fee' => 0,
            'breakdown' => [
                'reason' => $reason,
                'distance_km' => 0,
                'price_per_km' => 0,
                'minimum_distance_km' => 0,
                'minimum_fee' => 0,
                'minimum_applied' => false,
                'weight_kg' => 0,
                'weight_threshold_kg' => 0,
                'weight_threshold_exceeded' => false,
                'additional_fee' => 0,
            ],
        ];
    }
}
