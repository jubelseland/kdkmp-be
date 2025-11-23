<?php

namespace App\Http\Requests\ProgramTabungan;

use Illuminate\Foundation\Http\FormRequest;

class StoreProgramAccountRequest extends FormRequest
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
      'program_package_id' => ['required', 'integer', 'exists:program_packages,id'],
      'program_package_variant_id' => ['nullable', 'integer', 'exists:program_package_variants,id'],
      'tenor_months' => ['required', 'integer', 'min:6', 'max:60'],
      'start_date' => ['required', 'date', 'after_or_equal:today'],
    ];
  }

  public function messages(): array
  {
    return [
      'program_package_id.required' => 'Paket tabungan wajib dipilih.',
      'program_package_id.exists' => 'Paket tabungan tidak ditemukan.',
      'program_package_variant_id.exists' => 'Varian paket tidak ditemukan.',
      'tenor_months.required' => 'Tenor wajib diisi.',
      'tenor_months.min' => 'Tenor minimal 6 bulan.',
      'tenor_months.max' => 'Tenor maksimal 60 bulan.',
      'start_date.after_or_equal' => 'Tanggal mulai tidak boleh sebelum hari ini.',
    ];
  }
}
