<?php

namespace App\Jobs;

use App\Models\Cooperative;
use App\Models\User;
use App\Services\CooperativeReset\CooperativeResetClosure;
use App\Services\CooperativeReset\CooperativeResetService;
use Filament\Notifications\Notification;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

class ResetCooperativeData implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    /** Harus lebih kecil dari retry_after antrean agar job tidak diambil dua kali. */
    public int $timeout = 600;

    public int $uniqueFor = 1800;

    public function __construct(
        public readonly int $cooperativeId,
        public readonly int $actorId,
    ) {}

    public function uniqueId(): string
    {
        return (string) $this->cooperativeId;
    }

    public function handle(CooperativeResetService $resetService, CooperativeResetClosure $closure): void
    {
        $cooperative = Cooperative::query()->findOrFail($this->cooperativeId);
        $actor = User::query()->findOrFail($this->actorId);

        $closure->close($cooperative->id);
        $export = $resetService->reset($cooperative, $actor);
        $closure->open($cooperative->id);

        Notification::make()
            ->title("Reset {$cooperative->name} selesai")
            ->body("{$export->total()} baris dan {$export->deletedFiles} berkas dihapus. Salinan: {$export->disk}:{$export->path}"
                .($export->failedFiles > 0 ? ". {$export->failedFiles} berkas gagal dihapus, lihat log." : ''))
            ->success()
            ->sendToDatabase($actor);
    }

    public function failed(?Throwable $exception): void
    {
        app(CooperativeResetClosure::class)->open($this->cooperativeId);

        $actor = User::query()->find($this->actorId);

        if (! $actor) {
            return;
        }

        Notification::make()
            ->title('Reset data koperasi gagal')
            ->body('Tidak ada data yang dihapus. '.mb_substr((string) $exception?->getMessage(), 0, 300))
            ->danger()
            ->sendToDatabase($actor);
    }
}
