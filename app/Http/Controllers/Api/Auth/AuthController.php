<?php

namespace App\Http\Controllers\Api\Auth;

use App\Enums\Education;
use App\Enums\EmploymentStatus;
use App\Enums\Occupation;
use App\Exceptions\AuthOperationException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\CompleteMemberDataRequest;
use App\Http\Requests\Auth\ForgotPasswordRequest;
use App\Http\Requests\Auth\IndexCooperativeRequest;
use App\Http\Requests\Auth\IndexDistrictRequest;
use App\Http\Requests\Auth\IndexRegencyRequest;
use App\Http\Requests\Auth\IndexVillageRequest;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Requests\Auth\RegisterRequest;
use App\Http\Requests\Auth\ResetPasswordRequest;
use App\Http\Requests\Auth\SendRegistrationOtpRequest;
use App\Http\Requests\Auth\ShowCooperativeLocationRequest;
use App\Http\Requests\Auth\UpdateEmailRequest;
use App\Http\Requests\Auth\UpdatePasswordRequest;
use App\Http\Requests\Auth\UpdatePhoneRequest;
use App\Http\Requests\Auth\UpdateProfileRequest;
use App\Http\Requests\Auth\VerifyOtpRequest;
use App\Http\Requests\Auth\VerifyPhoneRequest;
use App\Http\Requests\Auth\VerifyRegistrationOtpRequest;
use App\Http\Resources\Auth\CooperativeListResource;
use App\Http\Resources\Auth\MemberResource;
use App\Http\Resources\Auth\UserResource;
use App\Models\Agency;
use App\Models\Member;
use App\Repositories\Contracts\CooperativeRepositoryInterface;
use App\Services\Auth\AuthAccountService;
use App\Services\Auth\AuthSessionService;
use App\Services\Auth\MemberProfileService;
use App\Services\Auth\MemberVerificationService;
use App\Services\Auth\PasswordResetService;
use App\Services\Auth\PhoneVerificationService;
use App\Services\Auth\UserRegistrationService;
use App\Services\CacheService;
use App\Services\Employment\EmploymentAccess;
use App\Services\MembershipTermsService;
use App\Traits\ApiResponse;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    use ApiResponse;

    public function __construct(
        protected CacheService $cacheService,
        private readonly CooperativeRepositoryInterface $cooperativeRepository,
        private readonly AuthSessionService $authSessionService,
        private readonly AuthAccountService $authAccountService,
        private readonly PasswordResetService $passwordResetService,
        private readonly MemberProfileService $memberProfileService,
        private readonly MemberVerificationService $memberVerificationService,
        private readonly UserRegistrationService $userRegistrationService,
        private readonly PhoneVerificationService $phoneVerificationService,
    ) {}

    /**
     * Login user
     */
    public function login(LoginRequest $request): JsonResponse
    {
        try {
            $result = $this->authSessionService->login(
                (string) ($request->validated('login') ?? $request->validated('email')),
                $request->validated('password'),
            );

            return $this->successResponse([
                'user' => new UserResource($result['user']),
                'access_token' => $result['access_token'],
                'token_type' => 'Bearer',
            ], 'Login berhasil');
        } catch (AuthOperationException $e) {
            return $this->authErrorResponse($e);
        }
    }

    /**
     * Logout user
     */
    public function logout(Request $request): JsonResponse
    {
        try {
            $this->authSessionService->logout($request->user());

            return $this->successResponse(null, 'Logout berhasil');
        } catch (AuthOperationException $e) {
            return $this->authErrorResponse($e);
        }
    }

    /**
     * Get authenticated user profile
     */
    public function profile(Request $request): JsonResponse
    {
        try {
            $user = $this->authSessionService->loadProfile($request->user());

            return $this->successResponse(new UserResource($user), 'Profil berhasil diambil');
        } catch (AuthOperationException $e) {
            return $this->authErrorResponse($e);
        }
    }

    /**
     * Update member profile
     * PUT /api/auth/profile
     */
    public function updateProfile(UpdateProfileRequest $request): JsonResponse
    {
        try {
            $user = $this->memberProfileService->updateProfile(
                $request->user(),
                $request->profileData(MemberProfileService::ALLOWED_FIELDS),
                $request->file('profile_photo'),
            );

            return $this->resourceResponse(new UserResource($user), 'Profil berhasil diperbarui');
        } catch (AuthOperationException $e) {
            return $this->authErrorResponse($e);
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
            $user = $this->authAccountService->updateEmail(
                $request->user(),
                $request->validated('email'),
                $request->validated('current_password'),
            );

            return $this->resourceResponse(new UserResource($user), 'Email berhasil diperbarui. Silakan verifikasi email baru Anda.');
        } catch (AuthOperationException $e) {
            return $this->authErrorResponse($e);
        } catch (\Exception $e) {
            return $this->serverErrorResponse('Gagal memperbarui email', $e);
        }
    }

    /**
     * Update user phone number
     * PUT /api/auth/phone
     */
    public function updatePhone(UpdatePhoneRequest $request): JsonResponse
    {
        try {
            $user = $this->authAccountService->updatePhone(
                $request->user(),
                $request->validated('phone'),
                $request->validated('current_password'),
            );

            if (! config('auth.phone_verification')) {
                return $this->resourceResponse(new UserResource($user), 'Nomor HP berhasil diperbarui');
            }

            return $this->successResponse([
                ...(new UserResource($user))->resolve($request),
                'pending_phone' => $request->validated('phone'),
            ], 'Kode verifikasi telah dikirim ke WhatsApp nomor baru Anda.');
        } catch (AuthOperationException $e) {
            return $this->authErrorResponse($e);
        }
    }

    /**
     * POST /api/auth/phone/send-otp
     */
    public function sendPhoneOtp(Request $request): JsonResponse
    {
        try {
            $this->phoneVerificationService->send($request->user());

            return $this->successResponse(null, 'Kode verifikasi telah dikirim ke WhatsApp Anda.');
        } catch (AuthOperationException $e) {
            return $this->authErrorResponse($e);
        }
    }

    /**
     * POST /api/auth/phone/verify
     */
    public function verifyPhone(VerifyPhoneRequest $request): JsonResponse
    {
        try {
            $user = $this->phoneVerificationService->verify($request->user(), $request->validated('token'));

            return $this->resourceResponse(new UserResource($user), 'Nomor HP berhasil diverifikasi');
        } catch (AuthOperationException $e) {
            return $this->authErrorResponse($e);
        }
    }

    /**
     * POST /api/auth/register/send-otp
     */
    public function sendRegistrationOtp(SendRegistrationOtpRequest $request): JsonResponse
    {
        try {
            $this->phoneVerificationService->sendForRegistration($request->validated('phone'));

            return $this->successResponse(
                ['phone' => $request->validated('phone')],
                'Kode verifikasi telah dikirim ke WhatsApp Anda.',
            );
        } catch (AuthOperationException $e) {
            return $this->authErrorResponse($e);
        }
    }

    /**
     * POST /api/auth/register/verify-otp
     */
    public function verifyRegistrationOtp(VerifyRegistrationOtpRequest $request): JsonResponse
    {
        try {
            $registrationToken = $this->phoneVerificationService->verifyForRegistration(
                $request->validated('phone'),
                $request->validated('token'),
            );

            return $this->successResponse(['registration_token' => $registrationToken], 'Nomor HP berhasil diverifikasi');
        } catch (AuthOperationException $e) {
            return $this->authErrorResponse($e);
        }
    }

    /**
     * Update user password
     * PUT /api/auth/password
     */
    public function updatePassword(UpdatePasswordRequest $request): JsonResponse
    {
        try {
            $this->authAccountService->updatePassword(
                $request->user(),
                $request->validated('current_password'),
                $request->validated('password'),
            );

            return $this->successResponse(null, 'Password berhasil diperbarui');
        } catch (AuthOperationException $e) {
            return $this->authErrorResponse($e);
        } catch (\Exception $e) {
            return $this->serverErrorResponse('Gagal memperbarui password', $e);
        }
    }

    /**
     * Register a new user
     */
    public function register(RegisterRequest $request): JsonResponse
    {
        try {
            $user = $this->userRegistrationService->register($request->validated());

            // Token disertakan agar pengguna tidak perlu mengetik ulang untuk masuk.
            return $this->createdResponse([
                ...(new UserResource($user))->resolve($request),
                'access_token' => $user->createToken('auth_token')->plainTextToken,
                'token_type' => 'Bearer',
            ], 'Pendaftaran berhasil');
        } catch (AuthOperationException $e) {
            return $this->authErrorResponse($e);
        }
    }

    /**
     * Daftar pilihan pekerjaan dan pendidikan untuk form anggota.
     */
    public function getMemberOptions(): JsonResponse
    {
        $toList = fn (array $options): array => array_map(
            fn (string $value, string $label): array => ['value' => $value, 'label' => $label],
            array_keys($options),
            array_values($options),
        );

        return $this->successResponse([
            'occupations' => $toList(Occupation::options()),
            'educations' => $toList(Education::options()),
        ]);
    }

    /**
     * Pilihan data kepegawaian untuk form anggota koperasi pegawai
     * GET /api/auth/employment-options
     */
    public function getEmploymentOptions(Request $request, EmploymentAccess $access): JsonResponse
    {
        $cooperativeId = $request->user()?->cooperative_id;

        if (! $access->enabledFor($cooperativeId)) {
            return $this->successResponse(['enabled' => false, 'statuses' => [], 'agencies' => []]);
        }

        return $this->successResponse([
            'enabled' => true,
            'statuses' => array_map(fn (EmploymentStatus $status): array => [
                'value' => $status->value,
                'label' => $status->label(),
                'requires_nip' => $status->requiresNip(),
                'requires_agency' => $status->requiresAgency(),
                'grades' => $status->grades(),
                'service_end_date_label' => $status->serviceEndDateLabel(),
            ], EmploymentStatus::cases()),
            'agencies' => Agency::query()
                ->where('cooperative_id', $cooperativeId)
                ->active()
                ->orderBy('name')
                ->get(['id', 'name', 'code']),
        ]);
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
    public function getRegencies(IndexRegencyRequest $request): JsonResponse
    {
        $regencies = $this->cacheService->getRegenciesByProvince((int) $request->validated('province_id'));

        return $this->successResponse($regencies);
    }

    /**
     * Get districts by regency (with caching)
     */
    public function getDistricts(IndexDistrictRequest $request): JsonResponse
    {
        $districts = $this->cacheService->getDistrictsByRegency((int) $request->validated('regency_id'));

        return $this->successResponse($districts);
    }

    /**
     * Get villages by district (with caching)
     */
    public function getVillages(IndexVillageRequest $request): JsonResponse
    {
        $villages = $this->cacheService->getVillagesByDistrict((int) $request->validated('district_id'));

        return $this->successResponse($villages);
    }

    /**
     * Get cooperatives
     *
     * Supported use-cases:
     * - KDKMP (multi-step location): provide village_id (optionally type=kdkmp)
     * - Koperasi umum (direct pick): provide type=umum (village_id optional)
     */
    public function getCooperatives(IndexCooperativeRequest $request): JsonResponse
    {
        try {
            $filters = $request->filters();
            $cooperatives = $this->cooperativeRepository->paginateActiveForRegistration(
                $filters,
                $filters['per_page'],
            );

            return $this->paginatedSuccessResponse(
                [
                    'cooperatives' => CooperativeListResource::collection($cooperatives),
                ],
                $cooperatives,
                'Daftar koperasi berhasil diambil',
            );
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal mengambil daftar koperasi', $e);
        }
    }

    /**
     * Get location hierarchy for a specific cooperative
     */
    public function getCooperativeLocation(ShowCooperativeLocationRequest $request): JsonResponse
    {
        $cooperative = $this->cooperativeRepository->findWithLocation(
            (int) $request->validated('cooperative_id'),
        );

        if (! $cooperative) {
            return $this->notFoundResponse('Koperasi tidak ditemukan', 'cooperative.not_found');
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
     * Syarat keanggotaan dan nominal simpanan koperasi milik pengguna.
     */
    public function getMembershipTerms(Request $request, MembershipTermsService $terms): JsonResponse
    {
        $user = $request->user();
        $cooperativeId = Member::where('user_id', $user->id)->value('cooperative_id') ?? $user->cooperative_id;

        return $this->successResponse($terms->forCooperative($cooperativeId));
    }

    /**
     * Verifikasi anggota - isi data anggota dan upload dokumen
     */
    public function verifyMember(CompleteMemberDataRequest $request): JsonResponse
    {
        try {
            $result = $this->memberVerificationService->submitVerification(
                $request->user(),
                $request->validated(),
                [
                    'profile_photo' => $request->file('profile_photo'),
                    'ktp_photo' => $request->file('ktp_photo'),
                    'selfie_photo' => $request->file('selfie_photo'),
                ],
                $request->employmentData(),
            );

            $message = $result['is_reverification']
                ? 'Verifikasi ulang anggota berhasil. Data sedang menunggu persetujuan admin.'
                : 'Verifikasi anggota berhasil. Data sedang menunggu persetujuan admin.';

            return $this->resourceResponse(new MemberResource($result['member']), $message);
        } catch (ValidationException $e) {
            throw $e;
        } catch (AuthOperationException $e) {
            return $this->authErrorResponse($e);
        } catch (QueryException $e) {
            if ($e->errorInfo[1] == 1062) {
                return $this->errorResponse(
                    'Terjadi konflik saat generate nomor anggota. Silakan coba lagi.',
                    409,
                    null,
                    'auth.member_number_conflict',
                );
            }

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
        try {
            $member = $this->memberVerificationService->getVerificationMember($request->user());
        } catch (AuthOperationException $e) {
            return $this->authErrorResponse($e);
        }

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
                'rejection_reason' => $member->rejection_reason,
                'rejected_at' => $member->rejected_at?->toISOString(),
                'cooperative' => $member->cooperative ? [
                    'id' => $member->cooperative->id,
                    'name' => $member->cooperative->name,
                ] : null,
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
            $identifier = $request->validated('login');
            $this->passwordResetService->requestOtp($identifier);

            $isEmail = str_contains($identifier, '@');

            // Balasan sama untuk akun terdaftar maupun tidak.
            return $this->successResponse(
                [$isEmail ? 'email' : 'phone' => $identifier],
                'Kode OTP telah dikirim ke '.($isEmail ? 'email' : 'WhatsApp').' Anda. Kode berlaku selama 60 menit.',
            );
        } catch (AuthOperationException $e) {
            return $this->authErrorResponse($e);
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
            $this->passwordResetService->verifyOtp(
                $request->validated('login'),
                $request->validated('token'),
            );

            return $this->successResponse(null, 'Kode OTP valid');
        } catch (AuthOperationException $e) {
            return $this->authErrorResponse($e);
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
            $this->passwordResetService->resetPassword(
                $request->validated('login'),
                $request->validated('token'),
                $request->validated('password'),
            );

            return $this->successResponse(null, 'Password berhasil direset. Silakan login dengan password baru Anda.');
        } catch (AuthOperationException $e) {
            return $this->authErrorResponse($e);
        } catch (\Exception $e) {
            Log::error('Reset password error: '.$e->getMessage());

            return $this->serverErrorResponse('Gagal mereset password', $e);
        }
    }

    /**
     * Petakan AuthOperationException ke envelope error standar. Status >= 500
     * memakai serverErrorResponse agar debug info tetap tersedia saat app.debug.
     */
    private function authErrorResponse(AuthOperationException $e): JsonResponse
    {
        if ($e->statusCode >= 500) {
            return $this->serverErrorResponse($e->getMessage(), $e->getPrevious());
        }

        return $this->errorResponse($e->getMessage(), $e->statusCode, $e->errors, $e->errorCode);
    }
}
