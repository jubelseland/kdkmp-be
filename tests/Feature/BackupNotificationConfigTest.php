<?php

use Spatie\Backup\Notifications\Notifications\BackupHasFailedNotification;
use Spatie\Backup\Notifications\Notifications\BackupWasSuccessfulNotification;
use Spatie\Backup\Notifications\Notifications\CleanupWasSuccessfulNotification;
use Spatie\Backup\Notifications\Notifications\HealthyBackupWasFoundNotification;

it('tidak memakai alamat placeholder untuk notifikasi backup', function (): void {
    expect(config('backup.notifications.mail.to'))->not->toBe('your@example.com');
});

it('mematikan notifikasi sukses backup', function (): void {
    $notifications = config('backup.notifications.notifications');

    expect($notifications[BackupWasSuccessfulNotification::class])->toBe([])
        ->and($notifications[HealthyBackupWasFoundNotification::class])->toBe([])
        ->and($notifications[CleanupWasSuccessfulNotification::class])->toBe([]);
});

it('mengirim notifikasi kegagalan hanya bila penerima dikonfigurasi', function (): void {
    $channels = config('backup.notifications.notifications')[BackupHasFailedNotification::class];

    expect($channels)->toBe(filled(env('BACKUP_NOTIFICATION_EMAIL')) ? ['mail'] : []);
});
