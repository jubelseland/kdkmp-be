<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\Cooperative;
use App\Models\Province;
use App\Models\Regency;
use App\Models\District;
use App\Models\Village;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rules\Password;
use App\Models\Member;
use App\Models\MemberDocument;

class AuthController extends Controller
{
  /**
   * Login user
   */
  public function login(Request $request): JsonResponse
  {
    $validator = Validator::make($request->all(), [
      'email' => ['required', 'email'],
      'password' => ['required', 'string'],
    ]);

    if ($validator->fails()) {
      return response()->json([
        'success' => false,
        'message' => 'Validasi gagal',
        'errors' => $validator->errors()
      ], 422);
    }

    $credentials = $request->only('email', 'password');

    if (!Auth::attempt($credentials)) {
      return response()->json([
        'success' => false,
        'message' => 'Email atau password salah'
      ], 401);
    }

    $user = Auth::user();
    $token = $user->createToken('auth_token')->plainTextToken;

    return response()->json([
      'success' => true,
      'message' => 'Login berhasil',
      'data' => [
        'user' => [
          'id' => $user->id,
          'name' => $user->name,
          'email' => $user->email,
          'cooperative_id' => $user->cooperative_id,
        ],
        'access_token' => $token,
        'token_type' => 'Bearer'
      ]
    ]);
  }

  /**
   * Logout user
   */
  public function logout(Request $request): JsonResponse
  {
    $user = $request->user();

    if ($user) {
      // Revoke the current access token
      $user->currentAccessToken()->delete();

      return response()->json([
        'success' => true,
        'message' => 'Logout berhasil'
      ]);
    }

    return response()->json([
      'success' => false,
      'message' => 'User tidak ditemukan'
    ], 404);
  }

  /**
   * Get authenticated user profile
   */
  public function profile(Request $request): JsonResponse
  {
    $user = $request->user();

    if (!$user) {
      return response()->json([
        'success' => false,
        'message' => 'User tidak terautentikasi'
      ], 401);
    }

    $user->load('cooperative');

    return response()->json([
      'success' => true,
      'data' => [
        'user' => [
          'id' => $user->id,
          'name' => $user->name,
          'email' => $user->email,
          'cooperative_id' => $user->cooperative_id,
          'cooperative' => $user->cooperative ? [
            'id' => $user->cooperative->id,
            'name' => $user->cooperative->name,
            'legal_number' => $user->cooperative->legal_number,
            'address' => $user->cooperative->address,
            'phone' => $user->cooperative->phone,
            'email' => $user->cooperative->email,
          ] : null,
          'created_at' => $user->created_at,
        ]
      ]
    ]);
  }

  /**
   * Register a new user
   */
  public function register(Request $request): JsonResponse
  {
    $validator = Validator::make($request->all(), [
      'name' => ['required', 'string', 'max:255'],
      'email' => ['required', 'string', 'email', 'max:255', 'unique:users'],
      'password' => ['required', 'confirmed', Password::defaults()],
      'cooperative_id' => ['required', 'integer', 'exists:cooperatives,id'],
    ]);

    if ($validator->fails()) {
      return response()->json([
        'success' => false,
        'message' => 'Validasi gagal',
        'errors' => $validator->errors()
      ], 422);
    }

    // Verify that the cooperative exists and is active
    $cooperative = Cooperative::find($request->cooperative_id);
    if (!$cooperative) {
      return response()->json([
        'success' => false,
        'message' => 'Koperasi tidak ditemukan'
      ], 404);
    }

    $user = User::create([
      'name' => $request->name,
      'email' => $request->email,
      'password' => Hash::make($request->password),
      'cooperative_id' => $request->cooperative_id,
    ]);

    return response()->json([
      'success' => true,
      'message' => 'Pendaftaran berhasil',
      'data' => [
        'user' => [
          'id' => $user->id,
          'name' => $user->name,
          'email' => $user->email,
          'cooperative_id' => $user->cooperative_id,
          'created_at' => $user->created_at,
        ]
      ]
    ], 201);
  }

