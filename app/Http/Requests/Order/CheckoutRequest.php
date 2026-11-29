<?php

namespace App\Http\Requests\Order;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class CheckoutRequest extends FormRequest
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
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            /** Filter keranjang berdasarkan tipe produk. */
            'type' => ['nullable', 'string', 'in:grocery,pharmacy,general'],
            'delivery_type' => ['required', 'in:pickup,delivery'],
            'delivery_address_id' => ['required_if:delivery_type,delivery', 'nullable', 'exists:member_addresses,id'],
            'payment_method_id' => ['required', 'exists:payment_methods,id'],
            'prescription_file' => ['nullable', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:5120'],
            'transfer_proof' => ['nullable', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:5120'],
            'order_notes' => ['nullable', 'string', 'max:1000'],
            'delivery_fee' => ['nullable', 'numeric', 'min:0'],
            'admin_fee' => ['nullable', 'numeric', 'min:0'],
            'discount' => ['nullable', 'numeric', 'min:0'],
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
            'delivery_type.required' => 'Tipe pengiriman wajib dipilih',
            'delivery_type.in' => 'Tipe pengiriman tidak valid',
            'delivery_address_id.required_if' => 'Alamat pengiriman wajib dipilih untuk tipe delivery',
            'delivery_address_id.exists' => 'Alamat pengiriman tidak ditemukan',
            'payment_method_id.required' => 'Metode pembayaran wajib dipilih',
            'payment_method_id.exists' => 'Metode pembayaran tidak ditemukan',
            'prescription_file.file' => 'Resep harus berupa file',
            'prescription_file.mimes' => 'Resep harus berformat jpg, jpeg, png, atau pdf',
            'prescription_file.max' => 'Resep maksimal 5MB',
            'transfer_proof.file' => 'Bukti transfer harus berupa file',
            'transfer_proof.mimes' => 'Bukti transfer harus berformat jpg, jpeg, png, atau pdf',
            'transfer_proof.max' => 'Bukti transfer maksimal 5MB',
            'order_notes.max' => 'Catatan pesanan maksimal 1000 karakter',
            'delivery_fee.numeric' => 'Biaya pengiriman harus berupa angka',
            'delivery_fee.min' => 'Biaya pengiriman tidak boleh negatif',
            'admin_fee.numeric' => 'Biaya admin harus berupa angka',
            'admin_fee.min' => 'Biaya admin tidak boleh negatif',
            'discount.numeric' => 'Diskon harus berupa angka',
            'discount.min' => 'Diskon tidak boleh negatif',
        ];
    }
}
