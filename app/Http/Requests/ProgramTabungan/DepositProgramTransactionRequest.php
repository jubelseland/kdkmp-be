<?php

namespace App\Http\Requests\ProgramTabungan;

use Illuminate\Foundation\Http\FormRequest;

class DepositProgramTransactionRequest extends FormRequest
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
      'program_obligation_id' => ['required', 'integer', 'exists:program_obligations,id'],
      'amount' => ['required', 'numeric', 'min:1'],
      'payment_method_id' => ['required', 'integer', 'exists:payment_methods,id'],
      'transfer_proof' => ['nullable', 'image', 'mimes:jpeg,png,jpg,pdf', 'max:5120'],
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
      'program_obligation_id.required' => 'Jadwal tagihan wajib dipilih',
      'program_obligation_id.exists' => 'Jadwal tagihan tidak ditemukan',
      'amount.required' => 'Jumlah pembayaran wajib diisi',
      'amount.numeric' => 'Jumlah pembayaran harus berupa angka',
      'amount.min' => 'Jumlah pembayaran minimal 1',
      'payment_method_id.required' => 'Metode pembayaran wajib dipilih',
      'payment_method_id.exists' => 'Metode pembayaran tidak ditemukan',
      'transfer_proof.image' => 'Bukti transfer harus berupa gambar atau PDF',
      'transfer_proof.mimes' => 'Bukti transfer harus berformat jpeg, png, jpg, atau pdf',
      'transfer_proof.max' => 'Bukti transfer maksimal 5MB',
      'description.max' => 'Deskripsi maksimal 255 karakter',
    ];
  }
}
