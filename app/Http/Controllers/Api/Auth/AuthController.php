<?php

namespace App\Http\Controllers\Api\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\CompleteMemberDataRequest;
use App\Http\Requests\Auth\ForgotPasswordRequest;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Requests\Auth\RegisterRequest;
use App\Http\Requests\Auth\ResetPasswordRequest;
use App\Http\Requests\Auth\UpdateEmailRequest;
use App\Http\Requests\Auth\UpdatePasswordRequest;
use App\Http\Requests\Auth\UpdateProfileRequest;
use App\Http\Requests\Auth\VerifyOtpRequest;
use App\Http\Resources\Auth\MemberResource;
use App\Http\Resources\Auth\UserResource;
use App\Mail\PasswordResetMail;
use App\Models\Cooperative;
use App\Models\District;
use App\Models\Member;
use App\Models\MemberDocument;
use App\Models\Province;
use App\Models\Regency;
use App\Models\User;
use App\Services\CacheService;
use App\Services\NotificationService;
use App\Traits\ApiResponse;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

class AuthController extends Controller
{
    protected $cacheService;

    use ApiResponse;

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

        if (! Auth::attempt($credentials)) {
            return $this->unauthorizedResponse('Email atau password salah');
        }

        $user = Auth::user();
        $user->load(['cooperative', 'member', 'roles']);

        $token = $user->createToken('auth_token')->plainTextToken;

        return $this->successResponse([
            'user' => new UserResource($user),
            'access_token' => $token,
            'token_type' => 'Bearer',
        ], 'Login berhasil');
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

