<?php

namespace App\Http\Controllers\Api\ProgramTabungan;

use App\Http\Controllers\Controller;
use App\Http\Resources\ProgramTabungan\ProgramTypeResource;
use App\Models\ProgramType;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class ProgramTypeController extends Controller
{
  /**
   * Get list of active program types
   * GET /api/program-types
   *
   * @param Request $request
   * @return JsonResponse
   */
  public function index(Request $request): JsonResponse
  {
    try {
      $user = Auth::user();
      $cooperativeId = $user?->cooperative_id;

      // If no user, return empty or handle public access
      if (!$cooperativeId) {
        return response()->json([
          'success' => false,
          'message' => 'Cooperative tidak ditemukan',
        ], 400);
      }

      $perPage = $request->get('per_page', 15);

      $query = ProgramType::where('is_active', true)
        ->orderBy('name');

      $programTypes = $query->paginate($perPage);

      return response()->json([
        'success' => true,
        'message' => 'Daftar jenis program tabungan berhasil diambil',
        'data' => [
          'program_types' => ProgramTypeResource::collection($programTypes),
          'pagination' => [
            'current_page' => $programTypes->currentPage(),
            'last_page' => $programTypes->lastPage(),
            'per_page' => $programTypes->perPage(),
            'total' => $programTypes->total(),
            'from' => $programTypes->firstItem(),
            'to' => $programTypes->lastItem(),
          ],
        ],
      ], 200);
    } catch (\Exception $e) {
      return response()->json([
        'success' => false,
        'message' => 'Gagal mengambil daftar jenis program tabungan',
        'error' => $e->getMessage(),
      ], 500);
    }
  }

  /**
   * Get program type detail by ID
   * GET /api/program-types/{id}
   *
   * @param Request $request
   * @param int $id
   * @return JsonResponse
   */
  public function show(Request $request, int $id): JsonResponse
  {
    try {
      $programType = ProgramType::where('is_active', true)
        ->find($id);

      if (!$programType) {
        return response()->json([
          'success' => false,
          'message' => 'Jenis program tabungan tidak ditemukan',
        ], 404);
      }

      return response()->json([
        'success' => true,
        'message' => 'Detail jenis program tabungan berhasil diambil',
        'data' => new ProgramTypeResource($programType),
      ], 200);
    } catch (\Exception $e) {
      return response()->json([
        'success' => false,
        'message' => 'Gagal mengambil detail jenis program tabungan',
        'error' => $e->getMessage(),
      ], 500);
    }
  }
}
