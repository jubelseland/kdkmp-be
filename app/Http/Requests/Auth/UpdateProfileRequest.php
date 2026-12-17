<?php

namespace App\Http\Requests\Auth;

use App\Enums\Education;
use App\Enums\Occupation;
use App\Http\Requests\Auth\Concerns\NormalizesMemberOptions;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateProfileRequest extends FormRequest
{
    use NormalizesMemberOptions;

    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * PHP tidak mem-parse multipart/form-data untuk method PUT, sehingga field
     * teks harus diekstrak manual dari raw body sebelum validasi berjalan.
     */
    protected function prepareForValidation(): void
    {
        if ($this->method() === 'PUT' && str_contains((string) $this->header('Content-Type', ''), 'multipart/form-data')) {
            $parsed = $this->parseMultipartFields();

            if (! empty($parsed)) {
                $this->merge($parsed);
            }
        }

        $this->normalizeMemberOptions();
    }

    /**
     * Ekstrak field teks (non-file) dari raw body multipart.
     *
     * @return array<string, string>
     */
    private function parseMultipartFields(): array
    {
        $content = $this->getContent();
        $contentType = (string) $this->header('Content-Type', '');

        if (! $content || ! preg_match('/boundary=(.+)$/i', $contentType, $matches)) {
            return [];
        }

        $boundary = '--'.trim($matches[1]);
        $fields = [];

        foreach (explode($boundary, $content) as $part) {
            if (trim($part) === '' || trim($part) === '--') {
                continue;
            }

            // Lewati bagian file upload (memiliki atribut filename).
            if (preg_match('/filename="/', $part)) {
                continue;
            }

            if (preg_match('/name="([^"]+)"[^\r\n]*\r?\n\r?\n(.*?)(?=\r?\n--|$)/s', $part, $fieldMatches)) {
                $fields[$fieldMatches[1]] = trim($fieldMatches[2]);
            }
        }

        return $fields;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'full_name' => ['nullable', 'string', 'max:255'],
            'birth_place' => ['nullable', 'string', 'max:255'],
            'birth_date' => ['nullable', 'date', 'before:today'],
            'gender' => ['nullable', 'in:male,female'],
            'address' => ['nullable', 'string'],
            'phone' => ['nullable', 'string', 'max:20'],
            'occupation' => ['nullable', Rule::enum(Occupation::class)],
            'education' => ['nullable', Rule::enum(Education::class)],
            'monthly_income' => ['nullable', 'numeric', 'min:0'],
            'emergency_contact_name' => ['nullable', 'string', 'max:255'],
            'emergency_contact_phone' => ['nullable', 'string', 'max:20'],
            'profile_photo' => ['nullable', 'image', 'mimes:jpeg,png,jpg', 'max:5120'],
        ];
    }

    /**
     * Data profil yang benar-benar dikirim client (subset field yang diizinkan),
     * memakai nilai tervalidasi bila tersedia.
     *
     * @param  list<string>  $allowedFields
     * @return array<string, mixed>
     */
    public function profileData(array $allowedFields): array
    {
        $validated = $this->validated();
        $data = [];

        foreach ($allowedFields as $field) {
            if ($this->exists($field)) {
                $data[$field] = $validated[$field] ?? $this->input($field);
            }
        }

        return $data;
    }

    /**
     * Get custom messages for validator errors.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'full_name.max' => 'Nama lengkap maksimal 255 karakter',
            'birth_place.max' => 'Tempat lahir maksimal 255 karakter',
            'birth_date.date' => 'Tanggal lahir harus berupa tanggal yang valid',
            'gender.in' => 'Jenis kelamin harus male atau female',
            'phone.max' => 'Nomor telepon maksimal 20 karakter',
            'occupation.enum' => 'Pekerjaan tidak ada dalam daftar pilihan',
            'education.enum' => 'Pendidikan tidak ada dalam daftar pilihan',
            'monthly_income.numeric' => 'Penghasilan bulanan harus berupa angka',
            'monthly_income.min' => 'Penghasilan bulanan tidak boleh negatif',
            'emergency_contact_name.max' => 'Nama kontak darurat maksimal 255 karakter',
            'emergency_contact_phone.max' => 'Telepon kontak darurat maksimal 20 karakter',
            'profile_photo.image' => 'Foto profil harus berupa gambar',
            'profile_photo.mimes' => 'Foto profil harus berformat jpeg, png, atau jpg',
            'profile_photo.max' => 'Foto profil maksimal 5MB',
        ];
    }
}
