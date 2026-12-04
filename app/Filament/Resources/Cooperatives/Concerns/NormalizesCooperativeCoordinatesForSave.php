<?php

namespace App\Filament\Resources\Cooperatives\Concerns;

trait NormalizesCooperativeCoordinatesForSave
{
    /**
     * Field peta Filament Google Maps mengirim state `location` (bukan kolom DB).
     * Pastikan `latitude` / `longitude` terisi sebelum create/update.
     */
    protected static function normalizeCooperativeCoordinatesForSave(array $data): array
    {
        if (isset($data['location']) && is_array($data['location'])) {
            $lat = $data['location']['lat'] ?? null;
            $lng = $data['location']['lng'] ?? null;

            if (($lat !== null && $lat !== '') && ($lng !== null && $lng !== '')) {
                $data['latitude'] = $lat;
                $data['longitude'] = $lng;
            }
        }

        unset($data['location']);

        return $data;
    }
}
