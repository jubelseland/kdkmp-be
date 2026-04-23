<?php

namespace App\Http\Controllers\Api\Member;

use App\Http\Controllers\Controller;
use App\Http\Resources\Member\NotificationResource;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    use ApiResponse;

    /**
     * Get notifications for authenticated member (using Resource)
     * GET /api/notifications
     */
    public function index(Request $request): JsonResponse
    {
        try {
            $user = $request->user();

            $perPage = $request->get('per_page', 15);
            $unreadOnly = $request->get('unread_only', false);

            $query = $user->notifications();

            if ($unreadOnly) {
                $query->whereNull('read_at');
            }

            $notifications = $query->orderBy('created_at', 'desc')
                ->paginate($perPage);

            return $this->successResponse(
                [
                    'notifications' => NotificationResource::collection($notifications),
                    'unread_count' => $user->unreadNotifications()->count(),
                ],
                'Daftar notifikasi anggota berhasil diambil',
                200,
                [
                    'pagination' => $this->paginationFrom($notifications),
                ]
            );
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal mengambil daftar notifikasi', $e);
        }
    }

    /**
     * Mark notification as read
     * PUT /api/notifications/{id}/read
     */
    public function markAsRead(Request $request, string $id): JsonResponse
    {
        try {
            $user = $request->user();

            $notification = $user->notifications()->find($id);

            if (! $notification) {
                return $this->notFoundResponse('Notifikasi tidak ditemukan');
            }

            $notification->markAsRead();

            return $this->successResponse(null, 'Notifikasi anggota berhasil ditandai sebagai dibaca');
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal menandai notifikasi sebagai dibaca', $e);
        }
    }

    /**
     * Mark all notifications as read
     * PUT /api/notifications/mark-all-read
     */
    public function markAllAsRead(Request $request): JsonResponse
    {
        try {
            $user = $request->user();

            $user->unreadNotifications()->update(['read_at' => now()]);

            return $this->successResponse(null, 'Semua notifikasi anggota berhasil ditandai sebagai dibaca');
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal menandai semua notifikasi sebagai dibaca', $e);
        }
    }

    /**
     * Get unread count
     * GET /api/notifications/unread-count
     */
    public function unreadCount(Request $request): JsonResponse
    {
        try {
            $user = $request->user();

            $unreadCount = $user->unreadNotifications()->count();

            return $this->successResponse([
                'unread_count' => $unreadCount,
            ], 'Jumlah notifikasi anggota belum dibaca berhasil diambil');
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal mengambil jumlah notifikasi belum dibaca', $e);
        }
    }
}
