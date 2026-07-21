<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Models\User;
use App\Repositories\Contracts\NotificationRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Notifications\DatabaseNotification;

class NotificationRepository implements NotificationRepositoryInterface
{
    public function paginateForUser(User $user, array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        $query = $user->notifications()->latest();

        if (! empty($filters['unread_only'])) {
            $query->whereNull('read_at');
        }

        return $query->paginate($perPage);
    }

    public function findForUser(User $user, string $notificationId): ?DatabaseNotification
    {
        return $user->notifications()->whereKey($notificationId)->first();
    }

    public function markAsRead(DatabaseNotification $notification): void
    {
        $notification->markAsRead();
    }

    public function markAllAsRead(User $user): void
    {
        $user->unreadNotifications()->update(['read_at' => now()]);
    }

    public function unreadCount(User $user): int
    {
        return $user->unreadNotifications()->count();
    }
}
