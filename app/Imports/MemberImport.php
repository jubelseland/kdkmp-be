<?php

namespace App\Imports;

use App\Enums\Education;
use App\Enums\Occupation;
use App\Models\Member;
use App\Models\User;
use App\Services\MemberActivationService;
use App\Support\PhoneNumber;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Maatwebsite\Excel\Concerns\SkipsOnError;
use Maatwebsite\Excel\Concerns\SkipsOnFailure;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithBatchInserts;
use Maatwebsite\Excel\Concerns\WithChunkReading;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use Maatwebsite\Excel\Validators\Failure;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use RuntimeException;
use Throwable;

class MemberImport implements SkipsOnError, SkipsOnFailure, ToCollection, WithBatchInserts, WithChunkReading, WithHeadingRow
{
    /** Label kolom pada keterangan pratinjau. */
    private const FIELD_LABELS = [
        'full_name' => 'nama', 'gender' => 'jenis kelamin', 'phone' => 'telepon', 'address' => 'alamat',
        'birth_place' => 'tempat lahir', 'birth_date' => 'tanggal lahir', 'join_date' => 'tanggal bergabung',
        'occupation' => 'pekerjaan', 'education' => 'pendidikan', 'monthly_income' => 'penghasilan',
        'emergency_contact_name' => 'kontak darurat', 'emergency_contact_phone' => 'telepon darurat',
    ];

    protected $errors = [];

    protected $successCount = 0;

    protected $failureCount = 0;

    protected $activatedCount = 0;

    /** @var list<array{row: int, nik: string, name: string, status: string, note: string, warning: ?string}> */
    protected array $previewRows = [];

    /** @var array<string, int> NIK yang sudah dipakai baris sebelumnya => nomor barisnya */
    protected array $seenNiks = [];

    /** @var array<string, true> nomor HP yang sudah diambil akun baru pada baris sebelumnya */
    protected array $claimedPhones = [];

    /**
     * @param  bool  $activate  anggota lama hasil migrasi: baris yang masih pending langsung diaktifkan
     * @param  bool  $dryRun  hanya memeriksa dan menggolongkan baris untuk pratinjau, tanpa menyimpan apa pun
     */
    public function __construct(private readonly bool $activate = false, private readonly bool $dryRun = false) {}

