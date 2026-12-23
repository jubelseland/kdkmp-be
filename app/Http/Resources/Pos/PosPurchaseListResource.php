<?php

declare(strict_types=1);

namespace App\Http\Resources\Pos;

use App\Http\Resources\ApiJsonResource;
use App\Models\MemberReceivable;
use App\Models\PosTransaction;
use Illuminate\Http\Request;

/**
 * Riwayat belanja anggota di kasir toko (offline). Tanpa data internal koperasi
 * seperti HPP, laba, kasir, atau shift.
 *
 * @mixin PosTransaction
 */
class PosPurchaseListResource extends ApiJsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'transaction_number' => $this->transaction_number,
            'status' => $this->status,
            'status_label' => self::statusLabel((string) $this->status),
            'total_amount' => (float) $this->total_amount,
            'items_count' => (int) ($this->details_count ?? $this->details->count()),
            'store' => $this->whenLoaded('store', fn () => $this->store ? [
                'id' => $this->store->id,
                'name' => $this->store->name,
            ] : null),
            'payment_method' => $this->whenLoaded('paymentMethod', fn () => $this->paymentMethod ? [
                'id' => $this->paymentMethod->id,
                'name' => $this->paymentMethod->name,
            ] : null),
            'receivable' => $this->whenLoaded('receivable', fn () => $this->receivable
                ? self::receivablePayload($this->receivable)
                : null),
            'transaction_date' => $this->transaction_date?->format('Y-m-d'),
            'created_at' => $this->created_at?->toISOString(),
        ];
    }

    public static function statusLabel(string $status): string
    {
        return match ($status) {
            'completed' => 'Selesai',
            'refunded' => 'Dikembalikan',
            default => ucfirst($status),
        };
    }

    /**
     * @return array<string, mixed>
     */
    public static function receivablePayload(MemberReceivable $receivable): array
    {
        $isOverdue = $receivable->status === MemberReceivable::STATUS_OPEN
            && $receivable->due_date !== null
            && $receivable->due_date->isPast();
        $status = $isOverdue ? 'overdue' : $receivable->status;

        return [
            'status' => $status,
            'status_label' => MemberReceivable::statusLabels()[$status] ?? ucfirst((string) $status),
            'amount' => (float) $receivable->amount,
            'paid_amount' => (float) $receivable->paid_amount,
            'outstanding_amount' => (float) $receivable->outstanding_amount,
            'due_date' => $receivable->due_date?->format('Y-m-d'),
        ];
    }
}
