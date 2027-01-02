<?php

namespace App\Http\Requests\Auth;

use App\Enums\Education;
use App\Enums\Occupation;
use App\Models\Member;
use App\Services\Employment\EmploymentAccess;
use App\Services\Employment\MemberEmploymentService;
use App\Support\PhoneNumber;
use App\Traits\NormalizesMemberOptions;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class CompleteMemberDataRequest extends FormRequest
{
    use NormalizesMemberOptions;

    /** Nama kolom di API => nama kolom data kepegawaian. */
    private const EMPLOYMENT_FIELDS = [
        'employment_status' => 'status',
        'agency_id' => 'agency_id',
        'nip' => 'nip',
        'grade' => 'grade',
        'service_end_date' => 'service_end_date',
    ];

    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Nomor kosong diisi dari akun; yang diisi dirapikan ke bentuk 62… seperti nomor akun.
     */
    protected function prepareForValidation(): void
    {
        $phone = $this->string('phone')->trim()->value() ?: (string) $this->user()?->phone;

        $this->merge(['phone' => PhoneNumber::normalize($phone) ?? $phone]);
        $this->normalizeMemberOptions();
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $user = $this->user();
        $existingMember = $user ? Member::where('user_id', $user->id)->first() : null;
        $cooperativeId = $existingMember?->cooperative_id ?? $user?->cooperative_id;

        return [
            'nik' => [
                'required',
                'string',
                'digits:16',
                Rule::unique('members', 'nik')
                    ->where('cooperative_id', $cooperativeId)
                    ->whereNull('deleted_at')
                    ->ignore($existingMember?->id), // Abaikan NIK dari member yang sama saat verifikasi ulang
            ],
            'full_name' => ['required', 'string', 'max:255'],
            'birth_place' => ['required', 'string', 'max:255'],
            'birth_date' => ['required', 'date', 'before:today'],
            'gender' => ['required', 'in:male,female'],
            'address' => ['required', 'string'],
            'phone' => [
                'required',
                'string',
                'regex:/^628\d{7,12}$/',
                // Akun yang sudah punya nomor: nomor anggota harus sama.
                ...($user?->phone ? [Rule::in([$user->phone])] : []),
            ],
            'occupation' => ['nullable', Rule::enum(Occupation::class)],
            'education' => ['nullable', Rule::enum(Education::class)],
            'monthly_income' => ['nullable', 'numeric', 'min:0'],
            'emergency_contact_name' => ['nullable', 'string', 'max:255'],
            'emergency_contact_phone' => ['nullable', 'string', 'max:255'],
            // Hanya dipakai koperasi pegawai; kewajibannya diperiksa di after().
            'employment_status' => ['nullable', 'string'],
            'agency_id' => ['nullable', 'integer'],
            'nip' => ['nullable', 'string', 'max:30'],
            'grade' => ['nullable', 'string', 'max:10'],
            'service_end_date' => ['nullable', 'date_format:Y-m-d'],
            // Opsional sampai aplikasi mobile versi baru dirilis.
            'terms_version' => ['nullable', Rule::in([config('membership_terms.version')])],
            'profile_photo' => ['nullable', 'image', 'mimes:jpeg,png,jpg', 'max:5120'],
            'ktp_photo' => ['required', 'image', 'mimes:jpeg,png,jpg', 'max:5120'],
            'selfie_photo' => ['required', 'image', 'mimes:jpeg,png,jpg', 'max:5120'],
        ];
    }

    /**
     * @return array<int, Closure(Validator): void>
     */
    public function after(EmploymentAccess $access, MemberEmploymentService $employments): array
    {
        return [
            function (Validator $validator) use ($access, $employments): void {
                $user = $this->user();
                $member = $user ? Member::where('user_id', $user->id)->first() : null;
                $cooperativeId = $member?->cooperative_id ?? $user?->cooperative_id;

                if ($validator->errors()->hasAny(array_keys(self::EMPLOYMENT_FIELDS)) || ! $access->enabledFor($cooperativeId)) {
                    return;
                }

                $errors = $employments->errors($this->employmentInput($validator->getData()), (int) $cooperativeId, $member);

                foreach ($errors as $field => $message) {
                    $validator->errors()->add((string) array_search($field, self::EMPLOYMENT_FIELDS, true), $message);
                }
            },
        ];
    }

    /**
     * Data kepegawaian untuk MemberEmploymentService.
     *
     * @return array<string, mixed>
     */
    public function employmentData(): array
    {
        return $this->employmentInput($this->validated());
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    private function employmentInput(array $input): array
    {
        return collect(self::EMPLOYMENT_FIELDS)
            ->mapWithKeys(fn (string $field, string $key): array => [$field => $input[$key] ?? null])
            ->all();
    }

    /**
     * Get custom messages for validator errors.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'nik.required' => 'NIK wajib diisi',
            'nik.unique' => 'NIK sudah terdaftar',
            'full_name.required' => 'Nama lengkap wajib diisi',
            'full_name.max' => 'Nama lengkap maksimal 255 karakter',
            'gender.required' => 'Jenis kelamin wajib dipilih',
            'gender.in' => 'Jenis kelamin tidak valid',
            'address.required' => 'Alamat wajib diisi',
            'phone.required' => 'Nomor telepon wajib diisi',
            'phone.regex' => 'Format nomor HP tidak valid',
            'phone.in' => 'Nomor HP mengikuti akun. Ganti lewat menu ganti nomor HP.',
            'birth_place.required' => 'Tempat lahir wajib diisi',
            'birth_date.required' => 'Tanggal lahir wajib diisi',
            'occupation.enum' => 'Pekerjaan tidak ada dalam daftar pilihan',
            'education.enum' => 'Pendidikan tidak ada dalam daftar pilihan',
            'agency_id.integer' => 'OPD tidak valid',
            'nip.max' => 'NIP maksimal 30 karakter',
            'service_end_date.date_format' => 'Tanggal pensiun atau akhir kontrak harus berformat YYYY-MM-DD',
            'terms_version.in' => 'Syarat dan ketentuan sudah diperbarui. Muat ulang dan setujui kembali.',
            'monthly_income.numeric' => 'Pendapatan bulanan harus berupa angka',
            'monthly_income.min' => 'Pendapatan bulanan tidak boleh negatif',
            'profile_photo.image' => 'Foto profil harus berupa gambar',
            'profile_photo.mimes' => 'Foto profil harus berformat jpeg, png, atau jpg',
            'profile_photo.max' => 'Foto profil maksimal 5MB',
            'nik.digits' => 'NIK harus 16 digit angka',
            'birth_date.before' => 'Tanggal lahir harus sebelum hari ini',
            'ktp_photo.required' => 'Foto KTP wajib diunggah',
            'ktp_photo.image' => 'Foto KTP harus berupa gambar',
            'ktp_photo.mimes' => 'Foto KTP harus berformat jpeg, png, atau jpg',
            'ktp_photo.max' => 'Foto KTP maksimal 5MB',
            'selfie_photo.required' => 'Foto selfie wajib diunggah',
            'selfie_photo.image' => 'Foto selfie harus berupa gambar',
            'selfie_photo.mimes' => 'Foto selfie harus berformat jpeg, png, atau jpg',
            'selfie_photo.max' => 'Foto selfie maksimal 5MB',
        ];
    }
}
