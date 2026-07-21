<?php

declare(strict_types=1);

namespace App\Repositories\Contracts;

use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Notifications\DatabaseNotification;

interface NotificationRepositoryInterface
{
    /**
     * @param  array{unread_only?: bool, per_page?: int}  $filters
     */
    public function paginateForUser(User $user, array $filters = [], int $perPage = 15): LengthAwarePaginator;

    public function findForUser(User $user, string $notificationId): ?DatabaseNotification;

    public function markAsRead(DatabaseNotification $notification): void;

    public function markAllAsRead(User $user): void;

    public function unreadCount(User $user): int;
}
