<?php

namespace App\Http\Requests\Saving;

use Illuminate\Foundation\Http\FormRequest;

class PayObligationRequest extends FormRequest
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
      'obligation_ids' => ['required', 'array', 'min:1'],
      'obligation_ids.*' => ['required', 'integer', 'exists:saving_obligations,id'],
      'payment_method_id' => ['required', 'integer', 'exists:payment_methods,id'],
      'transfer_proof' => ['nullable', 'image', 'mimes:jpeg,png,jpg', 'max:5120'],
      'description' => ['nullable', 'string', 'max:255'],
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
      'obligation_ids.required' => 'Kewajiban simpanan wajib dipilih',
      'obligation_ids.array' => 'Kewajiban simpanan harus berupa array',
      'obligation_ids.min' => 'Minimal 1 kewajiban simpanan harus dipilih',
      'obligation_ids.*.required' => 'ID kewajiban simpanan wajib diisi',
      'obligation_ids.*.integer' => 'ID kewajiban simpanan harus berupa angka',
      'obligation_ids.*.exists' => 'Kewajiban simpanan tidak ditemukan',
      'payment_method_id.required' => 'Metode pembayaran wajib dipilih',
      'payment_method_id.exists' => 'Metode pembayaran tidak ditemukan',
      'transfer_proof.image' => 'Bukti transfer harus berupa gambar',
      'transfer_proof.mimes' => 'Bukti transfer harus berformat jpeg, png, atau jpg',
      'transfer_proof.max' => 'Bukti transfer maksimal 5MB',
      'description.max' => 'Deskripsi maksimal 255 karakter',
    ];
  }
}

