<?php

namespace App\Http\Controllers\Api\ProgramTabungan;

use App\Http\Controllers\Controller;
use App\Http\Resources\ProgramTabungan\ProgramObligationResource;
use App\Models\ProgramAccount;
use App\Models\ProgramObligation;
use App\Traits\ApiResponse;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProgramObligationController extends Controller
{
    use ApiResponse;

    /**
     * List semua obligations untuk account tertentu
     * GET /api/program-accounts/{account_id}/obligations
     */
    public function index(Request $request, int $accountId): JsonResponse
    {
        try {
            $member = $request->attributes->get('member');
            $user = $request->user();

            // Verify account belongs to member
            $account = ProgramAccount::where('member_id', $member->id)
                ->where('cooperative_id', $user->cooperative_id)
                ->find($accountId);

            if (! $account) {
                return $this->notFoundResponse('Rekening tabungan tidak ditemukan');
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

            return $this->successResponse(
                [
                    'obligations' => ProgramObligationResource::collection($obligations),
                    'summary' => $summary,
                ],
                'Daftar jadwal tagihan berhasil diambil',
                200,
                [
                    'pagination' => $this->paginationFrom($obligations),
                ]
            );
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal mengambil daftar jadwal tagihan', $e);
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
            $user = $request->user();

            // Verify account belongs to member
            $account = ProgramAccount::where('member_id', $member->id)
                ->where('cooperative_id', $user->cooperative_id)
                ->find($accountId);

            if (! $account) {
                return $this->notFoundResponse('Rekening tabungan tidak ditemukan');
            }

            $obligation = ProgramObligation::where('program_account_id', $account->id)
                ->with(['programTransactions' => function ($query) {
                    $query->where('confirmation_status', 'confirmed')
                        ->orderByDesc('transaction_date');
                }])
                ->find($id);

            if (! $obligation) {
                return $this->notFoundResponse('Jadwal tagihan tidak ditemukan');
            }

            return $this->resourceResponse(new ProgramObligationResource($obligation), 'Detail jadwal tagihan berhasil diambil');
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal mengambil detail jadwal tagihan', $e);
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
            $user = $request->user();

            $account = ProgramAccount::where('member_id', $member->id)
                ->where('cooperative_id', $user->cooperative_id)
                ->find($accountId);

            if (! $account) {
                return $this->notFoundResponse('Rekening tabungan tidak ditemukan');
            }

            $currentDate = Carbon::now();
            $obligation = ProgramObligation::where('program_account_id', $account->id)
                ->where('period_year', $currentDate->year)
                ->where('period_month', $currentDate->month)
                ->where('status', '!=', 'paid')
                ->first();

            if (! $obligation) {
                return $this->successResponse(null, 'Tidak ada tagihan untuk bulan ini');
            }

            return $this->resourceResponse(new ProgramObligationResource($obligation), 'Tagihan bulan ini berhasil diambil');
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal mengambil tagihan bulan ini', $e);
        }
    }
}
