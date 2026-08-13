<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Member;

use App\Http\Controllers\Controller;
use App\Http\Requests\Member\IndexNotificationRequest;
use App\Http\Resources\Member\NotificationResource;
use App\Repositories\Contracts\NotificationRepositoryInterface;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    use ApiResponse;

    public function __construct(
        private readonly NotificationRepositoryInterface $notificationRepository,
    ) {}

    public function index(IndexNotificationRequest $request): JsonResponse
    {
        try {
            $user = $request->user();
            $filters = $request->filters();
            $notifications = $this->notificationRepository->paginateForUser(
                $user,
                $filters,
                $filters['per_page'],
            );

            return $this->paginatedSuccessResponse(
                [
                    'notifications' => NotificationResource::collection($notifications),
                    'unread_count' => $this->notificationRepository->unreadCount($user),
                ],
                $notifications,
                'Daftar notifikasi anggota berhasil diambil',
            );
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal mengambil daftar notifikasi', $e);
        }
    }

    public function markAsRead(Request $request, string $id): JsonResponse
    {
        try {
            $user = $request->user();
            $notification = $this->notificationRepository->findForUser($user, $id);

            if (! $notification) {
                return $this->notFoundResponse('Notifikasi tidak ditemukan', 'notification.not_found');
            }

            $this->notificationRepository->markAsRead($notification);

            return $this->successResponse(null, 'Notifikasi anggota berhasil ditandai sebagai dibaca');
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal menandai notifikasi sebagai dibaca', $e);
        }
    }

    public function markAllAsRead(Request $request): JsonResponse
    {
        try {
            $this->notificationRepository->markAllAsRead($request->user());

            return $this->successResponse(null, 'Semua notifikasi anggota berhasil ditandai sebagai dibaca');
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal menandai semua notifikasi sebagai dibaca', $e);
        }
    }

    public function unreadCount(Request $request): JsonResponse
    {
        try {
            $unreadCount = $this->notificationRepository->unreadCount($request->user());

            return $this->successResponse([
                'unread_count' => $unreadCount,
            ], 'Jumlah notifikasi anggota belum dibaca berhasil diambil');
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal mengambil jumlah notifikasi belum dibaca', $e);
        }
    }
}
