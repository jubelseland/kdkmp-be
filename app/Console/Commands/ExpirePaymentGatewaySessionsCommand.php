<?php

namespace App\Console\Commands;

use App\Models\PaymentGatewaySession;
use App\Services\PaymentGateway\PaymentGatewayProcessor;
use Illuminate\Console\Command;

class ExpirePaymentGatewaySessionsCommand extends Command
{
    protected $signature = 'payments:expire-gateway-sessions
                            {--limit=100 : Maksimal session yang diproses per run}';

    protected $description = 'Expire payment gateway sessions yang sudah lewat expired_at (inquiry BTN dulu)';

    public function handle(PaymentGatewayProcessor $processor): int
    {
        $limit = max(1, (int) $this->option('limit'));

        $sessions = PaymentGatewaySession::query()
            ->pending()
            ->whereNotNull('expired_at')
            ->where('expired_at', '<=', now())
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
            $result = $processor->inquireAndSettle($session);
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
}
