<?php

namespace App\Console\Commands;

use App\Models\PaymentGatewaySession;
use App\Services\PaymentGateway\PaymentGatewayProcessor;
use Illuminate\Console\Command;

class InquirePendingGatewaySessionsCommand extends Command
{
    protected $signature = 'payments:inquire-pending-gateway-sessions
                            {--limit=50 : Maksimal session yang diproses per run}
                            {--min-age=3 : Umur minimal session (menit) sebelum di-inquiry, memberi waktu callback BTN}
                            {--interval=10 : Jeda minimal (menit) sejak inquiry terakhir untuk session yang sama}';

    protected $description = 'Fallback callback BTN: inquiry session VA pending dan settle jika ternyata sudah dibayar';

    public function handle(PaymentGatewayProcessor $processor): int
    {
        if (! (bool) config('services.btn.inquiry_settlement_enabled', false)) {
            $this->warn('BTN_INQUIRY_SETTLEMENT_ENABLED=false, inquiry fallback dilewati.');

            return self::SUCCESS;
        }

        $limit = max(1, (int) $this->option('limit'));
        $minAgeMinutes = max(0, (int) $this->option('min-age'));
        $intervalMinutes = max(1, (int) $this->option('interval'));

        $sessions = PaymentGatewaySession::query()
            ->with('paymentMethod')
            ->pending()
            ->where('provider', 'btn')
            ->where('channel', 'virtual_account')
            ->where('created_at', '<=', now()->subMinutes($minAgeMinutes))
            ->where(function ($query) use ($intervalMinutes): void {
                $query->whereNull('last_inquired_at')
                    ->orWhere('last_inquired_at', '<=', now()->subMinutes($intervalMinutes));
            })
            ->orderByRaw('last_inquired_at IS NOT NULL')
            ->orderBy('last_inquired_at')
            ->orderBy('id')
            ->limit($limit)
            ->get();

        if ($sessions->isEmpty()) {
            $this->info('Tidak ada session pending yang perlu di-inquiry.');

            return self::SUCCESS;
        }

        $paid = 0;
        $expired = 0;
        $stillPending = 0;
        $failed = 0;

        foreach ($sessions as $session) {
            $result = $processor->inquireAndSettle($session);
            $status = $result['status'] ?? $session->status;

            if ($status === PaymentGatewaySession::STATUS_PAID) {
                $paid++;
            } elseif ($status === PaymentGatewaySession::STATUS_EXPIRED) {
                $expired++;
            } elseif (! ($result['success'] ?? false)) {
                $failed++;
                $this->warn("Session #{$session->id} gagal di-inquiry: ".($result['error'] ?? 'unknown'));
            } else {
                $stillPending++;
            }
        }

        $this->info("Selesai. paid={$paid}, expired={$expired}, pending={$stillPending}, failed={$failed}");

        return self::SUCCESS;
    }
}