  /**
   * Get all provinces
   */
  public function getProvinces(): JsonResponse
  {
    $provinces = Province::select('id', 'code', 'name')
      ->orderBy('name')
      ->get();

    return response()->json([
      'success' => true,
      'data' => $provinces
    ]);
  }

  /**
   * Get regencies by province
   */
  public function getRegencies(Request $request): JsonResponse
  {
    $validator = Validator::make($request->all(), [
      'province_id' => ['required', 'integer', 'exists:provinces,id']
    ]);

    if ($validator->fails()) {
      return response()->json([
        'success' => false,
        'message' => 'Validasi gagal',
        'errors' => $validator->errors()
      ], 422);
    }

    $regencies = Regency::select('id', 'code', 'name', 'province_id')
      ->where('province_id', $request->province_id)
      ->orderBy('name')
      ->get();

    return response()->json([
      'success' => true,
      'data' => $regencies
    ]);
  }

  /**
   * Get districts by regency
   */
  public function getDistricts(Request $request): JsonResponse
  {
    $validator = Validator::make($request->all(), [
      'regency_id' => ['required', 'integer', 'exists:regencies,id']
    ]);

    if ($validator->fails()) {
      return response()->json([
        'success' => false,
        'message' => 'Validasi gagal',
        'errors' => $validator->errors()
      ], 422);
    }

    $districts = District::select('id', 'code', 'name', 'regency_id')
      ->where('regency_id', $request->regency_id)
      ->orderBy('name')
      ->get();

    return response()->json([
      'success' => true,
      'data' => $districts
    ]);
  }

  /**
   * Get villages by district
   */
  public function getVillages(Request $request): JsonResponse
  {
    $validator = Validator::make($request->all(), [
      'district_id' => ['required', 'integer', 'exists:districts,id']
    ]);

    if ($validator->fails()) {
      return response()->json([
        'success' => false,
        'message' => 'Validasi gagal',
        'errors' => $validator->errors()
      ], 422);
    }

    $villages = Village::select('id', 'code', 'name', 'district_id')
      ->where('district_id', $request->district_id)
      ->orderBy('name')
      ->get();

    return response()->json([
      'success' => true,
      'data' => $villages
    ]);
  }

  /**
   * Get cooperatives by village
   */
  public function getCooperatives(Request $request): JsonResponse
  {
    $validator = Validator::make($request->all(), [
      'village_id' => ['required', 'integer', 'exists:villages,id']
    ]);

    if ($validator->fails()) {
      return response()->json([
        'success' => false,
        'message' => 'Validasi gagal',
        'errors' => $validator->errors()
      ], 422);
    }

    $cooperatives = Cooperative::select('id', 'name', 'legal_number', 'address', 'phone', 'email', 'village_id')
      ->where('village_id', $request->village_id)
      ->where('status', 'active') // Only active cooperatives
      ->orderBy('name')
      ->get();

    return response()->json([
      'success' => true,
      'data' => $cooperatives
    ]);
  }

  /**
   * Get location hierarchy for a specific cooperative
   */
  public function getCooperativeLocation(Request $request): JsonResponse
  {
    $validator = Validator::make($request->all(), [
      'cooperative_id' => ['required', 'integer', 'exists:cooperatives,id']
    ]);

    if ($validator->fails()) {
      return response()->json([
        'success' => false,
        'message' => 'Validasi gagal',
        'errors' => $validator->errors()
      ], 422);
    }

    $cooperative = Cooperative::with([
      'village.district.regency.province'
    ])->find($request->cooperative_id);

    if (!$cooperative) {
      return response()->json([
        'success' => false,
        'message' => 'Koperasi tidak ditemukan'
      ], 404);
    }

    return response()->json([
      'success' => true,
      'data' => [
        'cooperative' => [
          'id' => $cooperative->id,
          'name' => $cooperative->name,
          'legal_number' => $cooperative->legal_number,
          'address' => $cooperative->address,
          'phone' => $cooperative->phone,
          'email' => $cooperative->email,
        ],
        'location' => [
          'province' => [
            'id' => $cooperative->village->district->regency->province->id,
            'name' => $cooperative->village->district->regency->province->name,
          ],
          'regency' => [
            'id' => $cooperative->village->district->regency->id,
            'name' => $cooperative->village->district->regency->name,
          ],
          'district' => [
            'id' => $cooperative->village->district->id,
            'name' => $cooperative->village->district->name,
          ],
          'village' => [
            'id' => $cooperative->village->id,
            'name' => $cooperative->village->name,
          ],
        ]
      ]
    ]);
  }