    /**
     * Process each row from Excel
     */
    public function collection(Collection $rows): void
    {
        $cooperativeId = Auth::user()?->cooperative_id;

        if (! $cooperativeId) {
            throw new \Exception('Cooperative ID tidak ditemukan. Pastikan Anda sudah login.');
        }

        if ($this->activate && ($reason = app(MemberActivationService::class)->blockingReason((int) $cooperativeId)) !== null) {
            throw new \Exception($reason);
        }

        foreach ($rows as $index => $row) {
            try {
                $cleanedRow = $this->normalizeImportRow($row->toArray());

                if ($this->isEmptyImportRow($cleanedRow)) {
                    continue;
                }

                $cleanedRow['nik'] = $this->normalizeNikCell($cleanedRow['nik'] ?? null);
                $cleanedRow['no_telepon'] = $this->normalizePhoneCell($cleanedRow['no_telepon'] ?? null);
                $cleanedRow['no_telepon_kontak_darurat'] = $this->normalizePhoneCell($cleanedRow['no_telepon_kontak_darurat'] ?? null);

                $rawBirthDate = $cleanedRow['tanggal_lahir'] ?? null;
                $rawJoinDate = $cleanedRow['tanggal_bergabung'] ?? null;
                $cleanedRow['tanggal_lahir'] = $this->parseImportedDateCell($rawBirthDate);
                $cleanedRow['tanggal_bergabung'] = $this->parseImportedDateCell($rawJoinDate);

                $unknownOptions = [];

                foreach (['pekerjaan' => Occupation::class, 'pendidikan' => Education::class] as $column => $options) {
                    $value = trim((string) ($cleanedRow[$column] ?? ''));

                    if ($value === '') {
                        continue;
                    }

                    $option = $options::fromInput($value);

                    if ($option) {
                        $cleanedRow[$column] = $option->value;
                    } else {
                        $unknownOptions[$column] = $value;
                    }
                }

                $existingMemberId = Member::withTrashed()
                    ->where('cooperative_id', $cooperativeId)
                    ->where('nik', $cleanedRow['nik'] ?? '')
                    ->value('id');

                // Validasi data
                $validator = Validator::make($cleanedRow, [
                    'nama_lengkap' => 'required|string|max:255',
                    'jenis_kelamin' => 'required|in:L,P,Laki-laki,Perempuan,male,female',
                    'nik' => [
                        'required',
                        'string',
                        'digits:16',
                        Rule::unique('members', 'nik')
                            ->where('cooperative_id', $cooperativeId)
                            ->whereNull('deleted_at')
                            ->ignore($existingMemberId),
                    ],
                    'no_telepon' => 'required|string|max:20',
                    'alamat' => 'nullable|string',
                    'email' => 'nullable|email|max:255',
                    'password' => 'nullable|string|min:6',
                    'tempat_lahir' => 'nullable|string|max:100',
                    'tanggal_lahir' => 'nullable|date_format:Y-m-d',
                    'tanggal_bergabung' => 'nullable|date_format:Y-m-d',
                    'pekerjaan' => 'nullable|string|max:100',
                    'pendidikan' => 'nullable|string|max:50',
                    'penghasilan_bulanan' => 'nullable|numeric|min:0',
                    'nama_kontak_darurat' => 'nullable|string|max:255',
                    'no_telepon_kontak_darurat' => 'nullable|string|max:20',
                ]);

                $validator->after(function ($validator) use ($rawBirthDate, $rawJoinDate, $cleanedRow, $unknownOptions): void {
                    $earlierRow = $this->seenNiks[$cleanedRow['nik'] ?? ''] ?? null;

                    if ($earlierRow !== null) {
                        $validator->errors()->add('nik', "NIK sama dengan baris {$earlierRow}.");
                    }

                    foreach ($unknownOptions as $column => $value) {
                        $validator->errors()->add(
                            $column,
                            ucfirst($column)." \"{$value}\" tidak dikenal. Kosongkan kolom ini, lalu isi lewat menu Data Anggota.",
                        );
                    }

                    if ($this->importDateCellWasProvided($rawBirthDate) && ($cleanedRow['tanggal_lahir'] ?? null) === null) {
                        $validator->errors()->add(
                            'tanggal_lahir',
                            'Tanggal lahir tidak dapat dibaca (periksa format sel Excel).',
                        );
                    }

                    if ($this->importDateCellWasProvided($rawJoinDate) && ($cleanedRow['tanggal_bergabung'] ?? null) === null) {
                        $validator->errors()->add(
                            'tanggal_bergabung',
                            'Tanggal bergabung tidak dapat dibaca (periksa format sel Excel).',
                        );
                    }
                });

                if ($validator->fails()) {
                    $this->errors[] = [
                        'row' => $index + 2, // +2 karena row 1 adalah header, index dimulai dari 0
                        'errors' => $validator->errors()->all(),
                        'data' => $cleanedRow,
                    ];
                    $this->failureCount++;

                    continue;
                }

                // Use cleaned data for processing (keep as array)
                $row = $cleanedRow;

                // Normalize gender
                $gender = $this->normalizeGender($row['jenis_kelamin']);

                // Clean phone numbers (remove non-digits)
                $phone = preg_replace('/\D+/', '', $row['no_telepon']);
                // Add leading 0 if starts with 8
                if (strlen($phone) >= 9 && str_starts_with($phone, '8')) {
                    $phone = '0'.$phone;
                }

                $emergencyPhone = null;
                if (! empty($row['no_telepon_kontak_darurat'])) {
                    $emergencyPhone = preg_replace('/\D+/', '', $row['no_telepon_kontak_darurat']);
                }

                $this->seenNiks[$row['nik']] = $index + 2;

                if ($this->dryRun) {
                    $this->previewRows[] = $this->previewRow($index + 2, $row, $this->attributesFrom($row, $gender, $phone, $emergencyPhone), (int) $cooperativeId, $existingMemberId);
                    $this->successCount++;

                    continue;
                }

                DB::transaction(function () use ($row, $gender, $phone, $emergencyPhone, $cooperativeId, $existingMemberId): void {
                    $member = $this->saveRow($row, $gender, $phone, $emergencyPhone, (int) $cooperativeId, $existingMemberId);

                    if ($this->activate && $member->membership_status === 'pending') {
                        $this->activateRow($member);
                    }
                });

                $this->successCount++;
            } catch (\Exception $e) {
                $this->errors[] = [
                    'row' => $index + 2,
                    'errors' => [$e->getMessage()],
                    'data' => is_array($row) ? $row : $row->toArray(),
                ];
                $this->failureCount++;
            }
        }
    }

