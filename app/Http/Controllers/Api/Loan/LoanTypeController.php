<?php

namespace App\Http\Controllers\Api\Loan;

use App\Http\Controllers\Controller;
use App\Http\Resources\Loan\LoanTypeResource;
use App\Models\LoanType;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;

class LoanTypeController extends Controller
{
  /**
   * Get list of loan types (using Resource)
   *
   * @param Request $request
   * @return JsonResponse
   */
  public function index(Request $request): JsonResponse
  {
    try {
      // Member is injected by EnsureMemberExists middleware
      $member = $request->attributes->get('member');

      $perPage = $request->get('per_page', 15);
      $status = $request->get('status'); // active, inactive, all

      $query = LoanType::where('cooperative_id', $member->cooperative_id)
        ->orderBy('name');

      if ($status === 'active') {
        $query->where('is_active', true);
      } elseif ($status === 'inactive') {
        $query->where('is_active', false);
      }

      $loanTypes = $query->paginate($perPage);

      return response()->json([
        'success' => true,
        'message' => 'Daftar jenis pinjaman berhasil diambil',
        'data' => [
          'loan_types' => LoanTypeResource::collection($loanTypes),
          'pagination' => [
            'current_page' => $loanTypes->currentPage(),
            'last_page' => $loanTypes->lastPage(),
            'per_page' => $loanTypes->perPage(),
            'total' => $loanTypes->total(),
            'from' => $loanTypes->firstItem(),
            'to' => $loanTypes->lastItem(),
          ],
        ],
      ], 200);
    } catch (\Exception $e) {
      return response()->json([
        'success' => false,
        'message' => 'Gagal mengambil daftar jenis pinjaman',
        'error' => $e->getMessage(),
      ], 500);
    }
  }

  /**
   * Get loan type detail by ID (using Resource)
   *
   * @param Request $request
   * @param int $id
   * @return JsonResponse
   */
  public function show(Request $request, int $id): JsonResponse
  {
    try {
      // Member is injected by EnsureMemberExists middleware
      $member = $request->attributes->get('member');

      $loanType = LoanType::where('cooperative_id', $member->cooperative_id)
        ->find($id);

      if (!$loanType) {
        return response()->json([
          'success' => false,
          'message' => 'Jenis pinjaman tidak ditemukan',
        ], 404);
      }

      return response()->json([
        'success' => true,
        'message' => 'Detail jenis pinjaman berhasil diambil',
        'data' => new LoanTypeResource($loanType),
      ], 200);
    } catch (\Exception $e) {
      return response()->json([
        'success' => false,
        'message' => 'Gagal mengambil detail jenis pinjaman',
        'error' => $e->getMessage(),
      ], 500);
    }
  }
}
