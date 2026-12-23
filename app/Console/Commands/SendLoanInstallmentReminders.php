<?php

namespace App\Console\Commands;

use App\Models\LoanSchedule;
use App\Services\FontteWhatsAppService;
use Filament\Notifications\Notification;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class SendLoanInstallmentReminders extends Command
{
    /**
     * Selisih hari terhadap jatuh tempo: negatif = sebelum jatuh tempo, positif = setelah lewat.
     *
     * @var list<int>
     */
    public const REMINDER_OFFSETS = [-3, 1];

    /**
     * @var string
     */
    protected $signature = 'loan:send-installment-reminders';

    /**
     * @var string
     */
    protected $description = 'Kirim pengingat angsuran pinjaman (H-3 dan H+1) lewat notifikasi aplikasi dan WhatsApp (opsional)';

    public function handle(FontteWhatsAppService $whatsApp): int
    {
        $useWhatsApp = (bool) config('services.fonnte.loan_reminders', false);
        $sent = 0;

        foreach (self::REMINDER_OFFSETS as $offset) {
            $dueDate = now()->startOfDay()->subDays($offset);

            LoanSchedule::query()
                ->with(['loan.member.user', 'loan.loanType'])
                ->whereIn('status', ['pending', 'partial', 'overdue'])
                ->whereDate('due_date', $dueDate)
                ->whereHas('loan', fn ($query) => $query->whereIn('status', ['active', 'defaulted']))
                ->chunkById(200, function ($schedules) use ($offset, $useWhatsApp, $whatsApp, &$sent): void {
                    foreach ($schedules as $schedule) {
                        if ($this->sendReminder($schedule, $offset, $useWhatsApp, $whatsApp)) {
                            $sent++;
                        }
                    }
                });
        }

        $this->info("Selesai: {$sent} pengingat angsuran dikirim.");

        if ($sent > 0) {
            Log::info("SendLoanInstallmentReminders: {$sent} pengingat dikirim");
        }

        return Command::SUCCESS;
    }

    public static function buildMessage(LoanSchedule $schedule, int $offset): string
    {
        $loan = $schedule->loan;
        $amount = number_format($schedule->amount_due, 0, ',', '.');
        $dueDate = $schedule->due_date->format('d/m/Y');
        $installment = $schedule->installment_number;
        $loanName = $loan->loanType?->name ?? 'Pinjaman';

        if ($offset < 0) {
            $days = abs($offset);

            return "Pengingat: angsuran ke-{$installment} pinjaman {$loanName} ({$loan->loan_number}) sebesar Rp {$amount} akan jatuh tempo {$days} hari lagi ({$dueDate}). Mohon siapkan pembayaran.";
        }

        return "Angsuran ke-{$installment} pinjaman {$loanName} ({$loan->loan_number}) telah lewat jatuh tempo {$dueDate}. Total tagihan saat ini Rp {$amount} (termasuk denda bila ada). Mohon segera lakukan pembayaran.";
    }

    private function sendReminder(LoanSchedule $schedule, int $offset, bool $useWhatsApp, FontteWhatsAppService $whatsApp): bool
    {
        $member = $schedule->loan?->member;

        if (! $member) {
            return false;
        }

        $cacheKey = "loan-reminder:{$schedule->id}:{$offset}:".now()->toDateString();

        if (! Cache::add($cacheKey, true, now()->addDays(2))) {
            return false;
        }

        $message = self::buildMessage($schedule, $offset);
        $delivered = false;

        try {
            if ($member->user) {
                $notification = Notification::make()
                    ->title($offset < 0 ? 'Pengingat Angsuran Pinjaman' : 'Angsuran Pinjaman Terlambat')
                    ->icon($offset < 0 ? 'heroicon-o-clock' : 'heroicon-o-exclamation-triangle')
                    ->body($message);

                ($offset < 0 ? $notification->info() : $notification->warning())
                    ->sendToDatabase($member->user, isEventDispatched: true);

                $delivered = true;
            }

            if ($useWhatsApp && filled($member->phone)) {
                $result = $whatsApp->sendMessage((string) $member->phone, $message);
                $delivered = $delivered || $result['success'];

                if (! $result['success']) {
                    Log::warning("SendLoanInstallmentReminders: WhatsApp gagal untuk jadwal #{$schedule->id}: {$result['message']}");
                }
            }
        } catch (\Throwable $e) {
            Log::error("SendLoanInstallmentReminders: gagal mengirim pengingat jadwal #{$schedule->id}: ".$e->getMessage());
        }

        if (! $delivered) {
            Cache::forget($cacheKey);
        }

        return $delivered;
    }
}
