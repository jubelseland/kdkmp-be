<?php

namespace App\Imports;

use App\Enums\CooperativeType;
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
use Maatwebsite\Excel\Concerns\WithMultipleSheets;
use Maatwebsite\Excel\Validators\Failure;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use Throwable;

class CooperativeImport implements SkipsOnError, SkipsOnFailure, ToCollection, WithBatchInserts, WithChunkReading, WithHeadingRow, WithMultipleSheets
{
    /**
     * Hanya lembar isian; lembar Petunjuk tidak dibaca.
     *
     * @return array<int, self>
     */
    public function sheets(): array
    {
        return [0 => $this];
    }

    public function __construct(
        /** Jenis koperasi agar rekaman muncul di daftar panel (mirror CreateCooperative). */
        protected string $cooperativeTypeValue = CooperativeType::KDKMP->value,
    ) {}

    protected array $errors = [];

    protected int $successCount = 0;

    protected int $failureCount = 0;

    public function collection(Collection $rows): void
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

                $rawTanggalBerdiri = $data['tanggal_berdiri'] ?? null;
                $parsedTanggalBerdiri = $this->parseImportedDateCell($rawTanggalBerdiri);
                $data['tanggal_berdiri'] = $parsedTanggalBerdiri;

                $validator = Validator::make($data, [
                    'nama_koperasi' => ['required', 'string', 'max:255'],
                    'nik' => ['nullable', 'string', 'max:255'],
                    'nomor_badan_hukum' => ['nullable', 'string', 'max:100'],
                    'desa_kelurahan' => ['nullable', 'string'],
                    'alamat' => ['nullable', 'string', 'max:500'],
                    'no_telepon' => ['nullable', 'string', 'max:20'],
                    'email' => ['nullable', 'email', 'max:255'],
                    'tanggal_berdiri' => ['nullable', 'date_format:Y-m-d'],
                ]);

                $validator->after(function ($validator) use ($rawTanggalBerdiri, $parsedTanggalBerdiri): void {
                    if (! $this->importDateCellWasProvided($rawTanggalBerdiri)) {
                        return;
                    }

                    if ($parsedTanggalBerdiri === null) {
                        $validator->errors()->add(
                            'tanggal_berdiri',
                            'Tanggal berdiri tidak dapat dibaca (periksa format atau sel Excel bertipe tanggal).',
                        );
                    }
                });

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

                $establishedDate = $data['tanggal_berdiri'];

                $phone = null;
                if (! empty($data['no_telepon'])) {
                    $digits = preg_replace('/\D+/', '', (string) $data['no_telepon']);
                    if (strlen($digits) >= 9 && str_starts_with($digits, '8')) {
                        $digits = '0'.$digits;
                    }
                    $phone = $digits;
                }

                $identifier = $this->resolveIdentifier($data, $villageId);

                if ($identifier === []) {
                    $this->errors[] = [
                        'row' => $index + 2,
                        'errors' => ['Identifier koperasi tidak valid; pastikan Nama Koperasi terisi atau gunakan NIK / Nomor Badan Hukum.'],
                        'data' => $data,
                    ];
                    $this->failureCount++;

                    continue;
                }

                // withTrashed agar NIK/legal_number soft-deleted tidak memicu unique violation.
                $cooperative = Cooperative::withTrashed()->firstOrNew($identifier);

                if ($cooperative->exists && $cooperative->trashed()) {
                    $cooperative->restore();
                }

                $cooperative->fill([
                    'name' => $data['nama_koperasi'],
                    'nik' => $data['nik'] ?? null,
                    'legal_number' => $data['nomor_badan_hukum'] ?? null,
                    'village_id' => $villageId,
                    'address' => $data['alamat'] ?? null,
                    'phone' => $phone,
                    'email' => $data['email'] ?? null,
                    'established_date' => $establishedDate,
                    'type' => $this->cooperativeTypeValue,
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

    /**
     * Tanggal dari Excel sering berupa serial number (float), atau DateTimeImmutable,
     * sehingga aturan Laravel "date" pada string gagal. Menghasilkan "Y-m-d" atau null.
     */
    protected function parseImportedDateCell(mixed $raw): ?string
    {
        if ($raw === null || $raw === '') {
            return null;
        }

        if ($raw instanceof \DateTimeInterface) {
            return Carbon::parse($raw)->format('Y-m-d');
        }

        if (is_numeric($raw)) {
            $n = (float) $raw;

            if ($n >= 1 && $n < 2958467) {
                try {
                    $dt = ExcelDate::excelToDateTimeObject($n);
                    $year = (int) $dt->format('Y');

                    if ($year >= 1800 && $year <= 2200) {
                        return Carbon::instance($dt)->format('Y-m-d');
                    }
                } catch (Throwable) {
                    // Fallback ke parsing string angka panjang salah kolom.
                }
            }
        }

        $str = trim((string) $raw);
        $str = preg_replace('/^\xEF\xBB\xBF/', '', $str) ?? $str;

        foreach (['!', "'", '"'] as $ch) {
            $str = ltrim($str, $ch);
        }

        foreach (["\xC2\xA0", "\xE2\x80\x8B"] as $unicodeSpace) {
            $str = str_replace($unicodeSpace, '', $str);
        }

        if ($str === '') {
            return null;
        }

        foreach (['Y-m-d', 'd/m/Y', 'd-m-Y', 'm/d/Y'] as $format) {
            try {
                $parsed = Carbon::createFromFormat($format, $str);
                if ($parsed instanceof Carbon && $parsed->format($format) === $str) {
                    return $parsed->format('Y-m-d');
                }
            } catch (Throwable) {
                // Coba format berikutnya.
            }
        }

        try {
            return Carbon::parse($str)->format('Y-m-d');
        } catch (Throwable) {
            return null;
        }
    }

    protected function importDateCellWasProvided(mixed $raw): bool
    {
        if ($raw === null || $raw === '') {
            return false;
        }

        if ($raw instanceof \DateTimeInterface) {
            return true;
        }

        if (is_numeric($raw)) {
            return true;
        }

        return trim((string) $raw) !== '';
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

    public function onError(Throwable $e): void
    {
        $this->errors[] = [
            'row' => 'Unknown',
            'errors' => [$e->getMessage()],
            'data' => [],
        ];
    }

    public function onFailure(Failure ...$failures): void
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