    /**
     * Anggota yang sudah ada hanya diperbarui datanya: status dan akunnya tidak berubah,
     * dan kolom yang kosong di Excel tidak menghapus data lama.
     *
     * @param  array<string, mixed>  $row
     */
    protected function saveRow(array $row, string $gender, string $phone, ?string $emergencyPhone, int $cooperativeId, ?int $existingMemberId): Member
    {
        $member = $existingMemberId ? Member::withTrashed()->findOrFail($existingMemberId) : null;

        $attributes = $this->attributesFrom($row, $gender, $phone, $emergencyPhone);

        // Tanpa email asli dan nomor HP yang bisa dipakai, akunnya tidak akan pernah bisa dimasuki.
        if (! $member?->user_id && (! empty($row['email']) || $this->phoneProblem($phone) === null)) {
            $attributes['user_id'] = $this->resolveAccount($row, $cooperativeId, $existingMemberId)->id;
        }

        if (! $member) {
            return Member::create([
                ...$attributes,
                'nik' => $row['nik'],
                'cooperative_id' => $cooperativeId,
                'membership_status' => 'pending',
            ]);
        }

        if ($member->trashed()) {
            $member->restore();
        }

        $member->update($attributes);

        return $member;
    }

    /**
     * Kolom yang akan ditulis; yang kosong di Excel tidak disertakan.
     *
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function attributesFrom(array $row, string $gender, string $phone, ?string $emergencyPhone): array
    {
        return array_filter([
            'full_name' => $row['nama_lengkap'],
            'gender' => $gender,
            'phone' => $phone,
            'address' => $row['alamat'] ?? null,
            'birth_place' => $row['tempat_lahir'] ?? null,
            'birth_date' => $row['tanggal_lahir'] ?? null,
            'join_date' => $row['tanggal_bergabung'] ?? null,
            'occupation' => $row['pekerjaan'] ?? null,
            'education' => $row['pendidikan'] ?? null,
            'monthly_income' => $row['penghasilan_bulanan'] ?? null,
            'emergency_contact_name' => $row['nama_kontak_darurat'] ?? null,
            'emergency_contact_phone' => $emergencyPhone,
        ], fn (mixed $value): bool => $value !== null && $value !== '');
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  array<string, mixed>  $attributes
     * @return array{row: int, nik: string, name: string, status: string, note: string, warning: ?string}
     */
    private function previewRow(int $number, array $row, array $attributes, int $cooperativeId, ?int $existingMemberId): array
    {
        $member = $existingMemberId ? Member::withTrashed()->findOrFail($existingMemberId) : null;
        $notes = [];
        $warning = null;

        if (! $member?->user_id && ! empty($row['email'])) {
            $this->findAccount(strtolower(trim($row['email'])), $cooperativeId, $existingMemberId);
        }

        if (! $member) {
            $status = 'new';
        } else {
            // Anggota berakun memakai nomor akun loginnya, jadi nomor di Excel tidak akan mengubahnya.
            if ($member->user_id) {
                unset($attributes['phone']);
            }

            $changed = array_keys((clone $member)->fill($attributes)->getDirty());
            $labels = array_values(array_intersect_key(self::FIELD_LABELS, array_flip($changed)));
            $status = $labels === [] && ! $member->trashed() ? 'same' : 'update';

            if ($labels !== []) {
                $notes[] = 'Berubah: '.implode(', ', $labels);
            }

            if ($member->trashed()) {
                $notes[] = 'Data yang pernah dihapus akan dipulihkan';
            }
        }

        if (! $member?->user_id) {
            $phone = $attributes['phone'] ?? $member?->phone;
            $problem = $this->phoneProblem($phone);

            if ($problem === null) {
                $this->claimedPhones[PhoneNumber::normalize($phone)] = true;
                $notes[] = 'Akun login dibuatkan';
            } elseif (! empty($row['email'])) {
                $notes[] = 'Akun login dibuatkan';
                $warning = $problem.', login hanya lewat email';
            } else {
                $warning = $problem.', akun login tidak dibuat';
            }
        }

        if ($this->activate && (! $member || $member->membership_status === 'pending')) {
            $notes[] = 'Langsung diaktifkan';
        }

        return ['row' => $number, 'nik' => $row['nik'], 'name' => $row['nama_lengkap'], 'status' => $status, 'note' => implode('. ', $notes), 'warning' => $warning];
    }

