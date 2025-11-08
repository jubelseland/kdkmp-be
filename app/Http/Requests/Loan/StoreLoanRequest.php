<?php

namespace App\Http\Requests\Loan;

use Illuminate\Foundation\Http\FormRequest;

class StoreLoanRequest extends FormRequest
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
      'loan_type_id' => ['required', 'exists:loan_types,id'],
      'amount' => ['required', 'numeric', 'min:1'],
      'term_months' => ['required', 'integer', 'min:1', 'max:60'],
      'purpose' => ['required', 'string', 'max:500'],
      'member_bank_account_id' => ['required', 'exists:member_bank_accounts,id'],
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
      'loan_type_id.required' => 'Jenis pinjaman wajib dipilih',
      'loan_type_id.exists' => 'Jenis pinjaman tidak ditemukan',
      'amount.required' => 'Jumlah pinjaman wajib diisi',
      'amount.numeric' => 'Jumlah pinjaman harus berupa angka',
      'amount.min' => 'Jumlah pinjaman minimal 1',
      'term_months.required' => 'Jangka waktu pinjaman wajib diisi',
      'term_months.integer' => 'Jangka waktu pinjaman harus berupa angka bulat',
      'term_months.min' => 'Jangka waktu pinjaman minimal 1 bulan',
      'term_months.max' => 'Jangka waktu pinjaman maksimal 60 bulan',
      'purpose.required' => 'Tujuan pinjaman wajib diisi',
      'purpose.max' => 'Tujuan pinjaman maksimal 500 karakter',
      'member_bank_account_id.required' => 'Rekening bank wajib dipilih',
      'member_bank_account_id.exists' => 'Rekening bank tidak ditemukan',
      'collateral_file.file' => 'Jaminan harus berupa file',
      'collateral_file.mimes' => 'Jaminan harus berformat pdf, jpg, jpeg, atau png',
      'collateral_file.max' => 'Jaminan maksimal 5MB',
    ];
  }
}

