<?php

namespace App\Http\Controllers\Api\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Requests\Auth\RegisterRequest;
use App\Http\Requests\Auth\CompleteMemberDataRequest;
use App\Http\Resources\Auth\UserResource;
use App\Http\Resources\Auth\MemberResource;
use App\Services\CacheService;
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
use Illuminate\Support\Facades\DB;
use Illuminate\Database\QueryException;

class AuthController extends Controller
{
    protected $cacheService;

    public function __construct(CacheService $cacheService)
    {
        $this->cacheService = $cacheService;
    }

    /**
     * Login user
     */
    public function login(LoginRequest $request): JsonResponse
    {
        $credentials = $request->only('email', 'password');

        if (!Auth::attempt($credentials)) {
            return response()->json([
                'success' => false,
                'message' => 'Email atau password salah'
            ], 401);
        }

        $user = Auth::user();
        $user->load(['cooperative', 'member', 'roles']);

        $token = $user->createToken('auth_token')->plainTextToken;

        return response()->json([
            'success' => true,
            'message' => 'Login berhasil',
            'data' => [
                'user' => new UserResource($user),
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

        $user->load(['cooperative', 'member', 'roles']);

        return response()->json([
            'success' => true,
            'data' => new UserResource($user)
        ]);
    }

    /**
     * Register a new user
     */
    public function register(RegisterRequest $request): JsonResponse
    {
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

        $user->load(['cooperative', 'roles']);

        return response()->json([
            'success' => true,
            'message' => 'Pendaftaran berhasil',
            'data' => new UserResource($user)
        ], 201);
    }

    /**
     * Get all provinces (with caching)
     */
    public function getProvinces(): JsonResponse
    {
        $provinces = $this->cacheService->getProvinces();

        return response()->json([
            'success' => true,
            'data' => $provinces
        ]);
    }

    /**
     * Get regencies by province (with caching)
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

        $regencies = $this->cacheService->getRegenciesByProvince($request->province_id);

        return response()->json([
            'success' => true,
            'data' => $regencies
        ]);
    }

    /**
     * Get districts by regency (with caching)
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

        $districts = $this->cacheService->getDistrictsByRegency($request->regency_id);

        return response()->json([
            'success' => true,
            'data' => $districts
        ]);
    }

    /**
     * Get villages by district (with caching)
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

        $villages = $this->cacheService->getVillagesByDistrict($request->district_id);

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
     *
     * @param CompleteMemberDataRequest $request
     * @return JsonResponse
     */
    public function verifyMember(CompleteMemberDataRequest $request): JsonResponse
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

        // Jika ada existing member, cek statusnya
        if ($existingMember) {
            // Jika status pending atau active, tidak bisa verifikasi ulang
            if (in_array($existingMember->membership_status, ['pending', 'active'])) {
                $statusMessage = $existingMember->membership_status === 'pending'
                    ? 'Verifikasi anggota Anda sedang dalam proses review oleh admin.'
                    : 'Anda sudah menjadi anggota aktif.';

                return response()->json([
                    'success' => false,
                    'message' => $statusMessage
                ], 400);
            }
        }

        try {
            $isReVerification = $existingMember && $existingMember->membership_status === 'inactive';

            // Gunakan DB::transaction. Angka '5' berarti otomatis retry 5x jika terjadi deadlock.
            $member = DB::transaction(function () use ($request, $user, $existingMember, $isReVerification) {

                if ($isReVerification) {
                    // Verifikasi ulang: Update data anggota yang sudah ada
                    $existingMember->update([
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
                        'membership_status' => 'pending', // Reset ke pending untuk review ulang
                        'resign_date' => null, // Clear resign_date
                        'join_date' => now(), // Update join_date
                    ]);

                    return $existingMember;
                } else {
                    // Verifikasi pertama kali: Buat data anggota baru
                    // member_number akan di-generate saat admin approve
                    $newMember = Member::create([
                        'cooperative_id' => $user->cooperative_id,
                        'user_id' => $user->id,
                        'member_number' => null, // Akan di-generate saat approve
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

                    // Kembalikan member yang baru dibuat
                    return $newMember;
                }
            }, 5); // Angka 5 adalah jumlah percobaan retry

            if (!$member) {
                throw new \Exception('Gagal membuat/mengupdate anggota setelah beberapa kali percobaan.');
            }

            // Jika verifikasi ulang, hapus dokumen lama terlebih dahulu
            if ($isReVerification) {
                // Hapus dokumen lama (KTP dan selfie)
                MemberDocument::where('member_id', $member->id)
                    ->whereIn('document_type', ['ktp', 'selfie_photo'])
                    ->delete();
            }

            // Upload foto profil (opsional)
            if ($request->hasFile('profile_photo')) {
                $profilePhoto = $request->file('profile_photo');
                $profilePath = $profilePhoto->store('members/profile_photos', 'public');
                $member->update(['profile_photo' => $profilePath]);
            }

            // Upload KTP (wajib)
            if ($request->hasFile('ktp_photo')) {
                $ktpPhoto = $request->file('ktp_photo');
                $ktpPath = $ktpPhoto->store('members/documents', 'public');

                MemberDocument::create([
                    'member_id' => $member->id,
                    'document_type' => 'ktp',
                    'file_path' => $ktpPath,
                ]);
            }

            // Upload selfie (wajib)
            if ($request->hasFile('selfie_photo')) {
                $selfiePhoto = $request->file('selfie_photo');
                $selfiePath = $selfiePhoto->store('members/documents', 'public');
                MemberDocument::create([
                    'member_id' => $member->id,
                    'document_type' => 'selfie_photo',
                    'file_path' => $selfiePath,
                ]);
            }

            // Load relasi untuk response
            $member->load(['cooperative', 'user']);

            $message = $isReVerification
                ? 'Verifikasi ulang anggota berhasil. Data sedang menunggu persetujuan admin.'
                : 'Verifikasi anggota berhasil. Data sedang menunggu persetujuan admin.';

            return response()->json([
                'success' => true,
                'message' => $message,
                'data' => new MemberResource($member)
            ]);
        } catch (QueryException $e) {
            // Tangani jika masih gagal setelah 5x retry
            if ($e->errorInfo[1] == 1062) {
                return response()->json([
                    'success' => false,
                    'message' => 'Terjadi konflik saat generate nomor anggota. Silakan coba lagi.'
                ], 409); // 409 Conflict
            }
            // Error database lainnya
            return response()->json([
                'success' => false,
                'message' => 'Terjadi kesalahan database: ' . $e->getMessage()
            ], 500);
        } catch (\Exception $e) {
            // Error umum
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
}