  /**
   * Verifikasi anggota - isi data anggota dan upload dokumen
   */
  public function verifyMember(Request $request): JsonResponse
  {
    $user = $request->user();

    if (!$user) {
      return response()->json([
        'success' => false,
        'message' => 'User tidak terautentikasi'
      ], 401);
    }

    // Cek apakah user sudah memiliki data anggota
    $existingMember = Member::where('user_id', $user->id)->first();
    if ($existingMember) {
      return response()->json([
        'success' => false,
        'message' => 'Data anggota sudah ada'
      ], 400);
    }

    $validator = Validator::make($request->all(), [
      'nik' => ['required', 'string', 'unique:members,nik'],
      'full_name' => ['required', 'string', 'max:255'],
      'birth_place' => ['nullable', 'string', 'max:255'],
      'birth_date' => ['nullable', 'date'],
      'gender' => ['required', 'in:male,female'],
      'address' => ['required', 'string'],
      'phone' => ['required', 'string'],
      'occupation' => ['nullable', 'string', 'max:255'],
      'education' => ['nullable', 'string', 'max:255'],
      'monthly_income' => ['nullable', 'numeric', 'min:0'],
      'emergency_contact_name' => ['nullable', 'string', 'max:255'],
      'emergency_contact_phone' => ['nullable', 'string', 'max:255'],
      'profile_photo' => ['nullable', 'image', 'mimes:jpeg,png,jpg', 'max:5120'],
      'ktp_photo' => ['required', 'image', 'mimes:jpeg,png,jpg', 'max:5120'],
      'selfie_photo' => ['required', 'image', 'mimes:jpeg,png,jpg', 'max:5120'],
    ]);

    if ($validator->fails()) {
      return response()->json([
        'success' => false,
        'message' => 'Validasi gagal',
        'errors' => $validator->errors()
      ], 422);
    }

    try {
      // Generate member number otomatis
      $memberNumber = $this->generateMemberNumber($user->cooperative_id);

      // Buat data anggota
      $member = Member::create([
        'cooperative_id' => $user->cooperative_id,
        'user_id' => $user->id,
        'member_number' => $memberNumber,
        'nik' => $request->nik,
        'full_name' => $request->full_name,
        'birth_place' => $request->birth_place,
        'birth_date' => $request->birth_date,
        'gender' => $request->gender,
        'address' => $request->address,
        'phone' => $request->phone,
        'occupation' => $request->occupation,
        'education' => $request->education,
        'monthly_income' => $request->monthly_income,
        'emergency_contact_name' => $request->emergency_contact_name,
        'emergency_contact_phone' => $request->emergency_contact_phone,
        'membership_status' => 'pending',
        'join_date' => now(),
      ]);

      // Upload dan simpan dokumen
      $documents = [];

      // Upload foto profil (opsional)
      if ($request->hasFile('profile_photo')) {
        $profilePhoto = $request->file('profile_photo');
        $profilePath = $profilePhoto->store('member-documents/' . $member->id, 'public');

        $member->update(['profile_photo' => $profilePath]);
      }

      // Upload KTP (wajib)
      if ($request->hasFile('ktp_photo')) {
        $ktpPhoto = $request->file('ktp_photo');
        $ktpPath = $ktpPhoto->store('member-documents/' . $member->id, 'public');

        MemberDocument::create([
          'member_id' => $member->id,
          'document_type' => 'ktp',
          'file_path' => $ktpPath,
        ]);
      }

      // Upload selfie (wajib)
      if ($request->hasFile('selfie_photo')) {
        $selfiePhoto = $request->file('selfie_photo');
        $selfiePath = $selfiePhoto->store('member-documents/' . $member->id, 'public');

        MemberDocument::create([
          'member_id' => $member->id,
          'document_type' => 'selfie_photo',
          'file_path' => $selfiePath,
        ]);
      }

      // Load relasi untuk response
      $member->load(['documents', 'cooperative']);

      return response()->json([
        'success' => true,
        'message' => 'Verifikasi anggota berhasil. Data sedang menunggu persetujuan admin.',
        'data' => [
          'member' => [
            'id' => $member->id,
            'member_number' => $member->member_number,
            'full_name' => $member->full_name,
            'nik' => $member->nik,
            'membership_status' => $member->membership_status,
            'join_date' => $member->join_date,
            'cooperative' => [
              'id' => $member->cooperative->id,
              'name' => $member->cooperative->name,
            ],
            'documents' => $member->documents->map(function ($doc) {
              return [
                'id' => $doc->id,
                'document_type' => $doc->document_type,
                'file_path' => $doc->file_path,
                'created_at' => $doc->created_at,
              ];
            }),
          ]
        ]
      ]);
    } catch (\Exception $e) {
      return response()->json([
        'success' => false,
        'message' => 'Terjadi kesalahan saat menyimpan data: ' . $e->getMessage()
      ], 500);
    }
  }

