<?php

namespace App\Console\Commands\Pimpinan;

use App\Services\Pimpinan\MonitoringNotificationService;
use Illuminate\Console\Command;

class SendFollowUpRemindersCommand extends Command
{
    protected $signature = 'pimpinan:send-follow-up-reminders';

    protected $description = 'Ingatkan koperasi bila batas tindak lanjut rekomendasi monitoring tinggal 14 atau 3 hari';

    public function handle(MonitoringNotificationService $notifications): int
    {
        $sent = $notifications->sendDueReminders();

        $this->info("Pengingat terkirim untuk {$sent} catatan monitoring.");

        return self::SUCCESS;
    }
}
