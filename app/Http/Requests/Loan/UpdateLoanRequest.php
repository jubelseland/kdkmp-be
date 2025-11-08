<?php

namespace App\Http\Requests\Loan;

use Illuminate\Foundation\Http\FormRequest;

class UpdateLoanRequest extends FormRequest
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
      'amount' => ['sometimes', 'numeric', 'min:1'],
      'term_months' => ['sometimes', 'integer', 'min:1', 'max:60'],
      'purpose' => ['sometimes', 'string', 'max:500'],
      'member_bank_account_id' => ['sometimes', 'exists:member_bank_accounts,id'],
      'collateral_file' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:5120'],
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
      'amount.numeric' => 'Jumlah pinjaman harus berupa angka',
      'amount.min' => 'Jumlah pinjaman minimal 1',
      'term_months.integer' => 'Jangka waktu pinjaman harus berupa angka bulat',
      'term_months.min' => 'Jangka waktu pinjaman minimal 1 bulan',
      'term_months.max' => 'Jangka waktu pinjaman maksimal 60 bulan',
      'purpose.max' => 'Tujuan pinjaman maksimal 500 karakter',
      'member_bank_account_id.exists' => 'Rekening bank tidak ditemukan',
      'collateral_file.file' => 'Jaminan harus berupa file',
      'collateral_file.mimes' => 'Jaminan harus berformat pdf, jpg, jpeg, atau png',
      'collateral_file.max' => 'Jaminan maksimal 5MB',
    ];
  }
}

