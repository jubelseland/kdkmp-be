<?php

namespace App\Http\Controllers\Api\Member;

use App\Enums\PaymentMode;
use App\Http\Controllers\Controller;
use App\Models\PaymentMethod;
use App\Services\CacheService;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PaymentMethodController extends Controller
{
    use ApiResponse;

    protected $cacheService;

    public function __construct(CacheService $cacheService)
    {
        $this->cacheService = $cacheService;
    }

    /**
     * Get list of active payment methods (with caching)
     */
    public function index(Request $request): JsonResponse
    {
        try {
            $user = $request->user();
            $cooperativeId = $user?->cooperative_id;

            // If user doesn't have cooperative_id (e.g., superadmin), return all payment methods
            if (! $cooperativeId) {
                $paymentMethods = PaymentMethod::where('is_active', true)->get();
            } else {
                // Get payment methods from cache
                $paymentMethods = $this->cacheService->getPaymentMethodsByCooperative($cooperativeId);
            }

            // Map payment methods to ensure all fields are included
            $paymentMethods = $paymentMethods->map(function ($paymentMethod) {
                return [
                    'id' => $paymentMethod->id,
                    'name' => $paymentMethod->name,
                    'type' => $paymentMethod->type,
                    'payment_mode' => $paymentMethod->payment_mode?->value ?? PaymentMode::Manual->value,
                    'description' => $paymentMethod->description ?? '',
                    'account_details' => $paymentMethod->account_details,
                    'requires_proof' => (bool) ($paymentMethod->requires_proof ?? false),
                    'icon' => $paymentMethod->icon,
                    'allowed_transaction_types' => $paymentMethod->allowed_transaction_types ?? [],
                ];
            });

            return $this->successResponse([
                'payment_methods' => $paymentMethods,
                'total' => $paymentMethods->count(),
            ], 'Daftar metode pembayaran berhasil diambil');
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal mengambil daftar metode pembayaran', $e);
        }
    }

    /**
     * Get payment method details by ID
     */
    public function show(int $id): JsonResponse
    {
        try {
            $paymentMethod = PaymentMethod::where('is_active', true)
                ->find($id);

            if (! $paymentMethod) {
                return $this->notFoundResponse('Metode pembayaran tidak ditemukan');
            }

            $data = [
                'id' => $paymentMethod->id,
                'name' => $paymentMethod->name,
                'type' => $paymentMethod->type,
                'payment_mode' => $paymentMethod->payment_mode?->value ?? PaymentMode::Manual->value,
                'description' => $paymentMethod->description ?? '',
                'account_details' => $paymentMethod->account_details,
                'requires_proof' => $paymentMethod->requires_proof,
                'icon' => $paymentMethod->icon,
                'allowed_transaction_types' => $paymentMethod->allowed_transaction_types ?? [],
            ];

            return $this->successResponse($data, 'Detail metode pembayaran berhasil diambil');
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal mengambil detail metode pembayaran', $e);
        }
    }
}
