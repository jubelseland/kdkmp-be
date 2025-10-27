<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\LoanType;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;

class LoanTypeController extends Controller
{
  /**
   * Get list of loan types
   * 
   * @param Request $request
   * @return JsonResponse
   */
  public function index(Request $request): JsonResponse
  {
    try {
      $user = Auth::user();
      $member = $user->member;

      if (!$member) {
        return response()->json([
          'success' => false,
          'message' => 'Data anggota tidak ditemukan',
        ], 404);
      }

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

      $formattedLoanTypes = $loanTypes->map(function ($loanType) {
        return [
          'id' => $loanType->id,
          'name' => $loanType->name,
          'code' => $loanType->code,
          'min_amount' => (float) $loanType->min_amount,
          'max_amount' => (float) $loanType->max_amount,
          'interest_rate' => round((float) $loanType->interest_rate / 100, 4),
          'interest_rate_percentage' => (float) $loanType->interest_rate,
          'admin_fee' => (float) $loanType->admin_fee,
          'penalty_rate' => round((float) $loanType->penalty_rate / 100, 4),
          'penalty_rate_percentage' => (float) $loanType->penalty_rate,
          'required_documents' => $loanType->required_documents ?? [],
          'description' => $loanType->description,
          'is_active' => $loanType->is_active,
          'created_at' => $loanType->created_at->format('Y-m-d H:i:s'),
          'updated_at' => $loanType->updated_at->format('Y-m-d H:i:s'),
        ];
      });

      return response()->json([
        'success' => true,
        'message' => 'Daftar jenis pinjaman berhasil diambil',
        'data' => [
          'loan_types' => $formattedLoanTypes,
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
   * Get loan type detail by ID
   * 
   * @param int $id
   * @return JsonResponse
   */
  public function show(int $id): JsonResponse
  {
    try {
      $user = Auth::user();
      $member = $user->member;

      if (!$member) {
        return response()->json([
          'success' => false,
          'message' => 'Data anggota tidak ditemukan',
        ], 404);
      }

      $loanType = LoanType::where('cooperative_id', $member->cooperative_id)
        ->find($id);

      if (!$loanType) {
        return response()->json([
          'success' => false,
          'message' => 'Jenis pinjaman tidak ditemukan',
        ], 404);
      }

      $data = [
        'id' => $loanType->id,
        'name' => $loanType->name,
        'code' => $loanType->code,
        'min_amount' => (float) $loanType->min_amount,
        'max_amount' => (float) $loanType->max_amount,
        'interest_rate' => round((float) $loanType->interest_rate / 100, 4),
        'interest_rate_percentage' => (float) $loanType->interest_rate,
        'admin_fee' => (float) $loanType->admin_fee,
        'penalty_rate' => round((float) $loanType->penalty_rate / 100, 4),
        'penalty_rate_percentage' => (float) $loanType->penalty_rate,
        'required_documents' => $loanType->required_documents ?? [],
        'description' => $loanType->description,
        'is_active' => $loanType->is_active,
        'created_at' => $loanType->created_at->format('Y-m-d H:i:s'),
        'updated_at' => $loanType->updated_at->format('Y-m-d H:i:s'),
      ];

      return response()->json([
        'success' => true,
        'message' => 'Detail jenis pinjaman berhasil diambil',
        'data' => $data,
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
