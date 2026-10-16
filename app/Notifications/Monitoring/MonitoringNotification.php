<?php

namespace App\Notifications\Monitoring;

use Filament\Actions\Action;
use Filament\Notifications\Notification as FilamentNotification;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Queue\SerializesModels;

/**
 * Dasar notifikasi monitoring dua arah: lonceng panel (langsung, tanpa worker) + email (lewat queue).
 */
abstract class MonitoringNotification extends Notification implements ShouldQueue
{
    use Queueable;
    use SerializesModels;

    public function __construct()
    {
        $this->afterCommit();
    }

    abstract protected function title(): string;

    abstract protected function body(): string;

    abstract protected function url(): string;

    protected function actionLabel(): string
    {
        return 'Lihat';
    }

    protected function icon(): string
    {
        return 'heroicon-o-clipboard-document-check';
    }

    /**
     * success | warning | danger | info
     */
    protected function status(): string
    {
        return 'info';
    }

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return filled($notifiable->email ?? null) ? ['database', 'mail'] : ['database'];
    }

    /**
     * Lonceng dikirim langsung supaya tetap muncul walau worker queue mati; email tetap antre.
     *
     * @return array<string, string>
     */
    public function viaConnections(): array
    {
        return [
            'database' => 'sync',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function toDatabase(object $notifiable): array
    {
        return FilamentNotification::make()
            ->title($this->title())
            ->body($this->body())
            ->icon($this->icon())
            ->status($this->status())
            ->actions([
                Action::make('view')
                    ->label($this->actionLabel())
                    ->url($this->url())
                    ->markAsRead(),
            ])
            ->getDatabaseMessage();
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject($this->title())
            ->greeting('Halo '.($notifiable->name ?? '').',')
            ->line($this->body())
            ->action($this->actionLabel(), $this->url())
            ->salutation('Salam, Tim SIMERAHPUTIH');
    }
}
