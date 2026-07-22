<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Member;

use App\Http\Controllers\Controller;
use App\Http\Resources\Member\PaymentMethodResource;
use App\Repositories\Contracts\PaymentMethodRepositoryInterface;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PaymentMethodController extends Controller
{
    use ApiResponse;

    public function __construct(
        private readonly PaymentMethodRepositoryInterface $paymentMethodRepository,
    ) {}

    public function index(Request $request): JsonResponse
    {
        try {
            $cooperativeId = $request->user()?->cooperative_id
                ? (int) $request->user()->cooperative_id
                : null;

            $paymentMethods = $this->paymentMethodRepository->listActive($cooperativeId);

            return $this->successResponse([
                'payment_methods' => PaymentMethodResource::collection($paymentMethods),
                'total' => $paymentMethods->count(),
            ], 'Daftar metode pembayaran berhasil diambil');
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal mengambil daftar metode pembayaran', $e);
        }
    }

    public function show(int $id): JsonResponse
    {
        try {
            $paymentMethod = $this->paymentMethodRepository->findActiveById($id);

            if (! $paymentMethod) {
                return $this->notFoundResponse(
                    'Metode pembayaran tidak ditemukan',
                    'payment_method.not_found',
                );
            }

            return $this->resourceResponse(
                new PaymentMethodResource($paymentMethod),
                'Detail metode pembayaran berhasil diambil',
            );
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal mengambil detail metode pembayaran', $e);
        }
    }
}
