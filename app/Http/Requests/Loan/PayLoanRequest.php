<?php

namespace App\Http\Requests\Loan;

use Illuminate\Foundation\Http\FormRequest;

class PayLoanRequest extends FormRequest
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
      'schedule_id' => ['required', 'exists:loan_schedules,id'],
      'amount' => ['required', 'numeric', 'min:1'],
      'payment_method_id' => ['required', 'exists:payment_methods,id'],
      'transfer_proof' => ['nullable', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:2048'],
      'payment_date' => ['nullable', 'date'],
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
      'schedule_id.required' => 'Jadwal angsuran wajib dipilih',
      'schedule_id.exists' => 'Jadwal angsuran tidak ditemukan',
      'amount.required' => 'Jumlah pembayaran wajib diisi',
      'amount.numeric' => 'Jumlah pembayaran harus berupa angka',
      'amount.min' => 'Jumlah pembayaran minimal 1',
      'payment_method_id.required' => 'Metode pembayaran wajib dipilih',
      'payment_method_id.exists' => 'Metode pembayaran tidak ditemukan',
      'transfer_proof.file' => 'Bukti transfer harus berupa file',
      'transfer_proof.mimes' => 'Bukti transfer harus berformat jpg, jpeg, png, atau pdf',
      'transfer_proof.max' => 'Bukti transfer maksimal 2MB',
      'payment_date.date' => 'Tanggal pembayaran tidak valid',
    ];
  }
}