    /** Satu nomor HP hanya untuk satu akun di seluruh sistem. Null bila nomor ini masih bisa dipakai. */
    private function phoneProblem(?string $phone): ?string
    {
        $normalized = PhoneNumber::normalize($phone);

        if ($normalized === null) {
            return 'Nomor HP tidak sah';
        }

        if (isset($this->claimedPhones[$normalized]) || User::withTrashed()->where('phone', $normalized)->exists()) {
            return 'Nomor HP sudah dipakai';
        }

        return null;
    }

    /**
     * @return list<array{row: int, nik: string, name: string, status: string, note: string, warning: ?string}>
     */
    public function getPreviewRows(): array
    {
        return $this->previewRows;
    }

    private function activateRow(Member $member): void
    {
        $reason = app(MemberActivationService::class)->activate($member->refresh(), Auth::id());

        if ($reason !== null) {
            throw new RuntimeException($reason);
        }

        $this->activatedCount++;
    }

    /**
     * Tautkan akun hanya bila milik koperasi ini dan belum dipakai anggota lain.
     * Akun baru tanpa sandi dari Excel diberi sandi acak; pemiliknya membuat sandi lewat "lupa kata sandi".
     *
     * @param  array<string, mixed>  $row
     */
    protected function resolveAccount(array $row, int $cooperativeId, ?int $existingMemberId): User
    {
        $email = empty($row['email'])
            ? $this->generateEmailFromName($row['nama_lengkap'])
            : strtolower(trim($row['email']));

        return $this->findAccount($email, $cooperativeId, $existingMemberId) ?? User::create([
            'name' => $row['nama_lengkap'],
            'email' => $email,
            'password' => Hash::make($row['password'] ?? null ?: config('auth.member_import_default_password') ?: Str::password(32)),
            'cooperative_id' => $cooperativeId,
        ]);
    }

    private function findAccount(string $email, int $cooperativeId, ?int $existingMemberId): ?User
    {
        $user = User::where('email', $email)->first();

        if (! $user) {
            return null;
        }

        $linkedElsewhere = Member::withTrashed()
            ->where('user_id', $user->id)
            ->when($existingMemberId, fn ($query) => $query->whereKeyNot($existingMemberId))
            ->exists();

        if ((int) $user->cooperative_id !== $cooperativeId || ! $user->isCooperativeUser() || $linkedElsewhere) {
            throw new RuntimeException("Email {$email} sudah dipakai akun lain.");
        }

        return $user;
    }

    /**
     * Lewati baris kosong di bawah data (Excel sering menyertakan ribuan baris kosong).
     *
     * @param  array<string, mixed>  $row
     */
    protected function isEmptyImportRow(array $row): bool
    {
        $requiredKeys = ['nama_lengkap', 'jenis_kelamin', 'nik', 'no_telepon'];

        foreach ($requiredKeys as $key) {
            $value = $row[$key] ?? null;

            if ($value !== null && trim((string) $value) !== '') {
                return false;
            }
        }

        return true;
    }

    protected function normalizeNikCell(mixed $raw): ?string
    {
        if ($raw === null || $raw === '') {
            return null;
        }

        $digits = preg_replace('/\D+/', '', $this->stringifyImportCell($raw));

        return $digits !== '' ? $digits : null;
    }

    protected function normalizePhoneCell(mixed $raw): ?string
    {
        if ($raw === null || $raw === '') {
            return null;
        }

        return ltrim($this->stringifyImportCell($raw), "'\"");
    }

