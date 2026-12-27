<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Transaksi kasir offline. Hanya yang perlu dari perangkat: harga dan satuan dihitung ulang server,
 * dan nama barang diambil dari master produk.
 */
class StorePosOfflineTransactionRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Izin kasir diperiksa di controller; di sini cukup pengguna yang masuk.
        return $this->user() !== null;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'uuid' => ['required', 'uuid'],
            'number' => ['nullable', 'string', 'max:40'],
            'created_at' => ['required', 'integer', 'min:1'],
            'payment_method_id' => ['required', 'integer'],
            'member_id' => ['nullable', 'integer'],
            'discount_percentage' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'discount_amount' => ['nullable', 'numeric', 'min:0', 'max:999999999999'],
            'cash_received' => ['required', 'numeric', 'min:0', 'max:999999999999'],
            'items' => ['required', 'array', 'min:1', 'max:200'],
            'items.*.product_id' => ['required', 'integer'],
            'items.*.product_unit_id' => ['nullable', 'integer'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:100000'],
            'items.*.unit_price' => ['required', 'numeric', 'min:0', 'max:999999999999'],
            // Khusus barang timbangan: berat satu penimbangan dalam gram.
            'items.*.weight_grams' => ['nullable', 'integer', 'min:1', 'max:10000000'],
        ];
    }
}
