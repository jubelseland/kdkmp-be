<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\PaymentMethod;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;

class PaymentMethodController extends Controller
{
  /**
   * Get list of active payment methods
   * 
   * @return JsonResponse
   */
  public function index(): JsonResponse
  {
    try {
      $paymentMethods = PaymentMethod::where('is_active', true)
        ->orderBy('name')
        ->get()
        ->map(function ($method) {
          return [
            'id' => $method->id,
            'name' => $method->name,
            'type' => $method->type,
            'description' => $method->description ?? '',
            'account_details' => $method->account_details,
            'requires_proof' => $method->requires_proof,
            'icon' => $method->icon,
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