  /**
   * Get status verifikasi anggota
   */
  public function getMemberVerificationStatus(Request $request): JsonResponse
  {
    $user = $request->user();

    if (!$user) {
      return response()->json([
        'success' => false,
        'message' => 'User tidak terautentikasi'
      ], 401);
    }

    $member = Member::with(['documents', 'cooperative'])->where('user_id', $user->id)->first();

    if (!$member) {
      return response()->json([
        'success' => true,
        'data' => [
          'membership_status' => 'not_verified',
          'message' => 'Belum melakukan verifikasi anggota'
        ]
      ]);
    }

    return response()->json([
      'success' => true,
      'data' => [
        'membership_status' => $member->membership_status,
        'member' => [
          'id' => $member->id,
          'member_number' => $member->member_number,
          'full_name' => $member->full_name,
          'membership_status' => $member->membership_status,
          'join_date' => $member->join_date,
          'cooperative' => [
            'id' => $member->cooperative->id,
            'name' => $member->cooperative->name,
          ],
          'documents' => $member->documents->map(function ($doc) {
            return [
              'id' => $doc->id,
              'document_type' => $doc->document_type,
              'file_path' => $doc->file_path,
              'created_at' => $doc->created_at,
            ];
          }),
        ]
      ]
    ]);
  }

  /**
   * Generate member number dengan format KOPKSB-{nomor urut}
   */
  private function generateMemberNumber($cooperativeId): string
  {
    // Cari nomor urut terakhir untuk cooperative ini
    $lastMember = Member::where('cooperative_id', $cooperativeId)
      ->where('member_number', 'like', 'KOPKSB-%')
      ->orderBy('member_number', 'desc')
      ->first();

    if ($lastMember) {
      // Ambil nomor urut dari member_number terakhir
      $lastNumber = (int) str_replace('KOPKSB-', '', $lastMember->member_number);
      $nextNumber = $lastNumber + 1;
    } else {
      // Jika belum ada member, mulai dari 1
      $nextNumber = 1;
    }

    // Format dengan padding 4 digit
    $sequenceNumber = str_pad($nextNumber, 4, '0', STR_PAD_LEFT);

    return 'KOPKSB-' . $sequenceNumber;
  }
}
