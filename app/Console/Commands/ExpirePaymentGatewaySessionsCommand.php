<?php

namespace App\Console\Commands;

use App\Models\PaymentGatewaySession;
use App\Services\PaymentGateway\PaymentGatewayPayableCanceller;
use App\Services\PaymentGateway\PaymentGatewayProcessor;
use App\Services\PaymentGateway\PaymentGatewayService;
use Illuminate\Console\Command;

class ExpirePaymentGatewaySessionsCommand extends Command
{
    protected $signature = 'payments:expire-gateway-sessions
                            {--limit=100 : Maksimal session yang diproses per run}';

    protected $description = 'Expire payment gateway sessions yang sudah lewat expired_at (inquiry BTN dulu jika diaktifkan) dan batalkan transaksi dari session gagal';

    private const FAILED_RELEASE_DELAY_MINUTES = 5;

    private const FAILED_RELEASE_WINDOW_HOURS = 24;

    public function handle(
        PaymentGatewayProcessor $processor,
        PaymentGatewayService $gatewayService,
        PaymentGatewayPayableCanceller $canceller,
    ): int {
        $limit = max(1, (int) $this->option('limit'));
        $inquiryEnabled = config('services.btn.va_enabled')
            && config('services.btn.inquiry_settlement_enabled', false);

        $released = $this->releaseFailedSessions($canceller, $limit);

        if ($released > 0) {
            $this->info("Transaksi dibatalkan dari session gagal: {$released}");
        }

        $sessions = PaymentGatewaySession::query()
            ->with('paymentMethod')
            ->pending()
            ->whereNotNull('expired_at')
            ->where('expired_at', '<=', now()->subSeconds($gatewayService->expiryGraceSeconds()))
            ->orderBy('id')
            ->limit($limit)
            ->get();

        if ($sessions->isEmpty()) {
            $this->info('Tidak ada session yang perlu di-expire.');

            return self::SUCCESS;
        }

        $expired = 0;
        $paid = 0;
        $failed = 0;

        foreach ($sessions as $session) {
            if ($inquiryEnabled) {
                $result = $processor->inquireAndSettle($session);
            } else {
                $result = [
                    'success' => true,
                    'status' => $gatewayService->expireIfPastDue($session)->status,
                ];
            }

            $status = $result['status'] ?? $session->status;

            if ($status === PaymentGatewaySession::STATUS_EXPIRED) {
                $expired++;
            } elseif ($status === PaymentGatewaySession::STATUS_PAID) {
                $paid++;
            } elseif (! ($result['success'] ?? false)) {
                $failed++;
                $this->warn("Session #{$session->id} gagal diproses: ".($result['error'] ?? 'unknown'));
            }
        }

        $this->info("Selesai. expired={$expired}, paid={$paid}, failed={$failed}");

        return self::SUCCESS;
    }

    /**
     * Session gagal create VA tidak pernah punya VA aktif; batalkan transaksinya agar tidak menggantung.
     * Ditunda beberapa menit supaya sibling_payable_ids sudah tersimpan oleh service pemanggil.
     */
    private function releaseFailedSessions(PaymentGatewayPayableCanceller $canceller, int $limit): int
    {
        $released = 0;

        PaymentGatewaySession::query()
            ->with('payable')
            ->where('status', PaymentGatewaySession::STATUS_FAILED)
            ->whereBetween('updated_at', [
                now()->subHours(self::FAILED_RELEASE_WINDOW_HOURS),
                now()->subMinutes(self::FAILED_RELEASE_DELAY_MINUTES),
            ])
            ->orderBy('id')
            ->limit($limit)
            ->get()
            ->each(function (PaymentGatewaySession $session) use ($canceller, &$released): void {
                if ($canceller->cancelForEndedSession($session, 'Pembuatan Virtual Account gagal.')) {
                    $released++;
                }
            });

        return $released;
    }
}
