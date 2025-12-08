<?php

namespace App\Http\Controllers\Api\Member;

use App\Http\Controllers\Controller;
use App\Services\CacheService;
use App\Models\PaymentMethod;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;

class PaymentMethodController extends Controller
{
  protected $cacheService;

  public function __construct(CacheService $cacheService)
  {
    $this->cacheService = $cacheService;
  }

  /**
   * Get list of active payment methods (with caching)
   *
   * @return JsonResponse
   */
  public function index(): JsonResponse
  {
    try {
      $user = Auth::user();
      $cooperativeId = $user->cooperative_id;

      // If user doesn't have cooperative_id (e.g., superadmin), return all payment methods
      if (!$cooperativeId) {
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
          'description' => $paymentMethod->description ?? '',
          'account_details' => $paymentMethod->account_details,
          'requires_proof' => (bool) ($paymentMethod->requires_proof ?? false),
          'icon' => $paymentMethod->icon,
          'allowed_transaction_types' => $paymentMethod->allowed_transaction_types ?? [],
        ];
      });

      return response()->json([
        'success' => true,
        'message' => 'Daftar metode pembayaran berhasil diambil',
        'data' => [
          'payment_methods' => $paymentMethods,
          'total' => $paymentMethods->count(),
        ],
      ], 200);
    } catch (\Exception $e) {
      return response()->json([
        'success' => false,
        'message' => 'Gagal mengambil daftar metode pembayaran',
        'error' => $e->getMessage(),
      ], 500);
    }
  }

  /**
   * Get payment method details by ID
   * 
   * @param int $id
   * @return JsonResponse
   */
  public function show(int $id): JsonResponse
  {
    try {
      $paymentMethod = PaymentMethod::where('is_active', true)
        ->find($id);

      if (!$paymentMethod) {
        return response()->json([
          'success' => false,
          'message' => 'Metode pembayaran tidak ditemukan',
        ], 404);
      }

      $data = [
        'id' => $paymentMethod->id,
        'name' => $paymentMethod->name,
        'type' => $paymentMethod->type,
        'description' => $paymentMethod->description ?? '',
        'account_details' => $paymentMethod->account_details,
        'requires_proof' => $paymentMethod->requires_proof,
        'icon' => $paymentMethod->icon,
        'allowed_transaction_types' => $paymentMethod->allowed_transaction_types ?? [],
      ];

      return response()->json([
        'success' => true,
        'message' => 'Detail metode pembayaran berhasil diambil',
        'data' => $data,
      ], 200);
    } catch (\Exception $e) {
      return response()->json([
        'success' => false,
        'message' => 'Gagal mengambil detail metode pembayaran',
        'error' => $e->getMessage(),
      ], 500);
    }
  }
}
