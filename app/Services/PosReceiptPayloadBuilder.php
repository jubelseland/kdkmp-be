<?php

namespace App\Services;

use App\Models\PosTransaction;

class PosReceiptPayloadBuilder
{
    /**
     * Payload untuk printer thermal Bluetooth (sama bentuknya dengan event Livewire doPrintReceipt).
     */
    public static function forBluetooth(PosTransaction $order, ?string $cashierName = null): array
    {
        $order->loadMissing(['paymentMethod', 'details.product', 'store', 'cashier', 'receivable.member']);
        $receivable = $order->receivable;

        return [
            'name_kasir' => $cashierName ?? $order->cashier?->name ?? 'Kasir',
            'store' => $order->store ? [
                'name' => $order->store->name,
                'address' => $order->store->address,
                'phone' => $order->store->phone,
            ] : null,
            'order' => [
                'transaction_number' => $order->transaction_number,
                'subtotal' => (float) $order->subtotal,
                'discount_amount' => (float) ($order->discount_amount ?? 0),
                'total_amount' => (float) $order->total_amount,
                'cash_received' => (float) $order->cash_received,
                'change_amount' => (float) ($order->change_amount ?? 0),
                'payment_method' => $order->paymentMethod ? ['name' => $order->paymentMethod->name] : null,
            ],
            'items' => $order->details->map(function ($d) {
                return [
                    // Barang timbangan: satuannya berat satu penimbangan, mis. "1,25 kg".
                    'product_name' => $d->relationLoaded('product') && $d->product?->is_weighed
                        ? trim("{$d->product_name} {$d->unit_label}")
                        : $d->product_name,
                    'quantity' => $d->quantity,
                    'unit_price' => (float) $d->unit_price,
                    'discount_per_item' => (float) ($d->discount_per_item ?? 0),
                    'product' => $d->relationLoaded('product') && $d->product ? ['name' => $d->product->name] : null,
                ];
            })->values()->all(),
            'date' => $order->created_at->format('d-m-Y H:i:s'),
            // Belanja kredit anggota: struk mencetak KREDIT, jatuh tempo, dan total piutang anggota.
            'credit' => $receivable ? [
                'member_name' => $receivable->member?->full_name,
                'member_number' => $receivable->member?->member_number,
                'due_date' => $receivable->due_date->format('d-m-Y'),
                'total_outstanding' => app(MemberCreditService::class)->outstandingTotal((int) $receivable->member_id),
            ] : null,
        ];
    }
}
