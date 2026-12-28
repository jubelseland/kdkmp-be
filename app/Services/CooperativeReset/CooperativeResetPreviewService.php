<?php

namespace App\Services\CooperativeReset;

use App\Data\CooperativeResetPreview;
use App\Models\Cooperative;
use App\Models\PaymentGatewaySession;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Menghitung dampak reset koperasi. Hanya membaca, tidak mengubah data.
 */
class CooperativeResetPreviewService
{
    public function preview(Cooperative $cooperative): CooperativeResetPreview
    {
        $plan = new CooperativeResetPlan($cooperative);
        $counts = [];

        foreach ($plan->steps() as $table => $step) {
            $total = $step['query']()->count();

            if ($total > 0) {
                $counts[$step['group']][$table] = $total;
            }
        }

        return new CooperativeResetPreview(
            counts: $counts,
            blockers: $this->blockers($cooperative),
            warnings: $this->warnings($cooperative, $plan),
        );
    }

    /**
     * @return list<string>
     */
    private function blockers(Cooperative $cooperative): array
    {
        $sessions = fn (): Builder => DB::table('payment_gateway_sessions')->where('cooperative_id', $cooperative->id);
        $blockers = [];

        $paid = $sessions()
            ->where(fn (Builder $query) => $query
                ->where('status', PaymentGatewaySession::STATUS_PAID)
                ->orWhereNotNull('paid_at'))
            ->count();

        if ($paid > 0) {
            $blockers[] = "Ada {$paid} pembayaran gateway yang sudah berhasil. Uang sungguhan sudah diterima, reset harus ditangani manual.";
        }

        $unfinished = $sessions()
            ->whereIn('status', [PaymentGatewaySession::STATUS_PENDING, PaymentGatewaySession::STATUS_INITIATING])
            ->whereNull('paid_at')
            ->count();

        if ($unfinished > 0) {
            $blockers[] = "Ada {$unfinished} pembayaran gateway yang belum selesai. Tunggu sampai berhasil, gagal, atau kedaluwarsa.";
        }

        return $blockers;
    }

    /**
     * @return list<string>
     */
    private function warnings(Cooperative $cooperative, CooperativeResetPlan $plan): array
    {
        $warnings = [];
        $kept = $plan->keptMemberAccountCount();

        if ($kept > 0) {
            $warnings[] = "{$kept} akun login anggota dipertahankan karena juga dipakai sebagai petugas atau pengelola.";
        }

        if ($cooperative->simkopdes_partnership_verified_at !== null) {
            $warnings[] = 'Koperasi ini terhubung ke SIMKOPDES. Data yang sudah terkirim tidak ikut terhapus di sana.';
        }

        return $warnings;
    }
}
