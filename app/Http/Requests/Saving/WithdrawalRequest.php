<?php

namespace App\Http\Requests\Saving;

use Illuminate\Foundation\Http\FormRequest;

class WithdrawalRequest extends FormRequest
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
      'reason' => ['nullable', 'string', 'max:500'],
      'member_bank_account_id' => ['required', 'integer', 'exists:member_bank_accounts,id'],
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
      'amount.required' => 'Jumlah penarikan wajib diisi',
      'amount.numeric' => 'Jumlah penarikan harus berupa angka',
      'amount.min' => 'Jumlah penarikan minimal 1',
      'reason.max' => 'Alasan penarikan maksimal 500 karakter',
      'member_bank_account_id.required' => 'Rekening bank wajib dipilih',
      'member_bank_account_id.exists' => 'Rekening bank tidak ditemukan',
    ];
  }
}

