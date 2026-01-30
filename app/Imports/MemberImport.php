<?php

namespace App\Imports;

use App\Models\Member;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use Maatwebsite\Excel\Concerns\WithValidation;
use Maatwebsite\Excel\Concerns\SkipsOnError;
use Maatwebsite\Excel\Concerns\SkipsOnFailure;
use Maatwebsite\Excel\Concerns\WithBatchInserts;
use Maatwebsite\Excel\Concerns\WithChunkReading;
use Maatwebsite\Excel\Validators\Failure;
use Throwable;

class MemberImport implements
  ToCollection,
  WithHeadingRow,
  SkipsOnError,
  SkipsOnFailure,
  WithBatchInserts,
  WithChunkReading
{
  protected $errors = [];
  protected $successCount = 0;
  protected $failureCount = 0;

  /**
   * Process each row from Excel
   */
  public function collection(Collection $rows)
  {
    $cooperativeId = Auth::user()?->cooperative_id;

    if (!$cooperativeId) {
      throw new \Exception('Cooperative ID tidak ditemukan. Pastikan Anda sudah login.');
    }

    foreach ($rows as $index => $row) {
      try {
        // Clean data: remove leading apostrophe from NIK and phone numbers (Excel text format)
        $cleanedRow = $row->toArray();
        if (isset($cleanedRow['nik'])) {
          $cleanedRow['nik'] = ltrim($cleanedRow['nik'], "'");
        }
        if (isset($cleanedRow['no_telepon'])) {
          $cleanedRow['no_telepon'] = ltrim($cleanedRow['no_telepon'], "'");
        }
        if (isset($cleanedRow['no_telepon_kontak_darurat'])) {
          $cleanedRow['no_telepon_kontak_darurat'] = ltrim($cleanedRow['no_telepon_kontak_darurat'], "'");
        }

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
              ->whereNull('deleted_at'),
          ],
          'no_telepon' => 'required|string|max:20',
          'alamat' => 'nullable|string',
          'email' => 'nullable|email|max:255',
          'password' => 'nullable|string|min:6',
          'tempat_lahir' => 'nullable|string|max:100',
          'tanggal_lahir' => 'nullable|date',
          'tanggal_bergabung' => 'nullable|date',
          'pekerjaan' => 'nullable|string|max:100',
          'pendidikan' => 'nullable|string|max:50',
          'penghasilan_bulanan' => 'nullable|numeric|min:0',
          'nama_kontak_darurat' => 'nullable|string|max:255',
          'no_telepon_kontak_darurat' => 'nullable|string|max:20',
        ]);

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

        // Handle user/email
        $userId = null;

        // Generate email from name if not provided
        if (empty($row['email'])) {
          $email = $this->generateEmailFromName($row['nama_lengkap']);
        } else {
          $email = strtolower(trim($row['email']));
        }

        // Get password from Excel or use default
        $password = !empty($row['password']) ? $row['password'] : 'kdkmp123';

        $user = User::where('email', $email)->first();

        if (!$user) {
          // Create new user with password from Excel
          $user = User::create([
            'name' => $row['nama_lengkap'],
            'email' => $email,
            'password' => Hash::make($password),
            'cooperative_id' => $cooperativeId,
          ]);
        } else {
          // Update cooperative_id if empty
          if (empty($user->cooperative_id)) {
            $user->cooperative_id = $cooperativeId;
            $user->save();
          }
        }

        $userId = $user->id;

        // Clean phone numbers (remove non-digits)
        $phone = preg_replace('/\D+/', '', $row['no_telepon']);
        // Add leading 0 if starts with 8
        if (strlen($phone) >= 9 && str_starts_with($phone, '8')) {
          $phone = '0' . $phone;
        }

        $emergencyPhone = null;
        if (!empty($row['no_telepon_kontak_darurat'])) {
          $emergencyPhone = preg_replace('/\D+/', '', $row['no_telepon_kontak_darurat']);
        }

        // Parse dates
        $birthDate = null;
        if (!empty($row['tanggal_lahir'])) {
          try {
            $birthDate = Carbon::parse($row['tanggal_lahir'])->format('Y-m-d');
          } catch (\Exception $e) {
            // Invalid date, skip
          }
        }

        $joinDate = null;
        if (!empty($row['tanggal_bergabung'])) {
          try {
            $joinDate = Carbon::parse($row['tanggal_bergabung'])->format('Y-m-d');
          } catch (\Exception $e) {
            // Invalid date, skip
          }
        }

        // Create or update member
        $member = Member::updateOrCreate(
          [
            'nik' => $row['nik'],
            'cooperative_id' => $cooperativeId,
          ],
          [
            'user_id' => $userId,
            'full_name' => $row['nama_lengkap'],
            'gender' => $gender,
            'phone' => $phone,
            'address' => $row['alamat'],
            'birth_place' => $row['tempat_lahir'] ?? null,
            'birth_date' => $birthDate,
            'join_date' => $joinDate,
            'occupation' => $row['pekerjaan'] ?? null,
            'education' => $row['pendidikan'] ?? null,
            'monthly_income' => $row['penghasilan_bulanan'] ?? null,
            'emergency_contact_name' => $row['nama_kontak_darurat'] ?? null,
            'emergency_contact_phone' => $emergencyPhone,
            'membership_status' => 'pending', // Default status
          ]
        );

        $this->successCount++;
      } catch (\Exception $e) {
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
   * Example: "Budi Santoso" => "budisantoso@kdkmp.com"
   * If duplicate: "budisantoso1@kdkmp.com", "budisantoso2@kdkmp.com", etc.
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
    $email = $baseEmail . '@kdkmp.com';

    // Check if email already exists, add number suffix if needed
    $counter = 1;

    while (User::where('email', $email)->exists()) {
      $email = $baseEmail . $counter . '@kdkmp.com';
      $counter++;
    }

    return $email;
  }



  /**
   * Handle errors
   */
  public function onError(Throwable $e)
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
