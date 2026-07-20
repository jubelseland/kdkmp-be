<?php

namespace App\Http\Controllers\Api\ProgramTabungan;

use App\Http\Controllers\Controller;
use App\Http\Resources\ProgramTabungan\ProgramObligationDetailResource;
use App\Http\Resources\ProgramTabungan\ProgramObligationListResource;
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

            $account = ProgramAccount::query()
                ->where('member_id', $member->id)
                ->where('cooperative_id', $user->cooperative_id)
                ->find($accountId);

            if (! $account) {
                return $this->notFoundResponse('Rekening tabungan tidak ditemukan', 'program.account_not_found');
            }

            $perPage = $request->get('per_page', 15);
            $status = $request->get('status');
            $periodYear = $request->get('period_year');
            $periodMonth = $request->get('period_month');

            $query = ProgramObligation::query()
                ->where('program_account_id', $account->id)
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

            $aggregates = ProgramObligation::query()
                ->where('program_account_id', $account->id)
                ->selectRaw("
                    COUNT(*) as total,
                    COALESCE(SUM(CASE WHEN status = 'paid' THEN 1 ELSE 0 END), 0) as paid,
                    COALESCE(SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END), 0) as pending,
                    COALESCE(SUM(CASE WHEN status = 'overdue' THEN 1 ELSE 0 END), 0) as overdue,
                    COALESCE(SUM(obligated_amount), 0) as total_obligated,
                    COALESCE(SUM(paid_amount), 0) as total_paid,
                    COALESCE(SUM(remaining_amount), 0) as total_remaining
                ")
                ->first();

            $summary = [
                'total' => (int) ($aggregates->total ?? 0),
                'paid' => (int) ($aggregates->paid ?? 0),
                'pending' => (int) ($aggregates->pending ?? 0),
                'overdue' => (int) ($aggregates->overdue ?? 0),
                'total_obligated' => (float) ($aggregates->total_obligated ?? 0),
                'total_paid' => (float) ($aggregates->total_paid ?? 0),
                'total_remaining' => (float) ($aggregates->total_remaining ?? 0),
            ];

            return $this->paginatedSuccessResponse(
                [
                    'obligations' => ProgramObligationListResource::collection($obligations),
                    'summary' => $summary,
                ],
                $obligations,
                'Daftar jadwal tagihan berhasil diambil',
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

            $account = ProgramAccount::query()
                ->where('member_id', $member->id)
                ->where('cooperative_id', $user->cooperative_id)
                ->find($accountId);

            if (! $account) {
                return $this->notFoundResponse('Rekening tabungan tidak ditemukan', 'program.account_not_found');
            }

            $obligation = ProgramObligation::query()
                ->where('program_account_id', $account->id)
                ->with(['programTransactions' => function ($query) {
                    $query->where('confirmation_status', 'confirmed')
                        ->orderByDesc('transaction_date');
                }])
                ->find($id);

            if (! $obligation) {
                return $this->notFoundResponse('Jadwal tagihan tidak ditemukan', 'program.obligation_not_found');
            }

            return $this->resourceResponse(
                new ProgramObligationDetailResource($obligation),
                'Detail jadwal tagihan berhasil diambil',
            );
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

            $account = ProgramAccount::query()
                ->where('member_id', $member->id)
                ->where('cooperative_id', $user->cooperative_id)
                ->find($accountId);

            if (! $account) {
                return $this->notFoundResponse('Rekening tabungan tidak ditemukan', 'program.account_not_found');
            }

            $currentDate = Carbon::now();
            $obligation = ProgramObligation::query()
                ->where('program_account_id', $account->id)
                ->where('period_year', $currentDate->year)
                ->where('period_month', $currentDate->month)
                ->where('status', '!=', 'paid')
                ->first();

            if (! $obligation) {
                return $this->successResponse(null, 'Tidak ada tagihan untuk bulan ini');
            }

            return $this->resourceResponse(
                new ProgramObligationDetailResource($obligation),
                'Tagihan bulan ini berhasil diambil',
            );
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal mengambil tagihan bulan ini', $e);
        }
    }
}