    protected function stringifyImportCell(mixed $raw): string
    {
        if ($raw instanceof \DateTimeInterface) {
            return $raw->format('Y-m-d');
        }

        if (is_numeric($raw) && ! is_string($raw)) {
            return number_format((float) $raw, 0, '', '');
        }

        return trim((string) $raw);
    }

    /**
     * Tanggal dari Excel sering berupa serial number (float), bukan string Y-m-d.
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
                    //
                }
            }
        }

        $str = trim($this->stringifyImportCell($raw));
        $str = preg_replace('/^\xEF\xBB\xBF/', '', $str) ?? $str;

        foreach (['!', "'", '"'] as $ch) {
            $str = ltrim($str, $ch);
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
                //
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

    /**
     * Map heading row keys (Indonesia / legacy snake_case) ke field impor.
     *
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    protected function normalizeImportRow(array $row): array
    {
        $aliases = [
            'nama_lengkap' => 'nama_lengkap',
            'jenis_kelamin' => 'jenis_kelamin',
            'nik' => 'nik',
            'no_telepon' => 'no_telepon',
            'email' => 'email',
            'password' => 'password',
            'tempat_lahir' => 'tempat_lahir',
            'tanggal_lahir' => 'tanggal_lahir',
            'tanggal_bergabung' => 'tanggal_bergabung',
            'alamat' => 'alamat',
            'pekerjaan' => 'pekerjaan',
            'pendidikan' => 'pendidikan',
            'penghasilan_bulanan' => 'penghasilan_bulanan',
            'nama_kontak_darurat' => 'nama_kontak_darurat',
            'no_telepon_kontak_darurat' => 'no_telepon_kontak_darurat',
        ];

        $normalized = [];

        foreach ($row as $key => $value) {
            $key = strtolower(trim((string) $key));
            $key = preg_replace('/\s*\*+\s*$/', '', $key) ?? $key;
            $key = str_replace('-', '_', $key);

            $canonical = $aliases[$key] ?? $key;
            $normalized[$canonical] = $value;
        }

        return $normalized;
    }

    /**
     * Normalize gender input
     */
    protected function normalizeGender($gender): string
    {
        $gender = strtoupper(trim($gender));

        return match ($gender) {
            'L', 'LAKI-LAKI', 'MALE' => 'male',
            'P', 'PEREMPUAN', 'FEMALE' => 'female',
            default => 'male',
        };
    }

    /**
     * Generate email from full name
     * Example: "Budi Santoso" => "budisantoso@kdkmp.co.id"
     * If duplicate: "budisantoso1@kdkmp.co.id", "budisantoso2@kdkmp.co.id", etc.
     */
    protected function generateEmailFromName(string $fullName): string
    {
        // Convert to lowercase
        $email = strtolower($fullName);

        // Remove all spaces (no dots between names)
        $email = str_replace(' ', '', $email);

        // Remove special characters, keep only letters and numbers
        $email = preg_replace('/[^a-z0-9]/', '', $email);

        // Store base email (without domain)
        $baseEmail = $email;

        // Add domain
        $email = $baseEmail.'@kdkmp.co.id';

        // Check if email already exists, add number suffix if needed
        $counter = 1;

        while (User::where('email', $email)->exists()) {
            $email = $baseEmail.$counter.'@kdkmp.co.id';
            $counter++;
        }

        return $email;
    }

    /**
     * Handle errors
     */
    public function onError(Throwable $e): void
    {
        $this->errors[] = [
            'row' => 'Unknown',
            'errors' => [$e->getMessage()],
            'data' => [],
        ];
    }

    /**
     * Handle validation failures
     */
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

    /**
     * Get errors
     */
    public function getErrors(): array
    {
        return $this->errors;
    }

    /**
     * Get success count
     */
    public function getSuccessCount(): int
    {
        return $this->successCount;
    }

    /**
     * Get failure count
     */
    public function getActivatedCount(): int
    {
        return $this->activatedCount;
    }

    public function getFailureCount(): int
    {
        return $this->failureCount;
    }

    /**
     * Batch insert size
     */
    public function batchSize(): int
    {
        return 100;
    }

    /**
     * Chunk reading size
     */
    public function chunkSize(): int
    {
        return 100;
    }
}
