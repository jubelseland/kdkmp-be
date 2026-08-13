<?php

namespace App\Services\Simkopdes;

use App\Models\Cooperative;
use App\Models\CooperativeBusinessActivity;
use App\Models\CooperativeOfficial;
use App\Models\Village;
use Illuminate\Support\Facades\DB;

final class SimkopdesCooperativeSyncService
{
    /**
     * Apply decrypted SIMKOPDES cooperative payload to local models (quiet update).
     *
     * @param  array<string, mixed>  $payload
     */
    public function apply(Cooperative $cooperative, array $payload): Cooperative
    {
        DB::transaction(function () use ($cooperative, $payload): void {
            $attributes = $this->mapAttributes($cooperative, $payload);

            if ($attributes !== []) {
                $cooperative->updateQuietly($attributes);
            }

            $this->syncOfficials($cooperative, $payload);
            $this->syncBusinessActivities($cooperative, $payload);
        });

        return $cooperative->refresh();
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function mapAttributes(Cooperative $cooperative, array $payload): array
    {
        /** @var array<string, mixed> $koperasi */
        $koperasi = is_array($payload['koperasi'] ?? null) ? $payload['koperasi'] : [];
        /** @var array<string, mixed> $kedudukan */
        $kedudukan = is_array($payload['kedudukan'] ?? null) ? $payload['kedudukan'] : [];

        $attributes = [];

        $nik = $this->stringOrNull($koperasi['nik'] ?? $koperasi['nikop'] ?? null);
        if ($nik !== null) {
            $attributes['nik'] = $nik;
        }

        $legalNumber = $this->stringOrNull($koperasi['nomor_sk'] ?? null);
        if ($legalNumber !== null) {
            $attributes['legal_number'] = $legalNumber;
        }

        $name = $this->stringOrNull($koperasi['nama_koperasi'] ?? $koperasi['nama_sk'] ?? null);
        if ($name !== null) {
            $attributes['name'] = $name;
        }

        $address = $this->stringOrNull($kedudukan['alamat'] ?? null);
        if ($address !== null && $this->isBlank($cooperative->address)) {
            $attributes['address'] = $address;
        }

        $rt = $this->stringOrNull($kedudukan['rt'] ?? null);
        if ($rt !== null && $this->isBlank($cooperative->rt)) {
            $attributes['rt'] = $rt;
        }

        $rw = $this->stringOrNull($kedudukan['rw'] ?? null);
        if ($rw !== null && $this->isBlank($cooperative->rw)) {
            $attributes['rw'] = $rw;
        }

        $postalCode = $this->stringOrNull($kedudukan['kode_pos'] ?? null);
        if ($postalCode !== null && $this->isBlank($cooperative->postal_code)) {
            $attributes['postal_code'] = $postalCode;
        }

        $villageId = $this->resolveVillageId($kedudukan);
        if ($villageId !== null && $cooperative->village_id === null) {
            $attributes['village_id'] = $villageId;
        }

        return $attributes;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function syncOfficials(Cooperative $cooperative, array $payload): void
    {
        $items = $payload['pengawas_pengurus'] ?? null;
        if (! is_array($items)) {
            return;
        }

        $now = now();

        CooperativeOfficial::query()
            ->where('cooperative_id', $cooperative->id)
            ->whereNotNull('synced_from_simkopdes_at')
            ->delete();

        foreach ($items as $item) {
            if (! is_array($item)) {
                continue;
            }

            $nik = $this->stringOrNull($item['nik'] ?? null);
            $name = $this->stringOrNull($item['nama'] ?? null);
            $boardRole = $this->stringOrNull($item['status'] ?? null);

            if ($nik === null || $name === null || $boardRole === null) {
                continue;
            }

            CooperativeOfficial::query()->create([
                'cooperative_id' => $cooperative->id,
                'nik' => $nik,
                'name' => $name,
                'npwp' => $this->stringOrNull($item['npwp'] ?? null),
                'phone' => $this->stringOrNull($item['no_hp'] ?? null),
                'board_role' => strtoupper($boardRole),
                'position' => $this->stringOrNull($item['jabatan'] ?? null) ?? '-',
                'gender' => $this->normalizeGender($item['jenis_kelamin'] ?? null),
                'synced_from_simkopdes_at' => $now,
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function syncBusinessActivities(Cooperative $cooperative, array $payload): void
    {
        $items = $payload['aktivitas_usaha'] ?? null;
        if (! is_array($items)) {
            return;
        }

        $now = now();

        CooperativeBusinessActivity::query()
            ->where('cooperative_id', $cooperative->id)
            ->whereNotNull('synced_from_simkopdes_at')
            ->delete();

        foreach ($items as $item) {
            if (! is_array($item)) {
                continue;
            }

            $kbliCode = $this->stringOrNull($item['kode'] ?? null);
            $title = $this->stringOrNull($item['judul'] ?? null);

            if ($kbliCode === null || $title === null) {
                continue;
            }

            CooperativeBusinessActivity::query()->create([
                'cooperative_id' => $cooperative->id,
                'kbli_code' => $kbliCode,
                'title' => $title,
                'business_type' => $this->stringOrNull($item['jenis_usaha'] ?? null),
                'business_type_pmk49' => $this->stringOrNull($item['jenis_usaha_pmk49'] ?? null),
                'business_phone' => $this->stringOrNull($item['nomor_telepon_tempat_usaha'] ?? null),
                'monthly_sales_average' => $this->intOrNull($item['total_rata_rata_penjualan_per_bulan'] ?? null),
                'business_duration_months' => $this->intOrNull($item['lama_usaha'] ?? null),
                'synced_from_simkopdes_at' => $now,
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $kedudukan
     */
    private function resolveVillageId(array $kedudukan): ?int
    {
        foreach (['kelurahan', 'kecamatan', 'kabupaten', 'provinsi'] as $level) {
            $code = $this->stringOrNull($kedudukan[$level] ?? null);
            if ($code === null) {
                continue;
            }

            $village = Village::query()->where('code', $code)->first();
            if ($village) {
                return $village->id;
            }
        }

        return null;
    }

    private function normalizeGender(mixed $value): ?string
    {
        $gender = strtoupper(trim((string) ($value ?? '')));

        if ($gender === '') {
            return null;
        }

        return match ($gender) {
            'L', 'LAKI-LAKI', 'MALE' => 'male',
            'P', 'PEREMPUAN', 'FEMALE' => 'female',
            default => null,
        };
    }

    private function isBlank(mixed $value): bool
    {
        if ($value === null) {
            return true;
        }

        return trim((string) $value) === '';
    }

    private function stringOrNull(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $string = trim((string) $value);

        return $string === '' ? null : $string;
    }

    private function intOrNull(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (is_numeric($value)) {
            return (int) $value;
        }

        return null;
    }
}
