<?php

declare(strict_types=1);

namespace App\Http\Resources\Report;

use App\Http\Resources\ApiJsonResource;
use App\Support\InternalMarkers;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class ReportTransactionResource extends ApiJsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => (int) $this->id,
            'type' => $this->type,
            'type_label' => $this->typeLabel(),
            'reference_number' => $this->reference_number,
            'amount' => (float) $this->amount,
            'description' => $this->description(),
            'status' => $this->status,
            'status_label' => $this->statusLabel(),
            'transaction_date' => Carbon::parse($this->transaction_date)->format('Y-m-d'),
            'created_at' => Carbon::parse($this->created_at)->toISOString(),
        ];
    }

    private function typeLabel(): string
    {
        return match ($this->type) {
            'savings' => 'Simpanan',
            'loan_payment' => 'Pembayaran Pinjaman',
            'order' => 'Belanja',
            'withdrawal' => 'Penarikan Simpanan',
            'loan_disbursement' => 'Pencairan Pinjaman',
            'program' => match ($this->sub_type) {
                'deposit' => 'Setoran Program',
                'withdrawal' => 'Penarikan Program',
                'booking' => 'Booking Program',
                'refund' => 'Pengembalian Program',
                default => 'Program',
            },
            'shu' => 'SHU',
            default => ucfirst((string) $this->type),
        };
    }

    private function description(): string
    {
        $description = InternalMarkers::strip($this->description);

        if (filled($description)) {
            return $description;
        }

        return match ($this->type) {
            'loan_payment' => 'Pembayaran Angsuran - '.$this->subject_name,
            'order' => 'Pesanan Marketplace',
            'withdrawal' => 'Penarikan - '.$this->subject_name,
            'loan_disbursement' => 'Pencairan Pinjaman - '.$this->subject_name,
            'program' => $this->typeLabel().' - '.$this->subject_name,
            'shu' => 'Pembagian SHU Tahun '.$this->subject_name,
            default => (string) ($this->subject_name ?? ''),
        };
    }

    private function statusLabel(): string
    {
        if ($this->type === 'order') {
            return match ($this->status) {
                'pending' => 'Menunggu Konfirmasi',
                'confirmed' => 'Dikonfirmasi',
                'processing' => 'Diproses',
                'shipped' => 'Dikirim',
                'delivered' => 'Terkirim',
                'completed' => 'Selesai',
                'cancelled' => 'Dibatalkan',
                default => ucfirst((string) $this->status),
            };
        }

        if ($this->type === 'withdrawal') {
            return match ($this->status) {
                'requested' => 'Diajukan',
                'approved' => 'Disetujui',
                'rejected' => 'Ditolak',
                'disbursed' => 'Dicairkan',
                'cancelled' => 'Dibatalkan',
                default => ucfirst((string) $this->status),
            };
        }

        if ($this->type === 'loan_disbursement') {
            return match ($this->status) {
                'active' => 'Dicairkan',
                'completed' => 'Lunas',
                'defaulted' => 'Macet',
                default => ucfirst((string) $this->status),
            };
        }

        if ($this->type === 'shu') {
            return 'Dibayarkan';
        }

        return match ($this->status) {
            'pending' => 'Menunggu Konfirmasi',
            'confirmed' => 'Dikonfirmasi',
            'rejected' => 'Ditolak',
            'cancelled' => 'Dibatalkan',
            default => ucfirst((string) $this->status),
        };
    }
}
