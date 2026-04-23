<?php

namespace App\Http\Controllers\Api\Member;

use App\Http\Controllers\Controller;
use App\Http\Resources\Member\ShuDistributionResource;
use App\Models\ShuDistribution;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ShuController extends Controller
{
    use ApiResponse;

    /**
     * Get list of SHU distributions for authenticated member
     * GET /api/member/shu
     */
    public function index(Request $request): JsonResponse
    {
        try {
            $user = $request->user();
            $member = $request->attributes->get('member');

            if (! $user->cooperative_id) {
                return $this->errorResponse('User tidak memiliki cooperative_id', 400);
            }

            $perPage = $request->get('per_page', 15);
            $status = $request->get('status');
            $year = $request->get('year');

            $query = ShuDistribution::with([
                'shuPeriod:id,period_year,period_start_date,period_end_date,shu_amount,status',
            ])
                ->where('cooperative_id', $user->cooperative_id)
                ->where('member_id', $member->id)
                ->orderByDesc('created_at');

            if ($status) {
                $query->where('status', $status);
            }

            if ($year) {
                $query->whereHas('shuPeriod', function ($q) use ($year) {
                    $q->where('period_year', $year);
                });
            }

            $distributions = $query->paginate($perPage);

            // Calculate summary
            $summary = $this->calculateSummary($member->id, $user->cooperative_id);

            return $this->successResponse(
                [
                    'distributions' => ShuDistributionResource::collection($distributions),
                    'summary' => $summary,
                ],
                'Daftar distribusi SHU berhasil diambil',
                200,
                [
                    'pagination' => $this->paginationFrom($distributions),
                ]
            );
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal mengambil daftar distribusi SHU', $e);
        }
    }

    /**
     * Get SHU distribution detail
     * GET /api/member/shu/{id}
     */
    public function show(Request $request, int $id): JsonResponse
    {
        try {
            $user = $request->user();
            $member = $request->attributes->get('member');

            if (! $user->cooperative_id) {
                return $this->errorResponse('User tidak memiliki cooperative_id', 400);
            }

            $distribution = ShuDistribution::with([
                'shuPeriod:id,period_year,period_start_date,period_end_date,shu_amount,status,notes',
            ])
                ->where('cooperative_id', $user->cooperative_id)
                ->where('member_id', $member->id)
                ->where('id', $id)
                ->first();

            if (! $distribution) {
                return $this->notFoundResponse('Distribusi SHU tidak ditemukan');
            }

            return $this->resourceResponse(new ShuDistributionResource($distribution), 'Detail distribusi SHU berhasil diambil');
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal mengambil detail distribusi SHU', $e);
        }
    }

    /**
     * Get SHU summary/statistics
     * GET /api/member/shu/summary
     */
    public function summary(Request $request): JsonResponse
    {
        try {
            $user = $request->user();
            $member = $request->attributes->get('member');

            if (! $user->cooperative_id) {
                return $this->errorResponse('User tidak memiliki cooperative_id', 400);
            }

            $summary = $this->calculateSummary($member->id, $user->cooperative_id);

            return $this->successResponse($summary, 'Ringkasan SHU berhasil diambil');
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal mengambil ringkasan SHU', $e);
        }
    }

    /**
     * Calculate SHU summary for member
     */
    private function calculateSummary(int $memberId, int $cooperativeId): array
    {
        $distributions = ShuDistribution::where('cooperative_id', $cooperativeId)
            ->where('member_id', $memberId)
            ->get();

        $totalJasaModal = $distributions->sum('jasa_modal_amount');
        $totalJasaUsaha = $distributions->sum('jasa_usaha_amount');
        $totalAmount = $distributions->sum('total_amount');

        $byStatus = [
            'pending' => $distributions->where('status', 'pending')->sum('total_amount'),
            'approved' => $distributions->where('status', 'approved')->sum('total_amount'),
            'paid' => $distributions->where('status', 'paid')->sum('total_amount'),
        ];

        $byYear = $distributions->groupBy(function ($distribution) {
            return $distribution->shuPeriod->period_year ?? 'Unknown';
        })->map(function ($group) {
            return [
                'count' => $group->count(),
                'total_amount' => (int) round($group->sum('total_amount')),
                'jasa_modal' => (int) round($group->sum('jasa_modal_amount')),
                'jasa_usaha' => (int) round($group->sum('jasa_usaha_amount')),
            ];
        });

        return [
            'total_jasa_modal' => (int) round($totalJasaModal),
            'total_jasa_usaha' => (int) round($totalJasaUsaha),
            'total_amount' => (int) round($totalAmount),
            'total_distributions' => $distributions->count(),
            'by_status' => [
                'pending' => (int) round($byStatus['pending']),
                'approved' => (int) round($byStatus['approved']),
                'paid' => (int) round($byStatus['paid']),
            ],
            'by_year' => $byYear,
        ];
    }
}
