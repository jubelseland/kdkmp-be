<?php

namespace App\Imports;

use App\Models\Cooperative;
use App\Models\Village;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Validator;
use Maatwebsite\Excel\Concerns\SkipsOnError;
use Maatwebsite\Excel\Concerns\SkipsOnFailure;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithBatchInserts;
use Maatwebsite\Excel\Concerns\WithChunkReading;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use Maatwebsite\Excel\Validators\Failure;
use Throwable;

class CooperativeImport implements SkipsOnError, SkipsOnFailure, ToCollection, WithBatchInserts, WithChunkReading, WithHeadingRow
{
    protected array $errors = [];

    protected int $successCount = 0;

    protected int $failureCount = 0;

    public function collection(Collection $rows)
    {
        foreach ($rows as $index => $row) {
            try {
                $data = $row->toArray();
                $data = $this->normalizeKeys($data);

                if (isset($data['nik'])) {
                    $data['nik'] = ltrim((string) $data['nik'], "'");
                }
                if (isset($data['no_telepon'])) {
                    $data['no_telepon'] = ltrim((string) $data['no_telepon'], "'");
                }

                $validator = Validator::make($data, [
                    'nama_koperasi' => ['required', 'string', 'max:255'],
                    'nik' => ['nullable', 'string', 'max:255'],
                    'nomor_badan_hukum' => ['nullable', 'string', 'max:100'],
                    'desa_kelurahan' => ['nullable', 'string'],
                    'alamat' => ['nullable', 'string', 'max:500'],
                    'no_telepon' => ['nullable', 'string', 'max:20'],
                    'email' => ['nullable', 'email', 'max:255'],
                    'tanggal_berdiri' => ['nullable', 'date'],
                ]);

                if ($validator->fails()) {
                    $this->errors[] = [
                        'row' => $index + 2,
                        'errors' => $validator->errors()->all(),
                        'data' => $data,
                    ];
                    $this->failureCount++;

                    continue;
                }

                $villageId = null;
                if (! empty($data['desa_kelurahan'])) {
                    $village = $this->resolveVillage((string) $data['desa_kelurahan']);
                    $villageId = $village?->id;
                }

                $establishedDate = null;
                if (! empty($data['tanggal_berdiri'])) {
                    try {
                        $establishedDate = Carbon::parse($data['tanggal_berdiri'])->format('Y-m-d');
                    } catch (Throwable $e) {
                        $establishedDate = null;
                    }
                }

                $phone = null;
                if (! empty($data['no_telepon'])) {
                    $digits = preg_replace('/\D+/', '', (string) $data['no_telepon']);
                    if (strlen($digits) >= 9 && str_starts_with($digits, '8')) {
                        $digits = '0'.$digits;
                    }
                    $phone = $digits;
                }

                $identifier = $this->resolveIdentifier($data, $villageId);

                $cooperative = Cooperative::firstOrNew($identifier);
                $cooperative->fill([
                    'name' => $data['nama_koperasi'],
                    'nik' => $data['nik'] ?? null,
                    'legal_number' => $data['nomor_badan_hukum'] ?? null,
                    'village_id' => $villageId,
                    'address' => $data['alamat'] ?? null,
                    'phone' => $phone,
                    'email' => $data['email'] ?? null,
                    'established_date' => $establishedDate,
                ]);

                if (empty($cooperative->status)) {
                    $cooperative->status = 'active';
                }

                $cooperative->save();

                $this->successCount++;
            } catch (Throwable $e) {
                $this->errors[] = [
                    'row' => $index + 2,
                    'errors' => [$e->getMessage()],
                    'data' => $row->toArray(),
                ];
                $this->failureCount++;
            }
        }
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function normalizeKeys(array $data): array
    {
        $mapped = [];
        foreach ($data as $key => $value) {
            $k = strtolower(trim((string) $key));
            $k = str_replace([' ', '-'], '_', $k);
            $mapped[$k] = $value;
        }

        // Aliases
        if (! array_key_exists('nama_koperasi', $mapped)) {
            foreach (['name', 'nama', 'cooperative_name'] as $alias) {
                if (array_key_exists($alias, $mapped)) {
                    $mapped['nama_koperasi'] = $mapped[$alias];
                    break;
                }
            }
        }

        if (! array_key_exists('nomor_badan_hukum', $mapped)) {
            foreach (['legal_number', 'nobh'] as $alias) {
                if (array_key_exists($alias, $mapped)) {
                    $mapped['nomor_badan_hukum'] = $mapped[$alias];
                    break;
                }
            }
        }

        if (! array_key_exists('desa_kelurahan', $mapped)) {
            foreach (['village', 'desa', 'kelurahan', 'desa/kelurahan', 'village_name', 'village_code'] as $alias) {
                if (array_key_exists($alias, $mapped)) {
                    $mapped['desa_kelurahan'] = $mapped[$alias];
                    break;
                }
            }
        }

        if (! array_key_exists('alamat', $mapped) && array_key_exists('address', $mapped)) {
            $mapped['alamat'] = $mapped['address'];
        }

        if (! array_key_exists('no_telepon', $mapped)) {
            foreach (['phone', 'telepon', 'hp', 'phone_number'] as $alias) {
                if (array_key_exists($alias, $mapped)) {
                    $mapped['no_telepon'] = $mapped[$alias];
                    break;
                }
            }
        }

        if (! array_key_exists('tanggal_berdiri', $mapped)) {
            foreach (['established_date', 'tanggal_berdiri', 'tgl_berdiri'] as $alias) {
                if (array_key_exists($alias, $mapped)) {
                    $mapped['tanggal_berdiri'] = $mapped[$alias];
                    break;
                }
            }
        }

        return $mapped;
    }

    protected function resolveVillage(string $state): ?Village
    {
        $state = trim($state);

        $village = Village::query()->where('code', $state)->first();
        if ($village) {
            return $village;
        }

        $village = Village::query()->where('name', $state)->first();
        if ($village) {
            return $village;
        }

        return Village::query()->where('name', 'like', '%'.$state.'%')->first();
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function resolveIdentifier(array $data, ?int $villageId): array
    {
        $nik = $data['nik'] ?? null;
        if (! blank($nik)) {
            return ['nik' => $nik];
        }

        $legalNumber = $data['nomor_badan_hukum'] ?? null;
        if (! blank($legalNumber)) {
            return ['legal_number' => $legalNumber];
        }

        $name = $data['nama_koperasi'] ?? null;
        if (! blank($name) && ! blank($villageId)) {
            return [
                'name' => $name,
                'village_id' => $villageId,
            ];
        }

        if (! blank($name)) {
            return ['name' => $name];
        }

        return [];
    }

    public function onError(Throwable $e)
    {
        $this->errors[] = [
            'row' => 'Unknown',
            'errors' => [$e->getMessage()],
            'data' => [],
        ];
    }

    public function onFailure(Failure ...$failures)
    {
        foreach ($failures as $failure) {
            $this->errors[] = [
                'row' => $failure->row(),
                'errors' => $failure->errors(),
                'data' => $failure->values(),
            ];
            $this->failureCount++;
        }
    }

    public function getErrors(): array
    {
        return $this->errors;
    }

    public function getSuccessCount(): int
    {
        return $this->successCount;
    }

    public function getFailureCount(): int
    {
        return $this->failureCount;
    }

    public function batchSize(): int
    {
        return 100;
    }

    public function chunkSize(): int
    {
        return 100;
    }
}
