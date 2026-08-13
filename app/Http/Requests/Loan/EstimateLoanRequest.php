<?php

declare(strict_types=1);

namespace App\Http\Requests\Loan;

use Illuminate\Foundation\Http\FormRequest;

class EstimateLoanRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'loan_type_id' => ['required', 'integer', 'exists:loan_types,id'],
            'amount' => ['required', 'numeric', 'min:1'],
            'term_months' => ['required', 'integer', 'min:1', 'max:60'],
        ];
    }

    /**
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
        ];
    }
}
