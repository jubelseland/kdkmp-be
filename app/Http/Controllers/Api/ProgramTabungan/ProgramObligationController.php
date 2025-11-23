<?php

namespace App\Http\Controllers\Api\ProgramTabungan;

use App\Http\Controllers\Controller;
use App\Http\Resources\ProgramTabungan\ProgramObligationResource;
use App\Models\ProgramAccount;
use App\Models\ProgramObligation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Carbon\Carbon;

class ProgramObligationController extends Controller
{
  /**
   * List semua obligations untuk account tertentu
   * GET /api/program-accounts/{account_id}/obligations
   */
  public function index(Request $request, int $accountId): JsonResponse
  {
    try {
      $member = $request->attributes->get('member');
      $user = Auth::user();

      // Verify account belongs to member
      $account = ProgramAccount::where('member_id', $member->id)
        ->where('cooperative_id', $user->cooperative_id)
        ->find($accountId);

      if (!$account) {
        return response()->json([
          'success' => false,
          'message' => 'Rekening tabungan tidak ditemukan',
        ], 404);
      }

      $perPage = $request->get('per_page', 15);
      $status = $request->get('status');
      $periodYear = $request->get('period_year');
      $periodMonth = $request->get('period_month');

      $query = ProgramObligation::where('program_account_id', $account->id)
        ->orderBy('period_year')
        ->orderBy('period_month');

      if ($status) {
        $query->where('status', $status);
      }

      if ($periodYear) {
        $query->where('period_year', $periodYear);
      }

      if ($periodMonth) {
        $query->where('period_month', $periodMonth);
      }

      $obligations = $query->paginate($perPage);

      // Calculate summary
      $allObligations = ProgramObligation::where('program_account_id', $account->id)->get();
      $summary = [
        'total' => $allObligations->count(),
        'paid' => $allObligations->where('status', 'paid')->count(),
        'pending' => $allObligations->where('status', 'pending')->count(),
        'overdue' => $allObligations->where('status', 'overdue')->count(),
        'total_obligated' => (float) $allObligations->sum('obligated_amount'),
        'total_paid' => (float) $allObligations->sum('paid_amount'),
        'total_remaining' => (float) $allObligations->sum('remaining_amount'),
      ];

      return response()->json([
        'success' => true,
        'message' => 'Daftar jadwal tagihan berhasil diambil',
        'data' => [
          'obligations' => ProgramObligationResource::collection($obligations),
          'summary' => $summary,
          'pagination' => [
            'current_page' => $obligations->currentPage(),
            'last_page' => $obligations->lastPage(),
            'per_page' => $obligations->perPage(),
            'total' => $obligations->total(),
            'from' => $obligations->firstItem(),
            'to' => $obligations->lastItem(),
          ],
        ],
      ], 200);
    } catch (\Exception $e) {
      return response()->json([
        'success' => false,
        'message' => 'Gagal mengambil daftar jadwal tagihan',
        'error' => $e->getMessage(),
      ], 500);
    }
  }

  /**
   * Detail obligation tertentu
   * GET /api/program-accounts/{account_id}/obligations/{id}
   */
  public function show(Request $request, int $accountId, int $id): JsonResponse
  {
    try {
      $member = $request->attributes->get('member');
      $user = Auth::user();

      // Verify account belongs to member
      $account = ProgramAccount::where('member_id', $member->id)
        ->where('cooperative_id', $user->cooperative_id)
        ->find($accountId);

      if (!$account) {
        return response()->json([
          'success' => false,
          'message' => 'Rekening tabungan tidak ditemukan',
        ], 404);
      }

      $obligation = ProgramObligation::where('program_account_id', $account->id)
        ->with(['programTransactions' => function ($query) {
          $query->where('confirmation_status', 'confirmed')
            ->orderByDesc('transaction_date');
        }])
        ->find($id);

      if (!$obligation) {
        return response()->json([
          'success' => false,
          'message' => 'Jadwal tagihan tidak ditemukan',
        ], 404);
      }

      return response()->json([
        'success' => true,
        'message' => 'Detail jadwal tagihan berhasil diambil',
        'data' => new ProgramObligationResource($obligation),
      ], 200);
    } catch (\Exception $e) {
      return response()->json([
        'success' => false,
        'message' => 'Gagal mengambil detail jadwal tagihan',
        'error' => $e->getMessage(),
      ], 500);
    }
  }

  /**
   * Tagihan bulan ini (current)
   * GET /api/program-accounts/{account_id}/obligations/current
   */
  public function current(Request $request, int $accountId): JsonResponse
  {
    try {
      $member = $request->attributes->get('member');
      $user = Auth::user();

      $account = ProgramAccount::where('member_id', $member->id)
        ->where('cooperative_id', $user->cooperative_id)
        ->find($accountId);

      if (!$account) {
        return response()->json([
          'success' => false,
          'message' => 'Rekening tabungan tidak ditemukan',
        ], 404);
      }

      $currentDate = Carbon::now();
      $obligation = ProgramObligation::where('program_account_id', $account->id)
        ->where('period_year', $currentDate->year)
        ->where('period_month', $currentDate->month)
        ->where('status', '!=', 'paid')
        ->first();

      if (!$obligation) {
        return response()->json([
          'success' => true,
          'message' => 'Tidak ada tagihan untuk bulan ini',
          'data' => null,
        ], 200);
      }

      return response()->json([
        'success' => true,
        'message' => 'Tagihan bulan ini berhasil diambil',
        'data' => new ProgramObligationResource($obligation),
      ], 200);
    } catch (\Exception $e) {
      return response()->json([
        'success' => false,
        'message' => 'Gagal mengambil tagihan bulan ini',
        'error' => $e->getMessage(),
      ], 500);
    }
  }
}
