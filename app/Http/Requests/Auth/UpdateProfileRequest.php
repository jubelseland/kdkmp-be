<?php

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;

class UpdateProfileRequest extends FormRequest
{
  /**
   * Determine if the user is authorized to make this request.
   */
  public function authorize(): bool
  {
    return true;
  }

  /**
   * Get the validation rules that apply to the request.
   *
   * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
   */
  public function rules(): array
  {
    return [
      'full_name' => ['nullable', 'string', 'max:255'],
      'birth_place' => ['nullable', 'string', 'max:255'],
      'birth_date' => ['nullable', 'date'],
      'gender' => ['nullable', 'in:male,female'],
      'address' => ['nullable', 'string'],
      'phone' => ['nullable', 'string', 'max:20'],
      'occupation' => ['nullable', 'string', 'max:255'],
      'education' => ['nullable', 'string', 'max:255'],
      'monthly_income' => ['nullable', 'numeric', 'min:0'],
      'emergency_contact_name' => ['nullable', 'string', 'max:255'],
      'emergency_contact_phone' => ['nullable', 'string', 'max:20'],
      'profile_photo' => ['nullable', 'image', 'mimes:jpeg,png,jpg', 'max:5120'],
    ];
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
      'occupation.max' => 'Pekerjaan maksimal 255 karakter',
      'education.max' => 'Pendidikan maksimal 255 karakter',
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