            return $this->successResponse(null, 'Logout berhasil');
        }

        return $this->notFoundResponse('User tidak ditemukan');
    }

    /**
     * Get authenticated user profile
     */
    public function profile(Request $request): JsonResponse
    {
        $user = $request->user();

        if (! $user) {
            return $this->unauthorizedResponse('User tidak terautentikasi');
        }

        $user->load(['cooperative', 'member', 'roles']);

        return $this->successResponse(new UserResource($user), 'Profil berhasil diambil');
    }

    /**
     * Update member profile
     * PUT /api/auth/profile
     */
    public function updateProfile(UpdateProfileRequest $request): JsonResponse
    {
        try {
            $user = $request->user();

            if (! $user) {
                return $this->unauthorizedResponse('User tidak terautentikasi');
            }

            $member = $user->member;

            if (! $member) {
                return $this->notFoundResponse('Data anggota tidak ditemukan. Silakan lakukan verifikasi anggota terlebih dahulu.');
            }

            // Check if member is active (only active members can update their profile)
            if ($member->membership_status !== 'active') {
                return $this->forbiddenResponse('Anda tidak dapat mengupdate profil. Status keanggotaan Anda: '.$member->membership_status);
            }

            DB::beginTransaction();

            try {
                // Prepare update data (only include fields that are provided)
                // IMPORTANT: Laravel doesn't automatically parse multipart/form-data for PUT requests
                // We need to manually parse it for PUT method

                $allInput = [];

                // For PUT with multipart/form-data, manually parse from request body
                if ($request->method() === 'PUT' && str_contains($request->header('Content-Type', ''), 'multipart/form-data')) {
                    // Read raw content
                    $content = $request->getContent();

                    // Extract boundary from Content-Type
                    $contentType = $request->header('Content-Type', '');
                    $boundary = null;
                    if (preg_match('/boundary=(.+)$/i', $contentType, $matches)) {
                        $boundary = '--'.trim($matches[1]);
                    }

                    if ($boundary && $content) {
                        // Split by boundary
                        $parts = explode($boundary, $content);

                        foreach ($parts as $part) {
                            // Skip empty parts
                            if (trim($part) === '' || trim($part) === '--') {
                                continue;
                            }

                            // Extract field name and value
                            if (preg_match('/name="([^"]+)"[^\\r\\n]*\\r?\\n\\r?\\n(.*?)(?=\\r?\\n--|$)/s', $part, $matches)) {
                                $fieldName = $matches[1];
                                $fieldValue = trim($matches[2]);

                                // Skip file uploads (they have filename attribute)
                                if (! preg_match('/filename="/', $part)) {
                                    $allInput[$fieldName] = $fieldValue;
                                }
                            }
                        }

                        // Merge parsed data into request for validation
                        if (! empty($allInput)) {
                            $request->merge($allInput);
                        }
                    }
                } else {
                    // For POST or other methods, use normal all()
                    $allInput = $request->all();
                }

                // Get validated data from FormRequest
                $validated = $request->validated();

                $updateData = [];

                // Define allowed fields
                $allowedFields = [
                    'full_name',
                    'birth_place',
                    'birth_date',
                    'gender',
                    'address',
                    'phone',
                    'occupation',
                    'education',
                    'monthly_income',
                    'emergency_contact_name',
                    'emergency_contact_phone',
                ];

                // Check each allowed field
                foreach ($allowedFields as $field) {
                    // Try multiple methods to get the field value
                    $rawValue = null;

                    // Method 1: Check allInput array
                    if (array_key_exists($field, $allInput)) {
                        $rawValue = $allInput[$field];
                    }
                    // Method 2: Use input() method
                    elseif ($request->has($field)) {
                        $rawValue = $request->input($field);
                    }
                    // Method 3: Direct access
                    elseif ($request->exists($field)) {
                        $rawValue = $request->get($field);
                    }

                    // If we found a value, add it to updateData
                    if ($rawValue !== null) {
                        // Use validated value if available (for type safety), otherwise use raw input
                        $finalValue = isset($validated[$field]) ? $validated[$field] : $rawValue;

                        // Convert empty string to null for nullable fields
                        $updateData[$field] = ($finalValue === '' || $finalValue === null) ? null : $finalValue;
                    }
                }

                // Handle profile photo upload
                if ($request->hasFile('profile_photo')) {
                    // Delete old photo if exists
                    if ($member->profile_photo) {
                        Storage::disk('s3')->delete($member->profile_photo);
                    }

                    // Upload new photo
                    $profilePhoto = $request->file('profile_photo');
                    $profilePath = $profilePhoto->store('members/profile_photos', 's3');
                    $updateData['profile_photo'] = $profilePath;
                }

                // Update member data
                if (! empty($updateData)) {
                    $member->update($updateData);
                }

                DB::commit();

                // Reload relationships
                $member->refresh();
                $user->load(['cooperative', 'member', 'roles']);

                return $this->resourceResponse(new UserResource($user), 'Profil berhasil diperbarui');
            } catch (\Exception $e) {
                DB::rollBack();
                throw $e;
            }
        } catch (\Exception $e) {
            return $this->serverErrorResponse('Gagal memperbarui profil', $e);
        }
    }

    /**
     * Update user email
     * PUT /api/auth/email
     */
    public function updateEmail(UpdateEmailRequest $request): JsonResponse
    {
        try {
            $user = $request->user();

            if (! $user) {
                return $this->unauthorizedResponse('User tidak terautentikasi');
            }

            // Check if email is the same
            if ($user->email === $request->email) {
                return $this->errorResponse('Email baru harus berbeda dengan email saat ini', 422);
            }

            DB::beginTransaction();

            try {
                // Update email
                $user->email = $request->email;
                // Reset email verification since email changed
                $user->email_verified_at = null;
                $user->save();

                DB::commit();

                // Reload relationships
                $user->load(['cooperative', 'member', 'roles']);

                return $this->resourceResponse(new UserResource($user), 'Email berhasil diperbarui. Silakan verifikasi email baru Anda.');
            } catch (\Exception $e) {
                DB::rollBack();
                throw $e;
            }
        } catch (\Exception $e) {
            return $this->serverErrorResponse('Gagal memperbarui email', $e);
        }
    }

    /**
     * Update user password
     * PUT /api/auth/password
     */
    public function updatePassword(UpdatePasswordRequest $request): JsonResponse
    {
        try {
            $user = $request->user();

            if (! $user) {
                return $this->unauthorizedResponse('User tidak terautentikasi');
            }

            // Verify current password
            if (! Hash::check($request->current_password, $user->password)) {
                return $this->errorResponse('Password lama tidak sesuai', 422);
            }

            // Check if new password is the same as current password
            if (Hash::check($request->password, $user->password)) {
                return $this->errorResponse('Password baru harus berbeda dengan password saat ini', 422);
            }

            DB::beginTransaction();

            try {
                // Update password
                $user->password = Hash::make($request->password);
                $user->save();

                DB::commit();

                return $this->successResponse(null, 'Password berhasil diperbarui');
            } catch (\Exception $e) {
                DB::rollBack();
                throw $e;
            }
        } catch (\Exception $e) {
            return $this->serverErrorResponse('Gagal memperbarui password', $e);
        }
    }

    /**
     * Register a new user
     */
    public function register(RegisterRequest $request): JsonResponse
    {
        // Verify that the cooperative exists and is active
        $cooperative = Cooperative::find($request->cooperative_id);
        if (! $cooperative) {
            return $this->notFoundResponse('Koperasi tidak ditemukan');
        }

        $user = User::create([
            'name' => $request->name,
            'email' => $request->email,
            'password' => Hash::make($request->password),
            'cooperative_id' => $request->cooperative_id,
        ]);

        $user->load(['cooperative', 'roles']);

        return $this->createdResponse(new UserResource($user), 'Pendaftaran berhasil');
    }

    /**
     * Get all provinces (with caching)
     */
    public function getProvinces(): JsonResponse
    {
        $provinces = $this->cacheService->getProvinces();

        return $this->successResponse($provinces);
    }

    /**
     * Get regencies by province (with caching)
     */
    public function getRegencies(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'province_id' => ['required', 'integer', 'exists:provinces,id'],
        ]);

        if ($validator->fails()) {
            return $this->validationErrorResponse($validator->errors()->toArray(), 'Validasi gagal');
        }

        $regencies = $this->cacheService->getRegenciesByProvince($request->province_id);

        return $this->successResponse($regencies);
    }

    /**
     * Get districts by regency (with caching)
     */
    public function getDistricts(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'regency_id' => ['required', 'integer', 'exists:regencies,id'],
        ]);

        if ($validator->fails()) {
            return $this->validationErrorResponse($validator->errors()->toArray(), 'Validasi gagal');
        }

        $districts = $this->cacheService->getDistrictsByRegency($request->regency_id);

        return $this->successResponse($districts);
    }

    /**
     * Get villages by district (with caching)
     */
    public function getVillages(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'district_id' => ['required', 'integer', 'exists:districts,id'],
        ]);

        if ($validator->fails()) {
            return $this->validationErrorResponse($validator->errors()->toArray(), 'Validasi gagal');
        }

        $villages = $this->cacheService->getVillagesByDistrict($request->district_id);

        return $this->successResponse($villages);
    }

    /**
     * Get cooperatives
     *
     * Supported use-cases:
     * - KDKMP (multi-step location): provide village_id (optionally type=kdkmp)
     * - Koperasi umum (direct pick): provide type=umum (village_id optional)
     */
    public function getCooperatives(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'type' => ['nullable', 'in:kdkmp,umum'],
            'village_id' => ['nullable', 'integer', 'exists:villages,id'],
            'search' => ['nullable', 'string', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        if ($validator->fails()) {
            return $this->validationErrorResponse($validator->errors()->toArray(), 'Validasi gagal');
        }

        $type = $request->input('type');
        $villageId = $request->input('village_id');
        $search = $request->input('search');
        $perPage = (int) $request->input('per_page', 15);

        // Jika tipe tidak disediakan, defaultkan ke kdkmp (untuk kompatibilitas flow lama)
        // tetapi tetap wajib village_id agar tidak mengembalikan seluruh koperasi tanpa konteks.
        if (blank($type)) {
            $type = 'kdkmp';
        }

        if ($type === 'kdkmp' && blank($villageId)) {
            return $this->validationErrorResponse([
                'village_id' => ['village_id wajib diisi untuk tipe kdkmp.'],
            ], 'Validasi gagal');
        }

        $cooperativesQuery = Cooperative::select('id', 'name', 'legal_number', 'address', 'phone', 'email', 'village_id', 'type')
            ->where('status', 'active')
            ->where('type', $type)
            ->orderBy('name');

        if (filled($villageId)) {
            $cooperativesQuery->where('village_id', $villageId);
        }

        if (filled($search)) {
            $cooperativesQuery->where(function ($query) use ($search): void {
                $query->where('name', 'like', '%'.$search.'%')
                    ->orWhere('legal_number', 'like', '%'.$search.'%');
            });
        }

        $cooperatives = $cooperativesQuery->paginate($perPage);

        return $this->successResponse(
            $cooperatives->items(),
            'Daftar koperasi berhasil diambil',
            200,
            [
                'pagination' => $this->paginationFrom($cooperatives),
            ]
        );
    }

    /**
     * Get location hierarchy for a specific cooperative
     */
    public function getCooperativeLocation(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'cooperative_id' => ['required', 'integer', 'exists:cooperatives,id'],
        ]);

        if ($validator->fails()) {
            return $this->validationErrorResponse($validator->errors()->toArray(), 'Validasi gagal');
        }

        $cooperative = Cooperative::with([
            'village.district.regency.province',
        ])->find($request->cooperative_id);

        if (! $cooperative) {
            return $this->notFoundResponse('Koperasi tidak ditemukan');
        }

        return $this->successResponse([
            'cooperative' => [
                'id' => $cooperative->id,
                'name' => $cooperative->name,
                'legal_number' => $cooperative->legal_number,
                'address' => $cooperative->address,
                'phone' => $cooperative->phone,
                'email' => $cooperative->email,
            ],
            'location' => $cooperative->village ? [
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
            ] : null,
        ]);
    }

    /**
     * Verifikasi anggota - isi data anggota dan upload dokumen
     */
    public function verifyMember(CompleteMemberDataRequest $request): JsonResponse
    {
        $user = $request->user();

        if (! $user) {
            return $this->unauthorizedResponse('User tidak terautentikasi');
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

                return $this->errorResponse($statusMessage, 400);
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

            if (! $member) {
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
                $profilePath = $profilePhoto->store('members/profile_photos', 's3');
                $member->update(['profile_photo' => $profilePath]);
            }

            // Upload KTP (wajib)
            if ($request->hasFile('ktp_photo')) {
                $ktpPhoto = $request->file('ktp_photo');
                $ktpPath = $ktpPhoto->store('members/documents', 's3');

                MemberDocument::create([
                    'member_id' => $member->id,
                    'document_type' => 'ktp',
                    'file_path' => $ktpPath,
                ]);
            }

            // Upload selfie (wajib)
            if ($request->hasFile('selfie_photo')) {
                $selfiePhoto = $request->file('selfie_photo');
                $selfiePath = $selfiePhoto->store('members/documents', 's3');
                MemberDocument::create([
                    'member_id' => $member->id,
                    'document_type' => 'selfie_photo',
                    'file_path' => $selfiePath,
                ]);
            }

            // Load relasi untuk response (termasuk path KTP & selfie dari member_documents)
            $member->load(['cooperative', 'user', 'documents']);

            // Send notification to admins for re-verification
            if ($isReVerification) {
                NotificationService::notifyAdminsMemberReVerification($member);
            }

            $message = $isReVerification
                ? 'Verifikasi ulang anggota berhasil. Data sedang menunggu persetujuan admin.'
                : 'Verifikasi anggota berhasil. Data sedang menunggu persetujuan admin.';

            return $this->resourceResponse(new MemberResource($member), $message);
        } catch (QueryException $e) {
            // Tangani jika masih gagal setelah 5x retry
            if ($e->errorInfo[1] == 1062) {
                return $this->errorResponse('Terjadi konflik saat generate nomor anggota. Silakan coba lagi.', 409);
            }

            // Error database lainnya
            return $this->serverErrorResponse('Terjadi kesalahan database', $e);
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Terjadi kesalahan saat menyimpan data', $e);
        }
    }

    /**
     * Get status verifikasi anggota
     */
    public function getMemberVerificationStatus(Request $request): JsonResponse
    {
        $user = $request->user();

        if (! $user) {
            return $this->unauthorizedResponse('User tidak terautentikasi');
        }

        $member = Member::with(['documents', 'cooperative'])->where('user_id', $user->id)->first();

        if (! $member) {
            return $this->successResponse([
                'membership_status' => 'not_verified',
                'message' => 'Belum melakukan verifikasi anggota',
            ]);
        }

        return $this->successResponse([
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
                        'created_at' => $doc->created_at?->toISOString(),
                    ];
                }),
            ],
        ]);
    }

    /**
     * Send password reset link to email
     * POST /api/auth/forgot-password
     */
    public function forgotPassword(ForgotPasswordRequest $request): JsonResponse
    {
        try {
            $user = User::where('email', $request->email)->first();

            if (! $user) {
                // Return generic message for security (don't reveal if email exists)
                return $this->successResponse(null, 'Jika email terdaftar, link reset password akan dikirim ke email Anda');
            }

            // Generate 6-digit OTP
            $token = str_pad(random_int(0, 999999), 6, '0', STR_PAD_LEFT);

            // Store token in database (expires in 60 minutes)
            DB::table('password_reset_tokens')->updateOrInsert(
                ['email' => $request->email],
                [
                    'email' => $request->email,
                    'token' => Hash::make($token),
                    'created_at' => now(),
                ]
            );

            // Send email with OTP
            try {
                Mail::to($user->email)->send(
                    new PasswordResetMail($user, $token)
                );
            } catch (\Exception $e) {
                Log::error('Failed to send password reset email: '.$e->getMessage());

                return $this->serverErrorResponse('Gagal mengirim email. Silakan coba lagi nanti.', $e);
            }

            return $this->successResponse([
                'email' => $request->email,
            ], 'Kode OTP telah dikirim ke email Anda. Kode berlaku selama 60 menit.');
        } catch (\Exception $e) {
            Log::error('Forgot password error: '.$e->getMessage());

            return $this->serverErrorResponse('Terjadi kesalahan. Silakan coba lagi.', $e);
        }
    }

    /**
     * Verify OTP token only (for frontend validation step)
     * POST /api/auth/verify-otp
     */
    public function verifyOtp(VerifyOtpRequest $request): JsonResponse
    {
        try {
            // Get password reset record
            $resetRecord = DB::table('password_reset_tokens')
                ->where('email', $request->email)
                ->first();

            if (! $resetRecord) {
                return $this->errorResponse('Token tidak valid', 422);
            }

            // Check if token is expired (60 minutes)
            $createdAt = Carbon::parse($resetRecord->created_at);
            if ($createdAt->addMinutes(60)->isPast()) {
                // Delete expired token
                DB::table('password_reset_tokens')
                    ->where('email', $request->email)
                    ->delete();

                return $this->errorResponse('Token sudah kadaluarsa. Silakan request token baru.', 422);
            }

            // Verify OTP token
            if (! Hash::check($request->token, $resetRecord->token)) {
                return $this->errorResponse('Kode OTP tidak valid', 422);
            }

            return $this->successResponse(null, 'Kode OTP valid');
        } catch (\Exception $e) {
            Log::error('Verify OTP error: '.$e->getMessage());

            return $this->serverErrorResponse('Terjadi kesalahan sistem', $e);
        }
    }

    /**
     * Reset password using OTP token
     * POST /api/auth/reset-password
     */
    public function resetPassword(ResetPasswordRequest $request): JsonResponse
    {
        try {
            // Get password reset record
            $resetRecord = DB::table('password_reset_tokens')
                ->where('email', $request->email)
                ->first();

            if (! $resetRecord) {
                return $this->errorResponse('Token tidak valid atau sudah kadaluarsa', 422);
            }

            // Check if token is expired (60 minutes)
            $createdAt = Carbon::parse($resetRecord->created_at);
            if ($createdAt->addMinutes(60)->isPast()) {
                // Delete expired token
                DB::table('password_reset_tokens')
                    ->where('email', $request->email)
                    ->delete();

                return $this->errorResponse('Token sudah kadaluarsa. Silakan request token baru.', 422);
            }

            // Verify OTP token
            if (! Hash::check($request->token, $resetRecord->token)) {
                return $this->errorResponse('Kode OTP tidak valid', 422);
            }

            // Update password
            $user = User::where('email', $request->email)->first();

            if (! $user) {
                return $this->notFoundResponse('User tidak ditemukan');
            }

            DB::beginTransaction();

            try {
                // Update password
                $user->password = Hash::make($request->password);
                $user->save();

                // Delete password reset token
                DB::table('password_reset_tokens')
                    ->where('email', $request->email)
                    ->delete();

                // Revoke all existing tokens for security
                $user->tokens()->delete();

                DB::commit();

                return $this->successResponse(null, 'Password berhasil direset. Silakan login dengan password baru Anda.');
            } catch (\Exception $e) {
                DB::rollBack();
                throw $e;
            }
        } catch (\Exception $e) {
            Log::error('Reset password error: '.$e->getMessage());

            return $this->serverErrorResponse('Gagal mereset password', $e);
        }
    }
}
