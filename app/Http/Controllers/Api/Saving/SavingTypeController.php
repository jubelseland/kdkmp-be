<?php

namespace App\Http\Controllers\Api\Saving;

use App\Http\Controllers\Controller;
use App\Http\Resources\Saving\SavingTypeResource;
use App\Models\SavingType;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;

class SavingTypeController extends Controller
{
  /**
   * Get list of saving types for the authenticated user's cooperative
   * GET /api/savings/types
   * 
   * This endpoint is available to all authenticated users (including those who haven't verified as member yet)
   * It's used in the verify-member page to display dynamic saving amounts in terms and conditions
   * 
   * @param Request $request
   * @return JsonResponse
   */
  public function index(Request $request): JsonResponse
  {
    try {
      $user = Auth::user();

      if (!$user) {
        return response()->json([
          'success' => false,
          'message' => 'User tidak terautentikasi',
        ], 401);
      }

      // Get cooperative_id from user
      // This works for both verified members and users in verification process
      $cooperativeId = $user->cooperative_id;

      if (!$cooperativeId) {
        return response()->json([
          'success' => false,
          'message' => 'Data koperasi tidak ditemukan',
        ], 404);
      }

      $perPage = $request->get('per_page', 15);

      // Query saving types for the cooperative
      $query = SavingType::where('cooperative_id', $cooperativeId)
        ->where('is_active', true);

      // Optional filter by is_mandatory
      if ($request->has('is_mandatory')) {
        $query->where('is_mandatory', $request->boolean('is_mandatory'));
      }

      // Optional filter by is_withdrawable
      if ($request->has('is_withdrawable')) {
        $query->where('is_withdrawable', $request->boolean('is_withdrawable'));
      }

      // Get the results with pagination
      $savingTypes = $query->orderBy('is_mandatory', 'desc')
        ->orderBy('name', 'asc')
        ->paginate($perPage);

      return response()->json([
        'success' => true,
        'message' => 'Daftar jenis simpanan berhasil diambil',
        'data' => [
          'saving_types' => SavingTypeResource::collection($savingTypes),
          'pagination' => [
            'current_page' => $savingTypes->currentPage(),
            'last_page' => $savingTypes->lastPage(),
            'per_page' => $savingTypes->perPage(),
            'total' => $savingTypes->total(),
            'from' => $savingTypes->firstItem(),
            'to' => $savingTypes->lastItem(),
          ],
        ],
      ], 200);
    } catch (\Exception $e) {
      return response()->json([
        'success' => false,
        'message' => 'Gagal mengambil daftar jenis simpanan',
        'error' => $e->getMessage(),
      ], 500);
    }
  }
}
