<?php

namespace App\Http\Requests\Saving;

use Illuminate\Foundation\Http\FormRequest;

class DepositRequest extends FormRequest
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
      'saving_account_id' => ['required', 'integer', 'exists:saving_accounts,id'],
      'amount' => ['required', 'numeric', 'min:1'],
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
      'saving_account_id.required' => 'Rekening simpanan wajib dipilih',
      'saving_account_id.exists' => 'Rekening simpanan tidak ditemukan',
      'amount.required' => 'Jumlah setoran wajib diisi',
      'amount.numeric' => 'Jumlah setoran harus berupa angka',
      'amount.min' => 'Jumlah setoran minimal 1',
      'payment_method_id.required' => 'Metode pembayaran wajib dipilih',
      'payment_method_id.exists' => 'Metode pembayaran tidak ditemukan',
      'transfer_proof.image' => 'Bukti transfer harus berupa gambar',
      'transfer_proof.mimes' => 'Bukti transfer harus berformat jpeg, png, atau jpg',
      'transfer_proof.max' => 'Bukti transfer maksimal 5MB',
      'description.max' => 'Deskripsi maksimal 255 karakter',
    ];
  }
}

